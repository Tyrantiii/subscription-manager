<?php
/**
 * Mark one reminder, or all of them, as read.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('notifications/index.php');
}

verify_csrf('notifications/index.php');

$action = input_string('action');

if ($action === 'all') {
    $changed = notifications_mark_all_read($userId);
    flash('success', $changed . ' reminder' . ($changed === 1 ? '' : 's') . ' marked read.');
    redirect('notifications/index.php');
}

$id = input_int('id');
if ($id > 0 && notification_mark_read($id, $userId)) {
    flash('success', 'Reminder marked read.');
} else {
    flash('error', 'That reminder was not found.');
}

redirect('notifications/index.php');
