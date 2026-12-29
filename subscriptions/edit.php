<?php
/**
 * Edit a subscription. Only its owner can load this page.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$id = query_int('id', input_int('id'));
$subscription = $id > 0 ? subscription_find($id, $userId) : null;

if ($subscription === null) {
    flash('error', 'That subscription was not found.');
    redirect('subscriptions/index.php');
}

$categories = categories_all();
$formErrors = [];
$formValues = $subscription;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('subscriptions/edit.php?id=' . $id);

    [$clean, $formErrors] = validate_subscription($_POST, category_ids());
    $formValues = array_merge($formValues, $clean);

    if (!$formErrors) {
        subscription_update($id, $userId, $clean);
        flash('success', 'Changes saved.');
        redirect('subscriptions/view.php?id=' . $id);
    }
}

$pageTitle = 'Edit subscription';
$activeNav = 'subscriptions';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Edit <?= e($subscription['service_name']) ?></h2>
        <p>Changes take effect at once and are used by the reports.</p>
    </div>
</div>

<?php if ($formErrors): ?>
    <div class="alert alert-error">Check the marked fields and try again.</div>
<?php endif; ?>

<?php
$formAction = url('subscriptions/edit.php?id=' . $id);
$submitLabel = 'Save changes';
$cancelHref = url('subscriptions/view.php?id=' . $id);
require __DIR__ . '/../templates/subscription_form.php';
?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
