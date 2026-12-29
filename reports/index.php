<?php
/**
 * Expense reports. Every figure is a SUM or COUNT over real rows.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$baseCurrency = $user['base_currency'];

$spend = report_spend_by_currency($userId);
$counts = report_status_counts($userId);
$byCategory = report_spend_by_category($userId, $baseCurrency);

// The payment chart period is a view option: 3, 6, 12 or 24 months.
$rangeOptions = [3, 6, 12, 24];
$monthsBack = query_int('months', 6);
if (!in_array($monthsBack, $rangeOptions, true)) {
    $monthsBack = 6;
}
$months = report_payments_by_month($userId, $baseCurrency, $monthsBack);
$paymentTotals = report_payment_totals($userId);
$paidInRange = 0;
foreach ($months as $row) {
    $paidInRange += (int) $row['cents'];
}

$baseSpend = $spend[$baseCurrency] ?? ['monthly' => 0, 'yearly' => 0, 'count' => 0];
$maxCategory = 0;
foreach ($byCategory as $row) {
    $maxCategory = max($maxCategory, $row['monthly']);
}
$maxMonth = 0;
foreach ($months as $row) {
    $maxMonth = max($maxMonth, $row['cents']);
}

$pageTitle = 'Reports';
$activeNav = 'reports';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Reports</h2>
        <p>Cost of your active subscriptions, and what you have actually paid.</p>
    </div>
    <div class="head-actions">
        <a class="btn" href="<?= e(url('payments/index.php')) ?>">Payment history</a>
    </div>
</div>

<div class="stat-row">
    <div class="stat">
        <div class="stat-label">Monthly cost (<?= e($baseCurrency) ?>)</div>
        <div class="stat-value"><?= e(display_money($baseSpend['monthly'], $baseCurrency)) ?></div>
        <div class="stat-note"><?= (int) $baseSpend['count'] ?> active subscription<?= $baseSpend['count'] === 1 ? '' : 's' ?></div>
    </div>
    <div class="stat">
        <div class="stat-label">Yearly cost (<?= e($baseCurrency) ?>)</div>
        <div class="stat-value"><?= e(display_money($baseSpend['yearly'], $baseCurrency)) ?></div>
        <div class="stat-note">Monthly figure multiplied by 12</div>
    </div>
    <div class="stat">
        <div class="stat-label">Status split</div>
        <div class="stat-value"><?= (int) $counts['active'] ?> active</div>
        <div class="stat-note">
            <?= (int) $counts['paused'] ?> paused · <?= (int) $counts['cancelled'] ?> cancelled
        </div>
    </div>
</div>

<?php if (count($spend) > 1): ?>
    <div class="alert alert-info">
        Your subscriptions use more than one currency. Each currency is reported on its own line
        and the amounts are never added together.
    </div>
<?php endif; ?>

<?php if (count($spend) > 1): ?>
    <div class="panel">
        <div class="panel-head"><h3>Cost per currency</h3></div>
        <div class="panel-body tight">
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Currency</th>
                            <th class="num">Active subscriptions</th>
                            <th class="num">Monthly</th>
                            <th class="num">Yearly</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($spend as $currency => $row): ?>
                        <tr>
                            <td class="cell-strong"><?= e($currency) ?></td>
                            <td class="num"><?= (int) $row['count'] ?></td>
                            <td class="num"><?= e(display_money($row['monthly'], $currency)) ?></td>
                            <td class="num"><?= e(display_money($row['yearly'], $currency)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="two-col">
    <div class="panel">
        <div class="panel-head">
            <h3>Spending by category (<?= e($baseCurrency) ?>, per month)</h3>
        </div>
        <div class="panel-body">
            <?php if (!$byCategory): ?>
                <div class="empty">
                    <h4>No active subscriptions</h4>
                    <p>Add an active subscription in <?= e($baseCurrency) ?> to see this chart.</p>
                    <a class="btn btn-primary btn-sm" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
                </div>
            <?php else: ?>
                <div class="chart">
                    <?php foreach ($byCategory as $row): ?>
                        <?php $width = $maxCategory > 0 ? round($row['monthly'] / $maxCategory * 100) : 0; ?>
                        <div class="chart-row">
                            <span class="chart-label"><?= e($row['name']) ?> (<?= (int) $row['count'] ?>)</span>
                            <span class="chart-track">
                                <span class="chart-bar" style="width: <?= (int) $width ?>%"></span>
                            </span>
                            <span class="chart-value"><?= e(display_money($row['monthly'], $baseCurrency)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h3>Paid per month (<?= e($baseCurrency) ?>)</h3>
            <div class="view-switch" role="group" aria-label="Payment chart period">
                <?php foreach ($rangeOptions as $option): ?>
                    <a class="view-btn<?= $monthsBack === $option ? ' is-active' : '' ?>"
                       href="<?= e(url('reports/index.php?months=' . $option)) ?>"
                       <?= $monthsBack === $option ? 'aria-current="true"' : '' ?>><?= (int) $option ?>M</a>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="panel-body">
            <?php if ($maxMonth === 0): ?>
                <div class="empty">
                    <h4>No payments in the last <?= (int) $monthsBack ?> months</h4>
                    <p>Record a payment and this chart fills in.</p>
                </div>
            <?php else: ?>
                <div class="chart">
                    <?php foreach ($months as $row): ?>
                        <?php $width = round($row['cents'] / $maxMonth * 100); ?>
                        <div class="chart-row">
                            <span class="chart-label"><?= e($row['label']) ?></span>
                            <span class="chart-track">
                                <span class="chart-bar alt" style="width: <?= (int) $width ?>%"></span>
                            </span>
                            <span class="chart-value"><?= e(display_money($row['cents'], $baseCurrency)) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <p class="hint">Paid in this period: <?= e(display_money($paidInRange, $baseCurrency)) ?></p>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <h3>Total paid</h3>
        <a class="panel-link" href="<?= e(url('payments/index.php')) ?>">Open payments</a>
    </div>
    <div class="panel-body tight">
        <?php if (!$paymentTotals): ?>
            <div class="empty">
                <h4>No payments recorded</h4>
                <p>Payment totals appear here once you record one.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data">
                    <thead>
                        <tr>
                            <th>Currency</th>
                            <th class="num">Payments</th>
                            <th class="num">Total paid</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($paymentTotals as $currency => $row): ?>
                        <tr>
                            <td class="cell-strong"><?= e($currency) ?></td>
                            <td class="num"><?= (int) $row['payments'] ?></td>
                            <td class="num"><?= e(display_money($row['cents'], $currency)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<p class="hint">
    Monthly cost is each active subscription's charge converted to one month:
    weekly × 52 ÷ 12, quarterly ÷ 3, yearly ÷ 12, custom × (365 ÷ 12) ÷ days.
</p>

<?php require __DIR__ . '/../templates/footer.php'; ?>
