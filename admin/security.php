<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_admin();

$audits = db()->query(
    'SELECT * FROM registration_audits ORDER BY created_at DESC LIMIT 80'
)->fetchAll();
$attempts = db()->query(
    'SELECT email, ip_address, success, created_at FROM login_attempts ORDER BY created_at DESC LIMIT 80'
)->fetchAll();
$rewards = db()->query(
    'SELECT rr.*, referrer.name referrer_name, referred.name referred_name
     FROM referral_rewards rr
     JOIN users referrer ON referrer.id = rr.referrer_id
     JOIN users referred ON referred.id = rr.referred_user_id
     ORDER BY rr.created_at DESC LIMIT 80'
)->fetchAll();

admin_header('Security', 'admin/security.php');
?>
<section class="stack">
  <h1>Security and referrals</h1>
  <details class="panel" open>
    <summary><h2>Registration audits</h2></summary>
    <div class="table-scroll"><table><thead><tr><th>Email</th><th>IP</th><th>Device</th><th>Status</th><th>Reason</th><th>Date</th></tr></thead><tbody>
      <?php foreach ($audits as $audit): ?>
        <tr>
          <td><?= htmlspecialchars($audit['email']) ?></td>
          <td><?= htmlspecialchars($audit['ip_address']) ?></td>
          <td><?= htmlspecialchars(substr($audit['device_id'], 0, 16)) ?></td>
          <td><?= htmlspecialchars($audit['status']) ?></td>
          <td><?= htmlspecialchars($audit['reason'] ?? '') ?></td>
          <td><?= htmlspecialchars($audit['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </details>

  <details class="panel">
    <summary><h2>Recent login attempts</h2></summary>
    <div class="table-scroll"><table><thead><tr><th>Email</th><th>IP</th><th>Result</th><th>Date</th></tr></thead><tbody>
      <?php foreach ($attempts as $attempt): ?>
        <tr>
          <td><?= htmlspecialchars($attempt['email']) ?></td>
          <td><?= htmlspecialchars($attempt['ip_address']) ?></td>
          <td><?= $attempt['success'] ? 'success' : 'failed' ?></td>
          <td><?= htmlspecialchars($attempt['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </details>

  <details class="panel">
    <summary><h2>Referral rewards</h2></summary>
    <div class="table-scroll"><table><thead><tr><th>Referrer</th><th>Referred user</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead><tbody>
      <?php foreach ($rewards as $reward): ?>
        <tr>
          <td><?= htmlspecialchars($reward['referrer_name']) ?></td>
          <td><?= htmlspecialchars($reward['referred_name']) ?></td>
          <td><?= money((int) $reward['amount_kobo']) ?></td>
          <td><?= htmlspecialchars($reward['status']) ?></td>
          <td><?= htmlspecialchars($reward['created_at']) ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody></table></div>
  </details>
</section>
<?php admin_footer(); ?>
