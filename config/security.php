<?php
declare(strict_types=1);

const ADMIN_SESSION_IDLE_TIMEOUT = 1800;
const ADMIN_SESSION_MAX_LIFETIME = 28800;

function adminIsHttps(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

function adminSecurityHeaders(): void
{
    if (headers_sent()) {
        return;
    }

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header("Content-Security-Policy: default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'");

    if (adminIsHttps()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');

session_name('euriany_admin');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => adminIsHttps(),
    'httponly' => true,
    'samesite' => 'Lax',
]);

session_start();
adminSecurityHeaders();

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrfToken(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrfValid(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $token);
}

function logoutAdmin(): never
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $cookie['path'], '', (bool) $cookie['secure'], (bool) $cookie['httponly']);
    }

    session_destroy();
    header('Location: login.php');
    exit;
}

function requireLogin(): void
{
    if (empty($_SESSION['admin_id'])) {
        header('Location: login.php');
        exit;
    }

    $agora = time();
    $ultimoAcesso = (int) ($_SESSION['last_activity'] ?? 0);
    $inicio = (int) ($_SESSION['login_started'] ?? 0);

    if (($ultimoAcesso && ($agora - $ultimoAcesso) > ADMIN_SESSION_IDLE_TIMEOUT)
        || ($inicio && ($agora - $inicio) > ADMIN_SESSION_MAX_LIFETIME)) {
        logoutAdmin();
    }

    $_SESSION['last_activity'] = $agora;
}

function adminClientIp(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}
