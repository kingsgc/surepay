<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    if ($email === '') {
        flash('error', 'Please enter your email address.');
    } else {
        $stmt = db()->prepare('SELECT id FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();
        if ($user) {
            $token = bin2hex(random_bytes(32));
            db()->prepare('UPDATE users SET reset_token = ?, reset_expires = DATE_ADD(NOW(), INTERVAL 1 HOUR) WHERE id = ?')->execute([$token, $user['id']]);
            $resetLink = 'http://' . $_SERVER['HTTP_HOST'] . app_url('main/reset-password.php?token=' . $token);
            // In a real application, send this link via email.
            // For now, we will just display it in a flash message for testing purposes.
            flash('success', 'Password reset link generated (for dev only): <a href="'.htmlspecialchars($resetLink).'">Reset Password</a>');
        } else {
            flash('success', 'If that email exists in our system, a password reset link has been sent.');
        }
        redirect_to('main/forgot-password.php');
    }
}

page_header('Forgot Password');
?>
<section class="hero">
  <div>
    <h1>Reset Password</h1>
    <p>Enter your email to receive a password reset link.</p>
  </div>
  <form class="panel stack" method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <label>Email <input type="email" name="email" required></label>
    <button>Send Reset Link</button>
    <p class="muted">Remembered your password? <a href="<?= app_url('main/login.php') ?>">Login</a></p>
  </form>
</section>
<?php page_footer(); ?>
