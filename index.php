<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/bootstrap.php';

if (!isset($_SESSION['user_id'])) {
    app_redirect('auth/login.php');
}

require_once __DIR__ . '/includes/auth.php';
$user = app_require_user();
app_redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/home.php');
