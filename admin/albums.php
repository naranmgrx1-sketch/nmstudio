<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$albums = app_db()->query("SELECT album, artist, COUNT(*) AS track_count FROM tracks WHERE album IS NOT NULL AND album <> '' GROUP BY album, artist ORDER BY album, artist LIMIT 250")->fetchAll();
app_page_start('Albums', 'albums', 'Album groupings are derived from track metadata; no separate artwork or album provider is configured.');
?>
<div class="page-grid">
<?php foreach ($albums as $album): ?><a class="page-card" href="<?= app_h(app_url('customer/explore.php')) . '?album=' . rawurlencode((string) $album['album']) ?>"><span class="eyebrow"><?= app_h($album['artist']) ?></span><h2><?= app_h($album['album']) ?></h2><p><?= app_h($album['track_count']) ?> tracks</p></a><?php endforeach; ?>
<?php if (!$albums): ?><div class="page-card"><p>No album metadata is available yet. Add album names to catalog entries.</p></div><?php endif; ?>
</div>
<?php app_page_end(); ?>
