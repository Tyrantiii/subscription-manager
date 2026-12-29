<?php
/**
 * Subscription list with search, filters, paging and three layouts.
 *
 * The same records are drawn once. The buttons on the right only change a
 * class on the list, so grid, compact grid and list show the same data and
 * every link works in all three.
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

$otherCategoryId = 0;
foreach ($categories as $category) {
    if ($category['slug'] === 'other') {
        $otherCategoryId = (int) $category['id'];
        break;
    }
}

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
        <?php if ($otherCategoryId > 0): ?>
            <a class="btn btn-sm<?= $filters['category_id'] === $otherCategoryId ? ' btn-primary' : '' ?>"
               href="<?= e(url('subscriptions/index.php' . with_query([], ['category_id' => $otherCategoryId]))) ?>"
               title="Show only subscriptions in the Other category">
                <?= $filters['category_id'] === $otherCategoryId ? 'Other only ✓' : 'Other only' ?>
            </a>
        <?php endif; ?>
        <div class="view-switch" role="group" aria-label="Layout">
            <button type="button" class="view-btn" data-view-btn="grid" aria-pressed="true" title="Grid view">
                <svg class="view-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3.5" y="3.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="3.5" width="7" height="7" rx="1.5"/>
                    <rect x="3.5" y="13.5" width="7" height="7" rx="1.5"/><rect x="13.5" y="13.5" width="7" height="7" rx="1.5"/>
                </svg>
                <span class="view-btn-text">Grid</span>
            </button>
            <button type="button" class="view-btn" data-view-btn="compact" aria-pressed="false" title="Compact grid view">
                <svg class="view-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3.5" y="4.5" width="5" height="5" rx="1"/><rect x="10.5" y="4.5" width="5" height="5" rx="1"/><rect x="17.5" y="4.5" width="3" height="5" rx="1"/>
                    <rect x="3.5" y="14.5" width="5" height="5" rx="1"/><rect x="10.5" y="14.5" width="5" height="5" rx="1"/><rect x="17.5" y="14.5" width="3" height="5" rx="1"/>
                </svg>
                <span class="view-btn-text">Compact</span>
            </button>
            <button type="button" class="view-btn" data-view-btn="list" aria-pressed="false" title="List view">
                <svg class="view-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 6h16"/><path d="M4 12h16"/><path d="M4 18h16"/>
                </svg>
                <span class="view-btn-text">List</span>
            </button>
        </div>
        <a class="btn btn-primary" href="<?= e(url('subscriptions/create.php')) ?>">Add subscription</a>
    </div>
</div>

<div class="panel">
    <form class="filters" method="get" action="<?= e(url('subscriptions/index.php')) ?>">
        <div class="field grow">
            <label for="q">Search</label>
            <div class="search-row">
                <input type="text" id="q" name="q" value="<?= e($filters['q']) ?>"
                       class="form-control" placeholder="Service name or description"
                       data-live-search autocomplete="off">
                <button type="submit" class="btn btn-primary">Search</button>
            </div>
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
            <button type="submit" class="btn">Filter</button>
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
        <div class="subs-view" data-subs-view data-view="grid">
            <?php foreach ($list['rows'] as $sub): ?>
                <?php
                $state = renewal_state($sub['next_renewal_date']);
                $renewalPill = $state['class'] === 'muted' ? '' : ' ' . $state['class'];
                $interval = $sub['custom_interval_days'] !== null ? (int) $sub['custom_interval_days'] : null;
                ?>
                <article class="sub-card" data-live-item>
                    <div class="sub-head">
                        <?= brand_logo($sub['service_name'], 'is-lg') ?>
                        <div class="sub-id">
                            <a class="sub-name" href="<?= e(url('subscriptions/view.php?id=' . (int) $sub['id'])) ?>">
                                <?= e($sub['service_name']) ?>
                            </a>
                            <div class="sub-cat"><?= e($sub['category_name']) ?></div>
                        </div>
                        <span class="pill <?= e(status_class($sub['status'])) ?>">
                            <?= e(status_label($sub['status'])) ?>
                        </span>
                    </div>

                    <dl class="sub-meta">
                        <div>
                            <dt>Cost</dt>
                            <dd><?= e(display_amount($sub['cost'], $sub['currency'])) ?></dd>
                        </div>
                        <div>
                            <dt>Cycle</dt>
                            <dd><?= e(cycle_label($sub['billing_cycle'], $interval)) ?></dd>
                        </div>
                        <div>
                            <dt>Next renewal</dt>
                            <dd>
                                <span class="nowrap"><?= e(format_date($sub['next_renewal_date'])) ?></span>
                                <span class="pill<?= e($renewalPill) ?>"><?= e($state['label']) ?></span>
                            </dd>
                        </div>
                    </dl>

                    <div class="sub-foot">
                        <a class="btn btn-sm" href="<?= e(url('subscriptions/view.php?id=' . (int) $sub['id'])) ?>">View</a>
                        <a class="btn btn-sm" href="<?= e(url('subscriptions/edit.php?id=' . (int) $sub['id'])) ?>">Edit</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <div class="empty" data-live-empty hidden>
            <h4>No match on this page</h4>
            <p>Nothing on this page matches your search. Use Apply to search every subscription.</p>
        </div>

        <?php render_pagination($list['page'], $list['pages'], [
            'q'           => $filters['q'],
            'status'      => $filters['status'],
            'category_id' => $filters['category_id'],
        ]); ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../templates/footer.php'; ?>
