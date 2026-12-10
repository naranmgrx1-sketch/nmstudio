<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $name = trim((string) ($_POST['name'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    if ($name === '' || strlen($name) > 200 || strlen($email) > 254 ||
        !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8 || strlen($password) > 1024) {
        $error = 'Enter a name, valid email, and password of at least 8 characters.';
    } else {
        try {
            $statement = app_db()->prepare('INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)');
            $statement->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), 'customer']);
            app_start_user_session([
                'id' => app_db()->lastInsertId(),
                'name' => $name,
                'email' => $email,
                'role' => 'customer',
            ]);
            app_redirect('customer/home.php');
        } catch (PDOException $exception) {
            if ($exception->getCode() === '23000') {
                http_response_code(409);
                $error = 'An account with that email already exists.';
            } else {
                error_log('NM Studio registration error: ' . $exception->getMessage());
                http_response_code(500);
                $error = 'Registration could not be completed.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#090512"><title>Create account · NM Studio</title>
  <link rel="stylesheet" href="../css/tokens.css"><link rel="stylesheet" href="../css/layout.css">
  <link rel="stylesheet" href="../css/studio.css"><link rel="stylesheet" href="../css/pages.css">
</head>
<body>
  <main class="page-auth">
    <section class="auth-card">
      <a class="brand auth-brand" href="../index.php"><span class="brand-mark">n<span>m</span></span><span>NM<span class="brand-light">Studio</span><small>YOUR LISTENING ROOM</small></span></a>
      <span class="eyebrow">A ROOM OF YOUR OWN</span>
      <h1>Create your<br><em>account.</em></h1>
      <?php if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php endif; ?>
      <form class="page-form-card" method="post" action="register.php">
        <?= app_csrf_field() ?>
        <label>Your name<input name="name" autocomplete="name" required maxlength="200"></label>
        <label>Email<input name="email" type="email" autocomplete="email" required maxlength="254"></label>
        <label>Password<input name="password" type="password" autocomplete="new-password" required minlength="8" maxlength="1024"></label>
        <button class="button button-primary" type="submit">Create account</button>
      </form>
      <p class="auth-disclaimer">Already have an account? <a href="login.php">Sign in</a></p>
    </section>
  </main>
</body>
</html>
