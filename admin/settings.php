<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ([
        'paystack_public_key',
        'paystack_secret_key',
        'paystack_webhook_secret',
        'platform_commission_percent',
        'auto_withdrawals',
        'max_accounts_per_ip',
        'max_accounts_per_device',
        'blocked_ip_addresses',
        'blocked_email_domains',
        'max_failed_logins_per_ip',
    ] as $key) {
        update_setting($key, trim($_POST[$key] ?? ''));
    }
    foreach (['minimum_withdrawal_kobo' => 'minimum_withdrawal_ngn', 'referral_bonus_kobo' => 'referral_bonus_ngn', 'referral_min_first_earning_kobo' => 'referral_min_first_earning_ngn'] as $koboKey => $ngnField) {
        if (isset($_POST[$ngnField]) && $_POST[$ngnField] !== '') {
            update_setting($koboKey, (string) kobo_from_input($_POST[$ngnField]));
        }
    }
    flash('success', 'Settings saved.');
    redirect_to('admin/settings.php');
}

admin_header('Payment settings', 'admin/settings.php');
?>
<form class="panel stack" method="post">
  <h1>Payment settings</h1>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Paystack public key <input name="paystack_public_key" value="<?= htmlspecialchars(setting('paystack_public_key')) ?>"></label>
  <label>Paystack secret key <input name="paystack_secret_key" value="<?= htmlspecialchars(setting('paystack_secret_key')) ?>"></label>
  <label>Paystack webhook secret/signature key <input name="paystack_webhook_secret" value="<?= htmlspecialchars(setting('paystack_webhook_secret')) ?>"></label>
  <h2>Platform economics</h2>
  <div class="grid">
    <label>Platform commission percent <input type="number" min="0" max="80" step="0.1" name="platform_commission_percent" value="<?= htmlspecialchars(setting('platform_commission_percent', '10')) ?>"></label>
    <label>Minimum withdrawal (NGN) <input type="number" name="minimum_withdrawal_ngn" value="<?= htmlspecialchars((int)setting('minimum_withdrawal_kobo', '100000') / 100) ?>"></label>
    <label>Auto withdrawals
      <select name="auto_withdrawals">
        <option value="0" <?= setting('auto_withdrawals') === '0' ? 'selected' : '' ?>>Manual approval</option>
        <option value="1" <?= setting('auto_withdrawals') === '1' ? 'selected' : '' ?>>Automatic after request</option>
      </select>
    </label>
  </div>
  <h2>Security restrictions</h2>
  <div class="grid">
    <label>Max accounts per IP <input type="number" min="1" name="max_accounts_per_ip" value="<?= htmlspecialchars(setting('max_accounts_per_ip', '2')) ?>"></label>
    <label>Max accounts per device <input type="number" min="1" name="max_accounts_per_device" value="<?= htmlspecialchars(setting('max_accounts_per_device', '1')) ?>"></label>
    <label>Max failed logins per IP / 15 min <input type="number" min="1" name="max_failed_logins_per_ip" value="<?= htmlspecialchars(setting('max_failed_logins_per_ip', '8')) ?>"></label>
  </div>
  <label>Blocked IP addresses / VPN networks <textarea name="blocked_ip_addresses" placeholder="One or comma-separated IPs"><?= htmlspecialchars(setting('blocked_ip_addresses')) ?></textarea></label>
  <label>Blocked email domains <textarea name="blocked_email_domains" placeholder="mailinator.com,tempmail.com"><?= htmlspecialchars(setting('blocked_email_domains')) ?></textarea></label>

  <h2>Referral program</h2>
  <div class="grid">
    <label>Referral bonus (NGN) <input type="number" min="0" name="referral_bonus_ngn" value="<?= htmlspecialchars((int)setting('referral_bonus_kobo', '50000') / 100) ?>"></label>
    <label>Minimum first earning (NGN) <input type="number" min="0" name="referral_min_first_earning_ngn" value="<?= htmlspecialchars((int)setting('referral_min_first_earning_kobo', '100000') / 100) ?>"></label>
  </div>
  <p class="muted">Use webhook URL: http://your-domain/main/paystack-webhook.php</p>
  <button>Save settings</button>
</form>
<?php admin_footer(); ?>
