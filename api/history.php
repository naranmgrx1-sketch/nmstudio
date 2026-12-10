<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Use POST to record a play.']);
    exit;
}

$provided = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
$expected = (string) ($_SESSION['csrf_token'] ?? '');
if ($expected === '' || !hash_equals($expected, $provided)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'The request could not be verified.']);
    exit;
}

$raw = file_get_contents('php://input');
$data = is_string($raw) && strlen($raw) <= 2048 ? json_decode($raw, true) : null;
$trackId = is_array($data) ? (string) ($data['track_id'] ?? '') : '';
if (!ctype_digit($trackId)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'A valid track ID is required.']);
    exit;
}

$user = app_require_user();
$pdo = app_db();
$track = $pdo->prepare('SELECT id FROM tracks WHERE id = ? LIMIT 1');
$track->execute([(int) $trackId]);
if (!$track->fetchColumn()) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'The track is not in the catalog.']);
    exit;
}
$statement = $pdo->prepare('INSERT INTO listening_history (user_id, track_id) VALUES (?, ?)');
$statement->execute([(int) $user['id'], (int) $trackId]);
echo json_encode(['success' => true]);
