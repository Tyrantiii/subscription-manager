<?php
/**
 * Single entry point for every page.
 *
 * Order matters: config, time zone, session, then the shared code files.
 * Nothing else in the application talks to the database or the session
 * before this file has run.
 */
declare(strict_types=1);

define('APP_BOOTSTRAP', true);

require_once __DIR__ . '/../config/config.php';

date_default_timezone_set(APP_TIMEZONE);

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
    error_reporting(E_ALL & ~E_DEPRECATED);
}

/*
 * The database is opened before the session starts, because on Vercel the
 * session data itself lives in the database.
 */
require_once __DIR__ . '/db.php';

/*
 * Session flags:
 * httponly  - JavaScript cannot read the session cookie.
 * samesite  - the cookie is not sent with cross-site form posts.
 * secure    - only over HTTPS, which we switch on when the site has HTTPS.
 */
if (session_status() === PHP_SESSION_NONE) {
    // On Vercel the session data goes to the database, because the function
    // disk is not shared between requests. Locally the files are used.
    if (SESSION_STORE === 'database') {
        require_once __DIR__ . '/db_sessions.php';
        session_set_save_handler(new DbSessionHandler(), true);
    }

    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_name('SMSID');
    session_start();
}

/*
 * Work out the folder this app is served from.
 * At http://127.0.0.1:8000/ the base is "".
 * At http://localhost/subscription-manager/ the base is "/subscription-manager".
 * Every link is built from this, so both setups work with no edit.
 */
$appRoot  = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
$docRoot  = isset($_SERVER['DOCUMENT_ROOT'])
    ? str_replace('\\', '/', (string) (realpath($_SERVER['DOCUMENT_ROOT']) ?: ''))
    : '';
$basePath = '';
if ($docRoot !== '' && str_starts_with($appRoot, $docRoot)) {
    $basePath = substr($appRoot, strlen($docRoot));
}
define('BASE_URL', rtrim($basePath, '/'));

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/brands.php';
require_once __DIR__ . '/themes.php';
require_once __DIR__ . '/csrf.php';
require_once __DIR__ . '/validation.php';
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/preferences.php';
require_once __DIR__ . '/mailer.php';
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/subscriptions.php';
require_once __DIR__ . '/payments.php';
require_once __DIR__ . '/notifications.php';
require_once __DIR__ . '/reports.php';
