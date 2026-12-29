<?php
/**
 * Vercel entry point.
 *
 * Vercel cannot serve a .php file by itself. Every request for a page is sent
 * to this one function. It finds the real page in the project and runs it, so
 * the pages, links and form actions stay exactly as they are.
 *
 * Local development still uses `php -S ... -t . api/index.php` or Apache.
 */
declare(strict_types=1);

$appRoot = str_replace('\\', '/', (string) realpath(dirname(__DIR__)));

$requestPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$relative    = ltrim(str_replace('\\', '/', rawurldecode((string) $requestPath)), '/');

if ($relative === '') {
    $relative = 'index.php';
}

/** Folders that hold code, not pages. A visitor must never run or read these. */
$blockedFolders = ['api', 'assets', 'config', 'docs', 'includes', 'sql', 'templates', 'tools'];

$firstFolder = strtolower(explode('/', $relative)[0]);

$isPage = str_ends_with(strtolower($relative), '.php')
    && !str_contains($relative, '..')
    && !in_array($firstFolder, $blockedFolders, true);

// CSS, JavaScript and images are served by Vercel before the request reaches
// this function. PHP's own development server needs them handed back.
if (!$isPage && PHP_SAPI === 'cli-server' && $firstFolder === 'assets') {
    return false;
}

$found  = $isPage ? realpath($appRoot . '/' . $relative) : false;
$target = $found === false ? false : str_replace('\\', '/', $found);

if ($target === false
    || !str_starts_with($target, $appRoot . '/')
    || !is_file($target)) {
    // Static files are served by Vercel itself, so only a missing page gets here.
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<title>Page not found</title></head><body>'
        . '<h1>Page not found</h1>'
        . '<p><a href="/">Go to the start page</a></p>'
        . '</body></html>';
    exit;
}

// PHP's own development server needs this line to serve CSS and JavaScript
// while the router script is in use. Vercel serves those files before they
// ever reach this function.
require $target;
