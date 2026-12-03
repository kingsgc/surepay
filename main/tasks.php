<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_member();
$tasks = db()->query(
    'SELECT t.*, u.name poster, c.name category
     FROM tasks t
     JOIN users u ON u.id = t.poster_id
     LEFT JOIN categories c ON c.id = t.category_id
     WHERE t.status = "open"
     ORDER BY t.created_at DESC'
)->fetchAll();

page_header('Tasks');
?>
<section class="stack">
  <div class="between">
    <h1>Available tasks</h1>
    <a class="button" href="<?= app_url('main/post-task.php') ?>">Post task</a>
  </div>
  <div class="grid">
    <?php foreach ($tasks as $task): ?>
      <article class="card stack">
        <?php if (!empty($task['image_path'])): ?>
          <img class="task-thumb" src="<?= app_url($task['image_path']) ?>" alt="<?= htmlspecialchars($task['title']) ?>">
        <?php endif; ?>
        <div class="between"><strong><?= htmlspecialchars($task['title']) ?></strong><span class="badge"><?= htmlspecialchars($task['category'] ?? 'General') ?></span></div>
        <p class="muted"><?= htmlspecialchars(substr($task['description'], 0, 180)) ?></p>
        <p>By <?= htmlspecialchars($task['poster']) ?> · <?= (int) $task['remaining_slots'] ?> slot(s) left</p>
        <div class="between"><strong><?= money((int) $task['amount_kobo']) ?></strong><a href="<?= app_url('main/task.php?id=' . $task['id']) ?>">Open</a></div>
      </article>
    <?php endforeach; ?>
  </div>
</section>
<?php page_footer(); ?>
