<?php
require_once __DIR__ . '/config/bootstrap.php';

$user = current_user();
redirect_to($user ? 'main/dashboard.php' : 'main/register.php');
