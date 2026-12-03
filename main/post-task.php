<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
$user = require_member();
verify_csrf();
$categories = db()->query('SELECT * FROM categories ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $amountKobo = kobo_from_input($_POST['amount'] ?? '0');
    $slots = max(1, (int) ($_POST['slots'] ?? 1));
    $videoUrl = trim($_POST['video_url'] ?? '');
    $image = $_FILES['task_image'] ?? null;
    if ($amountKobo < 10000 || trim($_POST['title'] ?? '') === '' || trim($_POST['description'] ?? '') === '') {
        flash('error', 'Enter a title, description, and at least NGN 100 per worker.');
    } elseif (!$image || ($image['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        flash('error', 'Add a task image before continuing.');
    } elseif ($videoUrl !== '' && !filter_var($videoUrl, FILTER_VALIDATE_URL)) {
        flash('error', 'Enter a valid video guide URL or leave it blank.');
    } else {
        $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime = mime_content_type($image['tmp_name']);
        if (!isset($allowedTypes[$mime]) || (int) $image['size'] > 3 * 1024 * 1024) {
            flash('error', 'Task image must be JPG, PNG, or WEBP and not larger than 3MB.');
        } else {
            $uploadDir = dirname(__DIR__) . '/uploads/tasks';
            $dirCreated = true;
            if (!is_dir($uploadDir)) {
                $dirCreated = @mkdir($uploadDir, 0775, true);
            }
            if (!$dirCreated) {
                flash('error', 'Server error: Cannot create upload directory.');
            } else {
                $fileName = 'task_' . bin2hex(random_bytes(12)) . '.' . $allowedTypes[$mime];
                $imagePath = 'uploads/tasks/' . $fileName;
                if (!move_uploaded_file($image['tmp_name'], dirname(__DIR__) . '/' . $imagePath)) {
                    flash('error', 'Unable to save the task image. Try again.');
                } else {

                    $reference = 'sp_task_' . bin2hex(random_bytes(12));
                    $stmt = db()->prepare(
                        'INSERT INTO tasks (poster_id, category_id, title, description, proof_required, image_path, video_url, amount_kobo, slots, remaining_slots, deadline, payment_reference)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute([
                        $user['id'],
                        $_POST['category_id'] ?: null,
                        trim($_POST['title']),
                        trim($_POST['description']),
                        trim($_POST['proof_required'] ?? 'Submit clear proof that the task was completed.'),
                        $imagePath,
                        $videoUrl ?: null,
                        $amountKobo,
                        $slots,
                        $slots,
                        $_POST['deadline'] ?: null,
                        $reference,
                    ]);
                    record_transaction((int) $user['id'], (int) db()->lastInsertId(), 'deposit', $amountKobo * $slots, 'pending', $reference, 'Task funding pending');
                    redirect_to('main/fund-task.php?reference=' . $reference);
                }
            }
        }
    }
}

redirect_to('main/my-tasks.php');
