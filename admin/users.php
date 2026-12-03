<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$admin = require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) ($_POST['user_id'] ?? 0);
    if ($userId !== (int) $admin['id']) {
        $status = $_POST['status'] === 'suspended' ? 'suspended' : 'active';
        db()->prepare('UPDATE users SET status = ? WHERE id = ?')->execute([$status, $userId]);
        flash('success', 'User status updated.');
    }
    redirect_to('admin/users.php');
}

$users = db()->query(
    'SELECT u.*, ref.name referrer_name, COALESCE(w.balance_kobo, 0) balance_kobo, COALESCE(w.escrow_kobo, 0) escrow_kobo
     FROM users u
     LEFT JOIN users ref ON ref.id = u.referred_by
     LEFT JOIN wallets w ON w.user_id = u.id
     ORDER BY u.created_at DESC'
)->fetchAll();

admin_header('Users', 'admin/users.php');
?>
<section class="panel">
  <h1>Users</h1>
  <div class="table-scroll"><table><thead><tr><th>User</th><th>Role</th><th>Referral</th><th>Wallet</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($users as $u): ?>
      <tr>
        <td><?= htmlspecialchars($u['name']) ?><br><span class="muted"><?= htmlspecialchars($u['email']) ?></span></td>
        <td><?= htmlspecialchars($u['role']) ?></td>
        <td><?= htmlspecialchars($u['referral_code'] ?? '') ?><br><span class="muted">By <?= htmlspecialchars($u['referrer_name'] ?? 'none') ?></span></td>
        <td><?= money((int) $u['balance_kobo']) ?><br><span class="muted">Escrow <?= money((int) $u['escrow_kobo']) ?></span></td>
        <td><?= htmlspecialchars($u['status']) ?></td>
        <td>
          <?php if ((int) $u['id'] !== (int) $admin['id']): ?>
            <form method="post" class="row">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
              <select name="status"><option value="active">active</option><option value="suspended">suspended</option></select>
              <button>Update</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php admin_footer(); ?>
