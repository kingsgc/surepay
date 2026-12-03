<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_member();
verify_csrf();

$id = (int) ($_GET['id'] ?? 0);
$stmt = db()->prepare(
    'SELECT t.*, u.name poster, c.name category
     FROM tasks t
     JOIN users u ON u.id = t.poster_id
     LEFT JOIN categories c ON c.id = t.category_id
     WHERE t.id = ?'
);
$stmt->execute([$id]);
$task = $stmt->fetch();
if (!$task) {
    flash('error', 'Task not found.');
    redirect_to('main/tasks.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'claim' && (int) $task['poster_id'] !== (int) $user['id'] && $task['status'] === 'open' && (int) $task['remaining_slots'] > 0) {
        try {
            db()->beginTransaction();
            db()->prepare('INSERT INTO task_claims (task_id, worker_id) VALUES (?, ?)')->execute([$task['id'], $user['id']]);
            db()->prepare('UPDATE tasks SET remaining_slots = remaining_slots - 1, status = IF(remaining_slots - 1 = 0, "in_progress", "open") WHERE id = ?')->execute([$task['id']]);
            db()->commit();
            flash('success', 'Task claimed. Submit proof when complete.');
        } catch (PDOException $e) {
            db()->rollBack();
            flash('error', 'You have already claimed this task.');
        }
        redirect_to('main/task.php?id=' . $task['id']);
    }

    if ($action === 'submit') {
        $claimId = (int) ($_POST['claim_id'] ?? 0);
        $proof = trim($_POST['proof_text'] ?? '');
        $stmt = db()->prepare('UPDATE task_claims SET proof_text = ?, status = "submitted", submitted_at = NOW() WHERE id = ? AND worker_id = ?');
        $stmt->execute([$proof, $claimId, $user['id']]);
        flash('success', 'Proof submitted for poster review.');
        redirect_to('main/task.php?id=' . $task['id']);
    }

    if (($action === 'approve' || $action === 'reject') && (int) $task['poster_id'] === (int) $user['id']) {
        $claimId = (int) ($_POST['claim_id'] ?? 0);
        if ($action === 'approve') {
            $claimStmt = db()->prepare('SELECT * FROM task_claims WHERE id = ? AND task_id = ? AND status = "submitted"');
            $claimStmt->execute([$claimId, $task['id']]);
            $claim = $claimStmt->fetch();
            if ($claim) {
                $commissionPercent = (float) setting('platform_commission_percent', '10');
                $gross = (int) $task['amount_kobo'];
                $commission = (int) round($gross * ($commissionPercent / 100));
                $net = $gross - $commission;
                db()->beginTransaction();
                db()->prepare('UPDATE task_claims SET status = "approved", reviewed_at = NOW() WHERE id = ?')->execute([$claimId]);
                db()->prepare('UPDATE wallets SET escrow_kobo = GREATEST(escrow_kobo - ?, 0) WHERE user_id = ?')->execute([$gross, $task['poster_id']]);
                ensure_wallet((int) $claim['worker_id']);
                db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$net, $claim['worker_id']]);
                record_transaction((int) $claim['worker_id'], (int) $task['id'], 'earning', $net, 'success', null, 'Task approved');
                record_transaction(null, (int) $task['id'], 'commission', $commission, 'success', null, 'SurePay commission');
                award_referral_bonus((int) $claim['worker_id'], $net);
                
                $pendingClaimsStmt = db()->prepare('SELECT COUNT(*) FROM task_claims WHERE task_id = ? AND status IN ("claimed", "submitted", "disputed")');
                $pendingClaimsStmt->execute([$task['id']]);
                if ((int) $pendingClaimsStmt->fetchColumn() === 0) {
                    $slotsStmt = db()->prepare('SELECT remaining_slots FROM tasks WHERE id = ?');
                    $slotsStmt->execute([$task['id']]);
                    if ((int) $slotsStmt->fetchColumn() === 0) {
                        db()->prepare('UPDATE tasks SET status = "completed" WHERE id = ?')->execute([$task['id']]);
                    }
                }

                db()->commit();
                flash('success', 'Submission approved and worker wallet credited.');
            }
        } else {
            db()->beginTransaction();
            db()->prepare('UPDATE task_claims SET status = "rejected", reviewed_at = NOW() WHERE id = ? AND task_id = ?')->execute([$claimId, $task['id']]);
            db()->prepare('UPDATE tasks SET remaining_slots = remaining_slots + 1, status = "open" WHERE id = ?')->execute([$task['id']]);
            db()->commit();
            flash('success', 'Submission rejected and slot returned to task.');
        }
        redirect_to('main/task.php?id=' . $task['id']);
    }

    if ($action === 'dispute') {
        $claimId = (int) ($_POST['claim_id'] ?? 0);
        $reason = trim($_POST['reason'] ?? '');
        if ($reason !== '') {
            db()->prepare('INSERT INTO disputes (claim_id, opened_by, reason) VALUES (?, ?, ?)')->execute([$claimId, $user['id'], $reason]);
            db()->prepare('UPDATE task_claims SET status = "disputed" WHERE id = ?')->execute([$claimId]);
            flash('success', 'Dispute opened for admin review.');
        }
        redirect_to('main/task.php?id=' . $task['id']);
    }

    if ($action === 'cancel' && (int) $task['poster_id'] === (int) $user['id'] && in_array($task['status'], ['open', 'in_progress'], true)) {
        $slotsToRefund = (int) $task['remaining_slots'];
        if ($slotsToRefund > 0) {
            $refundAmount = $slotsToRefund * (int) $task['amount_kobo'];
            db()->beginTransaction();
            db()->prepare('UPDATE tasks SET remaining_slots = 0, status = "cancelled" WHERE id = ?')->execute([$task['id']]);
            db()->prepare('UPDATE wallets SET escrow_kobo = escrow_kobo - ?, balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$refundAmount, $refundAmount, $user['id']]);
            record_transaction((int) $user['id'], (int) $task['id'], 'refund', $refundAmount, 'success', null, 'Task slots cancelled');
            
            $pendingClaimsStmt = db()->prepare('SELECT COUNT(*) FROM task_claims WHERE task_id = ? AND status IN ("claimed", "submitted", "disputed")');
            $pendingClaimsStmt->execute([$task['id']]);
            if ((int) $pendingClaimsStmt->fetchColumn() > 0) {
                db()->prepare('UPDATE tasks SET status = "in_progress" WHERE id = ?')->execute([$task['id']]);
                flash('success', "Unclaimed slots cancelled and refunded. Task remains open for active claims.");
            } else {
                flash('success', "Task cancelled and unclaimed slots refunded.");
            }
            db()->commit();
        } else {
            flash('error', "No slots available to cancel.");
        }
        redirect_to('main/task.php?id=' . $task['id']);
    }
}

$claimsStmt = db()->prepare('SELECT tc.*, u.name worker FROM task_claims tc JOIN users u ON u.id = tc.worker_id WHERE tc.task_id = ? ORDER BY tc.created_at DESC');
$claimsStmt->execute([$task['id']]);
$claims = $claimsStmt->fetchAll();
$myClaim = null;
foreach ($claims as $claim) {
    if ((int) $claim['worker_id'] === (int) $user['id']) {
        $myClaim = $claim;
    }
}

page_header($task['title']);
?>
<section class="stack">
  <article class="panel stack">
    <?php if (!empty($task['image_path'])): ?>
      <img class="task-hero-image" src="<?= app_url($task['image_path']) ?>" alt="<?= htmlspecialchars($task['title']) ?>">
    <?php endif; ?>
    <div class="between"><h1><?= htmlspecialchars($task['title']) ?></h1><span class="badge"><?= htmlspecialchars($task['status']) ?></span></div>
    <p class="muted">Posted by <?= htmlspecialchars($task['poster']) ?> · <?= htmlspecialchars($task['category'] ?? 'General') ?> · <?= money((int) $task['amount_kobo']) ?> per worker</p>
    <p><?= nl2br(htmlspecialchars($task['description'])) ?></p>
    <?php if (!empty($task['video_url'])): ?>
      <a class="button secondary fit" href="<?= htmlspecialchars($task['video_url']) ?>" target="_blank" rel="noopener">Watch guide</a>
    <?php endif; ?>
    <h3>Proof required</h3>
    <p><?= nl2br(htmlspecialchars($task['proof_required'])) ?></p>
    <?php if ((int) $task['poster_id'] !== (int) $user['id'] && !$myClaim && $task['status'] === 'open'): ?>
      <form method="post"><input type="hidden" name="csrf" value="<?= csrf_token() ?>"><input type="hidden" name="action" value="claim"><button>Claim task</button></form>
    <?php endif; ?>
    <?php if ((int) $task['poster_id'] === (int) $user['id'] && (int) $task['remaining_slots'] > 0 && in_array($task['status'], ['open', 'in_progress'], true)): ?>
      <form method="post" style="margin-top: 1rem;" onsubmit="return confirm('Cancel unclaimed slots and refund escrow?');">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <input type="hidden" name="action" value="cancel">
        <button class="warning fit">Cancel unclaimed slots</button>
      </form>
    <?php endif; ?>
  </article>

  <?php if ($myClaim && in_array($myClaim['status'], ['claimed','rejected'], true)): ?>
    <form class="panel stack" method="post">
      <h2>Submit proof</h2>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="submit">
      <input type="hidden" name="claim_id" value="<?= $myClaim['id'] ?>">
      <label>Proof text, link, or details <textarea name="proof_text" required><?= htmlspecialchars($myClaim['proof_text'] ?? '') ?></textarea></label>
      <button>Submit proof</button>
    </form>
  <?php endif; ?>

  <?php if ((int) $task['poster_id'] === (int) $user['id']): ?>
    <div class="panel stack">
      <h2>Worker submissions</h2>
      <div class="grid">
        <?php foreach ($claims as $claim): ?>
          <div class="card stack">
            <div class="between"><strong><?= htmlspecialchars($claim['worker']) ?></strong><span class="badge"><?= htmlspecialchars($claim['status']) ?></span></div>
            <p><?= nl2br(htmlspecialchars($claim['proof_text'] ?? 'No proof submitted yet.')) ?></p>
            <?php if ($claim['status'] === 'submitted'): ?>
              <form class="row" method="post">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="claim_id" value="<?= $claim['id'] ?>">
                <button name="action" value="approve">Approve and pay</button>
                <button class="warning" name="action" value="reject">Reject</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($myClaim && in_array($myClaim['status'], ['rejected','submitted'], true)): ?>
    <form class="panel stack" method="post">
      <h2>Open dispute</h2>
      <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
      <input type="hidden" name="action" value="dispute">
      <input type="hidden" name="claim_id" value="<?= $myClaim['id'] ?>">
      <label>Reason <textarea name="reason" required></textarea></label>
      <button class="warning">Send to admin</button>
    </form>
  <?php endif; ?>
</section>
<?php page_footer(); ?>
