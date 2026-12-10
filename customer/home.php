<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/music.php';

$user = app_require_user();
$pdo = app_db();
$tracks = $pdo->query('SELECT id, title, artist, album, mood, source_type, audio_url, audio_path, description, thumbnail_path, media_type FROM tracks WHERE published = 1 ORDER BY created_at DESC, id DESC LIMIT 12')->fetchAll();
$statement = $pdo->prepare(
    'SELECT t.id, t.title, t.artist, t.album, t.mood, t.source_type, t.audio_url, t.audio_path, t.description, t.thumbnail_path, t.media_type FROM listening_history h JOIN tracks t ON t.id = h.track_id WHERE h.user_id = ? AND t.published = 1 ORDER BY h.played_at DESC LIMIT 8'
);
$statement->execute([(int) $user['id']]);
$recent = $statement->fetchAll();
$likedIds = app_liked_track_ids($user['id']);

app_page_start('Home', 'home', 'A little room for the music you love, the mixes you make, and everything in between.');
?>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">YOUR LISTENING ROOM</span><h2>In the studio</h2></div><a class="button button-quiet" href="<?= app_h(app_url('customer/explore.php')) ?>">Explore music</a></div>
  <?php if (!$tracks): ?><div class="page-card"><h2>Your catalog is ready for its first track.</h2><p>Studio administrators can add properly licensed audio and metadata.</p></div>
  <?php else: ?><div class="page-song-list"><?php foreach ($tracks as $track): app_render_song($track, in_array((string) $track['id'], $likedIds, true)); endforeach; ?></div><?php endif; ?>
</section>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">BACK AGAIN</span><h2>Recently played</h2></div><a class="button button-quiet" href="<?= app_h(app_url('customer/library.php#history')) ?>">View history</a></div>
  <?php if (!$recent): ?><div class="page-card"><p>Your listening history will appear here after you play a catalog track.</p></div>
  <?php else: ?><div class="page-song-list"><?php foreach ($recent as $track): app_render_song($track, in_array((string) $track['id'], $likedIds, true)); endforeach; ?></div><?php endif; ?>
</section>
<?php app_page_end(); ?>
