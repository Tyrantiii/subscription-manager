<?php
/**
 * Dashboard. Every figure below comes from a query on this user's rows.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$baseCurrency = $user['base_currency'];
$leadDays = (int) $user['reminder_lead_days'];

// Look for renewals inside the reminder window and store any new notices.
notifications_sync($userId, $leadDays);

$counts = report_status_counts($userId);
$spend = report_spend_by_currency($userId);
$upcoming = subscriptions_due_soon($userId, 30, 6);
$recentSubscriptions = subscriptions_recent($userId, 5);
$recentPayments = payments_recent($userId, 5);
$openNotices = notifications_recent($userId, 3);

$baseMonthly = $spend[$baseCurrency]['monthly'] ?? 0;
$baseYearly = $spend[$baseCurrency]['yearly'] ?? 0;
$otherCurrencies = array_diff(array_keys($spend), [$baseCurrency]);

// Charts: real sums only. Category bars use monthly equivalents in the
// report currency; the payment bars use money actually recorded.
$byCategory = report_spend_by_category($userId, $baseCurrency);
$paidMonths = report_payments_by_month($userId, $baseCurrency, 6);
$categoryMax = 0;
foreach ($byCategory as $row) {
    $categoryMax = max($categoryMax, (int) $row['monthly']);
}
$monthMax = 0;
foreach ($paidMonths as $row) {
    $monthMax = max($monthMax, (int) $row['cents']);
}

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Hello, <?= e($user['full_name']) ?></h2>
        <p>Your subscriptions, what they cost, and what renews next.</p>
    </div>
    <div class="head-actions">
        <a class="btn" href="<?= e(url('reports/index.php')) ?>">View reports</a>
        <a class="btn btn-primary" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
    </div>
</div>

<div class="stat-row">
    <div class="stat">
        <div class="stat-label">Active subscriptions</div>
        <div class="stat-value"><?= (int) $counts['active'] ?></div>
        <div class="stat-note">
            <?= (int) $counts['paused'] ?> paused, <?= (int) $counts['cancelled'] ?> cancelled
        </div>
    </div>

    <div class="stat">
        <div class="stat-label">Monthly cost</div>
        <div class="stat-value"><?= e(display_money($baseMonthly, $baseCurrency)) ?></div>
        <div class="stat-note">Each cycle converted to one month</div>
    </div>

    <div class="stat">
        <div class="stat-label">Yearly cost</div>
        <div class="stat-value"><?= e(display_money($baseYearly, $baseCurrency)) ?></div>
        <div class="stat-note">Monthly figure multiplied by 12</div>
    </div>
</div>

<?php if ($otherCurrencies): ?>
    <div class="alert alert-info">
        You also pay in <?= e(implode(', ', $otherCurrencies)) ?>. Those amounts are kept apart
        and are not added to <?= e($baseCurrency) ?>.
    </div>
<?php endif; ?>

<div class="two-col">
    <div class="panel">
        <div class="panel-head">
            <h3>Monthly cost by category (<?= e($baseCurrency) ?>)</h3>
            <a class="panel-link" href="<?= e(url('reports/index.php')) ?>">Full report</a>
        </div>
        <div class="panel-body">
            <?php if (!$byCategory): ?>
                <div class="empty">
                    <h4>No active subscriptions</h4>
                    <p>Add an active subscription in <?= e($baseCurrency) ?> to fill this chart.</p>
                </div>
            <?php else: ?>
                <div class="chart">
                    <?php foreach ($byCategory as $row): ?>
                        <?php $width = $categoryMax > 0 ? round($row['monthly'] / $categoryMax * 100) : 0; ?>
                        <div class="chart-row">
                            <span class="chart-label"><?= e($row['name']) ?> (<?= (int) $row['count'] ?>)</span>
                            <span class="chart-track">
                                <span class="chart-bar" style="width: <?= (int) $width ?>%"></span>
                            </span>
                            <span class="chart-value"><?= e(display_money((int) $row['monthly'], $baseCurrency)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h3>Paid per month, last 6 months (<?= e($baseCurrency) ?>)</h3>
            <a class="panel-link" href="<?= e(url('payments/index.php')) ?>">Payments</a>
        </div>
        <div class="panel-body">
            <?php if ($monthMax === 0): ?>
                <div class="empty">
                    <h4>No payments in this period</h4>
                    <p>Record a payment and this chart fills in.</p>
                </div>
            <?php else: ?>
                <div class="chart">
                    <?php foreach ($paidMonths as $row): ?>
                        <?php $width = $monthMax > 0 ? round($row['cents'] / $monthMax * 100) : 0; ?>
                        <div class="chart-row">
                            <span class="chart-label"><?= e($row['label']) ?></span>
                            <span class="chart-track">
                                <span class="chart-bar alt" style="width: <?= (int) $width ?>%"></span>
                            </span>
                            <span class="chart-value"><?= e(display_money((int) $row['cents'], $baseCurrency)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="two-col">
    <div>
        <div class="panel">
            <div class="panel-head">
                <h3>Renewing in the next 30 days</h3>
                <a class="panel-link" href="<?= e(url('subscriptions/index.php')) ?>">All subscriptions</a>
            </div>
            <div class="panel-body tight">
                <?php if (!$upcoming): ?>
                    <div class="empty">
                        <h4>Nothing renews soon</h4>
                        <p>No active subscription renews in the next 30 days.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Renews</th>
                                    <th class="num">Cost</th>
                                    <th>When</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($upcoming as $sub): ?>
                                <?php $state = renewal_state($sub['next_renewal_date']); ?>
                                <tr>
                                    <td class="cell-strong">
                                        <div class="svc">
                                            <?= brand_logo($sub['service_name']) ?>
                                            <div class="svc-text">
                                                <a href="<?= e(url('subscriptions/view.php?id=' . (int) $sub['id'])) ?>">
                                                    <?= e($sub['service_name']) ?>
                                                </a>
                                                <div class="cell-sub"><?= e($sub['category_name']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="nowrap"><?= e(format_date($sub['next_renewal_date'])) ?></td>
                                    <td class="num"><?= e(display_amount($sub['cost'], $sub['currency'])) ?></td>
                                    <td><span class="pill <?= e($state['class']) ?>"><?= e($state['label']) ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h3>Recently added</h3>
                <a class="panel-link" href="<?= e(url('subscriptions/index.php')) ?>">Open list</a>
            </div>
            <div class="panel-body tight">
                <?php if (!$recentSubscriptions): ?>
                    <div class="empty">
                        <h4>No subscriptions yet</h4>
                        <p>Add the services you pay for and they will appear here.</p>
                        <a class="btn btn-primary btn-sm" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Status</th>
                                    <th class="num">Cost</th>
                                    <th>Next renewal</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentSubscriptions as $sub): ?>
                                <tr>
                                    <td class="cell-strong">
                                        <div class="svc">
                                            <?= brand_logo($sub['service_name']) ?>
                                            <div class="svc-text">
                                                <a href="<?= e(url('subscriptions/view.php?id=' . (int) $sub['id'])) ?>">
                                                    <?= e($sub['service_name']) ?>
                                                </a>
                                                <div class="cell-sub"><?= e($sub['category_name']) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="pill <?= e(status_class($sub['status'])) ?>">
                                            <?= e(status_label($sub['status'])) ?>
                                        </span>
                                    </td>
                                    <td class="num"><?= e(display_amount($sub['cost'], $sub['currency'])) ?></td>
                                    <td class="nowrap"><?= e(format_date($sub['next_renewal_date'])) ?></td>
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
            <div class="panel-head">
                <h3>Recent payments</h3>
                <a class="panel-link" href="<?= e(url('payments/index.php')) ?>">All payments</a>
            </div>
            <div class="panel-body tight">
                <?php if (!$recentPayments): ?>
                    <div class="empty">
                        <h4>No payments recorded</h4>
                        <p>Record a payment from a subscription page.</p>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead>
                                <tr>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th class="num">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentPayments as $payment): ?>
                                <tr>
                                    <td class="cell-strong">
                                        <div class="svc">
                                            <?= brand_logo($payment['service_name']) ?>
                                            <div class="svc-text">
                                                <a href="<?= e(url('subscriptions/view.php?id=' . (int) $payment['subscription_id'])) ?>">
                                                    <?= e($payment['service_name']) ?>
                                                </a>
                                                <div class="cell-sub"><?= e(payment_method_label($payment['payment_method'])) ?></div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="nowrap"><?= e(format_date($payment['payment_date'])) ?></td>
                                    <td class="num"><?= e(display_amount($payment['amount'], $payment['currency'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h3>Reminders</h3>
                <a class="panel-link" href="<?= e(url('notifications/index.php')) ?>">All reminders</a>
            </div>
            <div class="panel-body tight">
                <?php if (!$openNotices): ?>
                    <div class="empty">
                        <h4>No open reminders</h4>
                        <p>A reminder appears when a renewal is <?= (int) $leadDays ?> days away.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($openNotices as $notice): ?>
                        <div class="notice is-unread">
                            <span class="notice-dot"></span>
                            <div class="notice-body">
                                <div class="notice-text"><?= e($notice['message']) ?></div>
                                <div class="notice-meta">
                                    <span>Due <?= e(format_date($notice['due_date'])) ?></span>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/templates/footer.php'; ?>
