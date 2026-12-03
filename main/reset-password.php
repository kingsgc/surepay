<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
verify_csrf();

$token = $_GET['token'] ?? '';
if ($token === '') {
    flash('error', 'Invalid or missing password reset token.');
    redirect_to('main/login.php');
}

$stmt = db()->prepare('SELECT id FROM users WHERE reset_token = ? AND reset_expires > NOW()');
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    flash('error', 'This password reset link is invalid or has expired.');
    redirect_to('main/forgot-password.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    if (strlen($password) < 6) {
        flash('error', 'Password must be at least 6 characters long.');
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        db()->prepare('UPDATE users SET password_hash = ?, reset_token = NULL, reset_expires = NULL WHERE id = ?')->execute([$hash, $user['id']]);
        flash('success', 'Your password has been successfully updated. You may now login.');
        redirect_to('main/login.php');
    }
}

page_header('Reset Password');
?>
<section class="hero">
  <div>
    <h1>New Password</h1>
    <p>Enter your new password below.</p>
  </div>
  <form class="panel stack" method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <label>New Password <input type="password" name="password" minlength="6" required></label>
    <button>Reset Password</button>
  </form>
</section>
<?php page_footer(); ?>
