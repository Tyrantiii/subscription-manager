<?php
/**
 * Adds sample data to the demo account.
 *
 * Run from the command line, from the project folder:
 *
 *     php tools/seed_demo.php
 *
 * It removes the demo account's own subscriptions, payments and reminders,
 * then writes a fresh set whose dates are counted from today. That keeps the
 * dashboard and the reminders meaningful whenever you run it.
 *
 * This file never changes any other account.
 */
if (PHP_SAPI !== 'cli') {
    exit('Run this file from the command line.');
}

define('APP_BOOTSTRAP', true);

require_once __DIR__ . '/../config/config.php';
date_default_timezone_set(APP_TIMEZONE);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/subscriptions.php';
require_once __DIR__ . '/../includes/payments.php';
require_once __DIR__ . '/../includes/notifications.php';

$pdo = db();

$stmt = $pdo->prepare('SELECT id, email, base_currency, reminder_lead_days FROM users WHERE email = ?');
$stmt->execute(['demo@example.com']);
$user = $stmt->fetch();

if (!$user) {
    exit("Demo account not found. Run sql/seed.sql first.\n");
}

$userId = (int) $user['id'];
$currency = $user['base_currency'];

// Clear only the demo account's own rows. Payments first, because
// subscriptions hold a RESTRICT key on them.
$pdo->prepare('DELETE FROM notifications WHERE user_id = ?')->execute([$userId]);
$pdo->prepare('DELETE FROM payments WHERE user_id = ?')->execute([$userId]);
$pdo->prepare('DELETE FROM subscriptions WHERE user_id = ?')->execute([$userId]);

$day = static fn (int $offset): string => date('Y-m-d', strtotime(($offset >= 0 ? '+' : '') . $offset . ' days'));
$monthsAgo = static fn (int $months): string => date('Y-m-d', strtotime('-' . $months . ' months'));

$categories = [];
foreach (categories_all() as $row) {
    $categories[$row['slug']] = (int) $row['id'];
}

// start_date is in the past; next_renewal_date is placed near today so the
// dashboard, the reminders and the reports all show something real.
$rows = [
    [
        'service_name' => 'Netflix',
        'category' => 'streaming',
        'description' => 'Standard plan, 2 screens',
        'cost' => '15.49',
        'cycle' => 'monthly',
        'custom' => null,
        'start' => $monthsAgo(5),
        'next' => $day(4),
        'notes' => null,
    ],
    [
        'service_name' => 'Spotify',
        'category' => 'music',
        'description' => 'Individual plan',
        'cost' => '9.99',
        'cycle' => 'monthly',
        'custom' => null,
        'start' => $monthsAgo(8),
        'next' => $day(12),
        'notes' => null,
    ],
    [
        'service_name' => 'Microsoft 365',
        'category' => 'software',
        'description' => 'Personal, yearly',
        'cost' => '69.99',
        'cycle' => 'yearly',
        'custom' => null,
        'start' => $monthsAgo(7),
        'next' => $day(60),
        'notes' => 'Renews once a year.',
    ],
    [
        'service_name' => 'Home fibre',
        'category' => 'internet',
        'description' => '20 Mbps monthly package',
        'cost' => '45.00',
        'cycle' => 'monthly',
        'custom' => null,
        'start' => $monthsAgo(14),
        'next' => $day(-2),
        'notes' => 'Paid at the end of each month.',
    ],
    [
        'service_name' => 'Gym membership',
        'category' => 'fitness',
        'description' => 'Monthly pass',
        'cost' => '30.00',
        'cycle' => 'monthly',
        'custom' => null,
        'start' => $monthsAgo(3),
        'next' => $day(6),
        'notes' => null,
    ],
];

$ids = [];
foreach ($rows as $row) {
    $ids[$row['service_name']] = subscription_create($userId, [
        'category_id' => $categories[$row['category']],
        'service_name' => $row['service_name'],
        'description' => $row['description'] ?? '',
        'cost' => $row['cost'],
        'currency' => $currency,
        'billing_cycle' => $row['cycle'],
        'custom_interval_days' => $row['custom'],
        'start_date' => $row['start'],
        'next_renewal_date' => $row['next'],
        'status' => 'active',
        'notes' => $row['notes'] ?? '',
    ]);
}

// Payments spread over the last three months, so the report chart has bars.
$payments = [
    ['Netflix', '15.49', 74, 'card', 'TXN-88213'],
    ['Netflix', '15.49', 44, 'card', 'TXN-90114'],
    ['Netflix', '15.49', 12, 'mobile_money', 'MP-55201'],
    ['Spotify', '9.99', 30, 'card', 'SP-77120'],
    ['Home fibre', '45.00', 62, 'bank_transfer', 'BT-3390'],
    ['Home fibre', '45.00', 32, 'mobile_money', 'MP-55187'],
    ['Gym membership', '30.00', 18, 'cash', ''],
];

$savedPayments = 0;
foreach ($payments as [$service, $amount, $daysAgo, $method, $reference]) {
    $result = payment_create($userId, $ids[$service], [
        'amount' => $amount,
        'payment_date' => $day(-$daysAgo),
        'payment_method' => $method,
        'transaction_ref' => $reference,
        'notes' => '',
    ], bin2hex(random_bytes(32)));

    if ($result['ok']) {
        $savedPayments++;
    }
}

$notices = notifications_sync($userId, (int) $user['reminder_lead_days']);

echo "Demo data written for {$user['email']}\n";
echo 'Subscriptions: ' . count($ids) . "\n";
echo "Payments: {$savedPayments}\n";
echo "Reminders created: {$notices}\n";
