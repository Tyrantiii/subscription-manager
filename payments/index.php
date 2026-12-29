<?php
/**
 * Payment history across all subscriptions.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$filters = ['subscription_id' => query_int('subscription_id')];
$page = max(1, query_int('page', 1));

$list = payments_list($userId, $filters, $page, 15);
$subscriptions = subscriptions_for_select($userId);
$totals = report_payment_totals($userId);

$pageTitle = 'Payments';
$activeNav = 'payments';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Payments</h2>
        <p>Every payment you recorded, newest first.</p>
    </div>
    <div class="head-actions">
        <?php if ($subscriptions): ?>
            <a class="btn btn-primary" href="<?= e(url('payments/create.php')) ?>">Record payment</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($totals): ?>
    <div class="stat-row">
        <?php foreach ($totals as $currency => $sum): ?>
            <div class="stat">
                <div class="stat-label">Paid in <?= e($currency) ?></div>
                <div class="stat-value"><?= e(display_money($sum['cents'], $currency)) ?></div>
                <div class="stat-note"><?= (int) $sum['payments'] ?> payment<?= $sum['payments'] === 1 ? '' : 's' ?></div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel">
    <form class="filters" method="get" action="<?= e(url('payments/index.php')) ?>">
        <div class="field grow">
            <label for="subscription_id">Subscription</label>
            <select id="subscription_id" name="subscription_id" class="form-select">
                <option value="">All subscriptions</option>
                <?php foreach ($subscriptions as $sub): ?>
                    <option value="<?= (int) $sub['id'] ?>"
                        <?= $filters['subscription_id'] === (int) $sub['id'] ? 'selected' : '' ?>>
                        <?= e($sub['service_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field"><button type="submit" class="btn">Apply</button></div>
        <?php if ($filters['subscription_id'] > 0): ?>
            <div class="field">
                <a class="btn btn-sm" href="<?= e(url('payments/index.php')) ?>">Clear</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (!$list['rows']): ?>
        <div class="empty">
            <h4>No payments recorded</h4>
            <p><?= $subscriptions ? 'Record a payment from a subscription page.' : 'Add a subscription first.' ?></p>
            <?php if ($subscriptions): ?>
                <a class="btn btn-primary" href="<?= e(url('payments/create.php')) ?>">Record payment</a>
            <?php else: ?>
                <a class="btn btn-primary" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Subscription</th>
                        <th>Method</th>
                        <th>Reference</th>
                        <th class="num">Amount</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($list['rows'] as $payment): ?>
                    <tr>
                        <td class="nowrap"><?= e(format_date($payment['payment_date'])) ?></td>
                        <td class="cell-strong">
                            <div class="svc">
                                <?= brand_logo($payment['service_name']) ?>
                                <div class="svc-text">
                                    <a href="<?= e(url('subscriptions/view.php?id=' . (int) $payment['subscription_id'])) ?>">
                                        <?= e($payment['service_name']) ?>
                                    </a>
                                    <?php if (!empty($payment['notes'])): ?>
                                        <div class="cell-sub"><?= e($payment['notes']) ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                        <td><?= e(payment_method_label($payment['payment_method'])) ?></td>
                        <td><?= $payment['transaction_ref'] ? e($payment['transaction_ref']) : '<span class="cell-sub">—</span>' ?></td>
                        <td class="num"><?= e(display_amount($payment['amount'], $payment['currency'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($list['page'], $list['pages'], [
            'subscription_id' => $filters['subscription_id'],
        ]); ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../templates/footer.php'; ?>
