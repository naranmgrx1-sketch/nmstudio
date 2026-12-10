<?php
declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

function app_liked_track_ids(string $userId): array
{
    $statement = app_db()->prepare('SELECT track_id FROM user_likes WHERE user_id = ?');
    $statement->execute([(int) $userId]);
    return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN));
}
