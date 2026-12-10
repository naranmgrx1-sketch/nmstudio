<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$error = '';
$videoError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $uploadKind = (string) ($_POST['upload_kind'] ?? 'audio');
    if ($uploadKind === 'video') {
        set_time_limit(0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $artist = trim((string) ($_POST['artist'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $published = isset($_POST['published']) ? 1 : 0;
        $videoFile = $_FILES['video'] ?? null;
        $thumbnailFile = $_FILES['thumbnail'] ?? null;
        $maxVideoBytes = 200 * 1024 * 1024;
        $maxThumbnailBytes = 5 * 1024 * 1024;
        $videoTypes = [
            'mp4' => ['video/mp4', 'application/mp4'],
            'webm' => ['video/webm'],
            'mov' => ['video/quicktime'],
        ];
        $thumbnailTypes = [
            'jpg' => ['image/jpeg'],
            'jpeg' => ['image/jpeg'],
            'png' => ['image/png'],
            'webp' => ['image/webp'],
        ];

        if ($title === '' || strlen($title) > 150 || $artist === '' || strlen($artist) > 120 ||
            strlen($description) > 2000) {
            http_response_code(422);
            $videoError = 'Enter a title, artist, and description under 2000 characters.';
        } elseif (!$videoFile || !isset($videoFile['error'], $videoFile['tmp_name'], $videoFile['size'], $videoFile['name']) ||
            $videoFile['error'] !== UPLOAD_ERR_OK || (int) $videoFile['size'] < 1 ||
            (int) $videoFile['size'] > $maxVideoBytes || !is_uploaded_file($videoFile['tmp_name'])) {
            http_response_code(422);
            $videoError = 'Choose a valid MP4, WebM, or MOV video under 200 MB.';
        } else {
            $videoExtension = strtolower(pathinfo((string) $videoFile['name'], PATHINFO_EXTENSION));
            $videoMime = (new finfo(FILEINFO_MIME_TYPE))->file($videoFile['tmp_name']);
            if (!isset($videoTypes[$videoExtension]) || !in_array($videoMime, $videoTypes[$videoExtension], true)) {
                http_response_code(422);
                $videoError = 'The video extension and content type do not match a supported format.';
            } else {
                $directories = [
                    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'videos',
                    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'audio',
                    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'thumbnails',
                ];
                foreach ($directories as $directory) {
                    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
                        throw new RuntimeException('A media upload directory could not be created.');
                    }
                }

                $key = bin2hex(random_bytes(16));
                $videoPath = 'uploads/videos/' . $key . '.' . $videoExtension;
                $audioPath = 'uploads/audio/' . $key . '.flac';
                $thumbnailPath = 'uploads/thumbnails/' . $key . '.jpg';
                $videoTarget = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $videoPath);
                $audioTarget = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $audioPath);
                $thumbnailTarget = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $thumbnailPath);
                $createdFiles = [];

                try {
                    if (!move_uploaded_file($videoFile['tmp_name'], $videoTarget)) {
                        throw new RuntimeException('The video could not be saved.');
                    }
                    $createdFiles[] = $videoTarget;

                    if ($thumbnailFile && isset($thumbnailFile['error']) && $thumbnailFile['error'] !== UPLOAD_ERR_NO_FILE &&
                        $thumbnailFile['error'] !== UPLOAD_ERR_OK) {
                        throw new RuntimeException('The thumbnail upload failed. Try again.');
                    }
                    if ($thumbnailFile && isset($thumbnailFile['error'], $thumbnailFile['tmp_name'], $thumbnailFile['size'], $thumbnailFile['name']) &&
                        $thumbnailFile['error'] === UPLOAD_ERR_OK) {
                        $thumbnailExtension = strtolower(pathinfo((string) $thumbnailFile['name'], PATHINFO_EXTENSION));
                        $thumbnailMime = (new finfo(FILEINFO_MIME_TYPE))->file($thumbnailFile['tmp_name']);
                        if ((int) $thumbnailFile['size'] < 1 || (int) $thumbnailFile['size'] > $maxThumbnailBytes ||
                            !is_uploaded_file($thumbnailFile['tmp_name']) ||
                            !isset($thumbnailTypes[$thumbnailExtension]) ||
                            !in_array($thumbnailMime, $thumbnailTypes[$thumbnailExtension], true)) {
                            throw new RuntimeException('Choose a valid JPG, PNG, or WebP thumbnail under 5 MB.');
                        }
                        $thumbnailPath = 'uploads/thumbnails/' . $key . '.' . $thumbnailExtension;
                        $thumbnailTarget = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $thumbnailPath);
                        if (!move_uploaded_file($thumbnailFile['tmp_name'], $thumbnailTarget)) {
                            throw new RuntimeException('The thumbnail could not be saved.');
                        }
                        $createdFiles[] = $thumbnailTarget;
                    } else {
                        app_extract_video_thumbnail($videoTarget, $thumbnailTarget);
                        $createdFiles[] = $thumbnailTarget;
                    }

                    app_extract_video_audio($videoTarget, $audioTarget);
                    $createdFiles[] = $audioTarget;

                    $pdo = app_db();
                    $pdo->beginTransaction();
                    $statement = $pdo->prepare(
                        'INSERT INTO tracks (title, artist, album, mood, source_type, audio_url, audio_path,
                                             description, thumbnail_path, media_type, published)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $statement->execute([
                        $title,
                        $artist,
                        '',
                        '',
                        'upload',
                        app_url($audioPath),
                        $audioPath,
                        $description,
                        $thumbnailPath,
                        'video',
                        $published,
                    ]);
                    $trackId = (int) $pdo->lastInsertId();
                    $statement = $pdo->prepare(
                        'INSERT INTO media_videos
                            (track_id, title, artist, description, video_path, audio_path, thumbnail_path, published)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $statement->execute([
                        $trackId,
                        $title,
                        $artist,
                        $description,
                        $videoPath,
                        $audioPath,
                        $thumbnailPath,
                        $published,
                    ]);
                    $pdo->commit();
                    $videoSuccess = 'The video and its audio track were uploaded successfully.';
                } catch (Throwable $exception) {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    foreach ($createdFiles as $createdFile) {
                        if (is_file($createdFile)) {
                            unlink($createdFile);
                        }
                    }
                    http_response_code(422);
                    $videoError = $exception->getMessage();
                }
            }
        }
        if ($videoError === '') {
            app_redirect('admin/upload.php?video_uploaded=1');
        }
    } elseif ($uploadKind === 'audio') {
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
    if ($title === '' || strlen($title) > 150 || $artist === '' || strlen($artist) > 120 || strlen($album) > 255) {
        http_response_code(422);
        $error = 'Enter a title (up to 150 bytes), an artist (up to 120 bytes), and an album under 255 bytes.';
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
            $audioPath = 'uploads/' . $filename;
            $audioUrl = app_url($audioPath);
            try {
                $statement = app_db()->prepare(
                    'INSERT INTO tracks (title, artist, album, mood, source_type, audio_url, audio_path)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $statement->execute([$title, $artist, $album, '', 'upload', $audioUrl, $audioPath]);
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
}

app_page_start('Upload audio', 'upload', 'Only upload audio you own or are authorized to distribute. Files are limited to 20 MB.');
if ($error !== ''): ?><p class="page-notice" role="alert"><?= app_h($error) ?></p><?php elseif (isset($_GET['uploaded'])): ?><p class="page-notice">The licensed audio file was added to the catalog.</p><?php endif; ?>
<?php if ($videoError !== ''): ?><p class="page-notice" role="alert"><?= app_h($videoError) ?></p><?php elseif (isset($_GET['video_uploaded'])): ?><p class="page-notice">The video, extracted audio, and thumbnail were added to the catalog.</p><?php endif; ?>
<form class="page-form-card" method="post" action="<?= app_h(app_url('admin/upload.php')) ?>" enctype="multipart/form-data">
  <?= app_csrf_field() ?><input type="hidden" name="upload_kind" value="audio">
  <label>Track title<input name="title" required maxlength="150"></label>
  <label>Artist<input name="artist" required maxlength="120"></label>
  <label>Album<input name="album" maxlength="255"></label>
  <label>Audio file<input name="audio" type="file" accept=".mp3,.wav,.ogg,.m4a,.flac,.aac,audio/*" required></label>
  <button class="button button-primary" type="submit">Upload audio</button>
</form>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">VIDEO AUDIO</span><h2>Upload a video</h2></div></div>
  <form class="page-form-card" method="post" action="<?= app_h(app_url('admin/upload.php')) ?>" enctype="multipart/form-data">
    <?= app_csrf_field() ?><input type="hidden" name="upload_kind" value="video">
    <label>Video title<input name="title" required maxlength="150"></label>
    <label>Artist<input name="artist" required maxlength="120"></label>
    <label>Description<textarea name="description" maxlength="2000" rows="4"></textarea></label>
    <label>Thumbnail (optional JPG, PNG, or WebP)<input name="thumbnail" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"></label>
    <label>Video file (MP4, WebM, or MOV)<input name="video" type="file" accept=".mp4,.webm,.mov,video/mp4,video/webm,video/quicktime" required></label>
    <label><input name="published" type="checkbox" value="1" checked> Publish to customers</label>
    <button class="button button-primary" type="submit">Upload video and extract audio</button>
  </form>
</section>
<?php app_page_end(); ?>
