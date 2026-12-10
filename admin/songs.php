<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$pdo = app_db();
$error = '';
$formValues = $_SERVER['REQUEST_METHOD'] === 'POST' ? $_POST : [];
$editing = null;
if (isset($_GET['edit'])) {
    $editId = (string) $_GET['edit'];
    if (!ctype_digit($editId)) {
        http_response_code(422);
        exit('The song identifier is invalid.');
    }
    $editQuery = $pdo->prepare('SELECT id, title, artist, album, mood, audio_url, audio_path, published FROM tracks WHERE id = ? LIMIT 1');
    $editQuery->execute([(int) $editId]);
    $editing = $editQuery->fetch();
    if (!$editing) {
        http_response_code(404);
        exit('That catalog entry was not found.');
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $id = (string) ($_POST['id'] ?? '');
    $title = trim((string) ($_POST['title'] ?? ''));
    $artist = trim((string) ($_POST['artist'] ?? ''));
    $album = trim((string) ($_POST['album'] ?? ''));
    $mood = trim((string) ($_POST['mood'] ?? ''));
    $audioUrl = trim((string) ($_POST['audio_url'] ?? ''));
    $audioPath = trim((string) ($_POST['audio_path'] ?? ''));
    $published = isset($_POST['published']) ? 1 : 0;
    $audioParts = $audioUrl === '' ? [] : parse_url($audioUrl);
    $remoteAudioUrl = is_array($audioParts) && filter_var($audioUrl, FILTER_VALIDATE_URL) &&
        in_array(strtolower((string) ($audioParts['scheme'] ?? '')), ['http', 'https'], true) &&
        !isset($audioParts['user']) && !isset($audioParts['pass']);
    if ($title === '' || strlen($title) > 150 || $artist === '' || strlen($artist) > 120 || strlen($album) > 255 || strlen($mood) > 60 || strlen($audioUrl) > 2048) {
        http_response_code(422);
        $error = 'Check the title, artist, album, mood, and audio URL lengths.';
    } elseif ($audioPath !== '' && (
        !str_starts_with($audioPath, 'uploads/') ||
        str_contains($audioPath, '..') ||
        preg_match('#^uploads/[A-Za-z0-9._-]+$#', $audioPath) !== 1
    )) {
        http_response_code(422);
        $error = 'The uploaded audio path is invalid.';
    } elseif ($audioUrl !== '' && !(
        $remoteAudioUrl ||
        strpos($audioUrl, app_url('uploads/')) === 0
    )) {
        http_response_code(422);
        $error = 'Audio must use an HTTP(S) URL or a file under the studio uploads directory.';
    } else {
        $sourceType = $audioUrl === '' && $audioPath === '' ? 'database' : 'url';
        if ($id !== '' && !ctype_digit($id)) {
            http_response_code(422);
            $error = 'The song identifier is invalid.';
        } elseif ($id !== '') {
            $exists = $pdo->prepare('SELECT id FROM tracks WHERE id = ? LIMIT 1');
            $exists->execute([(int) $id]);
            if (!$exists->fetchColumn()) {
                http_response_code(404);
                $error = 'That catalog entry no longer exists.';
            } else {
                $statement = $pdo->prepare(
                    'UPDATE tracks SET title = ?, artist = ?, album = ?, mood = ?, source_type = ?, audio_url = ?, audio_path = ?, published = ? WHERE id = ?'
                );
                $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl, $audioPath, $published, (int) $id]);
            }
        } elseif ($id === '') {
            $statement = $pdo->prepare(
                'INSERT INTO tracks (title, artist, album, mood, source_type, audio_url, audio_path, published)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $statement->execute([$title, $artist, $album, $mood, $sourceType, $audioUrl, $audioPath, $published]);
        }
        if ($error === '') {
            app_redirect('admin/songs.php?saved=1');
        }
    }
}

$tracks = $pdo->query('SELECT id, title, artist, album, mood, source_type, audio_url, audio_path FROM tracks ORDER BY id DESC LIMIT 250')->fetchAll();
$form = $editing ?: [];
if ($formValues) {
    $form = $formValues;
}
app_page_start('Songs', 'songs', 'Manage the shared catalog. Audio sources must be owned by you or properly licensed.');
if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php elseif (isset($_GET['saved'])): ?><p class="page-notice">The catalog entry was saved.</p><?php endif; ?>
<section class="page-section">
  <form class="page-form-card" method="post" action="<?= app_h(app_url('admin/songs.php')) ?>">
    <?= app_csrf_field() ?><h2><?= !empty($form['id']) ? 'Edit catalog entry' : 'Add a catalog entry' ?></h2>
    <?php if (!empty($form['id'])): ?><input type="hidden" name="id" value="<?= app_h($form['id']) ?>"><?php endif; ?>
    <label>Title<input name="title" value="<?= app_h($form['title'] ?? '') ?>" required maxlength="150"></label>
    <label>Artist<input name="artist" value="<?= app_h($form['artist'] ?? '') ?>" required maxlength="120"></label>
    <label>Album<input name="album" value="<?= app_h($form['album'] ?? '') ?>" maxlength="255"></label>
    <label>Mood<input name="mood" value="<?= app_h($form['mood'] ?? '') ?>" maxlength="60"></label>
    <label>Licensed audio URL (optional)<input name="audio_url" type="text" inputmode="url" value="<?= app_h($form['audio_url'] ?? '') ?>" maxlength="2048" placeholder="https://… or an uploaded studio file"></label>
    <?php if (!empty($form['audio_path'])): ?><input type="hidden" name="audio_path" value="<?= app_h($form['audio_path']) ?>"><?php endif; ?>
    <label><input name="published" type="checkbox" value="1" <?= (!isset($form['published']) || (int) $form['published'] === 1) ? 'checked' : '' ?>> Publish to customers</label>
    <button class="button button-primary" type="submit"><?= !empty($form['id']) ? 'Save changes' : 'Add song' ?></button>
    <?php if (!empty($form['id'])): ?><a class="text-button" href="<?= app_h(app_url('admin/songs.php')) ?>">Cancel edit</a><?php endif; ?>
  </form>
</section>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">LATEST ENTRIES</span><h2>Catalog</h2></div></div>
  <div class="page-table-card"><table class="page-table"><thead><tr><th>Title</th><th>Artist / album</th><th>Source</th><th></th></tr></thead><tbody>
  <?php foreach ($tracks as $track): ?><tr><td><?= app_h($track['title']) ?></td><td><?= app_h($track['artist']) ?><br><small><?= app_h($track['album'] ?: 'Single') ?></small></td><td><?= app_h($track['source_type']) ?></td><td><a href="<?= app_h(app_url('admin/songs.php')) . '?edit=' . rawurlencode((string) $track['id']) ?>">Edit</a></td></tr><?php endforeach; ?>
  <?php if (!$tracks): ?><tr><td colspan="3">No tracks are in the catalog yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</section>
<?php app_page_end(); ?>
