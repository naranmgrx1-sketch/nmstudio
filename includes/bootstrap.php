<?php
declare(strict_types=1);

require_once __DIR__ . '/media.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secureCookie = app_request_is_https();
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

function app_request_is_https(): bool
{
    if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== '' && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (!in_array($remoteAddress, ['127.0.0.1', '::1'], true)) {
        return false;
    }

    $visitor = json_decode((string) ($_SERVER['HTTP_CF_VISITOR'] ?? ''), true);
    return is_array($visitor) && strtolower((string) ($visitor['scheme'] ?? '')) === 'https';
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
    if (app_request_is_https() &&
        ($username === false || trim($username) === '' || strtolower(trim($username)) === 'root' ||
            $password === false || $password === '')) {
        throw new RuntimeException('Configure a non-root database account with a password before enabling HTTPS access.');
    }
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
    if ($base === '/' || $base === '\\' || $base === '.') {
        $base = '';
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
        app_redirect('auth/public.php');
    }

    $statement = app_db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if (!$user || !in_array((string) ($user['role'] ?? ''), ['admin', 'customer'], true)) {
        app_logout_user();
        app_redirect('auth/public.php');
    }

    $user['id'] = (string) $user['id'];
    if ($user['role'] === 'admin') {
        if (!app_is_owner($user)) {
            app_logout_user();
            app_redirect('auth/login.php');
        }
        $user['role'] = 'owner';
    }
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role'] = $user['role'];
    return $user;
}

function app_is_owner(array $user): bool
{
    if (($user['role'] ?? '') !== 'admin' || !isset($user['id']) || !ctype_digit((string) $user['id'])) {
        return false;
    }

    $owners = app_db()->query("SELECT id FROM users WHERE role = 'admin' ORDER BY id LIMIT 2")->fetchAll(PDO::FETCH_COLUMN);
    return count($owners) === 1 && (string) $owners[0] === (string) $user['id'];
}

function app_require_admin(): array
{
    $user = app_require_user();
    if ($user['role'] !== 'owner') {
        http_response_code(403);
        exit('This page is available to the NM Studio owner only.');
    }
    return $user;
}

function app_start_user_session(array $user): void
{
    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') {
        if (!app_is_owner($user)) {
            throw new RuntimeException('Only the configured NM Studio owner may start an owner session.');
        }
        $role = 'owner';
    } elseif ($role !== 'customer') {
        throw new RuntimeException('This account type may not start a listener session.');
    }
    session_regenerate_id(true);
    $_SESSION['user_id'] = (string) $user['id'];
    $_SESSION['role'] = $role;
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

function app_client_ip(): string
{
    $remoteAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    if (in_array($remoteAddress, ['127.0.0.1', '::1'], true) && app_request_is_https()) {
        $cloudflareAddress = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
        if (filter_var($cloudflareAddress, FILTER_VALIDATE_IP)) {
            return $cloudflareAddress;
        }
    }
    return filter_var($remoteAddress, FILTER_VALIDATE_IP) ? $remoteAddress : 'unknown';
}

function app_auth_rate_limit_key(string $scope, string $identity = ''): string
{
    return hash('sha256', strtolower($scope) . "\0" . strtolower(trim($identity)) . "\0" . app_client_ip());
}

function app_auth_rate_limited(string $bucketHash, int $limit, int $windowMinutes): bool
{
    $windowMinutes = max(1, min(1440, $windowMinutes));
    $statement = app_db()->prepare(
        'SELECT COUNT(*) FROM auth_rate_limits WHERE bucket_hash = ? AND attempted_at >= DATE_SUB(NOW(), INTERVAL ' . $windowMinutes . ' MINUTE)'
    );
    $statement->execute([$bucketHash]);
    return (int) $statement->fetchColumn() >= $limit;
}

function app_record_auth_attempt(string $bucketHash): void
{
    $statement = app_db()->prepare('INSERT INTO auth_rate_limits (bucket_hash) VALUES (?)');
    $statement->execute([$bucketHash]);
    if (random_int(1, 64) === 1) {
        app_db()->exec('DELETE FROM auth_rate_limits WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    }
}

function app_clear_auth_attempts(string $bucketHash): void
{
    $statement = app_db()->prepare('DELETE FROM auth_rate_limits WHERE bucket_hash = ?');
    $statement->execute([$bucketHash]);
}

function app_audio_url(array $track): string
{
    $sourceType = (string) ($track['source_type'] ?? '');
    if (!in_array($sourceType, ['url', 'upload'], true)) {
        return '';
    }

    function app_thumbnail_url(array $track): string
    {
        $path = trim((string) ($track['thumbnail_path'] ?? ''));
        if (!app_media_path_is_safe($path, 'uploads/thumbnails')) {
            return '';
        }
        return app_url($path);
    }

    $path = trim((string) ($track['audio_path'] ?? ''));
    if ($path !== '') {
        $path = str_replace('\\', '/', $path);
        if (str_starts_with($path, 'uploads/') && !str_contains($path, '..') &&
            preg_match('#^uploads/[A-Za-z0-9._-]+$#', $path) === 1) {
            return app_url($path);
        }
        return '';
    }

    $url = trim((string) ($track['audio_url'] ?? ''));
    $parts = parse_url($url);
    if ($parts === false) {
        return '';
    }
    if (isset($parts['scheme']) && in_array(strtolower($parts['scheme']), ['http', 'https'], true) &&
        !isset($parts['user']) && !isset($parts['pass'])) {
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }
    if (isset($parts['scheme']) || str_starts_with($url, '//') || strpos($url, '..') !== false) {
        return '';
    }

    $uploadsPrefix = app_url('uploads/');
    if (str_starts_with($url, $uploadsPrefix)) {
        $relative = substr($url, strlen($uploadsPrefix));
        return preg_match('#^[A-Za-z0-9._-]+$#', $relative) === 1 ? $url : '';
    }
    return '';
}
