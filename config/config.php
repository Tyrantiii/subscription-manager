<?php
/**
 * Database credentials and application settings.
 *
 * These values match a normal XAMPP install. Change them if your MySQL
 * uses another port or another password. This file is the only place
 * where credentials appear.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'subscription_manager');
define('DB_USER', 'root');
define('DB_PASS', '');

define('APP_NAME', 'Subscription Manager');

// "Today" depends on this zone. Change it if your machine is elsewhere.
define('APP_TIMEZONE', 'Africa/Dar_es_Salaam');

// Show PHP errors while you develop. Set to false before the demo.
define('APP_DEBUG', true);

// A session that sits idle this long is closed.
define('SESSION_IDLE_MINUTES', 60);

// Failed logins allowed per session inside the window below.
define('LOGIN_MAX_TRIES', 5);
define('LOGIN_WINDOW_MINUTES', 15);

// Default reminder window for a new account.
define('DEFAULT_REMINDER_DAYS', 7);
