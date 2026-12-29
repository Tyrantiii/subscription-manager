<?php
/**
 * One subscription: details, payment history and actions.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$id = query_int('id');
$subscription = $id > 0 ? subscription_find($id, $userId) : null;

if ($subscription === null) {
    flash('error', 'That subscription was not found.');
    redirect('subscriptions/index.php');
}

$payments = payments_for_subscription($id, $userId);
$paidTotal = payment_total_for_subscription($id, $userId);
$state = renewal_state($subscription['next_renewal_date']);
$preview = renewal_preview(
    $subscription['start_date'],
    $subscription['billing_cycle'],
    $subscription['custom_interval_days'] !== null ? (int) $subscription['custom_interval_days'] : null,
    $subscription['next_renewal_date'],
    3
);
$monthlyEquivalent = monthly_equivalent_cents(
    $subscription['cost'],
    $subscription['billing_cycle'],
    $subscription['custom_interval_days'] !== null ? (int) $subscription['custom_interval_days'] : null
);

$pageTitle = $subscription['service_name'];
$activeNav = 'subscriptions';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div class="head-title">
        <?= brand_logo($subscription['service_name'], 'is-lg') ?>
        <div>
            <h2><?= e($subscription['service_name']) ?></h2>
            <p>
                <?= e($subscription['category_name']) ?> ·
                <span class="pill <?= e(status_class($subscription['status'])) ?>"><?= e(status_label($subscription['status'])) ?></span>
            </p>
        </div>
    </div>
    <div class="head-actions">
        <a class="btn" href="<?= e(url('subscriptions/index.php')) ?>">Back to list</a>
        <a class="btn" href="<?= e(url('subscriptions/edit.php?id=' . $id)) ?>">Edit</a>
        <a class="btn btn-primary" href="<?= e(url('payments/create.php?subscription_id=' . $id)) ?>">Record payment</a>
    </div>
</div>

<div class="two-col">
    <div>
        <div class="panel">
            <div class="panel-head"><h3>Details</h3></div>
            <div class="panel-body">
                <dl class="detail-list">
                    <dt>Cost per cycle</dt>
                    <dd><?= e(display_amount($subscription['cost'], $subscription['currency'])) ?></dd>

                    <dt>Billing cycle</dt>
                    <dd><?= e(cycle_label($subscription['billing_cycle'], $subscription['custom_interval_days'] !== null ? (int) $subscription['custom_interval_days'] : null)) ?></dd>

                    <dt>Monthly equivalent</dt>
                    <dd><?= e(display_money($monthlyEquivalent, $subscription['currency'])) ?></dd>

                    <dt>Start date</dt>
                    <dd><?= e(format_date($subscription['start_date'])) ?></dd>

                    <dt>Next renewal</dt>
                    <dd>
                        <?= e(format_date($subscription['next_renewal_date'])) ?>
                        <span class="pill <?= e($state['class']) ?>"><?= e($state['label']) ?></span>
                    </dd>

                    <dt>Then</dt>
                    <dd>
                        <?php foreach ($preview as $date): ?>
                            <span class="tag"><?= e(format_date($date)) ?></span>
                        <?php endforeach; ?>
                    </dd>

                    <dt>Payments recorded</dt>
                    <dd><?= count($payments) ?> · <?= e(display_money($paidTotal, $subscription['currency'])) ?> in total</dd>

                    <dt>Added</dt>
                    <dd><?= e(format_date($subscription['created_at'])) ?></dd>
                </dl>

                <?php if (!empty($subscription['description'])): ?>
                    <p class="detail-notes"><?= e($subscription['description']) ?></p>
                <?php endif; ?>

                <?php if (!empty($subscription['notes'])): ?>
                    <p class="detail-notes"><?= e($subscription['notes']) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h3>Payment history</h3>
                <a class="panel-link" href="<?= e(url('payments/index.php?subscription_id=' . $id)) ?>">Open in payments</a>
            </div>
            <div class="panel-body tight">
                <?php if (!$payments): ?>
                    <div class="empty">
                        <h4>No payments yet</h4>
                        <p>Payments you record appear here and in the reports.</p>
                        <a class="btn btn-sm btn-primary" href="<?= e(url('payments/create.php?subscription_id=' . $id)) ?>">Record payment</a>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Date</th>
                                    <th class="num">Amount</th>
                                    <th>Method</th>
                                    <th>Reference</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($payments as $payment): ?>
                                <tr>
                                    <td class="nowrap"><?= e(format_date($payment['payment_date'])) ?></td>
                                    <td class="num"><?= e(display_amount($payment['amount'], $subscription['currency'])) ?></td>
                                    <td><?= e(payment_method_label($payment['payment_method'])) ?></td>
                                    <td><?= $payment['transaction_ref'] ? e($payment['transaction_ref']) : '<span class="cell-sub">—</span>' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div>
        <div class="panel">
            <div class="panel-head"><h3>Actions</h3></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('subscriptions/action.php')) ?>" class="action-form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= $id ?>">

                    <?php if ($subscription['status'] === 'active'): ?>
                        <button type="submit" name="action" value="pause" class="btn btn-sm">Pause</button>
                    <?php else: ?>
                        <button type="submit" name="action" value="activate" class="btn btn-sm">Set active</button>
                    <?php endif; ?>

                    <?php if ($subscription['status'] !== 'cancelled'): ?>
                        <button type="submit" name="action" value="cancel" class="btn btn-sm"
                                data-confirm="Mark <?= e($subscription['service_name']) ?> as cancelled? The payment history stays.">
                            Mark cancelled
                        </button>
                    <?php endif; ?>

                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-danger"
                            data-confirm="Delete <?= e($subscription['service_name']) ?>? This cannot be undone.">
                        Delete
                    </button>
                </form>

                <p class="hint" style="margin-top:12px">
                    A subscription with payments cannot be deleted. Set it to cancelled to keep the history.
                </p>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../templates/footer.php'; ?>
