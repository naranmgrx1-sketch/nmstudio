<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (isset($_SESSION['user_id']) && ctype_digit((string) $_SESSION['user_id'])) {
    $statement = app_db()->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if ($user && app_is_owner($user)) {
        app_redirect('admin/dashboard.php');
    }
    app_logout_user();
}

app_redirect('index.html');
