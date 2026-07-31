<?php
declare(strict_types=1);

session_name('euriany_admin');
session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
session_start();

function e(mixed $value): string { return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function csrfToken(): string { return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrfValid(?string $token): bool { return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token); }
function requireLogin(): void { if (empty($_SESSION['admin_id'])) { header('Location: login.php'); exit; } }
