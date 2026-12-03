<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_member();
verify_csrf();
$categories = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $taskId = (int) ($_POST['task_id'] ?? 0);
  $action = $_POST['action'] ?? '';

  if ($action === 'cancel') {
    $stmt = db()->prepare('UPDATE tasks SET status = "cancelled" WHERE id = ? AND poster_id = ? AND status = "pending_funding"');
    $stmt->execute([$taskId, $user['id']]);
    flash('success', 'Pending task cancelled.');
    redirect_to('main/my-tasks.php');
  }
}

$stmt = db()->prepare(
  'SELECT t.*,
        c.name category,
        COUNT(tc.id) total_claims,
        SUM(tc.status = "submitted") submitted_count,
        SUM(tc.status = "approved") approved_count,
        SUM(tc.status = "disputed") disputed_count
     FROM tasks t
     LEFT JOIN categories c ON c.id = t.category_id
     LEFT JOIN task_claims tc ON tc.task_id = t.id
     WHERE t.poster_id = ?
     GROUP BY t.id
     ORDER BY t.created_at DESC'
);
$stmt->execute([$user['id']]);
$tasks = $stmt->fetchAll();

page_header('My posted tasks');
?>
<section class="stack">
  <div class="between">
    <div>
      <h1>My posted tasks</h1>
      <p class="muted">Manage funding, worker submissions, approvals, and disputes for tasks you posted.</p>
    </div>
    <button type="button" data-modal-open="post-task-modal">Create task</button>
  </div>

  <div class="modal-backdrop" id="post-task-modal" data-modal aria-hidden="true">
    <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="post-task-title">
      <div class="between">
        <h2 id="post-task-title">Create task</h2>
        <button class="icon-button" type="button" data-modal-close aria-label="Close">x</button>
      </div>
      <form class="stack" method="post" action="<?= app_url('main/post-task.php') ?>" enctype="multipart/form-data">
        <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
        <div class="grid">
          <label>Title <input name="title" required></label>
          <label>Category
            <select name="category_id">
              <option value="">General</option>
              <?php foreach ($categories as $category): ?>
                <option value="<?= $category['id'] ?>"><?= htmlspecialchars($category['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label>Pay per worker (NGN) <input type="number" name="amount" min="100" step="50" required></label>
          <label>Worker slots <input type="number" name="slots" min="1" value="1" required></label>
          <label>Deadline <input type="date" name="deadline"></label>
        </div>
        <label>Task image <input type="file" name="task_image" accept="image/jpeg,image/png,image/webp"
            required></label>
        <label>Video guide link <input type="url" name="video_url" placeholder="https://youtube.com/..."></label>
        <label>Task instructions <textarea name="description" required></textarea></label>
        <label>Proof required <textarea
            name="proof_required">Submit clear proof that the task was completed.</textarea></label>
        <button>Continue to funding</button>
      </form>
    </div>
  </div>

  <?php if (!$tasks): ?>
    <div class="panel stack">
      <h2>No posted tasks yet</h2>
      <p class="muted">When you create a task, it will appear here for funding and submission review.</p>
    </div>
  <?php endif; ?>

  <div class="stack">
    <?php foreach ($tasks as $task): ?>
      <article class="panel task-management">
        <?php if (!empty($task['image_path'])): ?>
          <img class="task-thumb" src="<?= app_url($task['image_path']) ?>" alt="<?= htmlspecialchars($task['title']) ?>">
        <?php endif; ?>
        <div class="stack">
          <div class="between">
            <div>
              <h2><?= htmlspecialchars($task['title']) ?></h2>
              <p class="muted"><?= htmlspecialchars($task['category'] ?? 'General') ?> &middot;
                <?= money((int) $task['amount_kobo']) ?> per worker</p>
            </div>
            <span class="badge"><?= htmlspecialchars($task['status']) ?></span>
          </div>
          <div class="grid compact-grid">
            <div class="mini-stat"><strong><?= (int) $task['slots'] ?></strong><span>Total slots</span></div>
            <div class="mini-stat"><strong><?= (int) $task['remaining_slots'] ?></strong><span>Open slots</span></div>
            <div class="mini-stat"><strong><?= (int) $task['submitted_count'] ?></strong><span>Submitted</span></div>
            <div class="mini-stat"><strong><?= (int) $task['approved_count'] ?></strong><span>Approved</span></div>
            <div class="mini-stat"><strong><?= (int) $task['disputed_count'] ?></strong><span>Disputed</span></div>
          </div>
          <div class="row">
            <a class="button" href="<?= app_url('main/task.php?id=' . $task['id']) ?>">Manage submissions</a>
            <?php if ($task['status'] === 'pending_funding'): ?>
              <a class="button secondary"
                href="<?= app_url('main/fund-task.php?reference=' . urlencode($task['payment_reference'])) ?>">Fund task</a>
              <form method="post">
                <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
                <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
                <button class="warning" name="action" value="cancel">Cancel</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php page_footer(); ?>