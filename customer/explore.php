<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/music.php';

$user = app_require_user();
$query = trim((string) ($_GET['q'] ?? ''));
$artist = trim((string) ($_GET['artist'] ?? ''));
$album = trim((string) ($_GET['album'] ?? ''));
if (strlen($query) > 160 || strlen($artist) > 255 || strlen($album) > 255) {
    http_response_code(422);
    exit('The search terms are too long.');
}

$conditions = [];
$params = [];
if ($query !== '') {
    $conditions[] = '(title LIKE ? OR artist LIKE ? OR album LIKE ?)';
    $term = '%' . $query . '%';
    array_push($params, $term, $term, $term);
}
if ($artist !== '') {
    $conditions[] = 'artist = ?';
    $params[] = $artist;
}
if ($album !== '') {
    $conditions[] = 'album = ?';
    $params[] = $album;
}
$sql = 'SELECT id, title, artist, album, mood, source_type, audio_url, audio_path, description, thumbnail_path, media_type FROM tracks WHERE published = 1';
if ($conditions) {
    $sql .= ' WHERE ' . implode(' AND ', $conditions);
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';
$statement = app_db()->prepare($sql);
$statement->execute($params);
$tracks = $statement->fetchAll();
$likedIds = app_liked_track_ids($user['id']);
$title = $artist !== '' ? $artist : ($album !== '' ? $album : 'Explore');
$description = $artist !== '' ? 'Tracks by this artist in the NM Studio catalog.' : ($album !== '' ? 'Tracks in this album grouping.' : 'Search songs, albums, and artists in the studio catalog.');

app_page_start($title, 'explore', $description);
?>
<section class="page-section">
  <form class="page-search" method="get" action="<?= app_h(app_url('customer/explore.php')) ?>">
    <label for="catalog-search">Search the catalog</label>
    <div><input id="catalog-search" type="search" name="q" value="<?= app_h($query) ?>" maxlength="160" placeholder="Song, artist, or album"><button class="button button-primary" type="submit">Search</button></div>
  </form>
  <?php if (!$tracks): ?><div class="page-card"><p>No matching tracks were found. Try a different search.</p></div>
  <?php else: ?><div class="page-song-list"><?php foreach ($tracks as $track): ?>
    <div class="page-result">
      <?php app_render_song($track, in_array((string) $track['id'], $likedIds, true)); ?>
      <div class="page-result-links">
        <a href="<?= app_h(app_url('customer/explore.php')) . '?artist=' . rawurlencode((string) $track['artist']) ?>">Artist: <?= app_h($track['artist']) ?></a>
        <?php if (!empty($track['album'])): ?><a href="<?= app_h(app_url('customer/explore.php')) . '?album=' . rawurlencode((string) $track['album']) ?>">Album: <?= app_h($track['album']) ?></a><?php endif; ?>
      </div>
    </div>
  <?php endforeach; ?></div><?php endif; ?>
</section>
<?php app_page_end(); ?>
