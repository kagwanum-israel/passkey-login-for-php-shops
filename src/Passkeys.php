<?php
declare(strict_types=1);

use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;

require_once __DIR__ . '/../vendor/autoload.php';

const PASSKEY_CHALLENGE_TTL = 300;   // a challenge is valid for 5 minutes, and only once
const MAX_PASSKEYS_PER_USER = 10;
const ALLOWED_TRANSPORTS    = ['usb', 'nfc', 'ble', 'hybrid', 'internal', 'smart-card'];

// Messages from this exception are written to be safe to show to the user.
class PasskeyException extends RuntimeException
{
}

function webauthn_server(): WebAuthn
{
    $c = app_config();
    // Only 'none' attestation: we prove the device holds the private key,
    // we do not need to know the make or model of the authenticator.
    return new WebAuthn($c['rp_name'], $c['rp_id'], ['none'], true);
}

function passkey_log(string $message): void
{
    $line = date('c') . ' ' . $message . PHP_EOL;
    @file_put_contents(__DIR__ . '/../storage/logs/webauthn.log', $line, FILE_APPEND | LOCK_EX);
}

function input_string(array $in, string $key): string
{
    return (isset($in[$key]) && is_string($in[$key])) ? $in[$key] : '';
}

function b64url_decode_strict(string $value): string
{
    $b64 = strtr($value, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad === 1) {
        throw new PasskeyException('Invalid passkey data received.');
    }
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $bin = base64_decode($b64, true);
    if ($bin === false) {
        throw new PasskeyException('Invalid passkey data received.');
    }
    return $bin;
}

function to_binary(mixed $value): string
{
    if ($value instanceof ByteBuffer) {
        return $value->getBinaryString();
    }
    return is_string($value) ? $value : '';
}

// ---- Challenges: stored on the server, used once, short-lived (replay protection) ----
function store_challenge(string $type, string $binaryChallenge, ?int $userId): void
{
    $_SESSION['webauthn'] = [
        'type'      => $type,
        'challenge' => $binaryChallenge,
        'user_id'   => $userId,
        'expires'   => time() + PASSKEY_CHALLENGE_TTL,
    ];
}

function take_challenge(string $type, ?int $userId): string
{
    $state = $_SESSION['webauthn'] ?? null;
    unset($_SESSION['webauthn']); // single use: removed even if a check below fails

    if (!is_array($state) || ($state['type'] ?? '') !== $type) {
        throw new PasskeyException('No passkey request is in progress. Please try again.');
    }
    if (time() > (int) ($state['expires'] ?? 0)) {
        throw new PasskeyException('The passkey request expired. Please try again.');
    }
    if (($state['user_id'] ?? null) !== $userId) {
        throw new PasskeyException('The passkey request does not match your session. Please try again.');
    }
    return (string) $state['challenge'];
}

// Our own strict check, on top of the library's: right ceremony type, exact site origin, not cross-origin.
function assert_client_data(string $json, string $expectedType): void
{
    $data = json_decode($json, true);
    if (!is_array($data)) {
        throw new PasskeyException('Invalid passkey data received.');
    }
    if (($data['type'] ?? null) !== $expectedType) {
        throw new PasskeyException('Invalid passkey data received.');
    }
    $expectedOrigin = app_config()['origin'];
    if (($data['origin'] ?? null) !== $expectedOrigin) {
        passkey_log('Origin mismatch: got ' . json_encode($data['origin'] ?? null) . ', expected ' . $expectedOrigin);
        throw new PasskeyException('This request came from a different site address than the one passkeys are set up for.');
    }
    if (!empty($data['crossOrigin'])) {
        throw new PasskeyException('Cross-origin passkey requests are not allowed.');
    }
}

// ---- Registration ----
function passkey_registration_options(array $user): object
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM webauthn_credentials WHERE user_id = ?');
    $stmt->execute([$user['id']]);
    if ((int) $stmt->fetchColumn() >= MAX_PASSKEYS_PER_USER) {
        throw new PasskeyException('You have reached the maximum number of passkeys. Remove one first.');
    }

    $stmt = db()->prepare('SELECT webauthn_user_handle FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    $handle = (string) $stmt->fetchColumn();
    if (strlen($handle) !== 32) {
        throw new PasskeyException('Your account is missing its passkey identifier.');
    }

    $server = webauthn_server();
    // timeout 60 s; resident key REQUIRED (a real passkey); user verification REQUIRED (biometric or PIN)
    $args = $server->getCreateArgs($handle, $user['email'], $user['full_name'], 60, true, true, null);
    store_challenge('register', $server->getChallenge()->getBinaryString(), (int) $user['id']);
    return $args;
}

function passkey_register_finish(array $user, array $in): void
{
    $challenge   = take_challenge('register', (int) $user['id']);
    $clientData  = b64url_decode_strict(input_string($in, 'clientDataJSON'));
    $attestation = b64url_decode_strict(input_string($in, 'attestationObject'));

    assert_client_data($clientData, 'webauthn.create');

    try {
        $data = webauthn_server()->processCreate($clientData, $attestation, $challenge, true, true, false, false);
    } catch (\Throwable $e) {
        passkey_log('register failed for user ' . $user['id'] . ': ' . $e->getMessage());
        throw new PasskeyException('The passkey could not be verified, so it was not saved. Please try again.');
    }

    $credentialId = to_binary($data->credentialId ?? null);
    $publicKeyPem = is_string($data->credentialPublicKey ?? null) ? $data->credentialPublicKey : '';
    if (strlen($credentialId) < 16 || strlen($credentialId) > 1023 || $publicKeyPem === '') {
        throw new PasskeyException('The device returned incomplete passkey data. Please try again.');
    }
    if (empty($data->userVerified)) {
        throw new PasskeyException('Your device did not confirm your identity (fingerprint, face or PIN), so the passkey was not saved.');
    }

    $nickname = trim(input_string($in, 'nickname'));
    if ($nickname === '') {
        $nickname = 'My passkey';
    }
    if (!preg_match('/^[\p{L}\p{N} _.\-]{1,100}$/u', $nickname)) {
        throw new PasskeyException('Passkey names can only use letters, numbers, spaces and the characters . _ -');
    }

    $transports = [];
    if (isset($in['transports']) && is_array($in['transports'])) {
        foreach ($in['transports'] as $t) {
            if (is_string($t) && in_array($t, ALLOWED_TRANSPORTS, true)) {
                $transports[] = $t;
            }
        }
    }
    $transportList = $transports ? implode(',', array_unique($transports)) : null;

    $aaguid    = to_binary($data->AAGUID ?? null);
    $aaguidHex = strlen($aaguid) === 16 ? bin2hex($aaguid) : null;

    try {
        $stmt = db()->prepare(
            'INSERT INTO webauthn_credentials (user_id, credential_id, public_key, sign_count, transports, aaguid, nickname)
             VALUES (?, UNHEX(?), ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user['id'],
            bin2hex($credentialId),
            $publicKeyPem,
            max(0, (int) ($data->signatureCounter ?? 0)),
            $transportList,
            $aaguidHex,
            $nickname,
        ]);
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) { // unique index on credential_id
            throw new PasskeyException('This passkey is already registered.');
        }
        throw $e;
    }
}

// ---- Login ----
function passkey_login_options(): object
{
    $server = webauthn_server();
    // No list of credentials: the device offers the passkeys it holds for this site.
    $args = $server->getGetArgs([], 60, true, true, true, true, true, true);
    store_challenge('login', $server->getChallenge()->getBinaryString(), null);
    return $args;
}

// Returns the id of the user who proved possession of a registered passkey.
function passkey_login_finish(array $in): int
{
    $fail = 'Passkey login failed. Please try again, or log in with your password.';

    $challenge    = take_challenge('login', null);
    $credentialId = b64url_decode_strict(input_string($in, 'id'));
    $clientData   = b64url_decode_strict(input_string($in, 'clientDataJSON'));
    $authData     = b64url_decode_strict(input_string($in, 'authenticatorData'));
    $signature    = b64url_decode_strict(input_string($in, 'signature'));
    $userHandle   = b64url_decode_strict(input_string($in, 'userHandle'));

    if (strlen($credentialId) < 16 || strlen($credentialId) > 1023) {
        throw new PasskeyException($fail);
    }
    if ($userHandle === '') {
        throw new PasskeyException($fail);
    }

    $stmt = db()->prepare(
        'SELECT c.id, c.user_id, c.public_key, c.sign_count, u.webauthn_user_handle
         FROM webauthn_credentials c
         JOIN users u ON u.id = c.user_id
         WHERE c.credential_id = UNHEX(?)'
    );
    $stmt->execute([bin2hex($credentialId)]);
    $row = $stmt->fetch();
    if ($row === false) {
        throw new PasskeyException('This passkey is not registered on this site (it may have been removed). Please log in with your password.');
    }
    // The device must say the passkey belongs to the same account the server has on record.
    if (!hash_equals((string) $row['webauthn_user_handle'], $userHandle)) {
        throw new PasskeyException($fail);
    }

    assert_client_data($clientData, 'webauthn.get');

    try {
        $ok = webauthn_server()->processGet(
            $clientData, $authData, $signature, (string) $row['public_key'], $challenge,
            (int) $row['sign_count'], true, true
        );
    } catch (\Throwable $e) {
        passkey_log('login verification failed for credential ' . $row['id'] . ': ' . $e->getMessage());
        throw new PasskeyException($fail);
    }
    if ($ok === false) {
        throw new PasskeyException($fail);
    }

    // Signature counter: bytes 33-36 of the authenticator data (big-endian).
    $newCount = strlen($authData) >= 37 ? (int) unpack('N', substr($authData, 33, 4))[1] : 0;
    $upd = db()->prepare('UPDATE webauthn_credentials SET sign_count = ?, last_used_at = NOW() WHERE id = ?');
    $upd->execute([$newCount, $row['id']]);

    return (int) $row['user_id'];
}
