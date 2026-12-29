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

// One stroke style for every sidebar icon, so they read as one family.
$navIcons = [
    'dashboard'     => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/>',
    'subscriptions' => '<path d="M12 3 3 8l9 5 9-5-9-5Z"/><path d="m3 13 9 5 9-5"/>',
    'payments'      => '<rect x="2.5" y="5" width="19" height="14" rx="2.5"/><path d="M2.5 10h19"/>',
    'reminders'     => '<path d="M18 8.5a6 6 0 1 0-12 0c0 6-2.5 8-2.5 8h17s-2.5-2-2.5-8Z"/><path d="M13.7 20.5a2 2 0 0 1-3.4 0"/>',
    'reports'       => '<path d="M3 20h18"/><path d="M7 20v-7"/><path d="M12 20V6"/><path d="M17 20v-4"/>',
    'settings'      => '<path d="M4 7h10"/><path d="M18 7h2"/><circle cx="16" cy="7" r="2"/><path d="M4 17h4"/><path d="M12 17h8"/><circle cx="10" cy="17" r="2"/>',
    'signout'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
];
$navIcon = static fn (string $key): string =>
    '<svg class="nav-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
    . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($navIcons[$key] ?? '') . '</svg>';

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
    <?php include __DIR__ . '/theme_assets.php'; ?>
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
                   href="<?= e(url($item['href'])) ?>"<?= $frameActive === $key ? ' aria-current="page"' : '' ?>>
                    <span class="nav-label"><?= $navIcon($key) ?><span><?= e($item['label']) ?></span></span>
                    <?php if ($item['count'] > 0): ?>
                        <span class="nav-count"><?= (int) $item['count'] ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>

            <div class="nav-sep"></div>

            <a class="nav-link<?= $frameActive === 'settings' ? ' is-active' : '' ?>"
               href="<?= e(url('settings.php')) ?>"<?= $frameActive === 'settings' ? ' aria-current="page"' : '' ?>>
                <span class="nav-label"><?= $navIcon('settings') ?><span>Settings</span></span>
            </a>

            <form method="post" action="<?= e(url('logout.php')) ?>" class="nav-signout">
                <?= csrf_field() ?>
                <button type="submit" class="nav-link nav-button">
                    <span class="nav-label"><?= $navIcon('signout') ?><span>Sign out</span></span>
                </button>
            </form>
        </nav>
    </aside>

    <div class="app-main">
        <header class="topbar">
            <button type="button" class="icon-btn" id="navToggle" aria-label="Open menu">Menu</button>
            <h1><?= e($frameTitle) ?></h1>
            <div class="topbar-spacer"></div>
            <form method="post" action="<?= e(url('settings.php')) ?>" class="theme-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="cycle_theme">
                <input type="hidden" name="return" value="<?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?>">
                <button type="submit" class="theme-btn" data-theme-toggle>System theme</button>
            </form>
            <?php if ($frameUser): ?>
                <span class="user-chip">
                    <?php if (!empty($frameUser['username'])): ?>@<?= e($frameUser['username']) ?><?php else: ?><?= e($frameUser['full_name']) ?><?php endif; ?>
                </span>
            <?php endif; ?>
        </header>

        <main class="content">
            <?php include __DIR__ . '/flash.php'; ?>
