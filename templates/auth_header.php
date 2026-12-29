<?php
/**
 * Frame for the sign-in and register pages: no sidebar, centred card.
 * Expects: $pageTitle (string).
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

$authTitle = $pageTitle ?? 'Sign in';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($authTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="auth-shell">
    <div class="auth-card">
        <div class="auth-brand">
            <div class="brand-name"><?= e(APP_NAME) ?></div>
            <div class="auth-sub"><?= e($authTitle) ?></div>
        </div>
        <?php include __DIR__ . '/flash.php'; ?>
