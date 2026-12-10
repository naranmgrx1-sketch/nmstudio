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
    'customers' => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role <> 'admin'")->fetchColumn(),
];

app_page_start('Studio overview', 'dashboard', 'A quiet overview of the NM Studio catalog and community.');
?>
<section class="page-section">
  <div class="page-grid">
    <?php foreach (['songs' => 'Songs in catalog', 'albums' => 'Album groupings', 'artists' => 'Artists', 'customers' => 'Customer accounts'] as $key => $label): ?>
      <article class="page-card"><span class="eyebrow"><?= app_h($label) ?></span><div class="page-kpi"><?= app_h($counts[$key]) ?></div></article>
    <?php endforeach; ?>
  </div>
</section>
<section class="page-section">
  <div class="section-heading"><div><span class="eyebrow">STUDIO TOOLS</span><h2>Keep the catalog growing</h2></div></div>
  <div class="page-grid">
    <a class="page-card" href="<?= app_h(app_url('admin/songs.php')) ?>"><h3>Manage songs</h3><p>Update track titles, artists, albums, and licensed audio URLs.</p></a>
    <a class="page-card" href="<?= app_h(app_url('admin/upload.php')) ?>"><h3>Upload audio</h3><p>Add a user-owned or properly licensed file to the catalog.</p></a>
    <a class="page-card" href="<?= app_h(app_url('admin/customers.php')) ?>"><h3>Customer accounts</h3><p>Review account names and creation dates without exposing password data.</p></a>
  </div>
</section>
<?php app_page_end(); ?>
