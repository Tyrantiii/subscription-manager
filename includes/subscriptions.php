<?php
/**
 * Subscription data access.
 * Every query is limited to the signed-in user's rows.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function categories_all(): array
{
    return db()->query('SELECT id, name, slug FROM categories ORDER BY name')->fetchAll();
}

function category_ids(): array
{
    static $ids = null;
    if ($ids === null) {
        $ids = array_map('intval', array_column(categories_all(), 'id'));
    }
    return $ids;
}

/** One subscription, only if the signed-in user owns it. */
function subscription_find(int $id, int $userId): ?array
{
    $sql = 'SELECT s.*, c.name AS category_name, c.slug AS category_slug
            FROM subscriptions s
            JOIN categories c ON c.id = s.category_id
            WHERE s.id = ? AND s.user_id = ?
            LIMIT 1';
    $stmt = db()->prepare($sql);
    $stmt->execute([$id, $userId]);
    return $stmt->fetch() ?: null;
}

/**
 * Paged list with search and filters.
 * The WHERE clause is built only from fixed strings; every value is bound.
 */
function subscriptions_list(int $userId, array $filters, int $page, int $perPage = 10): array
{
    $where = ['s.user_id = :uid'];
    $params = ['uid' => $userId];

    $search = trim((string) ($filters['q'] ?? ''));
    if ($search !== '') {
        $where[] = '(s.service_name LIKE :q1 OR s.description LIKE :q2)';
        $params['q1'] = '%' . $search . '%';
        $params['q2'] = '%' . $search . '%';
    }

    $status = (string) ($filters['status'] ?? '');
    if (in_array($status, subscription_statuses(), true)) {
        $where[] = 's.status = :status';
        $params['status'] = $status;
    }

    $categoryId = (int) ($filters['category_id'] ?? 0);
    if ($categoryId > 0) {
        $where[] = 's.category_id = :cat';
        $params['cat'] = $categoryId;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = db()->prepare("SELECT COUNT(*) FROM subscriptions s WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT s.*, c.name AS category_name, c.slug AS category_slug
            FROM subscriptions s
            JOIN categories c ON c.id = s.category_id
            WHERE $whereSql
            ORDER BY s.next_renewal_date ASC, s.service_name ASC
            LIMIT $perPage OFFSET $offset";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return [
        'rows'  => $stmt->fetchAll(),
        'total' => $total,
        'pages' => $pages,
        'page'  => $page,
    ];
}

function subscription_create(int $userId, array $data): int
{
    $sql = 'INSERT INTO subscriptions
            (user_id, category_id, service_name, description, cost, currency, billing_cycle,
             custom_interval_days, start_date, next_renewal_date, status, notes)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        $userId,
        $data['category_id'],
        $data['service_name'],
        $data['description'] !== '' ? $data['description'] : null,
        $data['cost'],
        $data['currency'],
        $data['billing_cycle'],
        $data['custom_interval_days'],
        $data['start_date'],
        $data['next_renewal_date'],
        $data['status'],
        $data['notes'] !== '' ? $data['notes'] : null,
    ]);

    return (int) db()->lastInsertId();
}

function subscription_update(int $id, int $userId, array $data): bool
{
    $sql = 'UPDATE subscriptions SET
                category_id = ?, service_name = ?, description = ?, cost = ?, currency = ?,
                billing_cycle = ?, custom_interval_days = ?, start_date = ?, next_renewal_date = ?,
                status = ?, notes = ?
            WHERE id = ? AND user_id = ?';

    $stmt = db()->prepare($sql);
    $stmt->execute([
        $data['category_id'],
        $data['service_name'],
        $data['description'] !== '' ? $data['description'] : null,
        $data['cost'],
        $data['currency'],
        $data['billing_cycle'],
        $data['custom_interval_days'],
        $data['start_date'],
        $data['next_renewal_date'],
        $data['status'],
        $data['notes'] !== '' ? $data['notes'] : null,
        $id,
        $userId,
    ]);

    return $stmt->rowCount() >= 0;
}

function subscription_set_status(int $id, int $userId, string $status): bool
{
    if (!in_array($status, subscription_statuses(), true)) {
        return false;
    }
    $stmt = db()->prepare('UPDATE subscriptions SET status = ? WHERE id = ? AND user_id = ?');
    $stmt->execute([$status, $id, $userId]);
    return $stmt->rowCount() > 0;
}

function subscription_move_renewal(int $id, int $userId, string $newDate): bool
{
    $stmt = db()->prepare('UPDATE subscriptions SET next_renewal_date = ? WHERE id = ? AND user_id = ?');
    $stmt->execute([$newDate, $id, $userId]);
    return $stmt->rowCount() > 0;
}

/**
 * Delete a subscription only when it has no payments.
 * Financial history must stay true, so the database holds a RESTRICT key too.
 */
function subscription_delete(int $id, int $userId): array
{
    $sub = subscription_find($id, $userId);
    if ($sub === null) {
        return [false, 'That subscription was not found.'];
    }

    $count = payment_count_for_subscription($id, $userId);
    if ($count > 0) {
        return [false, 'This subscription has ' . $count . ' payment'
            . ($count === 1 ? '' : 's') . '. Set it to cancelled to keep the history.'];
    }

    try {
        $stmt = db()->prepare('DELETE FROM subscriptions WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            return [false, 'This subscription still has records that depend on it.'];
        }
        throw $e;
    }

    return [true, 'Subscription deleted.'];
}

function subscription_counts_by_status(int $userId): array
{
    $stmt = db()->prepare('SELECT status, COUNT(*) AS total FROM subscriptions WHERE user_id = ? GROUP BY status');
    $stmt->execute([$userId]);

    $counts = ['active' => 0, 'paused' => 0, 'cancelled' => 0];
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['status']] = (int) $row['total'];
    }
    return $counts;
}

/** Active subscriptions that renew inside the reminder window. */
function subscriptions_due_soon(int $userId, int $days, int $limit = 6): array
{
    $windowEnd = date('Y-m-d', strtotime('+' . $days . ' days'));

    $sql = 'SELECT s.*, c.name AS category_name
            FROM subscriptions s
            JOIN categories c ON c.id = s.category_id
            WHERE s.user_id = ? AND s.status = \'active\'
              AND s.next_renewal_date <= ?
            ORDER BY s.next_renewal_date ASC
            LIMIT ' . (int) $limit;

    $stmt = db()->prepare($sql);
    $stmt->execute([$userId, $windowEnd]);
    return $stmt->fetchAll();
}

function subscriptions_recent(int $userId, int $limit = 5): array
{
    $sql = 'SELECT s.*, c.name AS category_name
            FROM subscriptions s
            JOIN categories c ON c.id = s.category_id
            WHERE s.user_id = ?
            ORDER BY s.created_at DESC, s.id DESC
            LIMIT ' . (int) $limit;

    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/** Small list for select boxes. */
function subscriptions_for_select(int $userId): array
{
    $sql = 'SELECT id, service_name, currency, cost, start_date, billing_cycle, custom_interval_days, next_renewal_date, status
            FROM subscriptions WHERE user_id = ? ORDER BY service_name';
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}
