<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $disputeId = (int) ($_POST['dispute_id'] ?? 0);
    $resolution = $_POST['resolution'] ?? '';
    $stmt = db()->prepare(
        'SELECT d.*, tc.task_id, tc.worker_id, t.poster_id, t.amount_kobo
         FROM disputes d
         JOIN task_claims tc ON tc.id = d.claim_id
         JOIN tasks t ON t.id = tc.task_id
         WHERE d.id = ? AND d.status = "open"'
    );
    $stmt->execute([$disputeId]);
    $dispute = $stmt->fetch();
    if ($dispute && in_array($resolution, ['resolved_worker','resolved_poster','cancelled'], true)) {
        db()->beginTransaction();
        db()->prepare('UPDATE disputes SET status = ?, admin_note = ?, resolved_at = NOW() WHERE id = ?')->execute([$resolution, trim($_POST['admin_note'] ?? ''), $disputeId]);
        if ($resolution === 'resolved_worker') {
            $commissionPercent = (float) setting('platform_commission_percent', '10');
            $gross = (int) $dispute['amount_kobo'];
            $commission = (int) round($gross * ($commissionPercent / 100));
            $net = $gross - $commission;
            db()->prepare('UPDATE task_claims SET status = "approved", reviewed_at = NOW() WHERE id = ?')->execute([$dispute['claim_id']]);
            db()->prepare('UPDATE wallets SET escrow_kobo = GREATEST(escrow_kobo - ?, 0) WHERE user_id = ?')->execute([$gross, $dispute['poster_id']]);
            ensure_wallet((int) $dispute['worker_id']);
            db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$net, $dispute['worker_id']]);
            record_transaction((int) $dispute['worker_id'], (int) $dispute['task_id'], 'earning', $net, 'success', null, 'Dispute resolved for worker');
            record_transaction(null, (int) $dispute['task_id'], 'commission', $commission, 'success', null, 'SurePay commission');
            award_referral_bonus((int) $dispute['worker_id'], $net);
        }
        if ($resolution === 'resolved_poster') {
            db()->prepare('UPDATE task_claims SET status = "rejected", reviewed_at = NOW() WHERE id = ?')->execute([$dispute['claim_id']]);
        }
        db()->commit();
        flash('success', 'Dispute resolved.');
    }
    redirect_to('admin/disputes.php');
}

$disputes = db()->query(
    'SELECT d.*, t.title, opener.name opened_by_name, worker.name worker_name, poster.name poster_name
     FROM disputes d
     JOIN task_claims tc ON tc.id = d.claim_id
     JOIN tasks t ON t.id = tc.task_id
     JOIN users opener ON opener.id = d.opened_by
     JOIN users worker ON worker.id = tc.worker_id
     JOIN users poster ON poster.id = t.poster_id
     ORDER BY d.created_at DESC'
)->fetchAll();

admin_header('Disputes', 'admin/disputes.php');
?>
<section class="panel">
  <h1>Disputes</h1>
  <div class="table-scroll"><table><thead><tr><th>Task</th><th>People</th><th>Reason</th><th>Status</th><th>Resolve</th></tr></thead><tbody>
    <?php foreach ($disputes as $d): ?>
      <tr>
        <td><?= htmlspecialchars($d['title']) ?></td>
        <td>Poster: <?= htmlspecialchars($d['poster_name']) ?><br>Worker: <?= htmlspecialchars($d['worker_name']) ?><br>Opened by: <?= htmlspecialchars($d['opened_by_name']) ?></td>
        <td><?= nl2br(htmlspecialchars($d['reason'])) ?></td>
        <td><?= htmlspecialchars($d['status']) ?></td>
        <td>
          <?php if ($d['status'] === 'open'): ?>
            <form class="stack" method="post">
              <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
              <input type="hidden" name="dispute_id" value="<?= $d['id'] ?>">
              <select name="resolution"><option value="resolved_worker">Pay worker</option><option value="resolved_poster">Reject worker</option><option value="cancelled">Cancel dispute</option></select>
              <input name="admin_note" placeholder="Admin note">
              <button>Resolve</button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php admin_footer(); ?>
