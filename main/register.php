<?php
require_once __DIR__ . '/../config/bootstrap.php';
require_once __DIR__ . '/../config/layout.php';
verify_csrf();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $referralCode = strtoupper(trim($_POST['referral_code'] ?? $_GET['ref'] ?? ''));
    $ip = client_ip();
    $device = device_id();

    if ($name === '' || $email === '' || strlen($password) < 6) {
        flash('error', 'Enter your name, email, and a password of at least 6 characters.');
    } elseif ($reason = registration_block_reason($email, $ip, $device)) {
        audit_registration(null, $email, $ip, $device, 'blocked', $reason);
        flash('error', $reason);
    } else {
        try {
            $role = $email === 'admin@surepay.local' ? 'admin' : 'user';
            $referrerId = null;
            if ($referralCode !== '') {
                $refStmt = db()->prepare('SELECT id FROM users WHERE referral_code = ?');
                $refStmt->execute([$referralCode]);
                $referrerId = $refStmt->fetchColumn() ?: null;
            }
            $ownCode = generate_referral_code($name);
            $stmt = db()->prepare(
                'INSERT INTO users (name, email, phone, password_hash, role, referral_code, referred_by, signup_ip, signup_device)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$name, $email, $phone, password_hash($password, PASSWORD_DEFAULT), $role, $ownCode, $referrerId, $ip, $device]);
            $newUserId = (int) db()->lastInsertId();
            $_SESSION['user_id'] = $newUserId;
            ensure_wallet($_SESSION['user_id']);
            audit_registration($newUserId, $email, $ip, $device, 'allowed');
            redirect_to('main/dashboard.php');
        } catch (PDOException $e) {
            flash('error', 'That email address is already registered.');
        }
    }
}

page_header('Create account');
?>
<section class="hero">
  <div>
    <h1>SurePay</h1>
    <p>Post paid tasks, fund them safely, approve real work, and pay workers directly to their bank accounts.</p>
    <div class="row">
      <a class="button" href="<?= app_url('main/tasks.php') ?>">Browse tasks</a>
      <a class="button secondary" href="<?= app_url('main/login.php') ?>">Login</a>
    </div>
  </div>
  <form class="panel stack" method="post">
    <input type="hidden" name="csrf" value="<?= csrf_token() ?>">
    <label>Name <input name="name" required></label>
    <label>Email <input type="email" name="email" required></label>
    <label>Phone <input name="phone"></label>
    <label>Referral code <input name="referral_code" value="<?= htmlspecialchars(strtoupper($_GET['ref'] ?? '')) ?>"></label>
    <label>Password <input type="password" name="password" minlength="6" required></label>
    <button>Create account</button>
    <p class="muted">First local admin: register with admin@surepay.local.</p>
  </form>
</section>
<?php page_footer(); ?>
