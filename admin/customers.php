<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

app_require_admin();
$customers = app_db()->query("SELECT id, name, email, role, created_at FROM users WHERE role <> 'admin' ORDER BY created_at DESC LIMIT 500")->fetchAll();
app_page_start('Customers', 'customers', 'Review customer account details. Password hashes and credentials are never displayed.');
?>
<div class="page-table-card"><table class="page-table"><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Joined</th></tr></thead><tbody>
<?php foreach ($customers as $customer): ?><tr><td><?= app_h($customer['name']) ?></td><td><?= app_h($customer['email']) ?></td><td><?= app_h($customer['role']) ?></td><td><?= app_h($customer['created_at']) ?></td></tr><?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="4">No customer accounts were found.</td></tr><?php endif; ?>
</tbody></table></div>
<?php app_page_end(); ?>
