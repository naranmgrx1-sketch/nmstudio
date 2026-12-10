<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$error = '';
if (isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/../includes/auth.php';
    $user = app_require_user();
    app_redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/home.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $identifier = strtolower(trim((string) ($_POST['identifier'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if ($identifier === '' || strlen($identifier) > 254 || strlen($password) > 1024) {
        $error = 'Enter a valid email or username and password.';
    } else {
        $statement = app_db()->prepare('SELECT id, name, email, password_hash, role FROM users WHERE email = ? OR name = ? LIMIT 1');
        $statement->execute([$identifier, $identifier]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            http_response_code(401);
            $error = 'Those sign-in details do not match an account.';
        } else {
            app_start_user_session($user);
            app_redirect($user['role'] === 'admin' ? 'admin/dashboard.php' : 'customer/home.php');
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
      <span class="eyebrow">MAKE YOURSELF AT HOME</span>
      <h1>Sign in to<br><em>your room.</em></h1>
      <?php if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php endif; ?>
      <form class="page-form-card" method="post" action="login.php">
        <?= app_csrf_field() ?>
        <label>Email or username<input name="identifier" type="text" autocomplete="username" required maxlength="254"></label>
        <label>Password<input name="password" type="password" autocomplete="current-password" required maxlength="1024"></label>
        <button class="button button-primary" type="submit">Enter your listening room</button>
      </form>
      <p class="auth-disclaimer">No account? <a href="register.php">Create one</a></p>
      <a class="text-button" href="../index.html">Open the classic player</a>
    </section>
  </main>
</body>
</html>
