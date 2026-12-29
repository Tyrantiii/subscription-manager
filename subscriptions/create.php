<?php
/**
 * Add a subscription.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$categories = categories_all();

$formErrors = [];

// Suggested values for a new record: today, and the first renewal after it.
$formValues = [
    'service_name'         => '',
    'category_id'          => '',
    'description'          => '',
    'cost'                 => '',
    'currency'             => $user['base_currency'],
    'billing_cycle'        => (string) pref('default_cycle', 'monthly'),
    'custom_interval_days' => '',
    'start_date'           => today(),
    'next_renewal_date'    => renewal_nth_date(
        today(),
        (string) pref('default_cycle', 'monthly'),
        30,
        1
    ),
    'status'               => 'active',
    'notes'                => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('subscriptions/create.php');

    [$clean, $formErrors] = validate_subscription($_POST, category_ids());
    $formValues = array_merge($formValues, $clean);

    if (!$formErrors) {
        $id = subscription_create($userId, $clean);
        flash('success', $clean['service_name'] . ' added.');
        redirect('subscriptions/view.php?id=' . $id);
    }
}

$pageTitle = 'Add subscription';
$activeNav = 'subscriptions';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Add subscription</h2>
        <p>Record one recurring service. You can change any of this later.</p>
    </div>
</div>

<?php if ($formErrors): ?>
    <div class="alert alert-error">Check the marked fields and try again.</div>
<?php endif; ?>

<?php
$formAction = url('subscriptions/create.php');
$submitLabel = 'Save subscription';
$cancelHref = url('subscriptions/index.php');
require __DIR__ . '/../templates/subscription_form.php';
?>

<?php require __DIR__ . '/../templates/footer.php'; ?>
