<?php
/**
 * Renewal reminders.
 *
 * Notices are created when a page is opened, by one query. There is no cron
 * job and no email. A notice is unique per subscription, type and due date,
 * so opening a page ten times still leaves one notice.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function notifications_sync(int $userId, int $leadDays): int
{
    // The window is worked out in PHP, so no value has to sit inside an
    // INTERVAL expression in the SQL string.
    $windowEnd = date('Y-m-d', strtotime('+' . $leadDays . ' days'));

    $sql = 'SELECT id, service_name, cost, currency, next_renewal_date
            FROM subscriptions
            WHERE user_id = ?
              AND status = \'active\'
              AND next_renewal_date <= ?';

    $stmt = db()->prepare($sql);
    $stmt->execute([$userId, $windowEnd]);
    $rows = $stmt->fetchAll();

    if (!$rows) {
        return 0;
    }

    $insert = db()->prepare(
        'INSERT IGNORE INTO notifications (user_id, subscription_id, type, message, due_date)
         VALUES (?, ?, \'renewal\', ?, ?)'
    );

    $created = 0;
    foreach ($rows as $row) {
        $message = $row['service_name'] . ' renews on ' . format_date($row['next_renewal_date'])
            . ' (' . display_amount($row['cost'], $row['currency']) . ')';
        $insert->execute([$userId, (int) $row['id'], $message, $row['next_renewal_date']]);
        $created += $insert->rowCount();
    }

    return $created;
}

function notifications_unread_count(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

function notifications_list(int $userId, string $filter, int $page, int $perPage = 15): array
{
    $where = ['n.user_id = :uid'];
    $params = ['uid' => $userId];

    if ($filter === 'unread') {
        $where[] = 'n.is_read = 0';
    } elseif ($filter === 'read') {
        $where[] = 'n.is_read = 1';
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = db()->prepare("SELECT COUNT(*) FROM notifications n WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT n.*, s.service_name
            FROM notifications n
            LEFT JOIN subscriptions s ON s.id = n.subscription_id
            WHERE $whereSql
            ORDER BY n.is_read ASC, n.due_date ASC, n.id DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
}

function notifications_recent(int $userId, int $limit = 4): array
{
    $sql = 'SELECT n.*, s.service_name
            FROM notifications n
            LEFT JOIN subscriptions s ON s.id = n.subscription_id
            WHERE n.user_id = ? AND n.is_read = 0
            ORDER BY n.due_date ASC
            LIMIT ' . (int) $limit;
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function notification_mark_read(int $id, int $userId): bool
{
    $stmt = db()->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ? AND is_read = 0');
    $stmt->execute([$id, $userId]);
    return $stmt->rowCount() > 0;
}

function notifications_mark_all_read(int $userId): int
{
    $stmt = db()->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return $stmt->rowCount();
}
