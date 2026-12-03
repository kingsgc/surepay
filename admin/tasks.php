<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
require_admin();
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $taskId = (int) ($_POST['task_id'] ?? 0);
    $status = $_POST['status'] ?? '';
    if (in_array($status, ['open','completed','cancelled'], true)) {
        db()->prepare('UPDATE tasks SET status = ? WHERE id = ?')->execute([$status, $taskId]);
        flash('success', 'Task status updated.');
    }
    redirect_to('admin/tasks.php');
}

$tasks = db()->query(
    'SELECT t.*, u.name poster, c.name category
     FROM tasks t
     JOIN users u ON u.id = t.poster_id
     LEFT JOIN categories c ON c.id = t.category_id
     ORDER BY t.created_at DESC'
)->fetchAll();

admin_header('Admin tasks', 'admin/tasks.php');
?>
<section class="panel">
  <h1>Tasks</h1>
  <div class="table-scroll"><table><thead><tr><th>Task</th><th>Poster</th><th>Amount</th><th>Slots</th><th>Status</th><th>Action</th></tr></thead><tbody>
    <?php foreach ($tasks as $task): ?>
      <tr>
        <td><?= htmlspecialchars($task['title']) ?><br><span class="muted"><?= htmlspecialchars($task['category'] ?? 'General') ?></span></td>
        <td><?= htmlspecialchars($task['poster']) ?></td>
        <td><?= money((int) $task['amount_kobo']) ?></td>
        <td><?= (int) $task['remaining_slots'] ?> / <?= (int) $task['slots'] ?></td>
        <td><?= htmlspecialchars($task['status']) ?></td>
        <td>
          <form method="post" class="row">
            <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
            <input type="hidden" name="task_id" value="<?= $task['id'] ?>">
            <select name="status"><option>open</option><option>completed</option><option>cancelled</option></select>
            <button>Update</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody></table></div>
</section>
<?php admin_footer(); ?>
