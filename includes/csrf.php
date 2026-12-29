<?php
/**
 * Cross-site request forgery protection.
 *
 * Every form carries a random token from the session. A post from another
 * site cannot read that token, so its request is rejected.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Refresh the token. Called after login so an old token cannot be reused. */
function csrf_rotate(): void
{
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Check the posted token. On failure the request stops here:
 * no data is written, and the user sees a message with a way back.
 *
 * The response code is 419 (page expired). A redirect is not used here,
 * because a redirect would replace the 419 with a 302 and hide the refusal.
 */
function verify_csrf(string $fallback = 'dashboard.php'): void
{
    $posted = $_POST['csrf_token'] ?? '';
    $saved  = $_SESSION['csrf_token'] ?? '';

    if (is_string($posted) && $saved !== '' && hash_equals($saved, $posted)) {
        return;
    }

    http_response_code(419);
    header('Content-Type: text/html; charset=utf-8');
    ?>
    <!DOCTYPE html>
    <html lang="en" data-theme="light">
    <head><meta charset="utf-8"><title>Form expired</title>
    <?php include dirname(__DIR__) . '/templates/theme_boot.php'; ?>
    <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"></head>
    <body>
    <div class="auth-shell">
        <div class="auth-card">
            <h2 class="auth-title">Form expired</h2>
            <p class="auth-note">Nothing was saved. Your security token is old or missing.</p>
            <a class="btn btn-primary" href="<?= e(url($fallback)) ?>">Go back</a>
        </div>
    </div>
    </body>
    </html>
    <?php
    exit;
}
