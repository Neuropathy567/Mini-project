<?php
declare(strict_types=1);
require_once __DIR__ . '/db_connect.php';
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? 'Cinema Ticket Booking';
$navActive = $navActive ?? '';
// The shared header uses the current session to render the account controls.
$user = current_user();
$styleVersion = (int) filemtime(dirname(__DIR__) . '/assets/css/style.css');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle) ?> | Movie Ticket Management System</title>
    <link rel="stylesheet" href="<?= h(APP_BASE) ?>/assets/css/style.css?v=<?= $styleVersion ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <div class="brand">
            <span class="brand-kicker">Movie Ticket</span>
            <strong>Management System</strong>
        </div>
        <nav class="side-nav">
            <!-- Hiding links improves navigation; each protected endpoint still checks the user's role. -->
            <?php if (is_staff()): ?>
                <a class="<?= $navActive === 'movies' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/movies.php">Movies</a>
                <a class="<?= $navActive === 'showtimes' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/showtimes.php">Showtimes</a>
                <a class="<?= $navActive === 'members' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/customers.php">Member</a>
                <a class="<?= $navActive === 'rewards' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/rewards.php">Rewards</a>
                <a class="<?= $navActive === 'food' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/food.php">Food</a>
                <a class="<?= $navActive === 'promos' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/promotions.php">Promotions</a>
                <a class="<?= $navActive === 'payments' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/admin/payments.php">Payments</a>
            <?php else: ?>
                <a class="<?= $navActive === 'home' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/index.php">Movies</a>
                <?php if (is_logged_in()): ?>
                    <a class="<?= $navActive === 'bookings' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/customer/bookings.php">My Tickets</a>
                    <a class="<?= $navActive === 'food' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/customer/food.php">Food</a>
                    <a class="<?= $navActive === 'loyalty' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/customer/loyalty.php">Member</a>
                    <a class="<?= $navActive === 'profile' ? 'active' : '' ?>" href="<?= h(APP_BASE) ?>/customer/profile.php">Profile</a>
                <?php endif; ?>
            <?php endif; ?>
        </nav>
    </aside>
    <div class="main-wrap">
        <header class="topbar">
            <h1><?= h($pageTitle) ?></h1>
            <!-- The topbar shows the current user's name and a logout link, or login/signup links for guests. -->
            <div class="topbar-user">
                <?php if ($user): ?>
                    <span><?= h($user['UserName']) ?></span>
                    <div class="avatar" aria-hidden="true"></div>
                    <a class="link-quiet" href="<?= h(APP_BASE) ?>/logout.php">Logout</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="<?= h(APP_BASE) ?>/login.php">Login</a>
                    <a class="btn btn-ghost" href="<?= h(APP_BASE) ?>/register.php">Sign up</a>
                <?php endif; ?>
            </div>
        </header>
        <!-- The main content area is filled by each page's own template. -->
        <main class="content">
            <?php if ($msg = flash('flash_success')): ?>
                <div class="alert alert-success"><?= h($msg) ?></div>
            <?php endif; ?>
            <?php if ($msg = flash('flash_error')): ?>
                <div class="alert alert-error"><?= h($msg) ?></div>
            <?php endif; ?>
