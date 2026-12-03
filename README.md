# SurePay

A PHP/MySQL-based task marketplace platform that enables users to post paid tasks, fund them through Paystack, and pay workers to their bank accounts.

## Project Overview

SurePay is a web application built with PHP and MySQL that facilitates a task marketplace where task posters can post paid tasks, fund them securely through Paystack payment processing, and approve/pay workers upon task completion. The platform is designed to be mobile-first with a responsive hamburger navigation menu for small screens.

## Key Features

- **Task Posting**: Users can post paid tasks with descriptions, images, and optional video guides
- **Paystack Integration**: Secure payment processing via Paystack for task funding
- **Worker Submissions**: Workers can submit task completions for approval
- **Wallet System**: Workers have digital wallets that track earnings and enable withdrawals
- **Bank Transfers**: Admin can process withdrawals to worker bank accounts via Paystack Transfers
- **Account Security**: Configurable IP restrictions, device cookie tracking, and failed login attempts
- **Referral Program**: Users can earn bonuses by referring new workers to the platform
- **Admin Dashboard**: Full administrative controls for account management and security

## Technology Stack

- **Backend**: PHP with MySQL database
- **Payment Processor**: Paystack API
- **Frontend**: HTML5, CSS3, JavaScript (with vanilla JS or jQuery)
- **Responsive Design**: Mobile-first approach with hamburger navigation
- **Email**: For notifications and verification requests

## Getting Started

1. Server Requirements:
   - Apache2 or Nginx web server
   - MySQL 5.7+ or MariaDB
   - PHP 7.4+ with extensions: mysqli, pdo, openssl

2. Installation:
   ```bash
   # 1. Start XAMPP/MAMP/WAMP
   # 2. Import database/schema.sql into MySQL
   # 3. Place files in your web root
   # 4. Configure Paystack keys in admin settings
   ```

3. Access the application:
   ```bash
   open http://localhost/
   ```

4. Default seeded accounts:
   - Admin: `admin@surepay.local` / `password`
   - User: `user@surepay.local` / `password`

## Payment Workflow

1. **Task Posting**: User posts a task with description and optional media
2. **Funding**: Task poster funds the task escrow via Paystack
3. **Worker Submission**: Worker completes task and submits for approval
4. **Verification**: Paystack webhook confirms successful deposit
5. **Approval**: Admin reviews and approves task submission
6. **Payment**: Worker's wallet credits, admin processes bank transfer

## Security Controls

### IP Restrictions
- Maximum accounts per IP address
- Maximum accounts per device cookie
- Blocked IP addresses for VPN/proxy or abusive networks

### Login Protection
- Blocked temporary email domains
- Maximum failed logins per IP within 15 minutes

### Admin Review
- Registration audits review
- Recent login attempts monitoring
- Referral reward tracking

## Referral Program

Every user receives a unique referral code and link. When a referred worker receives their first qualifying approved task earnings, the referrer receives a configured bonus in their SurePay wallet.

## Directory Structure

```
admin/           # Admin panel PHP files
config/          # Configuration files (database, Paystack settings)
database/        # SQL schema and migrations
main/            # Main user-facing PHP files
uploads/         # Task images and media files
```

## Screens

### Admin Panel
- User management, task management, payment settings, security controls

### User Dashboard
- Task listings, wallet balance, referral tracking, withdrawal requests

## License

Proprietary - All rights reserved

## Contact

For support, please visit the project repository or contact the development team.
