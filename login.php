<?php
/**
 * Sign in. Public page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$formErrors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('login.php');

    $email = strtolower(input_string('email'));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $formErrors['form'] = 'Enter your email and password.';
    } else {
        $problem = attempt_login($email, $password);
        if ($problem === null) {
            // With two-factor on, attempt_login leaves the user pending and
            // the next page asks for the second factor.
            if (current_user() === null) {
                redirect('twofactor.php');
            }
            flash('success', 'Signed in. Your dashboard is ready.');
            redirect('dashboard.php');
        }
        $formErrors['form'] = $problem;
    }
}

$pageTitle = 'Sign in';
require __DIR__ . '/templates/auth_header.php';
?>
<h2 class="auth-title">Sign in</h2>
<p class="auth-note">Use the account you registered with.</p>

<?php if (isset($_GET['ended'])): ?>
    <div class="alert alert-info" role="alert">That session was ended from the Security page. Sign in again.</div>
<?php endif; ?>

<?php if (isset($_GET['reset'])): ?>
    <div class="alert alert-success" role="alert">Your password was changed. Sign in with the new password.</div>
<?php endif; ?>

<?php if (isset($formErrors['form'])): ?>
    <div class="alert alert-error" role="alert"><?= e($formErrors['form']) ?></div>
<?php endif; ?>

<form method="post" action="<?= e(url('login.php')) ?>" data-once>
    <?= csrf_field() ?>

    <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" value="<?= e($email) ?>"
               class="form-control" autocomplete="email" required autofocus>
    </div>

    <div class="field">
        <label for="password">Password</label>
        <div class="password-wrap">
            <input type="password" id="password" name="password"
                   class="form-control" autocomplete="current-password" required>
            <?= password_toggle('password') ?>
        </div>
        <div class="hint"><a href="<?= e(url('forgot-password.php')) ?>">Forgot password?</a></div>
    </div>

    <button type="submit" class="btn btn-primary">Sign in</button>
</form>

<div class="auth-foot">
    No account yet? <a href="<?= e(url('register.php')) ?>">Create one</a>
</div>
<?php require __DIR__ . '/templates/auth_footer.php'; ?>
