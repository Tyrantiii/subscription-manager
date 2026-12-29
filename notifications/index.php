<?php
/**
 * Renewal reminders and their history.
 */
require_once __DIR__ . '/../includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$leadDays = (int) $user['reminder_lead_days'];

notifications_sync($userId, $leadDays);

$filter = query_string('filter', 'all');
if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}
$page = max(1, query_int('page', 1));

$list = notifications_list($userId, $filter, $page, 15);
$unread = notifications_unread_count($userId);

$pageTitle = 'Reminders';
$activeNav = 'reminders';
require __DIR__ . '/../templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Reminders</h2>
        <p>
            A reminder is created when a renewal is <?= (int) $leadDays ?> days away.
            <?= (int) $unread ?> unread.
        </p>
    </div>
    <div class="head-actions">
        <?php if ($unread > 0): ?>
            <form method="post" action="<?= e(url('notifications/mark_read.php')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="all">
                <button type="submit" class="btn">Mark all read</button>
            </form>
        <?php endif; ?>
        <a class="btn" href="<?= e(url('settings.php')) ?>">Change reminder days</a>
    </div>
</div>

<div class="panel">
    <div class="filters">
        <?php foreach (['all' => 'All', 'unread' => 'Unread', 'read' => 'Read'] as $key => $label): ?>
            <a class="btn btn-sm<?= $filter === $key ? ' btn-primary' : '' ?>"
               href="<?= e(url('notifications/index.php?filter=' . $key)) ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </div>

    <?php if (!$list['rows']): ?>
        <div class="empty">
            <h4>No reminders</h4>
            <p>
                <?= $filter === 'all'
                    ? 'Nothing is due inside your reminder window. Notices appear here automatically.'
                    : 'No reminders in this view.' ?>
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($list['rows'] as $notice): ?>
            <div class="notice<?= (int) $notice['is_read'] === 0 ? ' is-unread' : '' ?>">
                <?php if ((int) $notice['is_read'] === 0): ?>
                    <span class="notice-dot"></span>
                <?php else: ?>
                    <span class="notice-dot" style="background:#D0D5DD"></span>
                <?php endif; ?>

                <div class="notice-body">
                    <div class="notice-text">
                        <?php if ($notice['subscription_id']): ?>
                            <a href="<?= e(url('subscriptions/view.php?id=' . (int) $notice['subscription_id'])) ?>">
                                <?= e($notice['message']) ?>
                            </a>
                        <?php else: ?>
                            <?= e($notice['message']) ?>
                        <?php endif; ?>
                    </div>
                    <div class="notice-meta">
                        <span>Due <?= e(format_date($notice['due_date'])) ?></span>
                        <span>Created <?= e(format_date($notice['created_at'])) ?></span>
                        <?php if ((int) $notice['is_read'] === 1): ?>
                            <span>Read <?= e(format_date($notice['read_at'])) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if ((int) $notice['is_read'] === 0): ?>
                    <div class="notice-actions">
                        <form method="post" action="<?= e(url('notifications/mark_read.php')) ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="one">
                            <input type="hidden" name="id" value="<?= (int) $notice['id'] ?>">
                            <button type="submit" class="btn btn-sm">Mark read</button>
                        </form>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>

        <?php render_pagination($list['page'], $list['pages'], ['filter' => $filter]); ?>
    <?php endif; ?>
</div>

<p class="hint">
    Reminders are created while you use the application. There is no email or text message service.
</p>

<?php require __DIR__ . '/../templates/footer.php'; ?>
