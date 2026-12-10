<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();

app_page_start('Settings', 'settings', 'Configuration status for this NM Studio installation. Secrets are not shown here.');
?>
<div class="page-grid">
  <article class="page-card"><span class="eyebrow">DATABASE</span><h2>Connected</h2><p>Authentication and this page both required a successful configured MySQL connection.</p></article>
  <article class="page-card"><span class="eyebrow">AUDIO</span><h2>Licensed sources only</h2><p>Upload user-owned or licensed audio, or add an authorized direct audio URL. Spotify audio is not downloaded or redistributed.</p></article>
  <article class="page-card"><span class="eyebrow">MIGRATION</span><h2>Additive database update</h2><p>Apply <code>database/migrations/001_multi_page_platform.sql</code> once before using album, likes, history, and preferences features.</p></article>
</div>
<?php app_page_end(); ?>
