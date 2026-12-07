<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/auth.php';
session_unset();
session_destroy();
session_start();
$_SESSION['flash_success'] = 'You have been logged out.';
redirect('/login.php');
