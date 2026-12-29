<?php
/**
 * State changes for a subscription: pause, activate, cancel, delete.
 * POST only, with a CSRF token, and the row must belong to the user.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('subscriptions/index.php');
}

verify_csrf('subscriptions/index.php');

$id = input_int('id');
$action = input_string('action');

$subscription = $id > 0 ? subscription_find($id, $userId) : null;
if ($subscription === null) {
    flash('error', 'That subscription was not found.');
    redirect('subscriptions/index.php');
}

$name = $subscription['service_name'];

switch ($action) {
    case 'pause':
        subscription_set_status($id, $userId, 'paused');
        flash('success', $name . ' is paused. It no longer counts in your monthly cost.');
        break;

    case 'activate':
        subscription_set_status($id, $userId, 'active');
        flash('success', $name . ' is active again.');
        break;

    case 'cancel':
        subscription_set_status($id, $userId, 'cancelled');
        flash('success', $name . ' is marked cancelled. Its payments are kept.');
        break;

    case 'delete':
        [$ok, $message] = subscription_delete($id, $userId);
        flash($ok ? 'success' : 'error', $message);
        if ($ok) {
            redirect('subscriptions/index.php');
        }
        break;

    default:
        flash('error', 'Unknown action.');
}

redirect('subscriptions/view.php?id=' . $id);
