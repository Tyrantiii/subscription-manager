<?php
/**
 * Shared page frame for signed-in pages.
 * Expects: $pageTitle (string), optional $activeNav (string).
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$frameUser = current_user();
$frameTitle = $pageTitle ?? 'Dashboard';
$frameActive = $activeNav ?? '';
$unreadCount = $frameUser ? notifications_unread_count((int) $frameUser['id']) : 0;

$navItems = [
    'dashboard'     => ['label' => 'Dashboard',    'href' => 'dashboard.php',     'count' => 0],
    'subscriptions' => ['label' => 'Subscriptions', 'href' => 'subscriptions/index.php', 'count' => 0],
    'payments'      => ['label' => 'Payments',     'href' => 'payments/index.php', 'count' => 0],
    'reminders'     => ['label' => 'Reminders',    'href' => 'notifications/index.php', 'count' => $unreadCount],
    'reports'       => ['label' => 'Reports',      'href' => 'reports/index.php',  'count' => 0],
];
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($frameTitle) ?> · <?= e(APP_NAME) ?></title>
    <?php include __DIR__ . '/theme_boot.php'; ?>
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" id="sidebar">
        <div class="brand">
            <div class="brand-name"><?= e(APP_NAME) ?></div>
            <div class="brand-sub">Recurring costs</div>
        </div>

        <nav class="nav">
            <?php foreach ($navItems as $key => $item): ?>
                <a class="nav-link<?= $frameActive === $key ? ' is-active' : '' ?>"
                   href="<?= e(url($item['href'])) ?>">
                    <span><?= e($item['label']) ?></span>
                    <?php if ($item['count'] > 0): ?>
                        <span class="nav-count"><?= (int) $item['count'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>

            <div class="nav-sep"></div>

            <a class="nav-link<?= $frameActive === 'settings' ? ' is-active' : '' ?>"
               href="<?= e(url('settings.php')) ?>">
                <span>Settings</span>
            </a>

            <form method="post" action="<?= e(url('logout.php')) ?>" class="nav-signout">
                <?= csrf_field() ?>
                <button type="submit" class="nav-link nav-button">Sign out</button>
            </form>
        </nav>
    </aside>

    <div class="app-main">
        <header class="topbar">
            <button type="button" class="icon-btn" id="navToggle" aria-label="Open menu">Menu</button>
            <h1><?= e($frameTitle) ?></h1>
            <div class="topbar-spacer"></div>
            <button type="button" class="theme-btn" data-theme-toggle aria-pressed="false">Dark mode</button>
            <?php if ($frameUser): ?>
                <span class="user-chip"><?= e($frameUser['full_name']) ?></span>
            <?php endif; ?>
        </header>

        <main class="content">
            <?php include __DIR__ . '/flash.php'; ?>
