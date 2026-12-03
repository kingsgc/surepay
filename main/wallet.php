<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_once __DIR__ . '/../config/paystack.php';
$user = require_member();
verify_csrf();
$wallet = wallet((int) $user['id']);
$paystackBanks = [
    '044' => 'Access Bank',
    '063' => 'Access Bank Diamond',
    '050' => 'Ecobank Nigeria',
    '070' => 'Fidelity Bank',
    '011' => 'First Bank of Nigeria',
    '214' => 'First City Monument Bank',
    '058' => 'Guaranty Trust Bank',
    '030' => 'Heritage Bank',
    '301' => 'Jaiz Bank',
    '082' => 'Keystone Bank',
    '076' => 'Polaris Bank',
    '101' => 'Providus Bank',
    '221' => 'Stanbic IBTC Bank',
    '068' => 'Standard Chartered Bank',
    '232' => 'Sterling Bank',
    '100' => 'Suntrust Bank',
    '032' => 'Union Bank of Nigeria',
    '033' => 'United Bank For Africa',
    '215' => 'Unity Bank',
    '035' => 'Wema Bank',
    '057' => 'Zenith Bank',
    '999991' => 'PalmPay',
    '999992' => 'OPay',
    '999993' => 'Moniepoint MFB',
    '50515' => 'Kuda Bank',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'bank') {
        $bankCode = trim($_POST['bank_code'] ?? '');
        $accountNumber = preg_replace('/\D/', '', (string) ($_POST['account_number'] ?? ''));
        if (!isset($paystackBanks[$bankCode])) {
            flash('error', 'Choose a supported bank.');
            redirect_to('main/wallet.php');
        }
        if (strlen($accountNumber) !== 10) {
            flash('error', 'Enter a valid 10-digit account number.');
            redirect_to('main/wallet.php');
        }
        $resolved = paystack_resolve_account($accountNumber, $bankCode);
        $resolvedName = trim((string) ($resolved['data']['account_name'] ?? ''));
        if (empty($resolved['status']) || $resolvedName === '') {
            flash('error', $resolved['message'] ?? 'Paystack could not verify this bank account.');
            redirect_to('main/wallet.php');
        }
        $stmt = db()->prepare(
            'INSERT INTO user_bank_accounts (user_id, bank_name, bank_code, account_number, account_name)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $user['id'],
            $paystackBanks[$bankCode],
            $bankCode,
            $accountNumber,
            $resolvedName,
        ]);
        flash('success', 'Bank account verified and saved as ' . $resolvedName . '.');
        redirect_to('main/wallet.php');
    }

    if ($action === 'withdraw') {
        $amountKobo = kobo_from_input($_POST['amount'] ?? '0');
        $minimum = (int) setting('minimum_withdrawal_kobo', '100000');
        $bankId = (int) ($_POST['bank_account_id'] ?? 0);
        $bankCheck = db()->prepare('SELECT COUNT(*) FROM user_bank_accounts WHERE id = ? AND user_id = ?');
        $bankCheck->execute([$bankId, $user['id']]);
        if ((int) $bankCheck->fetchColumn() === 0) {
            flash('error', 'Choose a valid bank account.');
        } elseif ($amountKobo < $minimum || $amountKobo > (int) $wallet['balance_kobo']) {
            flash('error', 'Withdrawal amount is below minimum or above available balance.');
        } else {
            $reference = 'sp_wd_' . bin2hex(random_bytes(12));
            db()->beginTransaction();
            $update = db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo - ? WHERE user_id = ? AND balance_kobo >= ?');
            $update->execute([$amountKobo, $user['id'], $amountKobo]);
            
            if ($update->rowCount() === 0) {
                db()->rollBack();
                flash('error', 'Insufficient balance for this withdrawal request.');
                redirect_to('main/wallet.php');
            }

            db()->prepare('INSERT INTO withdrawals (user_id, bank_account_id, amount_kobo, reference) VALUES (?, ?, ?, ?)')->execute([$user['id'], $bankId, $amountKobo, $reference]);
            $withdrawalId = (int) db()->lastInsertId();
            record_transaction((int) $user['id'], null, 'withdrawal', $amountKobo, 'pending', $reference, 'Withdrawal requested');
            db()->commit();
            if (setting('auto_withdrawals', '0') === '1') {
                $bankStmt = db()->prepare('SELECT * FROM user_bank_accounts WHERE id = ? AND user_id = ?');
                $bankStmt->execute([$bankId, $user['id']]);
                $bank = $bankStmt->fetch();
                $recipientCode = $bank['paystack_recipient_code'] ?? null;
                if ($bank && !$recipientCode) {
                    $recipient = paystack_create_recipient($bank);
                    $recipientCode = $recipient['data']['recipient_code'] ?? null;
                    if ($recipientCode) {
                        db()->prepare('UPDATE user_bank_accounts SET paystack_recipient_code = ? WHERE id = ?')->execute([$recipientCode, $bankId]);
                    }
                }
                if ($recipientCode) {
                    $transfer = paystack_transfer($amountKobo, $recipientCode, $reference, 'SurePay automatic withdrawal');
                    $status = !empty($transfer['status']) ? 'processing' : 'failed';
                    db()->prepare('UPDATE withdrawals SET status = ?, paystack_transfer_code = ?, admin_note = ? WHERE id = ?')->execute([
                        $status,
                        $transfer['data']['transfer_code'] ?? null,
                        $transfer['message'] ?? null,
                        $withdrawalId,
                    ]);
                    if ($status === 'failed') {
                        db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$amountKobo, $user['id']]);
                        db()->prepare('UPDATE transactions SET status = "failed" WHERE reference = ?')->execute([$reference]);
                    }
                }
            }
            flash('success', 'Withdrawal request submitted.');
        }
        redirect_to('main/wallet.php');
    }
}

$banks = db()->prepare('SELECT * FROM user_bank_accounts WHERE user_id = ? ORDER BY created_at DESC');
$banks->execute([$user['id']]);
$bankAccounts = $banks->fetchAll();
$withdrawals = db()->prepare('SELECT w.*, b.bank_name, b.account_number FROM withdrawals w JOIN user_bank_accounts b ON b.id = w.bank_account_id WHERE w.user_id = ? ORDER BY w.created_at DESC');
$withdrawals->execute([$user['id']]);
$transactions = db()->prepare('SELECT * FROM transactions WHERE user_id = ? ORDER BY created_at DESC LIMIT 20');
$transactions->execute([$user['id']]);
$withdrawalRows = $withdrawals->fetchAll();
$transactionRows = $transactions->fetchAll();

page_header('Wallet');
?>
<section class="stack">
  <div class="wallet-hero">
    <div>
      <p class="muted">SurePay wallet</p>
      <h1><?= money((int) $wallet['balance_kobo']) ?></h1>
      <p>Available for withdrawal</p>
    </div>
    <div class="wallet-hero-meta">
      <span>Escrow: <?= money((int) $wallet['escrow_kobo']) ?></span>
      <span>Minimum withdrawal: <?= money((int) setting('minimum_withdrawal_kobo', '100000')) ?></span>
    </div>
  </div>

  <div class="grid compact-grid">
    <div class="mini-stat"><strong><?= count($bankAccounts) ?></strong><span>Saved banks</span></div>
    <div class="mini-stat"><strong><?= count($withdrawalRows) ?></strong><span>Withdrawals</span></div>
    <div class="mini-stat"><strong><?= count($transactionRows) ?></strong><span>Recent transactions</span></div>
  </div>

  <div class="between">
    <div>
      <h2>Bank and withdrawal</h2>
      <p class="muted">Add a bank account once, then request withdrawals from your available balance.</p>
    </div>
    <button type="button" data-modal-open="add-bank-modal">Add bank account</button>
  </div>

  <div class="modal-backdrop" id="add-bank-modal" data-modal aria-hidden="true">
    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="add-bank-title">
      <div class="between">
        <h2 id="add-bank-title">Add bank account</h2>
        <button class="icon-button" type="button" data-modal-close aria-label="Close">x</button>
      </div>
      <form class="stack" method="post">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="bank">
        <label>Bank
          <select name="bank_code" required>
            <option value="">Choose bank</option>
            <?php foreach ($paystackBanks as $code => $bankName): ?>
              <option value="<?= htmlspecialchars($code) ?>"><?= htmlspecialchars($bankName) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Account number <input name="account_number" inputmode="numeric" pattern="[0-9]{10}" maxlength="10" required></label>
        <p class="muted">SurePay will verify the account name directly with Paystack before saving.</p>
        <button>Verify and save bank</button>
      </form>
    </div>
  </div>

  <div class="wallet-grid">
    <form class="panel stack" method="post">
      <h2>Request withdrawal</h2>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="withdraw">
      <label>Bank account
        <select name="bank_account_id" required>
          <option value="">Choose saved bank</option>
          <?php foreach ($bankAccounts as $bank): ?>
            <option value="<?= $bank['id'] ?>"><?= htmlspecialchars($bank['bank_name'] . ' - ' . $bank['account_number']) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Amount (NGN) <input type="number" name="amount" min="1" step="50" required></label>
      <button <?= !$bankAccounts ? 'disabled' : '' ?>>Request withdrawal</button>
      <?php if (!$bankAccounts): ?>
        <p class="muted">Add a bank account before requesting a withdrawal.</p>
      <?php endif; ?>
    </form>

    <div class="panel stack">
      <h2>Saved bank accounts</h2>
      <?php if (!$bankAccounts): ?>
        <p class="muted">No bank account has been added yet.</p>
      <?php else: ?>
        <?php foreach ($bankAccounts as $bank): ?>
          <div class="mini-stat">
            <strong><?= htmlspecialchars($bank['bank_name']) ?></strong>
            <span><?= htmlspecialchars($bank['account_name'] . ' - ' . $bank['account_number']) ?></span>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div>

  <div class="panel">
    <h2>Recent withdrawals</h2>
    <?php if (!$withdrawalRows): ?>
      <p class="muted">No withdrawals yet.</p>
    <?php else: ?>
      <div class="table-scroll"><table><thead><tr><th>Reference</th><th>Bank</th><th>Amount</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($withdrawalRows as $withdrawal): ?>
          <tr><td><?= htmlspecialchars($withdrawal['reference']) ?></td><td><?= htmlspecialchars($withdrawal['bank_name']) ?></td><td><?= money((int) $withdrawal['amount_kobo']) ?></td><td><span class="badge"><?= htmlspecialchars($withdrawal['status']) ?></span></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>

  <div class="panel">
    <h2>Transactions</h2>
    <?php if (!$transactionRows): ?>
      <p class="muted">No wallet activity yet.</p>
    <?php else: ?>
      <div class="table-scroll"><table><thead><tr><th>Type</th><th>Amount</th><th>Status</th><th>Note</th><th>Date</th></tr></thead><tbody>
        <?php foreach ($transactionRows as $tx): ?>
          <tr><td><?= htmlspecialchars($tx['type']) ?></td><td><?= money((int) $tx['amount_kobo']) ?></td><td><span class="badge"><?= htmlspecialchars($tx['status']) ?></span></td><td><?= htmlspecialchars($tx['note'] ?? '') ?></td><td><?= htmlspecialchars($tx['created_at']) ?></td></tr>
        <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</section>
<?php page_footer(); ?>
