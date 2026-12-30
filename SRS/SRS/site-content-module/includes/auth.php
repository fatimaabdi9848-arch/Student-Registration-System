<?php

declare(strict_types=1);

const AUTH_IDLE_TIMEOUT = 300;
const AUTH_REMEMBER_COOKIE = 'srs_remember_username';

function auth_base_path(): string
{
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
    $projectRoot = realpath(dirname(__DIR__));
    if ($documentRoot === false || $projectRoot === false || !str_starts_with($projectRoot, $documentRoot)) {
        return '/';
    }
    $relative = str_replace('\\', '/', substr($projectRoot, strlen($documentRoot)));
    return '/' . trim($relative, '/') . '/';
}

function auth_url(string $path = ''): string
{
    return auth_base_path() . ltrim($path, '/');
}

function auth_redirect(string $path): never
{
    header('Location: ' . auth_url($path));
    exit;
}

function auth_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_name('SRSSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => auth_base_path(),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_clear_remember_cookie(): void
{
    $secure = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    setcookie(AUTH_REMEMBER_COOKIE, '', [
        'expires' => time() - 3600,
        'path' => auth_base_path(),
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    unset($_COOKIE[AUTH_REMEMBER_COOKIE]);
}

function auth_destroy_session(): void
{
    auth_start_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    if (ini_get('session.use_cookies')) {
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    session_id('');
    auth_clear_remember_cookie();
}

function auth_expire_session(): never
{
    auth_destroy_session();
    auth_start_session();
    $_SESSION['auth_notice'] = 'Your session expired after five minutes of inactivity. Please sign in again.';
    auth_redirect('auth/login.php');
}

function auth_is_logged_in(): bool
{
    auth_start_session();
    if (empty($_SESSION['user_id'])) {
        return false;
    }
    $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
    $now = time();
    if ($lastActivity === 0 || ($now - $lastActivity) >= AUTH_IDLE_TIMEOUT) {
        auth_expire_session();
    }
    $_SESSION['last_activity'] = $now;
    return true;
}

function auth_require_login(): void
{
    if (!auth_is_logged_in()) {
        auth_redirect('auth/login.php');
    }
}

function auth_require_role(string $requiredRole): void
{
    auth_require_login();
    if (strcasecmp((string) ($_SESSION['role'] ?? ''), $requiredRole) !== 0) {
        auth_start_session();
        $_SESSION['auth_notice'] = 'You do not have permission to access that page.';
        auth_redirect('index.php');
    }
}

function auth_require_admin(): void
{
    auth_require_role('Admin');
}

function auth_require_student(): void
{
    auth_require_role('Student');
}

function auth_csrf_token(): string
{
    auth_start_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function auth_valid_csrf(?string $token): bool
{
    auth_start_session();
    return is_string($token) && isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function auth_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Return a safe uploaded avatar URL or the gender-based default asset. */
function auth_profile_avatar(?string $storedPath, ?string $sex, string $displayName): array
{
    if (
        $storedPath !== null
        && preg_match('#\Aassets/uploads/[a-f0-9]{32}\.(?:jpg|png|webp)\z#i', $storedPath)
        && is_file(dirname(__DIR__) . '/' . $storedPath)
    ) {
        return [
            'src' => auth_url('assets/uploads/' . rawurlencode(basename($storedPath))),
            'alt' => 'Profile picture for ' . $displayName,
        ];
    }

    $isFemale = $sex === 'Female';
    $asset = $isFemale ? 'default-avatar-female.svg' : 'default-avatar-male.svg';
    $label = $isFemale ? 'Default female profile avatar' : 'Default male profile avatar';

    return [
        'src' => auth_url('assets/images/' . $asset),
        'alt' => $label,
    ];
}



