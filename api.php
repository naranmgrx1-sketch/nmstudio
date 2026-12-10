<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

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

function respond(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

function request_data(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') {
        return [];
    }
    if (strlen($raw) > 262144) {
        respond(413, ['success' => false, 'error' => 'Request body is too large.']);
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        respond(400, ['success' => false, 'error' => 'Request body must be valid JSON.']);
    }

    return $data;
}

function public_user(array $user): array
{
    return [
        'id' => (string) $user['id'],
        'name' => $user['name'],
        'email' => $user['email'],
        'role' => $user['role'],
    ];
}

function require_user(): array
{
    if (!isset($_SESSION['user_id'], $_SESSION['role'])) {
        respond(401, ['success' => false, 'error' => 'Sign in to use this action.']);
    }

    return ['id' => (int) $_SESSION['user_id'], 'role' => (string) $_SESSION['role']];
}

function require_csrf(): void
{
    $provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    if ($expected === '' || !hash_equals($expected, $provided)) {
        respond(403, ['success' => false, 'error' => 'This request could not be verified. Sign in again and retry.']);
    }
}

function start_user_session(array $user): array
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['role'] = $user['role'] === 'admin' ? 'admin' : 'customer';
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    return ['user' => public_user($user), 'csrfToken' => $_SESSION['csrf_token']];
}

try {
    $dsn = getenv('NM_DB_DSN') ?: 'mysql:host=127.0.0.1;port=3306;dbname=nmstudio_db;charset=utf8mb4';
    $dbUser = getenv('NM_DB_USER');
    $dbPassword = getenv('NM_DB_PASSWORD');
    $pdo = new PDO(
        $dsn,
        $dbUser === false ? 'root' : $dbUser,
        $dbPassword === false ? '' : $dbPassword,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );

    $action = isset($_GET['action']) ? (string) $_GET['action'] : '';
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

    if ($action === 'logout' && $method === 'POST') {
        require_user();
        require_csrf();
        $_SESSION = [];
        session_destroy();
        respond(200, ['success' => true, 'data' => ['signedOut' => true]]);
    }

    if (in_array($action, ['tracks', 'playlists'], true) && $method === 'POST') {
        $requestUser = require_user();
        require_csrf();
        if ($action === 'tracks' && $requestUser['role'] !== 'admin') {
            respond(403, ['success' => false, 'error' => 'Only studio administrators may change the shared catalog.']);
        }
    }

    if ($action === 'health' && $method === 'GET') {
        $pdo->query('SELECT 1');
        respond(200, ['success' => true, 'status' => 'ok', 'database' => 'nmstudio_db']);
    }

    if ($action === 'tracks' && $method === 'GET') {
        $rows = $pdo->query('SELECT id, title, artist, album, mood, source_type, audio_url, created_at FROM tracks ORDER BY created_at DESC, id DESC')->fetchAll();
        respond(200, ['success' => true, 'data' => $rows]);
    }

    if ($action === 'tracks' && $method === 'POST') {
        $data = request_data();
        $title = trim((string) ($data['title'] ?? ''));
        $artist = trim((string) ($data['artist'] ?? ''));
        $album = trim((string) ($data['album'] ?? ''));
        if (($data['deleted'] ?? false) === true) {
            if (isset($data['id']) && ctype_digit((string) $data['id'])) {
                $statement = $pdo->prepare('DELETE FROM tracks WHERE id = ?');
                $statement->execute([(int) $data['id']]);
            } else {
                respond(422, ['success' => false, 'error' => 'A valid track ID is required for deletion.']);
            }
            respond(200, ['success' => true, 'data' => ['deleted' => true]]);
        }
        $mood = trim((string) ($data['mood'] ?? ''));
        $sourceType = trim((string) ($data['source_type'] ?? ''));
        $audioUrl = trim((string) ($data['audio_url'] ?? ''));
        if ($title === '' || $artist === '' || strlen($title) > 320 || strlen($artist) > 320 ||
            strlen($album) > 255 || strlen($mood) > 128 || strlen($audioUrl) > 2048) {
            respond(422, ['success' => false, 'error' => 'Track title, artist, mood, or audio URL is invalid or too long.']);
        }
        if (!in_array($sourceType, ['synth', 'local', 'url', 'database'], true)) {
            $sourceType = 'database';
        }
        if ($sourceType === 'url' && ($audioUrl === '' || !filter_var($audioUrl, FILTER_VALIDATE_URL) ||
            !in_array(strtolower((string) parse_url($audioUrl, PHP_URL_SCHEME)), ['http', 'https'], true))) {
            respond(422, ['success' => false, 'error' => 'Audio URLs must be valid HTTP or HTTPS links.']);
        }

        $existing = null;
        if (isset($data['id']) && ctype_digit((string) $data['id'])) {
            $find = $pdo->prepare('SELECT id FROM tracks WHERE id = ?');
            $find->execute([(int) $data['id']]);
            $existing = $find->fetchColumn();
        }
        if ($existing === null) {
            $find = $pdo->prepare('SELECT id FROM tracks WHERE title = ? AND artist = ? ORDER BY id DESC LIMIT 1');
            $find->execute([$title, $artist]);
            $existing = $find->fetchColumn();
        }

        if ($existing !== false && $existing !== null) {
            $statement = $pdo->prepare('UPDATE tracks SET title = ?, artist = ?, album = ?, mood = ?, source_type = ?, audio_url = ? WHERE id = ?');
            $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl, $existing]);
            $id = $existing;
        } else {
            $statement = $pdo->prepare('INSERT INTO tracks (title, artist, album, mood, source_type, audio_url) VALUES (?, ?, ?, ?, ?, ?)');
            $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl]);
            $id = $pdo->lastInsertId();
        }
        respond(200, ['success' => true, 'data' => ['id' => (string) $id]]);
    }

    if ($action === 'playlists' && $method === 'GET') {
        $requestUser = require_user();
        $statement = $pdo->prepare(
            'SELECT id, user_id, name, track_ids, created_at FROM playlists WHERE user_id = ? OR (user_id IS NULL AND ? = ?) ORDER BY created_at DESC, id DESC'
        );
        $statement->execute([$requestUser['id'], $requestUser['role'], 'admin']);
        $rows = $statement->fetchAll();
        foreach ($rows as &$row) {
            $decoded = json_decode((string) $row['track_ids'], true);
            $row['track_ids'] = is_array($decoded) ? $decoded : [];
        }
        unset($row);
        respond(200, ['success' => true, 'data' => $rows]);
    }

    if ($action === 'playlists' && $method === 'POST') {
        $data = request_data();
        $requestUser = require_user();
        $name = trim((string) ($data['name'] ?? ''));
        $trackIds = $data['track_ids'] ?? [];
        $userId = $requestUser['id'];
        if (($data['deleted'] ?? false) === true) {
            if (isset($data['id']) && ctype_digit((string) $data['id'])) {
                $statement = $pdo->prepare('DELETE FROM playlists WHERE id = ? AND user_id = ?');
                $statement->execute([(int) $data['id'], $userId]);
            } elseif ($name !== '') {
                $statement = $pdo->prepare('DELETE FROM playlists WHERE name = ? AND user_id = ?');
                $statement->execute([$name, $userId]);
            }
            respond(200, ['success' => true, 'data' => ['deleted' => true]]);
        }
        if ($name === '') {
            respond(422, ['success' => false, 'error' => 'Playlist name is required.']);
        }
        if (!is_array($trackIds)) {
            respond(422, ['success' => false, 'error' => 'Playlist track_ids must be an array.']);
        }
        if (count($trackIds) > 500 || array_filter($trackIds, static function ($id): bool {
            return (!is_string($id) && !is_int($id)) || strlen((string) $id) > 128;
        })) {
            respond(422, ['success' => false, 'error' => 'Playlist track_ids must contain at most 500 string or integer IDs.']);
        }
        if (strlen($name) > 180) {
            respond(422, ['success' => false, 'error' => 'Playlist names must be at most 180 bytes.']);
        }
        $encodedTrackIds = json_encode(array_values($trackIds), JSON_UNESCAPED_SLASHES);

        $existing = null;
        if (isset($data['id']) && ctype_digit((string) $data['id'])) {
            $find = $pdo->prepare('SELECT id FROM playlists WHERE id = ? AND user_id = ?');
            $find->execute([(int) $data['id'], $userId]);
            $existing = $find->fetchColumn();
        }
        if ($existing === null) {
            $find = $pdo->prepare('SELECT id FROM playlists WHERE name = ? AND user_id = ? ORDER BY id DESC LIMIT 1');
            $find->execute([$name, $userId]);
            $existing = $find->fetchColumn();
        }

        if ($existing !== false && $existing !== null) {
            $statement = $pdo->prepare('UPDATE playlists SET name = ?, track_ids = ? WHERE id = ? AND user_id = ?');
            $statement->execute([$name, $encodedTrackIds, $existing, $userId]);
            $id = $existing;
        } else {
            $statement = $pdo->prepare('INSERT INTO playlists (user_id, name, track_ids) VALUES (?, ?, ?)');
            $statement->execute([$userId, $name, $encodedTrackIds]);
            $id = $pdo->lastInsertId();
        }
        respond(200, ['success' => true, 'data' => ['id' => (string) $id]]);
    }

    if ($action === 'register' && $method === 'POST') {
        $data = request_data();
        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        $role = 'customer';
        if ($name === '' || strlen($name) > 200 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($password) < 8 || strlen($password) > 1024) {
            respond(422, ['success' => false, 'error' => 'Enter a name, valid email, and password of at least 8 characters.']);
        }
        $statement = $pdo->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
        try {
            $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
        } catch (PDOException $error) {
            if ($error->getCode() === '23000') {
                respond(409, ['success' => false, 'error' => 'An account with that email already exists.']);
            }
            throw $error;
        }
        $user = ['id' => $pdo->lastInsertId(), 'name' => $name, 'email' => $email, 'role' => $role];
        respond(201, ['success' => true, 'data' => start_user_session($user)]);
    }

    if ($action === 'login' && $method === 'POST') {
        $data = request_data();
        $identifier = strtolower(trim((string) ($data['identifier'] ?? $data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if ($identifier === '' || strlen($identifier) > 254 || strlen($password) > 1024) {
            respond(422, ['success' => false, 'error' => 'The sign-in details are invalid.']);
        }
        $statement = $pdo->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? OR name = ? LIMIT 1');
        $statement->execute([$identifier, $identifier]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            respond(401, ['success' => false, 'error' => 'That email or username and password do not match an account.']);
        }
        $user['role'] = $user['role'] === 'admin' ? 'admin' : 'customer';
        respond(200, ['success' => true, 'data' => start_user_session($user)]);
    }

    if (!in_array($action, ['health', 'tracks', 'playlists', 'register', 'login', 'logout'], true)) {
        respond(404, ['success' => false, 'error' => 'Unknown API action.']);
    }
    header('Allow: ' . ($action === 'health' || $method === 'GET' ? 'GET' : 'GET, POST'));
    respond(405, ['success' => false, 'error' => 'This method is not allowed for the requested action.']);
} catch (Throwable $error) {
    error_log('NMStudio API error: ' . $error->getMessage());
    respond(500, ['success' => false, 'error' => 'The database request could not be completed.']);
}
