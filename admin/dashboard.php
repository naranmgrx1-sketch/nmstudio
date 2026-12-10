<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$pdo = app_db();
$counts = [
    'songs' => (int) $pdo->query('SELECT COUNT(*) FROM tracks')->fetchColumn(),
    'albums' => (int) $pdo->query("SELECT COUNT(DISTINCT NULLIF(album, '')) FROM tracks")->fetchColumn(),
    'artists' => (int) $pdo->query("SELECT COUNT(DISTINCT NULLIF(artist, '')) FROM tracks")->fetchColumn(),
    'plays' => (int) $pdo->query('SELECT COUNT(*) FROM listening_history')->fetchColumn(),
];
$tracks = $pdo->query(
    'SELECT t.id, t.title, t.artist, t.album, t.source_type, t.media_type, t.published,
            t.audio_path, t.thumbnail_path, v.id AS video_id
     FROM tracks t LEFT JOIN media_videos v ON v.track_id = t.id
     ORDER BY t.created_at DESC, t.id DESC'
)->fetchAll();

app_page_start('NM Studio Owner Settings', 'dashboard', 'Private catalog controls and a live overview of your listening room.');
?>
<section class="page-section">
  <div class="page-grid">
    <?php foreach (['songs' => 'Published songs', 'albums' => 'Album groupings', 'artists' => 'Artists', 'plays' => 'Recorded plays'] as $key => $label): ?>
      <article class="page-card"><span class="eyebrow"><?= app_h($label) ?></span><div class="page-kpi"><?= app_h($counts[$key]) ?></div></article>
    <?php endforeach; ?>
  </div>
</section>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">STUDIO TOOLS</span><h2>Keep the catalog growing</h2></div></div>
  <div class="page-grid">
    <a class="page-card" href="<?= app_h(app_url('admin/songs.php')) ?>"><h3>Manage songs</h3><p>Update track titles, artists, albums, and licensed audio URLs.</p></a>
    <a class="page-card" href="<?= app_h(app_url('admin/upload.php')) ?>"><h3>Upload audio</h3><p>Add a user-owned or properly licensed file to the catalog.</p></a>
    <a class="page-card" href="<?= app_h(app_url('admin/albums.php')) ?>"><h3>Manage albums</h3><p>Review album groupings built from your published catalog.</p></a>
  </div>
</section>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">CATALOG CONTROL</span><h2>Uploaded songs and videos</h2></div></div>
  <div class="page-table-card">
    <table class="page-table" id="adminMediaTable">
      <thead><tr><th>Title</th><th>Artist / album</th><th>Media</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($tracks as $track): ?>
        <tr data-media-track="<?= app_h($track['id']) ?>">
          <td><?= app_h($track['title']) ?></td>
          <td><?= app_h($track['artist']) ?><br><small><?= app_h($track['album'] ?: 'Single') ?></small></td>
          <td><?= app_h($track['media_type'] === 'video' ? 'Video + extracted audio' : 'Audio') ?></td>
          <td><?= app_h((int) $track['published'] === 1 ? 'Published' : 'Unpublished') ?></td>
          <td><button class="button button-quiet media-delete" type="button" data-delete-media="<?= app_h($track['id']) ?>" data-media-title="<?= app_h($track['title']) ?>">Delete</button></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$tracks): ?><tr data-empty-media><td colspan="5">No catalog media has been uploaded.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</section>
<?php app_page_end('js/admin-media.js'); ?>
