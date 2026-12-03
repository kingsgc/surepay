CREATE DATABASE IF NOT EXISTS surepay CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE surepay;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  phone VARCHAR(40) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('user','admin') NOT NULL DEFAULT 'user',
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  referral_code VARCHAR(24) NULL UNIQUE,
  referred_by INT UNSIGNED NULL,
  signup_ip VARCHAR(45) NULL,
  signup_device VARCHAR(80) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (referred_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS user_bank_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  bank_name VARCHAR(120) NOT NULL,
  bank_code VARCHAR(20) NOT NULL,
  account_number VARCHAR(30) NOT NULL,
  account_name VARCHAR(160) NOT NULL,
  paystack_recipient_code VARCHAR(80) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS wallets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  balance_kobo BIGINT NOT NULL DEFAULT 0,
  escrow_kobo BIGINT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS tasks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  poster_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NOT NULL,
  proof_required TEXT NOT NULL,
  image_path VARCHAR(255) NULL,
  video_url VARCHAR(255) NULL,
  amount_kobo BIGINT NOT NULL,
  slots INT UNSIGNED NOT NULL DEFAULT 1,
  remaining_slots INT UNSIGNED NOT NULL DEFAULT 1,
  deadline DATE NULL,
  status ENUM('pending_funding','open','in_progress','completed','cancelled') NOT NULL DEFAULT 'pending_funding',
  payment_reference VARCHAR(80) NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (poster_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS task_claims (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id INT UNSIGNED NOT NULL,
  worker_id INT UNSIGNED NOT NULL,
  status ENUM('claimed','submitted','approved','rejected','disputed') NOT NULL DEFAULT 'claimed',
  proof_text TEXT NULL,
  proof_file VARCHAR(255) NULL,
  submitted_at TIMESTAMP NULL,
  reviewed_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_worker_task (task_id, worker_id),
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
  FOREIGN KEY (worker_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  task_id INT UNSIGNED NULL,
  type ENUM('deposit','escrow','earning','commission','withdrawal','refund','adjustment','referral_bonus') NOT NULL,
  amount_kobo BIGINT NOT NULL,
  reference VARCHAR(100) NULL,
  status ENUM('pending','success','failed') NOT NULL DEFAULT 'pending',
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS withdrawals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  bank_account_id INT UNSIGNED NOT NULL,
  amount_kobo BIGINT NOT NULL,
  reference VARCHAR(100) NOT NULL UNIQUE,
  paystack_transfer_code VARCHAR(100) NULL,
  status ENUM('pending','processing','success','failed') NOT NULL DEFAULT 'pending',
  admin_note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (bank_account_id) REFERENCES user_bank_accounts(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS disputes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  claim_id INT UNSIGNED NOT NULL,
  opened_by INT UNSIGNED NOT NULL,
  reason TEXT NOT NULL,
  status ENUM('open','resolved_worker','resolved_poster','cancelled') NOT NULL DEFAULT 'open',
  admin_note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at TIMESTAMP NULL,
  FOREIGN KEY (claim_id) REFERENCES task_claims(id) ON DELETE CASCADE,
  FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS settings (
  setting_key VARCHAR(80) PRIMARY KEY,
  setting_value TEXT NULL
);

CREATE TABLE IF NOT EXISTS registration_audits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  email VARCHAR(160) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  device_id VARCHAR(80) NOT NULL,
  status ENUM('allowed','blocked') NOT NULL,
  reason VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(160) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS referral_rewards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  referrer_id INT UNSIGNED NOT NULL,
  referred_user_id INT UNSIGNED NOT NULL,
  amount_kobo BIGINT NOT NULL,
  status ENUM('pending','paid','cancelled') NOT NULL DEFAULT 'pending',
  paid_at TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_referral_reward (referrer_id, referred_user_id),
  FOREIGN KEY (referrer_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (referred_user_id) REFERENCES users(id) ON DELETE CASCADE
);

INSERT IGNORE INTO categories (name) VALUES
('Social Media'), ('Data Entry'), ('Reviews'), ('Testing'), ('Research'), ('Writing');

INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
('site_name', 'SurePay'),
('currency', 'NGN'),
('platform_commission_percent', '10'),
('minimum_withdrawal_kobo', '100000'),
('auto_withdrawals', '0'),
('max_accounts_per_ip', '2'),
('max_accounts_per_device', '1'),
('blocked_ip_addresses', ''),
('blocked_email_domains', 'mailinator.com,tempmail.com,10minutemail.com'),
('max_failed_logins_per_ip', '8'),
('referral_bonus_kobo', '50000'),
('referral_min_first_earning_kobo', '100000'),
('paystack_public_key', ''),
('paystack_secret_key', ''),
('paystack_webhook_secret', '');

INSERT IGNORE INTO users (name, email, phone, password_hash, role, status, referral_code, signup_ip, signup_device) VALUES
('SurePay Admin', 'admin@surepay.local', '08000000001', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', 'active', 'ADMIN001', '127.0.0.1', 'seed'),
('Demo User', 'user@surepay.local', '08000000002', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', 'active', 'USER001', '127.0.0.1', 'seed');

INSERT IGNORE INTO wallets (user_id)
SELECT id FROM users WHERE email IN ('admin@surepay.local', 'user@surepay.local');

ALTER TABLE users ADD COLUMN IF NOT EXISTS referral_code VARCHAR(24) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS referred_by INT UNSIGNED NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS signup_ip VARCHAR(45) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS signup_device VARCHAR(80) NULL;
ALTER TABLE transactions MODIFY type ENUM('deposit','escrow','earning','commission','withdrawal','refund','adjustment','referral_bonus') NOT NULL;
ALTER TABLE tasks ADD COLUMN IF NOT EXISTS image_path VARCHAR(255) NULL;
ALTER TABLE tasks ADD COLUMN IF NOT EXISTS video_url VARCHAR(255) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS reset_token VARCHAR(100) NULL;
ALTER TABLE users ADD COLUMN IF NOT EXISTS reset_expires TIMESTAMP NULL;
