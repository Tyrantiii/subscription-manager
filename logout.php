<?php
/**
 * Sign out. POST only, so a link or an image cannot end the session.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

verify_csrf('login.php');
logout_user();

flash('info', 'You have signed out.');
redirect('login.php');
