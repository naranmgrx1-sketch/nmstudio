<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$error = '';
if (isset($_SESSION['user_id']) && ctype_digit((string) $_SESSION['user_id'])) {
    require_once __DIR__ . '/../includes/auth.php';
    $statement = app_db()->prepare('SELECT id, name, email, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if ($user && app_is_owner($user)) {
        app_redirect('admin/dashboard.php');
    }
    app_logout_user();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $identifier = strtolower(trim((string) ($_POST['identifier'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if ($identifier === '' || strlen($identifier) > 150 || strlen($password) > 1024) {
        $error = 'Enter a valid email or username and password.';
    } else {
        $ipRateBucket = app_auth_rate_limit_key('login-ip');
        $identityRateBucket = app_auth_rate_limit_key('login-user', $identifier);
        if (app_auth_rate_limited($ipRateBucket, 30, 15) ||
            app_auth_rate_limited($identityRateBucket, 10, 15)) {
            http_response_code(429);
            $error = 'Too many sign-in attempts. Try again later.';
        } else {
        $statement = app_db()->prepare("SELECT id, name, email, password_hash, role FROM users WHERE role = 'admin' AND (email = ? OR name = ?) LIMIT 1");
        $statement->execute([$identifier, $identifier]);
        $user = $statement->fetch();
        if (!$user || !app_is_owner($user) || !password_verify($password, (string) $user['password_hash'])) {
            app_record_auth_attempt($ipRateBucket);
            app_record_auth_attempt($identityRateBucket);
            http_response_code(401);
            $error = 'Those sign-in details do not match the owner account.';
        } else {
            app_clear_auth_attempts($identityRateBucket);
            app_start_user_session($user);
            app_redirect('admin/dashboard.php');
        }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#090512"><title>Sign in · NM Studio</title>
  <link rel="stylesheet" href="../css/tokens.css"><link rel="stylesheet" href="../css/layout.css">
  <link rel="stylesheet" href="../css/studio.css"><link rel="stylesheet" href="../css/pages.css">
</head>
<body>
  <main class="page-auth">
    <section class="auth-card">
      <a class="brand auth-brand" href="../index.php"><span class="brand-mark">n<span>m</span></span><span>NM<span class="brand-light">Studio</span><small>YOUR LISTENING ROOM</small></span></a>
      <span class="eyebrow">PRIVATE OWNER ACCESS</span>
      <h1>NM Studio<br><em>Owner Settings</em></h1>
      <?php if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php endif; ?>
      <form class="page-form-card" method="post" action="login.php">
        <?= app_csrf_field() ?>
        <label>Owner email or username<input name="identifier" type="text" autocomplete="username" required maxlength="150"></label>
        <label>Password<input name="password" type="password" autocomplete="current-password" required maxlength="1024"></label>
        <button class="button button-primary" type="submit">Enter your listening room</button>
      </form>
      <p class="auth-disclaimer">Private access is restricted to the single preconfigured owner account.</p>
      <a class="text-button" href="../index.php">Return to NM Studio</a>
    </section>
  </main>
</body>
</html>
