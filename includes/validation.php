<?php
/**
 * Server-side validation. Every form is checked here, whatever the browser did.
 * Each function returns [clean values, list of error messages].
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function is_valid_date(string $value): bool
{
    $d = DateTimeImmutable::createFromFormat('Y-m-d', $value);
    return $d instanceof DateTimeImmutable && $d->format('Y-m-d') === $value;
}

function valid_currency_code(string $value): bool
{
    return (bool) preg_match('/^[A-Z]{3}$/', $value);
}

function validate_registration(array $in): array
{
    $errors = [];

    $name = trim((string) ($in['full_name'] ?? ''));
    $username = strtolower(trim((string) ($in['username'] ?? '')));
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    $password = (string) ($in['password'] ?? '');
    $confirm = (string) ($in['password_confirm'] ?? '');

    if ($name === '') {
        $errors['full_name'] = 'Enter your name.';
    } elseif (mb_strlen($name) > 100) {
        $errors['full_name'] = 'Name must be 100 characters or fewer.';
    }

    if ($username === '') {
        $errors['username'] = 'Enter a username.';
    } elseif (!preg_match('/^[a-z0-9][a-z0-9_.]{2,29}$/', $username)) {
        $errors['username'] = 'Use 3 to 30 characters: letters, numbers, dot or underscore. Start with a letter or number.';
    }

    if ($email === '') {
        $errors['email'] = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    } elseif (mb_strlen($email) > 190) {
        $errors['email'] = 'Email must be 190 characters or fewer.';
    }

    if (strlen($password) < 8) {
        $errors['password'] = 'Use at least 8 characters.';
    } elseif (strlen($password) > 72) {
        // bcrypt ignores bytes after 72, so we refuse them instead of hiding it.
        $errors['password'] = 'Use 72 characters or fewer.';
    }

    if ($confirm !== $password) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    }

    return [[
        'full_name' => $name,
        'username'  => $username,
        'email'     => $email,
        'password'  => $password,
    ], $errors];
}

function validate_subscription(array $in, array $categoryIds): array
{
    $errors = [];

    $serviceName = trim((string) ($in['service_name'] ?? ''));
    $categoryId = (int) ($in['category_id'] ?? 0);
    $description = trim((string) ($in['description'] ?? ''));
    $cost = trim((string) ($in['cost'] ?? ''));
    $currency = strtoupper(trim((string) ($in['currency'] ?? '')));
    $cycle = trim((string) ($in['billing_cycle'] ?? ''));
    $customDays = trim((string) ($in['custom_interval_days'] ?? ''));
    $startDate = trim((string) ($in['start_date'] ?? ''));
    $nextDate = trim((string) ($in['next_renewal_date'] ?? ''));
    $status = trim((string) ($in['status'] ?? ''));
    $notes = trim((string) ($in['notes'] ?? ''));

    if ($serviceName === '') {
        $errors['service_name'] = 'Enter the service name.';
    } elseif (mb_strlen($serviceName) > 100) {
        $errors['service_name'] = 'Use 100 characters or fewer.';
    }

    if (!in_array($categoryId, $categoryIds, true)) {
        $errors['category_id'] = 'Choose a category.';
    }

    if (mb_strlen($description) > 255) {
        $errors['description'] = 'Use 255 characters or fewer.';
    }

    if ($cost === '') {
        $errors['cost'] = 'Enter the cost.';
    } elseif (!is_numeric($cost)) {
        $errors['cost'] = 'Cost must be a number.';
    } else {
        $costCents = money_to_cents($cost);
        if ($costCents < 0) {
            $errors['cost'] = 'Cost cannot be negative.';
        } elseif ($costCents > 9999999999) {
            $errors['cost'] = 'Cost is too large.';
        }
        $cost = cents_to_decimal($costCents);
    }

    if (!valid_currency_code($currency)) {
        $errors['currency'] = 'Use a three-letter currency code, for example USD or TZS.';
    }

    if (!in_array($cycle, billing_cycles(), true)) {
        $errors['billing_cycle'] = 'Choose a billing cycle.';
    }

    $customInterval = null;
    if ($cycle === 'custom') {
        if ($customDays === '' || !ctype_digit($customDays)) {
            $errors['custom_interval_days'] = 'Enter the number of days.';
        } else {
            $customInterval = (int) $customDays;
            if ($customInterval < 1 || $customInterval > 366) {
                $errors['custom_interval_days'] = 'Use a number from 1 to 366.';
            }
        }
    }

    if (!is_valid_date($startDate)) {
        $errors['start_date'] = 'Choose the start date.';
    }

    if (!is_valid_date($nextDate)) {
        $errors['next_renewal_date'] = 'Choose the next renewal date.';
    } elseif (is_valid_date($startDate) && $nextDate < $startDate) {
        $errors['next_renewal_date'] = 'The renewal date cannot be before the start date.';
    }

    if (!in_array($status, subscription_statuses(), true)) {
        $errors['status'] = 'Choose a status.';
    }

    if (mb_strlen($notes) > 2000) {
        $errors['notes'] = 'Notes must be 2000 characters or fewer.';
    }

    return [[
        'service_name'         => $serviceName,
        'category_id'          => $categoryId,
        'description'          => $description,
        'cost'                 => $cost,
        'currency'             => $currency,
        'billing_cycle'        => $cycle,
        'custom_interval_days' => $customInterval,
        'start_date'           => $startDate,
        'next_renewal_date'    => $nextDate,
        'status'               => $status,
        'notes'                => $notes,
    ], $errors];
}

function validate_payment(array $in): array
{
    $errors = [];

    $amount = trim((string) ($in['amount'] ?? ''));
    $date = trim((string) ($in['payment_date'] ?? ''));
    $method = trim((string) ($in['payment_method'] ?? ''));
    $reference = trim((string) ($in['transaction_ref'] ?? ''));
    $notes = trim((string) ($in['notes'] ?? ''));

    if ($amount === '') {
        $errors['amount'] = 'Enter the amount paid.';
    } elseif (!is_numeric($amount)) {
        $errors['amount'] = 'Amount must be a number.';
    } else {
        $cents = money_to_cents($amount);
        if ($cents <= 0) {
            $errors['amount'] = 'Amount must be more than zero.';
        } elseif ($cents > 9999999999) {
            $errors['amount'] = 'Amount is too large.';
        }
        $amount = cents_to_decimal($cents);
    }

    if (!is_valid_date($date)) {
        $errors['payment_date'] = 'Choose the payment date.';
    } elseif ($date > today()) {
        $errors['payment_date'] = 'The payment date cannot be in the future.';
    }

    if (!in_array($method, payment_methods(), true)) {
        $errors['payment_method'] = 'Choose the payment method.';
    }

    if (mb_strlen($reference) > 100) {
        $errors['transaction_ref'] = 'Use 100 characters or fewer.';
    }

    if (mb_strlen($notes) > 255) {
        $errors['notes'] = 'Use 255 characters or fewer.';
    }

    return [[
        'amount'          => $amount,
        'payment_date'    => $date,
        'payment_method'  => $method,
        'transaction_ref' => $reference,
        'notes'           => $notes,
    ], $errors];
}

function validate_settings(array $in): array
{
    $errors = [];

    $name = trim((string) ($in['full_name'] ?? ''));
    $currency = strtoupper(trim((string) ($in['base_currency'] ?? '')));
    $days = trim((string) ($in['reminder_lead_days'] ?? ''));

    if ($name === '') {
        $errors['full_name'] = 'Enter your name.';
    } elseif (mb_strlen($name) > 100) {
        $errors['full_name'] = 'Name must be 100 characters or fewer.';
    }

    if (!valid_currency_code($currency)) {
        $errors['base_currency'] = 'Use a three-letter currency code.';
    }

    if ($days === '' || !ctype_digit($days)) {
        $errors['reminder_lead_days'] = 'Enter a whole number of days.';
    } elseif ((int) $days < 1 || (int) $days > 60) {
        $errors['reminder_lead_days'] = 'Use a number from 1 to 60.';
    }

    return [[
        'full_name'         => $name,
        'base_currency'     => $currency,
        'reminder_lead_days' => (int) $days,
    ], $errors];
}
