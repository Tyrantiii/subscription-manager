<?php
/**
 * Second step of sign-in when two-factor verification is on.
 * The password step put a pending user id in the session; no signed-in
 * user exists until a valid code is accepted here.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$pending = $_SESSION['2fa_pending'] ?? null;
if (!is_array($pending) || empty($pending['user_id'])) {
    redirect('login.php');
}

$pendingUserId = (int) $pending['user_id'];

$stmt = db()->prepare('SELECT id, email, full_name, twofa_enabled, twofa_method FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$pendingUserId]);
$account = $stmt->fetch();

if (!$account || (int) $account['twofa_enabled'] !== 1) {
    unset($_SESSION['2fa_pending']);
    redirect('login.php');
}

$method = (string) ($account['twofa_method'] ?? 'totp');
$error = '';

// The email method sends a code when this page is first opened and on Resend.
if ($method === 'email' && empty($_SESSION['2fa_pending']['email_sent'])) {
    $code = verification_create($pendingUserId, '2fa_login', (string) $account['email']);
    $mail = send_system_email(
        (string) $account['email'],
        APP_NAME . ' verification code',
        'Your sign-in code is ' . $code . ". It expires in 15 minutes.\n\n"
        . 'If you did not try to sign in, change your password now.'
    );
    $_SESSION['2fa_pending']['email_sent'] = true;
    if (!$mail['sent']) {
        $error = 'The code could not be sent. Try again.';
    } elseif ($mail['logged']) {
        $error = 'Email delivery is not configured, so the code was written to storage/mail.log (development mode).';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('twofactor.php');
    $posted = input_string('code');

    if (input_string('intent') === 'resend') {
        $code = verification_create($pendingUserId, '2fa_login', (string) $account['email']);
        $mail = send_system_email((string) $account['email'], APP_NAME . ' verification code', 'Your sign-in code is ' . $code . '. It expires in 15 minutes.');
        $_SESSION['2fa_pending']['email_sent'] = true;
        $error = $mail['logged'] ? 'A new code was written to storage/mail.log (development mode).' : 'A new code was sent.';
    } else {
        $tries = (int) ($_SESSION['2fa_pending']['tries'] ?? 0) + 1;
        $_SESSION['2fa_pending']['tries'] = $tries;

        if ($tries > 5) {
            unset($_SESSION['2fa_pending']);
            redirect('login.php');
        }

        if ($method === 'email') {
            [$ok, $problem] = verification_check($pendingUserId, '2fa_login', $posted);
        } else {
            [$ok, $detail] = twofa_verify_second_factor($pendingUserId, $posted);
            $problem = $ok ? '' : $detail;
        }

        if ($ok) {
            complete_login($pendingUserId, '2fa');
            flash('success', 'Signed in with two-factor verification.');
            redirect('dashboard.php');
        }
        $error = $problem;
    }
}

$pageTitle = 'Two-factor verification';
require __DIR__ . '/templates/auth_header.php';
?>
<h2 class="auth-title">Two-factor verification</h2>
<p class="auth-note">
    <?php if ($method === 'email'): ?>
        Enter the 6-digit code sent to <?= e($account['email']) ?>.
    <?php else: ?>
        Enter the 6-digit code from your authenticator app. You can use a recovery code instead.
    <?php endif; ?>
</p>

<?php if ($error !== ''): ?>
    <div class="alert alert-<?= str_contains($error, 'not configured') || str_contains($error, 'written') ? 'info' : 'error' ?>" role="alert"><?= e($error) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('twofactor.php')) ?>" data-once>
    <?= csrf_field() ?>
    <input type="hidden" name="intent" value="verify">
    <div class="field">
        <label for="code">Verification code</label>
        <input type="text" id="code" name="code" inputmode="text" autocomplete="one-time-code"
               class="form-control" maxlength="14" placeholder="123456 or ABCDE-FGHIJ" required autofocus>
    </div>
    <button type="submit" class="btn btn-primary">Verify and sign in</button>
</form>

<?php if ($method === 'email'): ?>
    <form method="post" action="<?= e(url('twofactor.php')) ?>" class="inline">
        <?= csrf_field() ?>
        <input type="hidden" name="intent" value="resend">
        <button type="submit" class="btn btn-sm">Send a new code</button>
    </form>
<?php endif; ?>

<div class="auth-foot">
    <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
</div>
<?php require __DIR__ . '/templates/auth_footer.php'; ?>
