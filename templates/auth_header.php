<?php
/**
 * Frame for the sign-in and register pages: no sidebar, centred card.
 * Expects: $pageTitle (string).
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$authTitle = $pageTitle ?? 'Sign in';
?>
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($authTitle) ?> · <?= e(APP_NAME) ?></title>
    <?php include __DIR__ . '/theme_boot.php'; ?>
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
    <?php include __DIR__ . '/theme_assets.php'; ?>
</head>
<body>
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-brand">
            <div>
                <div class="brand-name"><?= e(APP_NAME) ?></div>
                <div class="auth-sub"><?= e($authTitle) ?></div>
            </div>
            <button type="button" class="theme-btn" data-theme-toggle>System theme</button>
        </div>
        <?php include __DIR__ . '/flash.php'; ?>
