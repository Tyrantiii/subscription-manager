<?php
/**
 * Record a payment by hand.
 *
 * Duplicate protection has two parts:
 *   1. The form carries a one-time key that is also kept in the session.
 *   2. payments.dedupe_key is UNIQUE, so the database refuses a second row.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$subscriptions = subscriptions_for_select($userId);
if (!$subscriptions) {
    flash('info', 'Add a subscription before you record a payment.');
    redirect('subscriptions/create.php');
}

$selectedId = query_int('subscription_id', input_int('subscription_id'));
$selected = $selectedId > 0 ? subscription_find($selectedId, $userId) : null;

$formErrors = [];
$formValues = [
    'subscription_id' => $selected ? (string) $selected['id'] : '',
    'amount'          => $selected ? $selected['cost'] : '',
    'payment_date'    => today(),
    'payment_method'  => 'card',
    'transaction_ref' => '',
    'notes'           => '',
];
$advanceRenewal = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('payments/create.php');

    $formValues = [
        'subscription_id' => (string) input_int('subscription_id'),
        'amount'          => input_string('amount'),
        'payment_date'    => input_string('payment_date'),
        'payment_method'  => input_string('payment_method'),
        'transaction_ref' => input_string('transaction_ref'),
        'notes'           => input_string('notes'),
    ];
    $advanceRenewal = input_string('advance_renewal') === '1';

    [$clean, $formErrors] = validate_payment($_POST);

    $subscriptionId = (int) $formValues['subscription_id'];
    $subscription = $subscriptionId > 0 ? subscription_find($subscriptionId, $userId) : null;
    if ($subscription === null) {
        $formErrors['subscription_id'] = 'Choose a subscription.';
    }

    if (!$formErrors) {
        $dedupeKey = input_string('dedupe_key');

        if (!consume_dedupe_key($dedupeKey)) {
            flash('info', 'That payment was already saved. Nothing was added twice.');
            redirect('subscriptions/view.php?id=' . $subscriptionId);
        }

        $result = payment_create($userId, $subscriptionId, $clean, $dedupeKey);

        if ($result['ok']) {
            if ($advanceRenewal && $subscription['status'] === 'active') {
                $next = renewal_next_after(
                    $subscription['start_date'],
                    $subscription['billing_cycle'],
                    $subscription['custom_interval_days'] !== null ? (int) $subscription['custom_interval_days'] : null,
                    $subscription['next_renewal_date']
                );
                subscription_move_renewal($subscriptionId, $userId, $next);
                flash('success', 'Payment saved. Next renewal moved to ' . format_date($next) . '.');
            } else {
                flash('success', 'Payment saved.');
            }
            redirect('subscriptions/view.php?id=' . $subscriptionId);
        }

        if ($result['duplicate']) {
            flash('info', 'That payment was already saved. Nothing was added twice.');
            redirect('subscriptions/view.php?id=' . $subscriptionId);
        }

        $formErrors['form'] = (string) $result['error'];
    }
}

// A fresh key for the form that is about to be printed.
$dedupeKey = issue_dedupe_key();

$pageTitle = 'Record payment';
$activeNav = 'payments';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Record payment</h2>
        <p>This page records a payment you already made. The system does not move money.</p>
    </div>
</div>

<?php if (isset($formErrors['form'])): ?>
    <div class="alert alert-error"><?= e($formErrors['form']) ?></div>
<?php elseif ($formErrors): ?>
    <div class="alert alert-error">Check the marked fields and try again.</div>
<?php endif; ?>

<form method="post" action="<?= e(url('payments/create.php')) ?>" data-once novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="dedupe_key" value="<?= e($dedupeKey) ?>">

    <div class="panel">
        <div class="panel-head"><h3>Payment</h3></div>
        <div class="panel-body">
            <div class="form-grid">
                <div class="field">
                    <label for="subscription_id">Subscription</label>
                    <select id="subscription_id" name="subscription_id"
                            class="form-select<?= isset($formErrors['subscription_id']) ? ' is-invalid' : '' ?>" required>
                        <option value="">Choose a subscription</option>
                        <?php foreach ($subscriptions as $sub): ?>
                            <option value="<?= (int) $sub['id'] ?>"
                                <?= (string) $sub['id'] === $formValues['subscription_id'] ? 'selected' : '' ?>>
                                <?= e($sub['service_name']) ?> (<?= e($sub['currency']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($formErrors['subscription_id'])): ?>
                        <div class="field-error"><?= e($formErrors['subscription_id']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="amount">Amount paid</label>
                    <input type="text" id="amount" name="amount" inputmode="decimal"
                           value="<?= e($formValues['amount']) ?>"
                           class="form-control<?= isset($formErrors['amount']) ? ' is-invalid' : '' ?>" required>
                    <?php if (isset($formErrors['amount'])): ?>
                        <div class="field-error"><?= e($formErrors['amount']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="payment_date">Payment date</label>
                    <input type="date" id="payment_date" name="payment_date"
                           value="<?= e($formValues['payment_date']) ?>"
                           class="form-control<?= isset($formErrors['payment_date']) ? ' is-invalid' : '' ?>" required>
                    <?php if (isset($formErrors['payment_date'])): ?>
                        <div class="field-error"><?= e($formErrors['payment_date']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="payment_method">Payment method</label>
                    <select id="payment_method" name="payment_method"
                            class="form-select<?= isset($formErrors['payment_method']) ? ' is-invalid' : '' ?>">
                        <?php foreach (payment_methods() as $method): ?>
                            <option value="<?= e($method) ?>" <?= $formValues['payment_method'] === $method ? 'selected' : '' ?>>
                                <?= e(payment_method_label($method)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($formErrors['payment_method'])): ?>
                        <div class="field-error"><?= e($formErrors['payment_method']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="transaction_ref">Transaction reference <span class="hint">(optional)</span></label>
                    <input type="text" id="transaction_ref" name="transaction_ref" maxlength="100"
                           value="<?= e($formValues['transaction_ref']) ?>"
                           class="form-control<?= isset($formErrors['transaction_ref']) ? ' is-invalid' : '' ?>">
                    <?php if (isset($formErrors['transaction_ref'])): ?>
                        <div class="field-error"><?= e($formErrors['transaction_ref']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="notes">Notes <span class="hint">(optional)</span></label>
                    <input type="text" id="notes" name="notes" maxlength="255"
                           value="<?= e($formValues['notes']) ?>"
                           class="form-control<?= isset($formErrors['notes']) ? ' is-invalid' : '' ?>">
                    <?php if (isset($formErrors['notes'])): ?>
                        <div class="field-error"><?= e($formErrors['notes']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field full">
                    <label class="checkbox-row">
                        <input type="checkbox" name="advance_renewal" value="1" <?= $advanceRenewal ? 'checked' : '' ?>>
                        <span>Move the next renewal date forward one cycle after saving</span>
                    </label>
                    <div class="hint">Only for an active subscription. Leave it clear if you are paying for a past period.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn" href="<?= e(url('payments/index.php')) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary">Save payment</button>
    </div>
</form>

<?php require __DIR__ . '/../templates/footer.php'; ?>
