<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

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
    if (!isset($_SESSION['user_id']) || !ctype_digit((string) $_SESSION['user_id'])) {
        respond(401, ['success' => false, 'error' => 'Sign in to use this action.']);
    }

    $statement = app_db()->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if (!$user || !in_array((string) ($user['role'] ?? ''), ['admin', 'customer'], true)) {
        respond(403, ['success' => false, 'error' => 'This action is available to the NM Studio owner only.']);
    }

    if ($user['role'] === 'admin') {
        if (!app_is_owner($user)) {
            respond(403, ['success' => false, 'error' => 'This account is not the configured NM Studio owner.']);
        }
        $user['role'] = 'owner';
    }
    $_SESSION['role'] = $user['role'];
    return ['id' => (int) $user['id'], 'role' => $user['role']];
}

function require_owner(): array
{
    $user = require_user();
    if ($user['role'] !== 'owner') {
        respond(403, ['success' => false, 'error' => 'This action is available to the NM Studio owner only.']);
    }
    return $user;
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
    app_start_user_session($user);
    $user['role'] = $_SESSION['role'];
    return ['user' => public_user($user), 'csrfToken' => $_SESSION['csrf_token']];
}

function request_owner(): array
{
    $user = require_user();
    if ($user['role'] !== 'owner') {
        respond(403, ['success' => false, 'error' => 'Only the NM Studio owner may perform this action.']);
    }
    return $user;
}

function delete_track_record(PDO $pdo, int $trackId): array
{
    $statement = $pdo->prepare(
        'SELECT t.id, t.title, t.audio_path, t.thumbnail_path, v.video_path, v.audio_path AS video_audio_path
         FROM tracks t LEFT JOIN media_videos v ON v.track_id = t.id
         WHERE t.id = ? LIMIT 1'
    );
    $statement->execute([$trackId]);
    $track = $statement->fetch();
    if (!$track) {
        respond(404, ['success' => false, 'error' => 'That song was not found.']);
    }

    $paths = array_values(array_unique(array_filter([
        (string) ($track['audio_path'] ?? ''),
        (string) ($track['video_audio_path'] ?? ''),
        (string) ($track['video_path'] ?? ''),
        (string) ($track['thumbnail_path'] ?? ''),
    ])));
    $deletePaths = [];
    foreach ($paths as $path) {
        if (!app_media_path_is_safe($path, 'uploads') &&
            !app_media_path_is_safe($path, 'uploads/audio') &&
            !app_media_path_is_safe($path, 'uploads/videos') &&
            !app_media_path_is_safe($path, 'uploads/thumbnails')) {
            respond(422, ['success' => false, 'error' => 'A stored media path is invalid and was not deleted.']);
        }

        $referenceStatement = $pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM tracks WHERE id <> ? AND (audio_path = ? OR thumbnail_path = ?)) +
                (SELECT COUNT(*) FROM media_videos WHERE track_id <> ? AND (video_path = ? OR audio_path = ? OR thumbnail_path = ?))'
        );
        $referenceStatement->execute([
            $trackId,
            $path,
            $path,
            $trackId,
            $path,
            $path,
            $path,
        ]);
        if ((int) $referenceStatement->fetchColumn() === 0) {
            $deletePaths[] = $path;
        }
    }

    $stagedFiles = [];
    foreach ($deletePaths as $path) {
        $file = app_media_file_path($path);
        if (!$file) {
            continue;
        }
        $staged = dirname($file) . DIRECTORY_SEPARATOR . '.' . basename($file) . '.delete-' . bin2hex(random_bytes(8));
        if (!rename($file, $staged)) {
            foreach ($stagedFiles as $restore) {
                if (is_file($restore['staged'])) {
                    rename($restore['staged'], $restore['original']);
                }
            }
            respond(500, ['success' => false, 'error' => 'A media file could not be prepared for deletion.']);
        }
        $stagedFiles[] = ['original' => $file, 'staged' => $staged];
    }

    $pdo->beginTransaction();
    try {
        $playlistRows = $pdo->query('SELECT id, track_ids FROM playlists')->fetchAll();
        $playlistUpdate = $pdo->prepare('UPDATE playlists SET track_ids = ? WHERE id = ?');
        foreach ($playlistRows as $playlist) {
            $ids = json_decode((string) $playlist['track_ids'], true);
            if (!is_array($ids)) {
                continue;
            }
            $nextIds = array_values(array_filter(
                array_map('strval', $ids),
                static function (string $id) use ($trackId): bool {
                    return $id !== (string) $trackId;
                }
            ));
            if (count($nextIds) !== count($ids)) {
                $playlistUpdate->execute([json_encode($nextIds, JSON_THROW_ON_ERROR), (int) $playlist['id']]);
            }
        }
        $pdo->prepare('DELETE FROM user_likes WHERE track_id = ?')->execute([$trackId]);
        $pdo->prepare('DELETE FROM listening_history WHERE track_id = ?')->execute([$trackId]);
        $pdo->prepare('DELETE FROM media_videos WHERE track_id = ?')->execute([$trackId]);
        $pdo->prepare('DELETE FROM tracks WHERE id = ?')->execute([$trackId]);
        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        foreach ($stagedFiles as $restore) {
            if (is_file($restore['staged'])) {
                rename($restore['staged'], $restore['original']);
            }
        }
        throw $error;
    }

    foreach ($stagedFiles as $file) {
        if (!app_delete_staged_media_file($file['staged'])) {
            respond(500, ['success' => false, 'error' => 'The database record was deleted, but a media file could not be removed.']);
        }
    }
    return ['deleted' => true, 'title' => (string) $track['title']];
}

$action = isset($_GET['action']) ? (string) $_GET['action'] : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    $pdo = app_db();

    if ($action === 'logout' && $method === 'POST') {
        require_user();
        require_csrf();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Strict',
            ]);
        }
        session_destroy();
        respond(200, ['success' => true, 'data' => ['signedOut' => true]]);
    }

    if (in_array($action, ['tracks', 'playlists'], true) && $method === 'POST') {
        $requestUser = require_user();
        require_csrf();
        if ($action === 'tracks' && $requestUser['role'] !== 'owner') {
            respond(403, ['success' => false, 'error' => 'Only the NM Studio owner may change the shared catalog.']);
        }
    }

    if ($action === 'health' && $method === 'GET') {
        $pdo->query('SELECT 1');
        respond(200, ['success' => true, 'status' => 'ok', 'database' => 'nmstudio_db']);
    }

    if ($action === 'session' && $method === 'GET') {
        if (!isset($_SESSION['user_id']) || !ctype_digit((string) $_SESSION['user_id'])) {
            respond(200, [
                'success' => true,
                'data' => ['user' => null, 'csrfToken' => app_csrf_token()],
            ]);
        }
        $statement = $pdo->prepare('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1');
        $statement->execute([(int) $_SESSION['user_id']]);
        $user = $statement->fetch();
        if (!$user || !in_array((string) ($user['role'] ?? ''), ['admin', 'customer'], true)) {
            app_logout_user();
            respond(200, ['success' => true, 'data' => ['user' => null, 'csrfToken' => '']]);
        }
        if ($user['role'] === 'admin') {
            if (!app_is_owner($user)) {
                app_logout_user();
                respond(200, ['success' => true, 'data' => ['user' => null, 'csrfToken' => '']]);
            }
            $user['role'] = 'owner';
        }
        $_SESSION['role'] = $user['role'];
        respond(200, [
            'success' => true,
            'data' => [
                'user' => public_user($user),
                'csrfToken' => app_csrf_token(),
            ],
        ]);
    }

    if ($action === 'tracks' && $method === 'GET') {
        $owner = false;
        if (isset($_SESSION['user_id']) && ctype_digit((string) $_SESSION['user_id'])) {
            $sessionStatement = $pdo->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
            $sessionStatement->execute([(int) $_SESSION['user_id']]);
            $sessionUser = $sessionStatement->fetch();
            $owner = (bool) ($sessionUser && $sessionUser['role'] === 'admin' && app_is_owner($sessionUser));
        }
        $where = $owner ? '' : 'WHERE t.published = 1';
        $videoPathSelect = $owner ? 'v.video_path' : 'NULL AS video_path';
        $rows = $pdo->query(
            'SELECT t.id, t.title, t.artist, t.album, t.mood, t.source_type, t.audio_url, t.audio_path,
                    t.description, t.thumbnail_path, t.media_type, t.published, t.created_at,
                    v.id AS video_id, ' . $videoPathSelect . '
             FROM tracks t
             LEFT JOIN media_videos v ON v.track_id = t.id
             ' . $where . '
             ORDER BY t.created_at DESC, t.id DESC'
        )->fetchAll();
        respond(200, ['success' => true, 'data' => $rows]);
    }

    if ($action === 'tracks' && $method === 'POST') {
        $data = request_data();
        $title = trim((string) ($data['title'] ?? ''));
        $artist = trim((string) ($data['artist'] ?? ''));
        $album = trim((string) ($data['album'] ?? ''));
        if (($data['deleted'] ?? false) === true) {
            if (isset($data['id']) && ctype_digit((string) $data['id'])) {
                request_owner();
                respond(200, ['success' => true, 'data' => delete_track_record($pdo, (int) $data['id'])]);
            } else {
                respond(422, ['success' => false, 'error' => 'A valid track ID is required for deletion.']);
            }
        }
        $mood = trim((string) ($data['mood'] ?? ''));
        $sourceType = trim((string) ($data['source_type'] ?? ''));
        $audioUrl = trim((string) ($data['audio_url'] ?? ''));
        $audioPath = trim((string) ($data['audio_path'] ?? ''));
        if ($title === '' || $artist === '' || strlen($title) > 150 || strlen($artist) > 120 ||
            strlen($album) > 255 || strlen($mood) > 60 || strlen($audioUrl) > 2048) {
            respond(422, ['success' => false, 'error' => 'Track title, artist, mood, or audio URL is invalid or too long.']);
        }
        if (!in_array($sourceType, ['synth', 'local', 'url', 'upload', 'database'], true)) {
            $sourceType = 'database';
        }
        if ($sourceType === 'upload') {
            $sourceType = 'url';
        }
        if ($audioPath !== '' && (
            !str_starts_with($audioPath, 'uploads/') ||
            str_contains($audioPath, '..') ||
            preg_match('#^uploads/[A-Za-z0-9._-]+$#', $audioPath) !== 1
        )) {
            respond(422, ['success' => false, 'error' => 'The uploaded audio path is invalid.']);
        }
        $audioParts = $audioUrl === '' ? [] : parse_url($audioUrl);
        if ($sourceType === 'url' && $audioUrl === '' && $audioPath === '') {
            respond(422, ['success' => false, 'error' => 'A playable audio URL or uploaded audio path is required.']);
        }
        if ($sourceType === 'url' && $audioUrl !== '' &&
            (!filter_var($audioUrl, FILTER_VALIDATE_URL) || !is_array($audioParts) ||
                isset($audioParts['user']) || isset($audioParts['pass']) ||
                !in_array(strtolower((string) ($audioParts['scheme'] ?? '')), ['http', 'https'], true))) {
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
            $statement = $pdo->prepare(
                'UPDATE tracks SET title = ?, artist = ?, album = ?, mood = ?, source_type = ?, audio_url = ?, audio_path = ? WHERE id = ?'
            );
            $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl, $audioPath, $existing]);
            $id = $existing;
        } else {
            $statement = $pdo->prepare(
                'INSERT INTO tracks (title, artist, album, mood, source_type, audio_url, audio_path)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl, $audioPath]);
            $id = $pdo->lastInsertId();
        }
        respond(200, ['success' => true, 'data' => ['id' => (string) $id]]);
    }

    if ($action === 'playlists' && $method === 'GET') {
        $requestUser = null;
        if (isset($_SESSION['user_id']) && ctype_digit((string) $_SESSION['user_id'])) {
            $userQuery = $pdo->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
            $userQuery->execute([(int) $_SESSION['user_id']]);
            $candidate = $userQuery->fetch();
            if ($candidate && in_array((string) $candidate['role'], ['admin', 'customer'], true) &&
                ($candidate['role'] === 'customer' || app_is_owner($candidate))) {
                $requestUser = ['id' => (int) $candidate['id']];
            }
        }
        if ($requestUser) {
            $statement = $pdo->prepare(
                'SELECT id, user_id, name, track_ids, created_at FROM playlists WHERE user_id = ? OR user_id IS NULL ORDER BY created_at DESC, id DESC'
            );
            $statement->execute([$requestUser['id']]);
        } else {
            $statement = $pdo->query(
                'SELECT id, user_id, name, track_ids, created_at FROM playlists WHERE user_id IS NULL ORDER BY created_at DESC, id DESC'
            );
        }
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
        if (strlen($name) > 120) {
            respond(422, ['success' => false, 'error' => 'Playlist names must be at most 120 bytes.']);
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

    if ($action === 'login' && $method === 'POST') {
        require_csrf();
        $data = request_data();
        $identifier = strtolower(trim((string) ($data['identifier'] ?? $data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if ($identifier === '' || strlen($identifier) > 150 || strlen($password) > 1024) {
            respond(422, ['success' => false, 'error' => 'The sign-in details are invalid.']);
        }
        $ipRateBucket = app_auth_rate_limit_key('login-ip');
        $identityRateBucket = app_auth_rate_limit_key('login-user', $identifier);
        if (app_auth_rate_limited($ipRateBucket, 30, 15) ||
            app_auth_rate_limited($identityRateBucket, 10, 15)) {
            respond(429, ['success' => false, 'error' => 'Too many sign-in attempts. Try again later.']);
        }
        $statement = $pdo->prepare(
            "SELECT id, name, email, password_hash, role FROM users
             WHERE role IN ('admin', 'customer') AND (email = ? OR name = ?)
             ORDER BY CASE WHEN email = ? THEN 0 ELSE 1 END LIMIT 1"
        );
        $statement->execute([$identifier, $identifier, $identifier]);
        $user = $statement->fetch();
        if (!$user || ($user['role'] === 'admin' && !app_is_owner($user)) ||
            !password_verify($password, (string) $user['password_hash'])) {
            app_record_auth_attempt($ipRateBucket);
            app_record_auth_attempt($identityRateBucket);
            respond(401, ['success' => false, 'error' => 'Those sign-in details do not match an NM Studio account.']);
        }
        app_clear_auth_attempts($identityRateBucket);
        respond(200, ['success' => true, 'data' => start_user_session($user)]);
    }

    if ($action === 'register' && $method === 'POST') {
        require_csrf();
        $data = request_data();
        $name = trim((string) ($data['name'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');
        if (strlen($name) < 2 || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150 || strlen($password) < 8 || strlen($password) > 1024) {
            respond(422, ['success' => false, 'error' => 'Use a display name, valid email, and password of at least 8 characters.']);
        }
        $ipRateBucket = app_auth_rate_limit_key('register-ip');
        $identityRateBucket = app_auth_rate_limit_key('register-email', $email);
        if (app_auth_rate_limited($ipRateBucket, 10, 60) ||
            app_auth_rate_limited($identityRateBucket, 3, 60)) {
            respond(429, ['success' => false, 'error' => 'Too many account requests. Try again later.']);
        }
        $existing = $pdo->prepare('SELECT 1 FROM users WHERE email = ? OR name = ? LIMIT 1');
        $existing->execute([$email, $name]);
        if ($existing->fetchColumn()) {
            app_record_auth_attempt($ipRateBucket);
            app_record_auth_attempt($identityRateBucket);
            respond(409, ['success' => false, 'error' => 'An account already uses that email or display name.']);
        }
        $statement = $pdo->prepare(
            'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
        );
        try {
            $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'customer']);
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) === 1062) {
                respond(409, ['success' => false, 'error' => 'An account already uses that email or display name.']);
            }
            throw $error;
        }
        $statement = $pdo->prepare('SELECT id, name, email, role FROM users WHERE email = ? LIMIT 1');
        $statement->execute([$email]);
        $user = $statement->fetch();
        app_clear_auth_attempts($identityRateBucket);
        respond(201, ['success' => true, 'data' => start_user_session($user)]);
    }

    if (!in_array($action, ['health', 'session', 'tracks', 'playlists', 'login', 'register', 'logout'], true)) {
        respond(404, ['success' => false, 'error' => 'Unknown API action.']);
    }
    header('Allow: ' . ($action === 'health' || $method === 'GET' ? 'GET' : 'GET, POST'));
    respond(405, ['success' => false, 'error' => 'This method is not allowed for the requested action.']);
} catch (Throwable $error) {
    error_log('NMStudio API error: ' . $error->getMessage());
    respond(500, ['success' => false, 'error' => 'The database request could not be completed.']);
}
