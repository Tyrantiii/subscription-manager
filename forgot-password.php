<?php
/**
 * Password reset with an email code. Public page.
 *
 * The page never says whether an email is registered. A code is created
 * only for a real account, and the same message is shown either way.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$step = 1;
$email = '';

$reset = $_SESSION['pw_reset'] ?? null;
if (is_array($reset) && !empty($reset['email']) && time() - (int) ($reset['started'] ?? 0) <= 1800) {
    $step = 2;
    $email = (string) $reset['email'];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('forgot-password.php');
    $action = input_string('action');

    if ($action === 'request' || $action === 'resend') {
        $email = strtolower(trim($action === 'resend' ? (string) ($_SESSION['pw_reset']['email'] ?? '') : input_string('email')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        } else {
            $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $account = $stmt->fetch();

            if ($account) {
                $userId = (int) $account['id'];
                $code = verification_create($userId, 'password_reset', $email);
                send_system_email(
                    $email,
                    APP_NAME . ' password reset code',
                    'Use this code to choose a new password: ' . $code . ". It expires in 15 minutes.\n\n"
                    . 'If you did not ask for this, ignore the message. Your password has not changed.'
                );
                security_event($userId, 'password_reset_requested', 'Code sent');
            }

            $_SESSION['pw_reset'] = ['email' => $email, 'started' => time()];
            $step = 2;
            flash('success', 'If that email is registered, a 6-digit code is on its way. ' . mail_delivery_hint());
            redirect('forgot-password.php');
        }
    }

    if ($action === 'reset') {
        $reset = $_SESSION['pw_reset'] ?? null;
        $email = is_array($reset) ? (string) ($reset['email'] ?? '') : '';
        $code = input_string('code');
        $new = (string) ($_POST['password_new'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');

        if ($email === '') {
            $errors['form'] = 'Start again with your email address.';
            $step = 1;
        } else {
            $step = 2;

            $problem = password_problem($new);
            if ($problem !== '') {
                $errors['password_new'] = $problem;
            }
            if ($confirm !== $new) {
                $errors['password_confirm'] = 'The two passwords do not match.';
            }

            if (!$errors) {
                $stmt = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
                $stmt->execute([$email]);
                $account = $stmt->fetch();

                if (!$account) {
                    $errors['code'] = 'That code is not correct or has expired.';
                } else {
                    [$ok, $detail] = verification_check((int) $account['id'], 'password_reset', $code);
                    if (!$ok) {
                        $errors['code'] = $detail;
                    } else {
                        $userId = (int) $account['id'];
                        db()->prepare('UPDATE users SET password_hash = ?, last_password_changed_at = NOW() WHERE id = ?')
                            ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                        sessions_revoke_all($userId);
                        security_event($userId, 'password_reset', 'New password saved, all sessions ended');
                        unset($_SESSION['pw_reset']);
                        redirect('login.php?reset=1');
                    }
                }
            }
        }
    }

    if ($action === 'restart') {
        unset($_SESSION['pw_reset']);
        redirect('forgot-password.php');
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/templates/auth_header.php';
?>
<h2 class="auth-title"><?= $step === 2 ? 'Choose a new password' : 'Forgot password' ?></h2>
<p class="auth-note">
    <?php if ($step === 2): ?>
        Enter the 6-digit code sent to <strong><?= e($email) ?></strong>, then choose a new password.
    <?php else: ?>
        Enter the email on your account. We send a 6-digit code to it.
    <?php endif; ?>
</p>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <?php foreach (array_unique(array_values($errors)) as $message): ?>
            <div><?= e($message) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($step === 1): ?>
    <form method="post" action="<?= e(url('forgot-password.php')) ?>" data-once novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="request">
        <div class="field">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" maxlength="190" autocomplete="email"
                   class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" required autofocus>
        </div>
        <button type="submit" class="btn btn-primary">Send verification code</button>
    </form>
<?php else: ?>
    <form method="post" action="<?= e(url('forgot-password.php')) ?>" data-once novalidate>
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="reset">

        <div class="field">
            <label for="code">Verification code</label>
            <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code"
                   maxlength="6" class="form-control<?= isset($errors['code']) ? ' is-invalid' : '' ?>" required autofocus>
        </div>

        <div class="field">
            <label for="password_new">New password</label>
            <div class="password-wrap">
                <input type="password" id="password_new" name="password_new" minlength="8"
                       class="form-control<?= isset($errors['password_new']) ? ' is-invalid' : '' ?>"
                       autocomplete="new-password" required>
                <?= password_toggle('password_new') ?>
            </div>
            <div class="hint">At least 8 characters, with a letter and a number.</div>
        </div>

        <div class="field">
            <label for="password_confirm">Confirm new password</label>
            <div class="password-wrap">
                <input type="password" id="password_confirm" name="password_confirm" minlength="8"
                       class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                       autocomplete="new-password" required>
                <?= password_toggle('password_confirm') ?>
            </div>
        </div>

        <button type="submit" class="btn btn-primary">Change password</button>
    </form>

    <div class="auth-foot auth-actions">
        <form method="post" action="<?= e(url('forgot-password.php')) ?>" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="resend">
            <button type="submit" class="btn btn-sm">Send a new code</button>
        </form>
        <form method="post" action="<?= e(url('forgot-password.php')) ?>" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="restart">
            <button type="submit" class="btn btn-sm">Use another email</button>
        </form>
    </div>
<?php endif; ?>

<div class="auth-foot">
    <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
</div>
<?php require __DIR__ . '/templates/auth_footer.php'; ?>
