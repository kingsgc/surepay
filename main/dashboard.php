<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_member();
$wallet = wallet((int) $user['id']);

$posted = db()->prepare('SELECT COUNT(*) FROM tasks WHERE poster_id = ?');
$posted->execute([$user['id']]);
$claims = db()->prepare('SELECT COUNT(*) FROM task_claims WHERE worker_id = ?');
$claims->execute([$user['id']]);
$referrals = db()->prepare('SELECT COUNT(*) FROM users WHERE referred_by = ?');
$referrals->execute([$user['id']]);
$referralBonus = db()->prepare('SELECT COALESCE(SUM(amount_kobo), 0) FROM referral_rewards WHERE referrer_id = ? AND status = "paid"');
$referralBonus->execute([$user['id']]);
$openTaskStats = db()->query(
    'SELECT COUNT(*) task_count, COALESCE(SUM(amount_kobo * remaining_slots), 0) total_worth
     FROM tasks
     WHERE status = "open" AND remaining_slots > 0'
)->fetch();

page_header('Dashboard');
?>
<section class="stack">
  <div class="between">
    <div>
      <h1>Welcome, <?= htmlspecialchars($user['name']) ?></h1>
      <p class="muted">Manage posted work, task earnings, and bank withdrawals.</p>
    </div>
  </div>
  <div class="grid">
    <div class="card"><p class="muted">Available balance</p><h2><?= money((int) $wallet['balance_kobo']) ?></h2></div>
    <a class="card stat-link" href="<?= app_url('main/tasks.php') ?>"><p class="muted">Available tasks</p><h2><?= (int) $openTaskStats['task_count'] ?></h2></a>
    <a class="card stat-link" href="<?= app_url('main/tasks.php') ?>"><p class="muted">Worth if completed</p><h2><?= money((int) $openTaskStats['total_worth']) ?></h2></a>
    <div class="card"><p class="muted">Escrow funded</p><h2><?= money((int) $wallet['escrow_kobo']) ?></h2></div>
    <a class="card stat-link" href="<?= app_url('main/my-tasks.php') ?>"><p class="muted">Tasks posted</p><h2><?= (int) $posted->fetchColumn() ?></h2></a>
    <div class="card"><p class="muted">Tasks worked</p><h2><?= (int) $claims->fetchColumn() ?></h2></div>
    <div class="card"><p class="muted">Referrals</p><h2><?= (int) $referrals->fetchColumn() ?></h2></div>
    <div class="card"><p class="muted">Referral bonus</p><h2><?= money((int) $referralBonus->fetchColumn()) ?></h2></div>
  </div>
  <div class="panel stack">
    <h2>Referral program</h2>
    <p class="muted">Share your code. You earn <?= money((int) setting('referral_bonus_kobo', '50000')) ?> when your referred user completes their first qualifying approved task.</p>
    <div class="row">
      <strong><?= htmlspecialchars($user['referral_code'] ?? '') ?></strong>
      <input readonly value="<?= htmlspecialchars('http://' . $_SERVER['HTTP_HOST'] . app_url('main/register.php?ref=' . ($user['referral_code'] ?? ''))) ?>">
    </div>
  </div>
</section>
<?php page_footer(); ?>
