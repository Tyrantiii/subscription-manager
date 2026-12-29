<?php
/**
 * Payment records.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function payment_count_for_subscription(int $subscriptionId, int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM payments WHERE subscription_id = ? AND user_id = ?');
    $stmt->execute([$subscriptionId, $userId]);
    return (int) $stmt->fetchColumn();
}

function payments_for_subscription(int $subscriptionId, int $userId): array
{
    $sql = 'SELECT * FROM payments
            WHERE subscription_id = ? AND user_id = ?
            ORDER BY payment_date DESC, id DESC';
    $stmt = db()->prepare($sql);
    $stmt->execute([$subscriptionId, $userId]);
    return $stmt->fetchAll();
}

/** Paged payment history with an optional subscription filter. */
function payments_list(int $userId, array $filters, int $page, int $perPage = 15): array
{
    $where = ['p.user_id = :uid'];
    $params = ['uid' => $userId];

    $subscriptionId = (int) ($filters['subscription_id'] ?? 0);
    if ($subscriptionId > 0) {
        $where[] = 'p.subscription_id = :sid';
        $params['sid'] = $subscriptionId;
    }

    $whereSql = implode(' AND ', $where);

    $countStmt = db()->prepare("SELECT COUNT(*) FROM payments p WHERE $whereSql");
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $pages = max(1, (int) ceil($total / $perPage));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT p.*, s.service_name, s.currency
            FROM payments p
            JOIN subscriptions s ON s.id = p.subscription_id
            WHERE $whereSql
            ORDER BY p.payment_date DESC, p.id DESC
            LIMIT $perPage OFFSET $offset";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);

    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'pages' => $pages, 'page' => $page];
}

function payments_recent(int $userId, int $limit = 5): array
{
    $sql = 'SELECT p.*, s.service_name, s.currency
            FROM payments p
            JOIN subscriptions s ON s.id = p.subscription_id
            WHERE p.user_id = ?
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT ' . (int) $limit;
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/**
 * Store a payment.
 *
 * The caller passes a one-time key that is unique in the payments table.
 * A second submit of the same form hits the unique index and is refused,
 * so a repeated click cannot create two payments.
 *
 * Returns ['ok' => bool, 'error' => string|null, 'duplicate' => bool].
 */
function payment_create(int $userId, int $subscriptionId, array $data, string $dedupeKey): array
{
    $pdo = db();

    // The subscription must belong to this user. Ownership is checked here,
    // not taken from the form.
    $sub = subscription_find($subscriptionId, $userId);
    if ($sub === null) {
        return ['ok' => false, 'duplicate' => false, 'error' => 'That subscription was not found.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'INSERT INTO payments
                (user_id, subscription_id, amount, payment_date, payment_method,
                 transaction_ref, notes, dedupe_key)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $userId,
            $subscriptionId,
            $data['amount'],
            $data['payment_date'],
            $data['payment_method'],
            $data['transaction_ref'] !== '' ? $data['transaction_ref'] : null,
            $data['notes'] !== '' ? $data['notes'] : null,
            $dedupeKey,
        ]);

        $paymentId = (int) $pdo->lastInsertId();
        $pdo->commit();

        return ['ok' => true, 'duplicate' => false, 'payment_id' => $paymentId, 'error' => null];
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e->getCode() === '23000') {
            return ['ok' => false, 'duplicate' => true, 'error' => 'That payment was already saved.'];
        }
        throw $e;
    }
}

/**
 * A single-use key for one payment form.
 * It is kept in the session as well as in the form, so the page can prove
 * the key came from a form it issued, and can refuse a key twice.
 */
function issue_dedupe_key(): string
{
    $key = bin2hex(random_bytes(32));
    $issued = $_SESSION['payment_keys'] ?? [];
    $issued[] = $key;
    $_SESSION['payment_keys'] = array_slice($issued, -20);
    return $key;
}

/** Remove a key from the session. False means it was never issued, or was used before. */
function consume_dedupe_key(string $key): bool
{
    $issued = $_SESSION['payment_keys'] ?? [];
    $position = array_search($key, $issued, true);
    if ($position === false) {
        return false;
    }
    unset($issued[$position]);
    $_SESSION['payment_keys'] = $issued;
    return true;
}

/** Total paid to one subscription, in cents, for its own currency. */
function payment_total_for_subscription(int $subscriptionId, int $userId): int
{
    $stmt = db()->prepare('SELECT COALESCE(SUM(amount), 0) FROM payments WHERE subscription_id = ? AND user_id = ?');
    $stmt->execute([$subscriptionId, $userId]);
    return money_to_cents((string) $stmt->fetchColumn());
}
