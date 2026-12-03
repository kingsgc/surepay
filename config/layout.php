<?php
declare(strict_types=1);

function page_header(string $title): void
{
    $user = current_user();
    $site = htmlspecialchars(setting('site_name', 'SurePay'), ENT_QUOTES, 'UTF-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . htmlspecialchars($title) . ' - ' . $site . '</title>';
    echo '<link rel="stylesheet" href="' . app_url('main/assets/style.css') . '">';
    echo '</head><body><header class="topbar">';
    $homePath = $user && $user['role'] === 'admin' ? 'admin/index.php' : 'main/dashboard.php';
    echo '<a class="brand" href="' . app_url($homePath) . '"><span class="brand-mark">S</span><span>' . $site . '</span></a>';
    echo '<button class="hamburger" type="button" aria-label="Open navigation" aria-controls="primary-nav" aria-expanded="false"><span></span><span></span><span></span></button>';
    echo '<nav class="nav-menu" id="primary-nav" data-nav-menu>';
    if ($user) {
        if ($user['role'] === 'admin') {
            echo '<a href="' . app_url('admin/index.php') . '">Dashboard</a>';
            echo '<a href="' . app_url('admin/users.php') . '">Users</a>';
            echo '<a href="' . app_url('admin/tasks.php') . '">Tasks</a>';
            echo '<a href="' . app_url('admin/withdrawals.php') . '">Withdrawals</a>';
            echo '<a href="' . app_url('admin/disputes.php') . '">Disputes</a>';
            echo '<a href="' . app_url('admin/security.php') . '">Security</a>';
            echo '<a href="' . app_url('admin/settings.php') . '">Settings</a>';
        } else {
            echo '<a href="' . app_url('main/dashboard.php') . '">Dashboard</a>';
            echo '<a href="' . app_url('main/tasks.php') . '">Tasks</a>';
            echo '<a href="' . app_url('main/my-tasks.php') . '">My Posts</a>';
            echo '<a href="' . app_url('main/wallet.php') . '">Wallet</a>';
        }
        echo '<a href="' . app_url('main/logout.php') . '">Logout</a>';
    } else {
        echo '<a href="' . app_url('main/login.php') . '">Login</a>';
        echo '<a href="' . app_url('main/register.php') . '">Register</a>';
    }
    echo '</nav></header><main class="page">';
    if ($message = flash('success')) {
        echo '<div class="alert success">' . htmlspecialchars($message) . '</div>';
    }
    if ($message = flash('error')) {
        echo '<div class="alert error">' . htmlspecialchars($message) . '</div>';
    }
}

function page_footer(): void
{
    echo '</main><script src="' . app_url('main/assets/navigation.js') . '"></script></body></html>';
}

function admin_header(string $title, string $activePath = ''): void
{
    page_header($title);
    echo '<div class="admin-content">';
}

function admin_footer(): void
{
    echo '</div>';
    page_footer();
}
