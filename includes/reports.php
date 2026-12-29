<?php
/**
 * Report figures. Every value is a SUM or COUNT over the user's own rows.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/**
 * Monthly and yearly cost per currency.
 * Only active subscriptions count. Each cycle is converted to one month first,
 * because a weekly and a yearly charge cannot be added as they stand.
 */
function report_spend_by_currency(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT cost, currency, billing_cycle, custom_interval_days
         FROM subscriptions WHERE user_id = ? AND status = \'active\''
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $totals = [];
    foreach ($rows as $row) {
        $currency = $row['currency'];
        if (!isset($totals[$currency])) {
            $totals[$currency] = ['monthly' => 0, 'yearly' => 0, 'count' => 0];
        }
        $monthly = monthly_equivalent_cents(
            $row['cost'],
            $row['billing_cycle'],
            $row['custom_interval_days'] !== null ? (int) $row['custom_interval_days'] : null
        );
        $totals[$currency]['monthly'] += $monthly;
        $totals[$currency]['yearly']  += $monthly * 12;
        $totals[$currency]['count']++;
    }

    ksort($totals);
    return $totals;
}

/** Monthly cost per category, for one currency. */
function report_spend_by_category(int $userId, string $currency): array
{
    $sql = 'SELECT c.name, c.slug, s.cost, s.billing_cycle, s.custom_interval_days
            FROM subscriptions s
            JOIN categories c ON c.id = s.category_id
            WHERE s.user_id = ? AND s.status = \'active\' AND s.currency = ?
            ORDER BY c.name';
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId, $currency]);

    $byCategory = [];
    foreach ($stmt->fetchAll() as $row) {
        $key = $row['name'];
        if (!isset($byCategory[$key])) {
            $byCategory[$key] = ['name' => $row['name'], 'slug' => $row['slug'], 'monthly' => 0, 'count' => 0];
        }
        $byCategory[$key]['monthly'] += monthly_equivalent_cents(
            $row['cost'],
            $row['billing_cycle'],
            $row['custom_interval_days'] !== null ? (int) $row['custom_interval_days'] : null
        );
        $byCategory[$key]['count']++;
    }

    uasort($byCategory, static fn ($a, $b) => $b['monthly'] <=> $a['monthly']);
    return $byCategory;
}

function report_status_counts(int $userId): array
{
    $stmt = db()->prepare('SELECT status, COUNT(*) AS total FROM subscriptions WHERE user_id = ? GROUP BY status');
    $stmt->execute([$userId]);

    $counts = ['active' => 0, 'paused' => 0, 'cancelled' => 0];
    foreach ($stmt->fetchAll() as $row) {
        $counts[$row['status']] = (int) $row['total'];
    }
    return $counts;
}

/** Payment totals for the last $months months, in one currency. */
function report_payments_by_month(int $userId, string $currency, int $months = 6): array
{
    // Start of the first month in the range, worked out once in PHP.
    $fromDate = (new DateTimeImmutable(date('Y-m-01')))
        ->modify('-' . ($months - 1) . ' months')
        ->format('Y-m-d');

    $sql = 'SELECT DATE_FORMAT(p.payment_date, \'%Y-%m\') AS ym, SUM(p.amount) AS total
            FROM payments p
            JOIN subscriptions s ON s.id = p.subscription_id
            WHERE p.user_id = ?
              AND s.currency = ?
              AND p.payment_date >= ?
            GROUP BY ym
            ORDER BY ym';
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId, $currency, $fromDate]);

    $sums = [];
    foreach ($stmt->fetchAll() as $row) {
        $sums[$row['ym']] = money_to_cents((string) $row['total']);
    }

    $series = [];
    $cursor = new DateTimeImmutable($fromDate);
    for ($i = 0; $i < $months; $i++) {
        $key = $cursor->format('Y-m');
        $series[] = [
            'label' => $cursor->format('M Y'),
            'cents' => $sums[$key] ?? 0,
        ];
        $cursor = $cursor->modify('+1 month');
    }

    return $series;
}

/** Total amount paid per currency. */
function report_payment_totals(int $userId): array
{
    $sql = 'SELECT s.currency, SUM(p.amount) AS total, COUNT(*) AS payments
            FROM payments p
            JOIN subscriptions s ON s.id = p.subscription_id
            WHERE p.user_id = ?
            GROUP BY s.currency
            ORDER BY s.currency';
    $stmt = db()->prepare($sql);
    $stmt->execute([$userId]);

    $totals = [];
    foreach ($stmt->fetchAll() as $row) {
        $totals[$row['currency']] = [
            'cents'    => money_to_cents((string) $row['total']),
            'payments' => (int) $row['payments'],
        ];
    }
    return $totals;
}
