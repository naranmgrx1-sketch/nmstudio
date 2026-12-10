<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$artists = app_db()->query("SELECT artist, COUNT(*) AS track_count, COUNT(DISTINCT NULLIF(album, '')) AS album_count FROM tracks WHERE artist IS NOT NULL AND artist <> '' GROUP BY artist ORDER BY artist LIMIT 250")->fetchAll();
app_page_start('Artists', 'artists', 'Artist profiles are grouped from catalog track metadata.');
?>
<div class="page-grid">
<?php foreach ($artists as $artist): ?><a class="page-card" href="<?= app_h(app_url('customer/explore.php')) . '?artist=' . rawurlencode((string) $artist['artist']) ?>"><span class="eyebrow">NM STUDIO CATALOG</span><h2><?= app_h($artist['artist']) ?></h2><p><?= app_h($artist['track_count']) ?> tracks · <?= app_h($artist['album_count']) ?> albums</p></a><?php endforeach; ?>
<?php if (!$artists): ?><div class="page-card"><p>No artist profiles are available yet. Add tracks to the catalog.</p></div><?php endif; ?>
</div>
<?php app_page_end(); ?>
