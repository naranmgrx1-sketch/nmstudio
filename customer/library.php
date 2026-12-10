<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/music.php';

$user = app_require_user();
$pdo = app_db();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    app_verify_csrf();
    $trackId = (string) ($_POST['track_id'] ?? '');
    if (($_POST['action'] ?? '') !== 'toggle-like' || !ctype_digit($trackId)) {
        http_response_code(422);
        exit('A valid track action is required.');
    }
    $check = $pdo->prepare('SELECT id FROM tracks WHERE id = ? LIMIT 1');
    $check->execute([(int) $trackId]);
    if (!$check->fetchColumn()) {
        http_response_code(404);
        exit('That track is no longer available.');
    }
    $like = $pdo->prepare('SELECT 1 FROM user_likes WHERE user_id = ? AND track_id = ?');
    $like->execute([(int) $user['id'], (int) $trackId]);
    if ($like->fetchColumn()) {
        $change = $pdo->prepare('DELETE FROM user_likes WHERE user_id = ? AND track_id = ?');
    } else {
        $change = $pdo->prepare('INSERT INTO user_likes (user_id, track_id) VALUES (?, ?)');
    }
    $change->execute([(int) $user['id'], (int) $trackId]);
    app_redirect('customer/library.php');
}

$statement = $pdo->prepare(
    'SELECT t.id, t.title, t.artist, t.album, t.mood, t.source_type, t.audio_url, t.audio_path, t.description, t.thumbnail_path, t.media_type FROM user_likes l JOIN tracks t ON t.id = l.track_id WHERE l.user_id = ? AND t.published = 1 ORDER BY l.created_at DESC'
);
$statement->execute([(int) $user['id']]);
$liked = $statement->fetchAll();
$historyStatement = $pdo->prepare(
    'SELECT t.id, t.title, t.artist, t.album, t.mood, t.source_type, t.audio_url, t.audio_path, t.description, t.thumbnail_path, t.media_type, h.played_at FROM listening_history h JOIN tracks t ON t.id = h.track_id WHERE h.user_id = ? AND t.published = 1 ORDER BY h.played_at DESC LIMIT 100'
);
$historyStatement->execute([(int) $user['id']]);
$history = $historyStatement->fetchAll();
$likedIds = app_liked_track_ids($user['id']);

app_page_start('Your library', 'library', 'Your liked music and listening history, kept with your account.');
?>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">SAVED FOR YOU</span><h2>Liked songs</h2></div></div>
  <?php if (!$liked): ?><div class="page-card"><p>Like a track to keep it here.</p></div>
  <?php else: ?><div class="page-song-list"><?php foreach ($liked as $track): app_render_song($track, true); endforeach; ?></div><?php endif; ?>
</section>
<section class="page-section" id="history">
  <div class="section-heading"><div><span class="eyebrow">BACK AGAIN</span><h2>Listening history</h2></div></div>
  <?php if (!$history): ?><div class="page-card"><p>Play an available audio track to begin building your history.</p></div>
  <?php else: ?><div class="page-song-list"><?php foreach ($history as $track): app_render_song($track, in_array((string) $track['id'], $likedIds, true)); endforeach; ?></div><?php endif; ?>
</section>
<?php app_page_end(); ?>
