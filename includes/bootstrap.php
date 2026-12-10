<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secureCookie = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secureCookie,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function app_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = getenv('NM_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=nmstudio_db;charset=utf8mb4';
    $username = getenv('NM_DB_USER');
    $password = getenv('NM_DB_PASSWORD');
    $pdo = new PDO(
        $dsn,
        $username === false ? 'root' : $username,
        $password === false ? '' : $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    return $pdo;
}

function app_base_path(): string
{
    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $base = preg_replace('#/(admin|customer|auth|api)/[^/]*$#', '', $script);
    if ($base === $script) {
        $base = dirname($script);
    }
    return rtrim($base, '/');
}

function app_url(string $path): string
{
    return app_base_path() . '/' . ltrim($path, '/');
}

function app_h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app_redirect(string $path): void
{
    header('Location: ' . app_url($path), true, 303);
    exit;
}

function app_csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function app_csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . app_h(app_csrf_token()) . '">';
}

function app_verify_csrf(): void
{
    $provided = (string) ($_POST['csrf_token'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $provided)) {
        http_response_code(403);
        exit('Request could not be verified. Reload the page and try again.');
    }
}

function app_require_user(): array
{
    if (!isset($_SESSION['user_id']) || !ctype_digit((string) $_SESSION['user_id'])) {
        app_redirect('auth/login.php');
    }

    $statement = app_db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if (!$user) {
        $_SESSION = [];
        session_destroy();
        app_redirect('auth/login.php');
    }

    $user['id'] = (string) $user['id'];
    $user['role'] = $user['role'] === 'admin' ? 'admin' : 'customer';
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role'] = $user['role'];
    return $user;
}

function app_require_admin(): array
{
    $user = app_require_user();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('This page is available to studio administrators only.');
    }
    return $user;
}

function app_start_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (string) $user['id'];
    $_SESSION['role'] = $user['role'] === 'admin' ? 'admin' : 'customer';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function app_logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Strict',
        ]);
    }
    session_destroy();
}

function app_audio_url(array $track): string
{
    if (($track['source_type'] ?? '') !== 'url') {
        return '';
    }

    $url = trim((string) ($track['audio_url'] ?? ''));
    $parts = parse_url($url);
    if ($parts === false) {
        return '';
    }
    if (isset($parts['scheme']) && in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }
    if (isset($parts['scheme']) || str_starts_with($url, '//') || strpos($url, '..') !== false) {
        return '';
    }

    $uploadsPrefix = app_url('uploads/');
    return strpos($url, $uploadsPrefix) === 0 ? $url : '';
}
