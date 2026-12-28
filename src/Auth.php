<?php
declare(strict_types=1);

const MAX_FAILED_PER_EMAIL = 5;
const MAX_FAILED_PER_IP    = 20;
const LOCKOUT_MINUTES      = 15;

function password_algo(): string
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function normalize_email(string $email): string
{
    return strtolower(trim($email));
}

function validate_registration(string $name, string $email, string $password, string $confirm): array
{
    $errors = [];

    if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\-]{1,99}$/u', $name)) {
        $errors[] = 'Please enter your full name (2 to 100 characters; letters, spaces, hyphens, apostrophes and full stops only).';
    }
    if ($email === '' || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8 || strlen($password) > 128) {
        $errors[] = 'Your password must be between 8 and 128 characters long.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Your password must contain at least one letter and one number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The passwords you entered do not match.';
    }
    return $errors;
}

// Returns null on success, or an error message.
function register_user(string $name, string $email, string $password): ?string
{
    $hash   = password_hash($password, password_algo());
    $handle = random_bytes(32); // random WebAuthn user ID (used in Phase 5), never the email or name

    try {
        $stmt = db()->prepare(
            'INSERT INTO users (full_name, email, password_hash, webauthn_user_handle) VALUES (?, ?, ?, ?)'
        );
        $stmt->bindValue(1, $name);
        $stmt->bindValue(2, $email);
        $stmt->bindValue(3, $hash);
        $stmt->bindValue(4, $handle, PDO::PARAM_LOB);
        $stmt->execute();
    } catch (PDOException $e) {
        if ((int) ($e->errorInfo[1] ?? 0) === 1062) { // duplicate email (unique index)
            return 'An account with this email already exists. Try logging in instead.';
        }
        throw $e;
    }
    return null;
}

// ---- Login rate limiting ----
function failed_attempts_for_email(string $email): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND was_successful = 0
           AND attempted_at > (NOW() - INTERVAL ' . LOCKOUT_MINUTES . ' MINUTE)'
    );
    $stmt->execute([$email]);
    return (int) $stmt->fetchColumn();
}

function failed_attempts_for_ip(string $ip): int
{
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = ? AND was_successful = 0
           AND attempted_at > (NOW() - INTERVAL ' . LOCKOUT_MINUTES . ' MINUTE)'
    );
    $stmt->execute([$ip]);
    return (int) $stmt->fetchColumn();
}

function record_login_attempt(string $email, string $ip, bool $success): void
{
    $stmt = db()->prepare('INSERT INTO login_attempts (email, ip_address, was_successful) VALUES (?, ?, ?)');
    $stmt->execute([$email, $ip, $success ? 1 : 0]);
}

// Returns ['ok' => bool, 'user_id' => ?int, 'error' => ?string]
function authenticate(string $email, string $password, string $ip): array
{
    $fail = static fn(string $msg): array => ['ok' => false, 'user_id' => null, 'error' => $msg];
    $generic = 'Invalid email or password.';

    $email = normalize_email($email);
    if ($email === '' || $password === '') {
        return $fail('Please enter your email and password.');
    }
    $emailKey = substr($email, 0, 255);

    if (failed_attempts_for_email($emailKey) >= MAX_FAILED_PER_EMAIL
        || failed_attempts_for_ip($ip) >= MAX_FAILED_PER_IP) {
        return $fail('Too many failed login attempts. Please wait ' . LOCKOUT_MINUTES . ' minutes and try again.');
    }

    if (strlen($password) > 128) {
        record_login_attempt($emailKey, $ip, false);
        return $fail($generic);
    }

    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ?');
    $stmt->execute([$emailKey]);
    $user = $stmt->fetch();

    if ($user === false) {
        password_hash($password, password_algo()); // spend similar time, so timing does not reveal unknown emails
        record_login_attempt($emailKey, $ip, false);
        return $fail($generic);
    }

    if (!password_verify($password, $user['password_hash'])) {
        record_login_attempt($emailKey, $ip, false);
        return $fail($generic);
    }

    if (password_needs_rehash($user['password_hash'], password_algo())) {
        $upd = db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $upd->execute([password_hash($password, password_algo()), $user['id']]);
    }

    record_login_attempt($emailKey, $ip, true);
    $clear = db()->prepare('DELETE FROM login_attempts WHERE email = ? AND was_successful = 0');
    $clear->execute([$emailKey]);

    return ['ok' => true, 'user_id' => (int) $user['id'], 'error' => null];
}

// ---- Phase 7: account settings ----
function validate_full_name(string $name): ?string
{
    if (!preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'\-]{1,99}$/u', $name)) {
        return 'Please enter your full name (2 to 100 characters; letters, spaces, hyphens, apostrophes and full stops only).';
    }
    return null;
}

function validate_new_password(string $password, string $confirm): array
{
    $errors = [];
    if (strlen($password) < 8 || strlen($password) > 128) {
        $errors[] = 'Your new password must be between 8 and 128 characters long.';
    } elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        $errors[] = 'Your new password must contain at least one letter and one number.';
    }
    if ($password !== $confirm) {
        $errors[] = 'The new passwords you entered do not match.';
    }
    return $errors;
}

// Saves the new password and logs out every other session by raising the session version.
function change_password(int $userId, string $newPassword): void
{
    $pdo = db();
    $pdo->prepare('UPDATE users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?')
        ->execute([password_hash($newPassword, password_algo()), $userId]);

    $stmt = $pdo->prepare('SELECT session_version FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $_SESSION['sv'] = (int) $stmt->fetchColumn(); // this session stays valid, older ones do not
    session_regenerate_id(true);
}
