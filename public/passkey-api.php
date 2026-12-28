<?php
declare(strict_types=1);
require __DIR__ . '/../src/helpers.php';
require __DIR__ . '/../src/Passkeys.php';

function json_out(array|object $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

function require_login_json(): array
{
    $user = current_user();
    if ($user === null) {
        json_out(['error' => 'Please log in first.'], 401);
    }
    return $user;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_out(['error' => 'Method not allowed.'], 405);
}

// CSRF protection: the token travels in a header that other websites cannot set.
$sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
$real = $_SESSION['csrf_token'] ?? '';
if ($sent === '' || !is_string($real) || $real === '' || !hash_equals($real, $sent)) {
    json_out(['error' => 'Your session expired. Please refresh the page and try again.'], 403);
}

$raw = file_get_contents('php://input', false, null, 0, 20001);
if ($raw === false || strlen($raw) > 20000) {
    json_out(['error' => 'Request too large.'], 413);
}
$in = json_decode($raw, true);
if (!is_array($in)) {
    json_out(['error' => 'Invalid request.'], 400);
}
$action = (isset($in['action']) && is_string($in['action'])) ? $in['action'] : '';

try {
    switch ($action) {
        case 'register_options':
            $user = require_login_json();
            json_out(passkey_registration_options($user));

        case 'register_verify':
            $user = require_login_json();
            passkey_register_finish($user, $in);
            set_flash('success', 'Passkey added successfully.');
            json_out(['ok' => true]);

        case 'login_options':
            json_out(passkey_login_options());

        case 'login_verify':
            $ip = client_ip();
            if (failed_attempts_for_ip($ip) >= MAX_FAILED_PER_IP) {
                json_out(['error' => 'Too many failed attempts. Please wait ' . LOCKOUT_MINUTES . ' minutes and try again.'], 429);
            }
            try {
                $userId = passkey_login_finish($in);
            } catch (PasskeyException $e) {
                record_login_attempt('[passkey]', $ip, false);
                passkey_log('login failed from ' . $ip . ': ' . $e->getMessage());
                json_out(['error' => $e->getMessage()], 401);
            }
            login_user($userId);
            json_out(['ok' => true, 'redirect' => '/dashboard.php']);

        default:
            json_out(['error' => 'Unknown request.'], 400);
    }
} catch (PasskeyException $e) {
    json_out(['error' => $e->getMessage()], 400);
} catch (Throwable $e) {
    passkey_log('error in action "' . $action . '": ' . $e->getMessage());
    json_out(['error' => 'Something went wrong on the server. Please try again.'], 500);
}
