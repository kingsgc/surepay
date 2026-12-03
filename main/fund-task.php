<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/paystack.php';
$user = require_member();

$reference = $_GET['reference'] ?? '';
$stmt = db()->prepare('SELECT * FROM tasks WHERE payment_reference = ? AND poster_id = ?');
$stmt->execute([$reference, $user['id']]);
$task = $stmt->fetch();
if (!$task) {
    flash('error', 'Task funding record was not found.');
    redirect_to('main/dashboard.php');
}

$total = (int) $task['amount_kobo'] * (int) $task['slots'];
if (isset($_GET['verify'])) {
    $result = paystack_verify_payment($reference);
    if (($result['data']['status'] ?? '') === 'success') {
        if ($task['status'] === 'pending_funding') {
            db()->beginTransaction();
            db()->prepare('UPDATE tasks SET status = "open" WHERE id = ?')->execute([$task['id']]);
            db()->prepare('UPDATE wallets SET escrow_kobo = escrow_kobo + ? WHERE user_id = ?')->execute([$total, $user['id']]);
            db()->prepare('UPDATE transactions SET status = "success" WHERE reference = ?')->execute([$reference]);
            record_transaction((int) $user['id'], (int) $task['id'], 'escrow', $total, 'success', $reference, 'Task funded into escrow');
            db()->commit();
            flash('success', 'Task funded and opened for workers.');
        } else {
            flash('success', 'Task has already been funded.');
        }
        redirect_to('main/task.php?id=' . $task['id']);
    }
    flash('error', 'Payment has not been confirmed yet.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $paymentMethod = $_POST['payment_method'] ?? 'paystack';

    if ($paymentMethod === 'wallet') {
        $wallet = db()->query('SELECT balance_kobo FROM wallets WHERE user_id = ' . (int)$user['id'])->fetch();
        if ($wallet && $wallet['balance_kobo'] >= $total) {
            db()->beginTransaction();
            db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo - ?, escrow_kobo = escrow_kobo + ? WHERE user_id = ?')->execute([$total, $total, $user['id']]);
            db()->prepare('UPDATE tasks SET status = "open" WHERE id = ?')->execute([$task['id']]);
            db()->prepare('UPDATE transactions SET status = "failed", note = "Paid with wallet balance instead" WHERE reference = ?')->execute([$reference]);
            record_transaction((int) $user['id'], (int) $task['id'], 'escrow', $total, 'success', 'escrow_wallet_' . bin2hex(random_bytes(6)), 'Task funded from wallet into escrow');
            db()->commit();
            flash('success', 'Task funded from wallet and opened for workers.');
            redirect_to('main/task.php?id=' . $task['id']);
        } else {
            flash('error', 'Insufficient wallet balance. Please use Paystack or fund your wallet first.');
        }
    } else {
        $callback = 'http://' . $_SERVER['HTTP_HOST'] . app_url('main/fund-task.php?reference=' . $reference . '&verify=1');
        $result = paystack_initialize_payment($user['email'], $total, $reference, $callback);
        if (!empty($result['data']['authorization_url'])) {
            header('Location: ' . $result['data']['authorization_url']);
            exit;
        }
        flash('error', $result['message'] ?? 'Unable to initialize Paystack payment.');
    }
}

page_header('Fund task');
?>
<section class="panel stack">
  <h1>Fund task escrow</h1>
  <p><strong><?= htmlspecialchars($task['title']) ?></strong></p>
  <p class="muted">Total funding required: <?= money($total) ?> for <?= (int) $task['slots'] ?> worker slot(s).</p>
  <form method="post" class="stack">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <button name="payment_method" value="wallet" class="button">Pay with Wallet Balance</button>
    <button name="payment_method" value="paystack" class="button secondary">Pay with Paystack</button>
    <a class="button secondary" href="<?= app_url('main/fund-task.php?reference=' . $reference . '&verify=1') ?>" style="text-align:center;">I have paid via Paystack, verify</a>
  </form>
</section>
<?php page_footer(); ?>
