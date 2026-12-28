<?php
declare(strict_types=1);

// Idle sessions expire after 30 minutes.
const SESSION_IDLE_TIMEOUT = 1800;

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $https = request_is_https();

    ini_set('session.use_strict_mode', '1');   // reject session IDs the server did not create
    ini_set('session.use_only_cookies', '1');  // never accept session IDs from the URL
    ini_set('session.use_trans_sid', '0');

    session_name('jsecure_sid');
    session_set_cookie_params([
        'lifetime' => 0,        // cookie ends when the browser closes
        'path'     => '/',
        'secure'   => $https,   // true automatically when served over HTTPS
        'httponly' => true,     // JavaScript cannot read the cookie
        'samesite' => 'Lax',    // cookie is not sent on cross-site POST requests
    ]);
    session_start();

    if (isset($_SESSION['last_activity']) && (time() - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    if (isset($_SESSION['user_id'])) {
        $_SESSION['last_activity'] = time();
    }
}

function post_string(string $key): string
{
    return (isset($_POST[$key]) && is_string($_POST[$key])) ? $_POST[$key] : '';
}

function redirect(string $path): never
{
    header('Location: ' . $path);
    exit;
}

// ---- CSRF protection ----
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $sent = post_string('csrf_token');
    $real = $_SESSION['csrf_token'] ?? '';
    return $sent !== '' && is_string($real) && hash_equals($real, $sent);
}

// ---- Flash messages (shown once, then removed) ----
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function pull_flash(): array
{
    $flash = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flash;
}

// ---- Login state ----
function current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, full_name, email, role, created_at, session_version FROM users WHERE id = ?');
    $stmt->execute([$id]);
    $user = $stmt->fetch();
    if ($user === false || (int) ($_SESSION['sv'] ?? 0) !== (int) $user['session_version']) {
        unset($_SESSION['user_id']);
        return null;
    }
    return $user;
}

function login_user(int $userId): void
{
    session_regenerate_id(true);          // prevents session fixation
    $_SESSION['user_id'] = $userId;
    $sv = db()->prepare('SELECT session_version FROM users WHERE id = ?');
    $sv->execute([$userId]);
    $_SESSION['sv'] = (int) $sv->fetchColumn();
    $_SESSION['last_activity'] = time();
    unset($_SESSION['csrf_token']);       // fresh CSRF token for the new session
}

function logout_user(): void
{
    $_SESSION = [];
    session_regenerate_id(true);          // old session ID becomes useless
}

// Authorization check: use at the top of any page that needs a logged-in user.
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        set_flash('error', 'Please log in to continue.');
        redirect('/login.php');
    }
    return $user;
}

// ---- App configuration and proxy awareness (used for passkeys and tunnels) ----
function app_config(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/../config/app.php';
    }
    return $config;
}

function is_local_connection(): bool
{
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

// True for direct HTTPS, or for a tunnel that handles HTTPS and talks to Apache locally over HTTP.
// The forwarded header is only trusted when the connection really comes from this machine.
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return !empty(app_config()['trust_proxy'])
        && is_local_connection()
        && (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

// The visitor's real IP. Behind the tunnel every request arrives from 127.0.0.1,
// so (only then) we read the IP the tunnel reports.
function client_ip(): string
{
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    if (!empty(app_config()['trust_proxy']) && is_local_connection()) {
        $forwarded = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
        if (filter_var($forwarded, FILTER_VALIDATE_IP) !== false) {
            return $forwarded;
        }
    }
    return $remote;
}
