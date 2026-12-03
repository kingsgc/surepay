<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/database.php';

function app_url(string $path = ''): string
{
    return '/' . ltrim($path, '/');
}

function redirect_to(string $path): void
{
    header('Location: ' . app_url($path));
    exit;
}

function setting(string $key, string $fallback = ''): string
{
    $stmt = db()->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false || $value === null ? $fallback : (string) $value;
}

function update_setting(string $key, string $value): void
{
    $stmt = db()->prepare(
        'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
    );
    $stmt->execute([$key, $value]);
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    return $user ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        redirect_to('main/login.php');
    }
    if ($user['status'] !== 'active') {
        session_destroy();
        redirect_to('main/login.php?suspended=1');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        redirect_to('main/dashboard.php');
    }
    return $user;
}

function require_member(): array
{
    $user = require_login();
    if ($user['role'] === 'admin') {
        redirect_to('admin/index.php');
    }
    return $user;
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
            http_response_code(419);
            exit('Invalid form token.');
        }
    }
}

function money(int $kobo): string
{
    return 'NGN ' . number_format($kobo / 100, 2);
}

function kobo_from_input(string $amount): int
{
    return (int) round(((float) $amount) * 100);
}

function ensure_wallet(int $userId): void
{
    $stmt = db()->prepare('INSERT IGNORE INTO wallets (user_id) VALUES (?)');
    $stmt->execute([$userId]);
}

function wallet(int $userId): array
{
    ensure_wallet($userId);
    $stmt = db()->prepare('SELECT * FROM wallets WHERE user_id = ?');
    $stmt->execute([$userId]);
    return $stmt->fetch();
}

function record_transaction(?int $userId, ?int $taskId, string $type, int $amountKobo, string $status, ?string $reference = null, ?string $note = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO transactions (user_id, task_id, type, amount_kobo, reference, status, note)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $taskId, $type, $amountKobo, $reference, $status, $note]);
}

function client_ip(): string
{
    $candidates = [
        $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '',
        $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '',
        $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
    ];
    $ip = trim(explode(',', $candidates[0] ?: $candidates[1] ?: $candidates[2])[0]);
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
}

function device_id(): string
{
    if (empty($_COOKIE['surepay_device'])) {
        $id = bin2hex(random_bytes(24));
        setcookie('surepay_device', $id, time() + 31536000, '/', '', false, true);
        $_COOKIE['surepay_device'] = $id;
    }
    return preg_replace('/[^a-f0-9]/', '', (string) $_COOKIE['surepay_device']) ?: bin2hex(random_bytes(24));
}

function setting_list(string $key): array
{
    $raw = setting($key);
    if ($raw === '') {
        return [];
    }
    return array_values(array_filter(array_map(static fn($item) => strtolower(trim($item)), explode(',', $raw))));
}

function registration_block_reason(string $email, string $ip, string $device): ?string
{
    $domain = strtolower(substr(strrchr($email, '@') ?: '', 1));
    if (in_array(strtolower($ip), setting_list('blocked_ip_addresses'), true)) {
        return 'This network is blocked. Disable VPN/proxy access or contact support.';
    }
    if ($domain !== '' && in_array($domain, setting_list('blocked_email_domains'), true)) {
        return 'Temporary email addresses are not allowed.';
    }

    $maxIp = max(1, (int) setting('max_accounts_per_ip', '2'));
    $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE signup_ip = ?');
    $stmt->execute([$ip]);
    if ((int) $stmt->fetchColumn() >= $maxIp) {
        return 'Too many accounts have been created from this network.';
    }

    $maxDevice = max(1, (int) setting('max_accounts_per_device', '1'));
    $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE signup_device = ?');
    $stmt->execute([$device]);
    if ((int) $stmt->fetchColumn() >= $maxDevice) {
        return 'This device has already reached the account limit.';
    }

    return null;
}

function audit_registration(?int $userId, string $email, string $ip, string $device, string $status, ?string $reason = null): void
{
    $stmt = db()->prepare(
        'INSERT INTO registration_audits (user_id, email, ip_address, device_id, status, reason)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $email, $ip, $device, $status, $reason]);
}

function login_block_reason(string $ip): ?string
{
    if (in_array(strtolower($ip), setting_list('blocked_ip_addresses'), true)) {
        return 'This network is blocked.';
    }
    $maxFailures = max(1, (int) setting('max_failed_logins_per_ip', '8'));
    $stmt = db()->prepare(
        'SELECT COUNT(*) FROM login_attempts
         WHERE ip_address = ? AND success = 0 AND created_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)'
    );
    $stmt->execute([$ip]);
    if ((int) $stmt->fetchColumn() >= $maxFailures) {
        return 'Too many failed login attempts. Try again later.';
    }
    return null;
}

function generate_referral_code(string $name): string
{
    $prefix = strtoupper(substr(preg_replace('/[^a-zA-Z]/', '', $name) ?: 'SP', 0, 4));
    do {
        $code = $prefix . random_int(10000, 99999);
        $stmt = db()->prepare('SELECT COUNT(*) FROM users WHERE referral_code = ?');
        $stmt->execute([$code]);
    } while ((int) $stmt->fetchColumn() > 0);
    return $code;
}

function award_referral_bonus(int $referredUserId, int $firstEarningKobo): void
{
    $minimum = (int) setting('referral_min_first_earning_kobo', '100000');
    $bonus = (int) setting('referral_bonus_kobo', '50000');
    if ($bonus <= 0 || $firstEarningKobo < $minimum) {
        return;
    }

    $stmt = db()->prepare('SELECT referred_by FROM users WHERE id = ?');
    $stmt->execute([$referredUserId]);
    $referrerId = (int) $stmt->fetchColumn();
    if ($referrerId <= 0 || $referrerId === $referredUserId) {
        return;
    }

    $earned = db()->prepare('SELECT COUNT(*) FROM transactions WHERE user_id = ? AND type = "earning" AND status = "success"');
    $earned->execute([$referredUserId]);
    if ((int) $earned->fetchColumn() !== 1) {
        return;
    }

    try {
        db()->prepare('INSERT INTO referral_rewards (referrer_id, referred_user_id, amount_kobo, status, paid_at) VALUES (?, ?, ?, "paid", NOW())')
            ->execute([$referrerId, $referredUserId, $bonus]);
        ensure_wallet($referrerId);
        db()->prepare('UPDATE wallets SET balance_kobo = balance_kobo + ? WHERE user_id = ?')->execute([$bonus, $referrerId]);
        record_transaction($referrerId, null, 'referral_bonus', $bonus, 'success', null, 'Referral bonus paid');
    } catch (PDOException $e) {
        return;
    }
}

function flash(string $key, ?string $message = null): ?string
{
    if ($message !== null) {
        $_SESSION['flash'][$key] = $message;
        return null;
    }
    $value = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $value;
}
