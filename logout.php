<?php
/**
 * Sign out. POST only, so a link or an image cannot end the session.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('dashboard.php');
}

verify_csrf('login.php');

$logoutUser = current_user();
if ($logoutUser !== null) {
    security_event((int) $logoutUser['id'], 'logout', session_device_label(client_agent()));
    db()->prepare('UPDATE user_sessions SET revoked = 1 WHERE session_id = ?')
        ->execute([session_id()]);
}
logout_user();

flash('info', 'You have signed out.');
redirect('login.php');
