<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/paystack.php';
require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $withdrawalId = (int) ($_POST['withdrawal_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $stmt = db()->prepare(
        'SELECT w.*, b.account_name, b.account_number, b.bank_code, b.paystack_recipient_code
         FROM withdrawals w
         JOIN user_bank_accounts b ON b.id = w.bank_account_id
         WHERE w.id = ?'
    );
    $stmt->execute([$withdrawalId]);
    $withdrawal = $stmt->fetch();

    if ($withdrawal && $action === 'process') {
        $recipientCode = $withdrawal['paystack_recipient_code'];
        if (!$recipientCode) {
            $recipient = paystack_create_recipient($withdrawal);
            $recipientCode = $recipient['data']['recipient_code'] ?? null;
            if ($recipientCode) {
                db()->prepare('UPDATE user_bank_accounts SET paystack_recipient_code = ? WHERE id = ?')->execute([$recipientCode, $withdrawal['bank_account_id']]);
            }
        }
        if ($recipientCode) {
            $result = paystack_transfer((int) $withdrawal['amount_kobo'], $recipientCode, $withdrawal['reference'], 'SurePay withdrawal');
            $status = !empty($result['status']) ? 'processing' : 'failed';
            db()->prepare('UPDATE withdrawals SET status = ?, paystack_transfer_code = ?, admin_note = ? WHERE id = ?')->execute([
                $status,
                $result['data']['transfer_code'] ?? null,
                $result['message'] ?? null,
                $withdrawalId,
            ]);
            flash($status === 'processing' ? 'success' : 'error', $result['message'] ?? 'Transfer submitted.');
        } else {
            flash('error', 'Unable to create Paystack transfer recipient.');
        }
    }

    if ($withdrawal && $action === 'fail') {
        db()->beginTransaction();
        db()->prepare('UPDATE withdrawals SET status = "failed", admin_note = ? WHERE id = ?')->execute([trim($_POST['admin_note'] ?? 'Rejected by admin'), $withdrawalId]);
        db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$withdrawal['amount_kobo'], $withdrawal['user_id']]);
        db()->prepare('UPDATE transactions SET status = "failed" WHERE reference = ?')->execute([$withdrawal['reference']]);
        db()->commit();
        flash('success', 'Withdrawal rejected and balance returned.');
    }
    redirect_to('admin/withdrawals.php');
}

$withdrawals = db()->query(
    'SELECT w.*, u.name, u.email, b.bank_name, b.account_number, b.account_name
     FROM withdrawals w
     JOIN users u ON u.id = w.user_id
     JOIN user_bank_accounts b ON b.id = w.bank_account_id
     ORDER BY w.created_at DESC'
)->fetchAll();

admin_header('Withdrawals', 'admin/withdrawals.php');
?>
<section class="panel">
  <h1>Withdrawals</h1>
  <div class="table-scroll"><table><thead><tr><th>User</th><th>Bank</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($withdrawals as $w): ?>
      <tr>
        <td><?= htmlspecialchars($w['name']) ?><br><span class="muted"><?= htmlspecialchars($w['email']) ?></span></td>
        <td><?= htmlspecialchars($w['bank_name'] . ' - ' . $w['account_number']) ?><br><?= htmlspecialchars($w['account_name']) ?></td>
        <td><?= money((int) $w['amount_kobo']) ?></td>
        <td><?= htmlspecialchars($w['status']) ?></td>
        <td>
          <?php if (in_array($w['status'], ['pending','failed'], true)): ?>
            <form class="row" method="post">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="withdrawal_id" value="<?= $w['id'] ?>">
              <button name="action" value="process">Pay via Paystack</button>
              <button class="warning" name="action" value="fail">Reject</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php admin_footer(); ?>
