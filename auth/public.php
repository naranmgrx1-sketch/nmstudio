<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$error = '';
$mode = (($_POST['mode'] ?? $_GET['mode'] ?? 'signin') === 'register') ? 'register' : 'signin';

if (isset($_SESSION['user_id']) && ctype_digit((string) $_SESSION['user_id'])) {
    $statement = app_db()->prepare('SELECT id, role FROM users WHERE id = ? LIMIT 1');
    $statement->execute([(int) $_SESSION['user_id']]);
    $user = $statement->fetch();
    if ($user && (string) $user['role'] === 'customer') {
        app_redirect('customer/home.php');
    }
    if ($user && app_is_owner($user)) {
        app_redirect('admin/dashboard.php');
    }
    app_logout_user();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $identifier = strtolower(trim((string) ($_POST['identifier'] ?? '')));
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $ipRateBucket = app_auth_rate_limit_key($mode === 'register' ? 'register-ip' : 'login-ip');
    $identityRateBucket = app_auth_rate_limit_key(
        $mode === 'register' ? 'register-email' : 'login-user',
        $mode === 'register' ? $email : $identifier
    );

    if ($mode === 'register') {
        if (strlen($name) < 2 || strlen($name) > 100 || !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 150 || strlen($password) < 8 || strlen($password) > 1024) {
            http_response_code(422);
            $error = 'Use a display name, valid email, and password of at least 8 characters.';
        } elseif (app_auth_rate_limited($ipRateBucket, 10, 60) ||
            app_auth_rate_limited($identityRateBucket, 3, 60)) {
            http_response_code(429);
            $error = 'Too many account requests. Try again later.';
        } else {
            $existing = app_db()->prepare('SELECT 1 FROM users WHERE email = ? OR name = ? LIMIT 1');
            $existing->execute([$email, $name]);
            if ($existing->fetchColumn()) {
                app_record_auth_attempt($ipRateBucket);
                app_record_auth_attempt($identityRateBucket);
                http_response_code(409);
                $error = 'An account already uses that email or display name.';
            } else {
                $statement = app_db()->prepare(
                    'INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)'
                );
                try {
                    $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'customer']);
                } catch (PDOException $exception) {
                    if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                        http_response_code(409);
                        $error = 'An account already uses that email or display name.';
                    } else {
                        throw $exception;
                    }
                }
                if ($error === '') {
                    $statement = app_db()->prepare('SELECT id, name, email, role FROM users WHERE email = ? LIMIT 1');
                    $statement->execute([$email]);
                    $user = $statement->fetch();
                    app_clear_auth_attempts($identityRateBucket);
                    app_start_user_session($user);
                    app_redirect('customer/home.php');
                }
            }
        }
    } elseif ($identifier === '' || strlen($identifier) > 150 || strlen($password) > 1024) {
        http_response_code(422);
        $error = 'Enter a valid email or username and password.';
    } elseif (app_auth_rate_limited($ipRateBucket, 30, 15) ||
        app_auth_rate_limited($identityRateBucket, 10, 15)) {
        http_response_code(429);
        $error = 'Too many sign-in attempts. Try again later.';
    } else {
        $statement = app_db()->prepare(
            "SELECT id, name, email, password_hash, role FROM users
             WHERE role = 'customer' AND (email = ? OR name = ?)
             ORDER BY CASE WHEN email = ? THEN 0 ELSE 1 END LIMIT 1"
        );
        $statement->execute([$identifier, $identifier, $identifier]);
        $user = $statement->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            app_record_auth_attempt($ipRateBucket);
            app_record_auth_attempt($identityRateBucket);
            http_response_code(401);
            $error = 'Those listener sign-in details do not match an account.';
        } else {
            app_clear_auth_attempts($identityRateBucket);
            app_start_user_session($user);
            app_redirect('customer/home.php');
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#090512"><title>Listener sign in · NM Studio</title>
  <link rel="stylesheet" href="../css/tokens.css"><link rel="stylesheet" href="../css/layout.css">
  <link rel="stylesheet" href="../css/studio.css"><link rel="stylesheet" href="../css/pages.css">
</head>
<body>
  <main class="page-auth">
    <section class="auth-card">
      <a class="brand auth-brand" href="../index.php"><span class="brand-mark">n<span>m</span></span><span>NM<span class="brand-light">Studio</span><small>YOUR LISTENING ROOM</small></span></a>
      <span class="eyebrow">PUBLIC LISTENER ACCESS</span>
      <h1>NM Studio<br><em><?= $mode === 'register' ? 'Create account' : 'Listener sign in' ?></em></h1>
      <?php if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php endif; ?>
      <?php if ($mode === 'register'): ?>
        <form class="page-form-card" method="post" action="public.php">
          <?= app_csrf_field() ?><input type="hidden" name="mode" value="register">
          <label>Display name<input name="name" autocomplete="nickname" required minlength="2" maxlength="100"></label>
          <label>Email<input name="email" type="email" autocomplete="email" required maxlength="150"></label>
          <label>Password<input name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="1024"></label>
          <button class="button button-primary" type="submit">Create listener account</button>
        </form>
        <a class="text-button" href="public.php">Already have an account? Sign in</a>
      <?php else: ?>
        <form class="page-form-card" method="post" action="public.php">
          <?= app_csrf_field() ?><input type="hidden" name="mode" value="signin">
          <label>Email or username<input name="identifier" type="text" autocomplete="username" required maxlength="150"></label>
          <label>Password<input name="password" type="password" autocomplete="current-password" required maxlength="1024"></label>
          <button class="button button-primary" type="submit">Enter your listening room</button>
        </form>
        <a class="text-button" href="public.php?mode=register">New listener? Create an account</a>
      <?php endif; ?>
      <a class="text-button" href="../index.php">Return to NM Studio</a>
      <a class="text-button" href="login.php">Owner sign in</a>
    </section>
  </main>
</body>
</html>
