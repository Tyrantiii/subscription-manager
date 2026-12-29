<?php
/**
 * Database credentials and application settings.
 *
 * On XAMPP the defaults below are used as they are.
 * On Vercel the values come from environment variables set in the project
 * settings, so no real password is written into this file or the repository.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** Read one setting from the environment, or fall back to the local default. */
function config_env(string $key, string $default): string
{
    $value = getenv($key);
    if ($value === false || $value === '') {
        return $default;
    }
    return $value;
}

// True when the app runs inside a Vercel function.
$onVercel = getenv('VERCEL') !== false;

define('DB_HOST', config_env('DB_HOST', '127.0.0.1'));
define('DB_PORT', config_env('DB_PORT', '3306'));
define('DB_NAME', config_env('DB_NAME', 'subscription_manager'));
define('DB_USER', config_env('DB_USER', 'root'));
define('DB_PASS', config_env('DB_PASS', ''));

// Some hosted databases need an encrypted connection. Give the path to
// their certificate file here. Leave it empty for XAMPP.
define('DB_SSL_CA', config_env('DB_SSL_CA', ''));

define('APP_NAME', 'Subscription Manager');

// "Today" depends on this zone. Change it if your machine is elsewhere.
define('APP_TIMEZONE', config_env('APP_TIMEZONE', 'Africa/Dar_es_Salaam'));

// Show PHP errors while you develop. Off on the public site.
define('APP_DEBUG', config_env('APP_DEBUG', $onVercel ? '0' : '1') === '1');

/*
 * Where session data is kept.
 * "files"     - the web server disk. This is the XAMPP default.
 * "database"  - a table in MySQL. Vercel has no shared disk, so the public
 *               site uses this, otherwise a signed-in user can be forgotten
 *               between two requests.
 */
define('SESSION_STORE', config_env('SESSION_STORE', $onVercel ? 'database' : 'files'));

// A session that sits idle this long is closed.
define('SESSION_IDLE_MINUTES', 60);

// Failed logins allowed per session inside the window below.
define('LOGIN_MAX_TRIES', 5);
define('LOGIN_WINDOW_MINUTES', 15);

// Default reminder window for a new account.
define('DEFAULT_REMINDER_DAYS', 7);
