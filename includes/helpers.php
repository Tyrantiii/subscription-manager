<?php
/**
 * Small shared functions: escaping, links, messages, money, dates.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** Escape text for HTML output. Every value printed in a template goes through this. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Build an application URL that works at the domain root and in a sub folder. */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/** Queue a message for the next page. */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Read and clear all queued messages. */
function take_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $flashes;
}

/** The eye button that shows or hides one password field. */
function password_toggle(string $fieldId): string
{
    return '<button type="button" class="password-toggle is-icon" data-toggle-password="' . e($fieldId) . '"'
        . ' aria-label="Show password" aria-pressed="false" title="Show password">'
        . '<svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="M2 12s3.5-6.5 10-6.5S22 12 22 12s-3.5 6.5-10 6.5S2 12 2 12Z"/>'
        . '<circle cx="12" cy="12" r="2.8"/></svg>'
        . '<svg class="eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        . '<path d="m3 3 18 18"/>'
        . '<path d="M10.6 6.1A11 11 0 0 1 12 6c6.5 0 10 6 10 6a17 17 0 0 1-3.2 3.8"/>'
        . '<path d="M6.6 6.9A17 17 0 0 0 2 12s3.5 6 10 6c1.6 0 3-.4 4.3-1"/>'
        . '<path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>'
        . '</button>';
}

/** Keep submitted values after a validation error. */
function keep_form(array $data): void
{
    $_SESSION['form_old'] = $data;
}

function pull_form(): array
{
    $old = $_SESSION['form_old'] ?? [];
    unset($_SESSION['form_old']);
    return $old;
}

function input_string(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;
    return is_string($value) ? trim($value) : $default;
}

function input_int(string $key, int $default = 0): int
{
    $value = filter_input(INPUT_POST, $key, FILTER_VALIDATE_INT);
    if ($value === null || $value === false) {
        $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    }
    return ($value === null || $value === false) ? $default : (int) $value;
}

function query_int(string $key, int $default = 0): int
{
    $value = filter_input(INPUT_GET, $key, FILTER_VALIDATE_INT);
    return ($value === null || $value === false) ? $default : (int) $value;
}

function query_string(string $key, string $default = ''): string
{
    $value = filter_input(INPUT_GET, $key, FILTER_UNSAFE_RAW);
    if (!is_string($value)) {
        return $default;
    }
    return trim($value);
}

/* ---------------------------------------------------------------- money */

/**
 * Money is stored as DECIMAL(10,2). It is added as whole cents, because
 * PHP floats drift: 0.1 + 0.2 is not 0.3 in binary floating point.
 */
function money_to_cents(string|int|float $amount): int
{
    return (int) round(((float) $amount) * 100);
}

function cents_to_decimal(int $cents): string
{
    return number_format($cents / 100, 2, '.', '');
}

function display_money(int $cents, string $currency): string
{
    return $currency . ' ' . number_format($cents / 100, 2, '.', ',');
}

function display_amount(string|int|float $amount, string $currency): string
{
    return display_money(money_to_cents((string) $amount), $currency);
}

/** Monthly equivalent of one billing cycle, in cents. */
function monthly_equivalent_cents(string|int|float $cost, string $cycle, ?int $intervalDays = null): int
{
    $cents = money_to_cents((string) $cost);

    return match ($cycle) {
        'weekly'    => (int) round($cents * 52 / 12),
        'monthly'   => $cents,
        'quarterly' => (int) round($cents / 3),
        'yearly'    => (int) round($cents / 12),
        'custom'    => $intervalDays && $intervalDays > 0
            ? (int) round($cents * (365 / 12) / $intervalDays)
            : 0,
        default     => 0,
    };
}

/* ---------------------------------------------------------------- dates */

function format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '—';
    }
    // The format comes from the user's General preferences.
    $format = (string) ($GLOBALS['sms_date_format'] ?? 'j M Y');
    if (!array_key_exists($format, date_format_options())) {
        $format = 'j M Y';
    }
    return date($format, $ts);
}

function today(): string
{
    return date('Y-m-d');
}

/** Whole days from today to a date. Positive is in the future. */
function days_from_today(string $date): int
{
    $today = new DateTimeImmutable('today');
    $target = new DateTimeImmutable($date);
    return (int) $today->diff($target)->format('%r%a');
}

/**
 * Text and CSS class for a renewal date.
 * The system never moves a date by itself, so "overdue" is a true state.
 */
function renewal_state(?string $date): array
{
    if ($date === null || $date === '') {
        return ['label' => 'No date', 'class' => 'muted'];
    }

    $days = days_from_today($date);

    if ($days < 0) {
        return ['label' => 'Overdue by ' . abs($days) . ' day' . (abs($days) === 1 ? '' : 's'), 'class' => 'danger'];
    }
    if ($days === 0) {
        return ['label' => 'Due today', 'class' => 'warn'];
    }
    if ($days <= 7) {
        return ['label' => 'In ' . $days . ' day' . ($days === 1 ? '' : 's'), 'class' => 'warn'];
    }
    return ['label' => 'In ' . $days . ' days', 'class' => 'ok'];
}

/**
 * Add months to a date and clamp to the last day of the target month.
 * 31 Jan + 1 month -> 28 Feb (or 29 Feb). 31 Jan + 2 months -> 31 Mar.
 */
function add_months_clamped(string $date, int $months): string
{
    $start = new DateTimeImmutable($date);
    $anchorDay = (int) $start->format('j');

    $firstOfTarget = $start
        ->modify('first day of this month')
        ->modify(($months >= 0 ? '+' : '') . $months . ' months');

    $lastDayOfTarget = (int) $firstOfTarget->format('t');

    $clamped = $firstOfTarget->setDate(
        (int) $firstOfTarget->format('Y'),
        (int) $firstOfTarget->format('n'),
        min($anchorDay, $lastDayOfTarget)
    );

    return $clamped->format('Y-m-d');
}

/**
 * The date n cycles after the start date.
 * Always counted from start_date, never from the previous renewal date,
 * so the anchor day cannot drift earlier.
 */
function renewal_nth_date(string $startDate, string $cycle, ?int $intervalDays, int $n): string
{
    return match ($cycle) {
        'weekly'    => (new DateTimeImmutable($startDate))
                            ->modify('+' . (7 * $n) . ' days')->format('Y-m-d'),
        'monthly'   => add_months_clamped($startDate, $n),
        'quarterly' => add_months_clamped($startDate, 3 * $n),
        'yearly'    => add_months_clamped($startDate, 12 * $n),
        'custom'    => (new DateTimeImmutable($startDate))
                            ->modify('+' . (max(1, (int) $intervalDays) * $n) . ' days')->format('Y-m-d'),
        default     => $startDate,
    };
}

/** The first renewal date on or after $fromDate. */
function renewal_first_on_or_after(string $startDate, string $cycle, ?int $intervalDays, string $fromDate): string
{
    for ($n = 1; $n <= 2000; $n++) {
        $candidate = renewal_nth_date($startDate, $cycle, $intervalDays, $n);
        if ($candidate >= $fromDate) {
            return $candidate;
        }
    }
    return $startDate;
}

/** The next renewal date strictly after $currentDate. Used when a payment is recorded. */
function renewal_next_after(string $startDate, string $cycle, ?int $intervalDays, string $currentDate): string
{
    for ($n = 1; $n <= 2000; $n++) {
        $candidate = renewal_nth_date($startDate, $cycle, $intervalDays, $n);
        if ($candidate > $currentDate) {
            return $candidate;
        }
    }
    return $currentDate;
}

/** The next few renewal dates, for the details page. */
function renewal_preview(string $startDate, string $cycle, ?int $intervalDays, string $fromDate, int $count = 3): array
{
    $dates = [];
    $cursor = date('Y-m-d', strtotime($fromDate . ' -1 day'));
    for ($i = 0; $i < $count; $i++) {
        $cursor = renewal_next_after($startDate, $cycle, $intervalDays, $cursor);
        $dates[] = $cursor;
    }
    return $dates;
}

/* --------------------------------------------------------------- labels */

function cycle_label(string $cycle, ?int $intervalDays = null): string
{
    return match ($cycle) {
        'weekly'    => 'Weekly',
        'monthly'   => 'Monthly',
        'quarterly' => 'Quarterly',
        'yearly'    => 'Yearly',
        'custom'    => 'Every ' . (int) $intervalDays . ' days',
        default     => ucfirst($cycle),
    };
}

function status_label(string $status): string
{
    return match ($status) {
        'active'    => 'Active',
        'paused'    => 'Paused',
        'cancelled' => 'Cancelled',
        default     => ucfirst($status),
    };
}

function status_class(string $status): string
{
    return match ($status) {
        'active'    => 'ok',
        'paused'    => 'warn',
        'cancelled' => 'muted',
        default     => 'muted',
    };
}

function payment_method_label(string $method): string
{
    return match ($method) {
        'card'          => 'Card',
        'mobile_money'  => 'Mobile money',
        'bank_transfer' => 'Bank transfer',
        'cash'          => 'Cash',
        'other'         => 'Other',
        default         => ucfirst($method),
    };
}

function billing_cycles(): array
{
    return ['weekly', 'monthly', 'quarterly', 'yearly', 'custom'];
}

function payment_methods(): array
{
    return ['card', 'mobile_money', 'bank_transfer', 'cash', 'other'];
}

function subscription_statuses(): array
{
    return ['active', 'paused', 'cancelled'];
}

/** Build a query string that keeps the current filters but changes one value. */
function with_query(array $base, array $changes): string
{
    $merged = array_merge($base, $changes);
    $merged = array_filter($merged, static fn ($v) => $v !== '' && $v !== null && $v !== 0);
    return $merged ? '?' . http_build_query($merged) : '';
}

/** Print pager links. $baseQuery holds the filters that must survive the page change. */
function render_pagination(int $page, int $pages, array $baseQuery): void
{
    if ($pages <= 1) {
        return;
    }
    echo '<nav class="pager" aria-label="Pages">';
    if ($page > 1) {
        echo '<a class="pager-link" href="' . e(with_query($baseQuery, ['page' => $page - 1])) . '">Previous</a>';
    }
    echo '<span class="pager-info">Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) {
        echo '<a class="pager-link" href="' . e(with_query($baseQuery, ['page' => $page + 1])) . '">Next</a>';
    }
    echo '</nav>';
}
