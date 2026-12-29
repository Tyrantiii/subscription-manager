<?php
/**
 * Subscription list with search, filters and paging.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

notifications_sync($userId, (int) $user['reminder_lead_days']);

$filters = [
    'q'           => query_string('q'),
    'status'      => query_string('status'),
    'category_id' => query_int('category_id'),
];
$page = max(1, query_int('page', 1));

$list = subscriptions_list($userId, $filters, $page, 10);
$categories = categories_all();
$counts = subscription_counts_by_status($userId);
$totalSubscriptions = array_sum($counts);
$hasFilters = $filters['q'] !== '' || $filters['status'] !== '' || $filters['category_id'] > 0;

$pageTitle = 'Subscriptions';
$activeNav = 'subscriptions';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Subscriptions</h2>
        <p><?= (int) $totalSubscriptions ?> total · <?= (int) $counts['active'] ?> active</p>
    </div>
    <div class="head-actions">
        <a class="btn btn-primary" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
    </div>
</div>

<div class="panel">
    <form class="filters" method="get" action="<?= e(url('subscriptions/index.php')) ?>">
        <div class="field grow">
            <label for="q">Search</label>
            <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>"
                   class="form-control" placeholder="Service name or description"
                   data-live-search autocomplete="off">
            <div class="hint" data-live-note hidden></div>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status" class="form-select">
                <option value="">All</option>
                <?php foreach (subscription_statuses() as $status): ?>
                    <option value="<?= e($status) ?>" <?= $filters['status'] === $status ? 'selected' : '' ?>>
                        <?= e(status_label($status)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="category_id">Category</label>
            <select id="category_id" name="category_id" class="form-select">
                <option value="">All</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>"
                        <?= (int) $filters['category_id'] === (int) $category['id'] ? 'selected' : '' ?>>
                        <?= e($category['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <button type="submit" class="btn">Apply</button>
        </div>
        <?php if ($hasFilters): ?>
            <div class="field">
                <a class="btn btn-sm" href="<?= e(url('subscriptions/index.php')) ?>">Clear</a>
            </div>
        <?php endif; ?>
    </form>

    <?php if (!$list['rows']): ?>
        <div class="empty">
            <?php if ($hasFilters): ?>
                <h4>No match</h4>
                <p>No subscription matches these filters. Try clearing them.</p>
            <?php else: ?>
                <h4>No subscriptions yet</h4>
                <p>Record the services you pay for to track cost and renewals.</p>
                <a class="btn btn-primary" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data" data-live-table>
                <thead>
                    <tr>
                        <th>Service</th>
                        <th class="num">Cost</th>
                        <th>Cycle</th>
                        <th>Next renewal</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($list['rows'] as $sub): ?>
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
                        <td class="num"><?= e(display_amount($sub['cost'], $sub['currency'])) ?></td>
                        <td class="nowrap"><?= e(cycle_label($sub['billing_cycle'], $sub['custom_interval_days'] !== null ? (int) $sub['custom_interval_days'] : null)) ?></td>
                        <td class="nowrap">
                            <?= e(format_date($sub['next_renewal_date'])) ?>
                            <div class="cell-sub"><?= e($state['label']) ?></div>
                        </td>
                        <td>
                            <span class="pill <?= e(status_class($sub['status'])) ?>">
                                <?= e(status_label($sub['status'])) ?>
                            </span>
                        </td>
                        <td class="row-actions">
                            <a href="<?= e(url('subscriptions/view.php?id=' . (int) $sub['id'])) ?>">View</a>
                            <a href="<?= e(url('subscriptions/edit.php?id=' . (int) $sub['id'])) ?>">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php render_pagination($list['page'], $list['pages'], [
            'q'           => $filters['q'],
            'status'      => $filters['status'],
            'category_id' => $filters['category_id'],
        ]); ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../templates/footer.php'; ?>
