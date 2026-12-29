<?php
/**
 * Per-user preferences: appearance, wallpaper, display density and
 * general options. One row per user in user_preferences.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function date_format_options(): array
{
    return [
        'j M Y'  => '29 Dec 2026',
        'd/m/Y'  => '29/12/2026',
        'm/d/Y'  => '12/29/2026',
        'Y-m-d'  => '2026-12-29',
        'd M Y'  => '29 December 2026',
    ];
}

function theme_mode_options(): array
{
    return [
        'light'  => 'Light mode',
        'dark'   => 'Dark mode',
        'system' => 'System default',
        'auto'   => 'Auto theme',
    ];
}

function default_preferences(): array
{
    return [
        'theme_mode'             => 'system',
        'auto_dark_from'         => '19:00:00',
        'auto_light_from'        => '07:00:00',
        'theme_name'             => 'default',
        'wallpaper'              => 'none',
        'wallpaper_opacity'      => 35,
        'wallpaper_blur'         => 12,
        'wallpaper_brightness'   => 100,
        'wallpaper_saturation'   => 100,
        'density'                => 'comfortable',
        'reduced_motion'         => 0,
        'date_format'            => 'j M Y',
        'timezone'               => APP_TIMEZONE,
        'default_cycle'          => 'monthly',
    ];
}

/** The stored preferences for a user. Creates the default row on first use. */
function user_preferences(int $userId, bool $refresh = false): array
{
    static $cache = [];
    if (!$refresh && isset($cache[$userId])) {
        return $cache[$userId];
    }

    $stmt = db()->prepare('SELECT * FROM user_preferences WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row) {
        db()->prepare(
            'INSERT INTO user_preferences (user_id, timezone) VALUES (?, ?)'
        )->execute([$userId, APP_TIMEZONE]);
        $stmt->execute([$userId]);
        $row = $stmt->fetch();
    }

    $prefs = array_merge(default_preferences(), array_intersect_key($row ?: [], default_preferences()));
    return $cache[$userId] = $prefs;
}

/** Save only the given keys (already validated by the caller). */
function save_preferences(int $userId, array $changes): void
{
    $allowed = array_keys(default_preferences());
    $changes = array_intersect_key($changes, array_flip($allowed));
    if (!$changes) {
        return;
    }

    user_preferences($userId); // make sure the row exists
    $set = implode(', ', array_map(static fn ($col) => $col . ' = ?', array_keys($changes)));
    $stmt = db()->prepare('UPDATE user_preferences SET ' . $set . ' WHERE user_id = ?');
    $stmt->execute([...array_values($changes), $userId]);

    user_preferences($userId, true);
}

/** The active preference of the signed-in user (or the default). */
function pref(string $key, mixed $default = null): mixed
{
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return $default ?? default_preferences()[$key] ?? null;
    }
    return user_preferences($userId)[$key] ?? $default;
}

/** True when the Auto theme schedule says "dark" at this local time. */
function auto_theme_is_dark(string $darkFrom, string $lightFrom, ?int $now = null): bool
{
    $m = static function (string $time): int {
        [$h, $i] = array_pad(explode(':', $time), 2, '0');
        return ((int) $h) * 60 + (int) $i;
    };
    $now = $now ?? (date('G') * 60 + (int) date('i'));
    $dark = $m($darkFrom);
    $light = $m($lightFrom);
    if ($dark === $light) {
        return false;
    }
    return $dark > $light
        ? ($now >= $dark || $now < $light)
        : ($now >= $dark && $now < $light);
}

/** The light/dark base for a preference row at this moment. */
function preference_base_theme(array $prefs): string
{
    return match ($prefs['theme_mode']) {
        'light' => 'light',
        'dark'  => 'dark',
        'auto'  => auto_theme_is_dark($prefs['auto_dark_from'], $prefs['auto_light_from']) ? 'dark' : 'light',
        default => 'system',
    };
}

/**
 * Apply the time zone and date format of the signed-in user.
 * Called by require_login() before any page reads the date.
 */
function apply_user_context(array $user): void
{
    $prefs = user_preferences((int) $user['id']);
    if (!empty($prefs['timezone']) && in_array($prefs['timezone'], timezone_identifiers_list(), true)) {
        date_default_timezone_set($prefs['timezone']);
    }
    $GLOBALS['sms_date_format'] = $prefs['date_format'] ?: 'j M Y';
}

/** Favourite theme slugs for a user. */
function user_favorite_themes(int $userId): array
{
    $stmt = db()->prepare('SELECT theme_name FROM user_theme_favorites WHERE user_id = ?');
    $stmt->execute([$userId]);
    return array_column($stmt->fetchAll(), 'theme_name');
}
