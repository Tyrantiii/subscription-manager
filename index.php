<?php
/**
 * Entry point. Sends the visitor to the dashboard or to the sign-in page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

redirect('login.php');
