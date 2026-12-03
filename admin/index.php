<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_admin();

$counts = [
    'users' => db()->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'tasks' => db()->query('SELECT COUNT(*) FROM tasks')->fetchColumn(),
    'withdrawals' => db()->query('SELECT COUNT(*) FROM withdrawals WHERE status = "pending"')->fetchColumn(),
    'disputes' => db()->query('SELECT COUNT(*) FROM disputes WHERE status = "open"')->fetchColumn(),
];
$commission = db()->query('SELECT COALESCE(SUM(amount_kobo), 0) FROM transactions WHERE type = "commission" AND status = "success"')->fetchColumn();

admin_header('Admin dashboard', 'admin/index.php');
?>
<section class="stack">
  <h1>Admin dashboard</h1>
  <div class="grid">
    <div class="card"><p class="muted">Users</p><h2><?= (int) $counts['users'] ?></h2></div>
    <div class="card"><p class="muted">Tasks</p><h2><?= (int) $counts['tasks'] ?></h2></div>
    <div class="card"><p class="muted">Pending withdrawals</p><h2><?= (int) $counts['withdrawals'] ?></h2></div>
    <div class="card"><p class="muted">Open disputes</p><h2><?= (int) $counts['disputes'] ?></h2></div>
    <div class="card"><p class="muted">Commission earned</p><h2><?= money((int) $commission) ?></h2></div>
  </div>
</section>
<?php admin_footer(); ?>
