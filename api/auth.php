<?php
declare(strict_types=1);

$action = (string) ($_GET['action'] ?? '');
if (!in_array($action, ['login', 'register', 'logout'], true)) {
    header('Content-Type: application/json; charset=utf-8');
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Unknown authentication action.']);
    exit;
}
$_GET['action'] = $action;
require_once __DIR__ . '/../api.php';
