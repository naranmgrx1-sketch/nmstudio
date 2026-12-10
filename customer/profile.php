<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = app_require_user();
$pdo = app_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'profile') {
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '' || strlen($name) > 200) {
            http_response_code(422);
            exit('Your display name must be between 1 and 200 characters.');
        }
        $statement = $pdo->prepare('UPDATE users SET name = ? WHERE id = ?');
        $statement->execute([$name, (int) $user['id']]);
    } elseif ($action === 'preferences') {
        $mood = trim((string) ($_POST['preferred_mood'] ?? ''));
        $volume = filter_var($_POST['volume'] ?? null, FILTER_VALIDATE_FLOAT);
        if (strlen($mood) > 80 || $volume === false || $volume < 0 || $volume > 1) {
            http_response_code(422);
            exit('Choose a preferred mood of at most 80 characters and a volume from 0 to 1.');
        }
        $settings = json_encode(['preferred_mood' => $mood, 'volume' => (float) $volume], JSON_THROW_ON_ERROR);
        $statement = $pdo->prepare(
            'INSERT INTO user_settings (user_id, settings_json) VALUES (?, ?) ON DUPLICATE KEY UPDATE settings_json = VALUES(settings_json)'
        );
        $statement->execute([(int) $user['id'], $settings]);
    } else {
        http_response_code(422);
        exit('That profile action is not supported.');
    }
    app_redirect('customer/profile.php?saved=1');
}

$settingsQuery = $pdo->prepare('SELECT settings_json FROM user_settings WHERE user_id = ?');
$settingsQuery->execute([(int) $user['id']]);
$settings = json_decode((string) ($settingsQuery->fetchColumn() ?: '{}'), true);
$settings = is_array($settings) ? $settings : [];

app_page_start('Profile & preferences', 'profile', 'Your account details and listening preferences.');
if (isset($_GET['saved'])): ?><p class="page-notice">Your changes have been saved.</p><?php endif; ?>
<div class="page-grid">
  <form class="page-form-card" method="post" action="<?= app_h(app_url('customer/profile.php')) ?>">
    <?= app_csrf_field() ?><input type="hidden" name="action" value="profile">
    <h2>Account profile</h2>
    <label for="profile-name">Display name<input id="profile-name" name="name" value="<?= app_h($user['name']) ?>" required maxlength="200"></label>
    <label for="profile-email">Email<input id="profile-email" type="email" value="<?= app_h($user['email']) ?>" readonly></label>
    <button class="button button-primary" type="submit">Save profile</button>
  </form>
  <form class="page-form-card" method="post" action="<?= app_h(app_url('customer/profile.php')) ?>">
    <?= app_csrf_field() ?><input type="hidden" name="action" value="preferences">
    <h2>Listening preferences</h2>
    <label for="preferred-mood">Preferred mood<input id="preferred-mood" name="preferred_mood" maxlength="80" value="<?= app_h($settings['preferred_mood'] ?? '') ?>" placeholder="Ambient, upbeat, focused…"></label>
    <label for="default-volume">Default volume<input id="default-volume" name="volume" type="number" min="0" max="1" step="0.05" value="<?= app_h($settings['volume'] ?? 0.72) ?>" required></label>
    <button class="button button-primary" type="submit">Save preferences</button>
  </form>
</div>
<?php app_page_end(); ?>
