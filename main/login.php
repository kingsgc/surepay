<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(trim($_POST['email'] ?? ''));
    $ip = client_ip();
    if ($reason = login_block_reason($ip)) {
        flash('error', $reason);
        redirect_to('main/login.php');
    }
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify((string) ($_POST['password'] ?? ''), $user['password_hash']) && $user['status'] === 'active') {
        db()->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, 1)')->execute([$email, $ip]);
        $_SESSION['user_id'] = (int) $user['id'];
        ensure_wallet((int) $user['id']);
        redirect_to($user['role'] === 'admin' ? 'admin/index.php' : 'main/dashboard.php');
    }
    db()->prepare('INSERT INTO login_attempts (email, ip_address, success) VALUES (?, ?, 0)')->execute([$email, $ip]);
    flash('error', 'Invalid login details or suspended account.');
}

page_header('Login');
?>
<form class="panel stack" method="post" style="max-width:460px;margin:auto">
  <h1>Login</h1>
  <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
  <label>Email <input type="email" name="email" required></label>
  <label>Password <input type="password" name="password" required></label>
  <button>Login</button>
  <p class="muted">No account? <a href="<?= app_url('main/register.php') ?>">Create one</a>.</p>
  <p class="muted"><a href="<?= app_url('main/forgot-password.php') ?>">Forgot your password?</a></p>
</form>
<?php page_footer(); ?>
