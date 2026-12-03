# SurePay

SurePay is a PHP/MySQL task marketplace for posting paid tasks, funding them through Paystack, approving worker submissions, and paying workers to bank accounts.

The interface is mobile-first and uses a hamburger navigation menu on small screens.

## Setup

1. Start Apache and MySQL in XAMPP.
2. Import `database/schema.sql` into MySQL.
3. Open `http://localhost/`.
4. Register the first admin account with `admin@surepay.local`.
5. Go to Admin > Payment settings and add Paystack keys.
6. Configure the Paystack webhook URL as `http://your-domain/main/paystack-webhook.php`.

Seeded accounts:

- Admin: `admin@surepay.local` / `password`
- User: `user@surepay.local` / `password`

## Payment Flow

- Task posters fund task escrow through Paystack.
- Every task post requires an image. Posters can optionally add a video guide link.
- Paystack webhooks confirm successful deposits.
- Approved task submissions credit worker wallets after platform commission.
- Workers add bank details and request withdrawals.
- Users choose their bank from a supported-bank list. SurePay verifies the account number with Paystack and saves the returned account name.
- Admin processes withdrawals through Paystack Transfers.

## Security Controls

Admin can configure account-abuse restrictions from Admin > Payment settings:

- Maximum accounts per IP address.
- Maximum accounts per device cookie.
- Blocked IP addresses for VPN/proxy or abusive networks.
- Blocked temporary email domains.
- Maximum failed logins per IP within 15 minutes.

Admin can review registration audits, recent login attempts, and referral rewards from Admin > Security.

## Referral Program

Every user gets a referral code and referral link on the dashboard. When a referred worker receives their first qualifying approved task earning, the referrer receives the configured bonus in their SurePay wallet.
