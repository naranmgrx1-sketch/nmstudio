<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $title = trim((string) ($_POST['title'] ?? ''));
    $artist = trim((string) ($_POST['artist'] ?? ''));
    $album = trim((string) ($_POST['album'] ?? ''));
    $file = $_FILES['audio'] ?? null;
    $maxBytes = 20 * 1024 * 1024;
    $allowed = [
        'mp3' => ['audio/mpeg', 'audio/mp3', 'audio/x-mpeg'],
        'wav' => ['audio/wav', 'audio/x-wav', 'audio/wave'],
        'ogg' => ['audio/ogg', 'application/ogg'],
        'm4a' => ['audio/mp4', 'audio/x-m4a'],
        'flac' => ['audio/flac', 'audio/x-flac'],
        'aac' => ['audio/aac', 'audio/x-aac'],
    ];
    if ($title === '' || strlen($title) > 320 || $artist === '' || strlen($artist) > 320 || strlen($album) > 255) {
        http_response_code(422);
        $error = 'Enter a title and artist, and keep the album name under 255 characters.';
    } elseif (!$file || !isset($file['error'], $file['tmp_name'], $file['size'], $file['name']) || $file['error'] !== UPLOAD_ERR_OK) {
        http_response_code(422);
        $error = 'Choose a supported audio file under 20 MB.';
    } elseif ((int) $file['size'] < 1 || (int) $file['size'] > $maxBytes || !is_uploaded_file($file['tmp_name'])) {
        http_response_code(422);
        $error = 'The uploaded file is empty or exceeds the 20 MB limit.';
    } else {
        $extension = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) {
            http_response_code(422);
            $error = 'The file extension and audio content type do not match a supported format.';
        } else {
            $directory = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
            if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                throw new RuntimeException('The audio upload directory could not be created.');
            }
            $filename = bin2hex(random_bytes(16)) . '.' . $extension;
            $target = $directory . DIRECTORY_SEPARATOR . $filename;
            if (!move_uploaded_file($file['tmp_name'], $target)) {
                throw new RuntimeException('The uploaded audio file could not be saved.');
            }
            $audioUrl = app_url('uploads/' . $filename);
            try {
                $statement = app_db()->prepare('INSERT INTO tracks (title, artist, album, mood, source_type, audio_url) VALUES (?, ?, ?, ?, ?, ?)');
                $statement->execute([$title, $artist, $album, '', 'url', $audioUrl]);
            } catch (PDOException $exception) {
                if (is_file($target)) {
                    unlink($target);
                }
                throw $exception;
            }
            app_redirect('admin/upload.php?uploaded=1');
        }
    }
}

app_page_start('Upload audio', 'upload', 'Only upload audio you own or are authorized to distribute. Files are limited to 20 MB.');
if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php elseif (isset($_GET['uploaded'])): ?><p class="page-notice">The licensed audio file was added to the catalog.</p><?php endif; ?>
<form class="page-form-card" method="post" action="<?= app_h(app_url('admin/upload.php')) ?>" enctype="multipart/form-data">
  <?= app_csrf_field() ?><label>Track title<input name="title" required maxlength="320"></label>
  <label>Artist<input name="artist" required maxlength="320"></label>
  <label>Album<input name="album" maxlength="255"></label>
  <label>Audio file<input name="audio" type="file" accept=".mp3,.wav,.ogg,.m4a,.flac,.aac,audio/*" required></label>
  <button class="button button-primary" type="submit">Upload audio</button>
</form>
<?php app_page_end(); ?>
