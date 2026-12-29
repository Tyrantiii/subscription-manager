<?php
/**
 * Create an account. Public page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$formErrors = [];
$values = ['full_name' => '', 'username' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('register.php');

    [$clean, $formErrors] = validate_registration($_POST);
    $values = ['full_name' => $clean['full_name'], 'username' => $clean['username'], 'email' => $clean['email']];

    if (!$formErrors) {
        [$userId, $problem] = register_user($clean['full_name'], $clean['username'], $clean['email'], $clean['password']);

        if ($problem !== null) {
            if (str_contains(strtolower($problem), 'username')) {
                $formErrors['username'] = $problem;
            } else {
                $formErrors['email'] = $problem;
            }
        } else {
            sign_in_user($userId);
            flash('success', 'Your account is ready. Add your first subscription.');
            redirect('dashboard.php');
        }
    }
}

$pageTitle = 'Create account';
require __DIR__ . '/templates/auth_header.php';
?>
<h2 class="auth-title">Create account</h2>
<p class="auth-note">One account holds your own subscriptions and payments.</p>

<form method="post" action="<?= e(url('register.php')) ?>" data-once>
    <?= csrf_field() ?>

    <div class="field">
        <label for="full_name">Full name</label>
        <input type="text" id="full_name" name="full_name" maxlength="100"
               value="<?= e($values['full_name']) ?>"
               class="form-control<?= isset($formErrors['full_name']) ? ' is-invalid' : '' ?>"
               autocomplete="name" required autofocus>
        <?php if (isset($formErrors['full_name'])): ?>
            <div class="field-error"><?= e($formErrors['full_name']) ?></div>
        <?php endif; ?>
    </div>

    <div class="field">
        <label for="username">Username</label>
        <input type="text" id="username" name="username" maxlength="30"
               value="<?= e($values['username']) ?>"
               class="form-control<?= isset($formErrors['username']) ? ' is-invalid' : '' ?>"
               autocomplete="username" required>
        <div class="hint">3 to 30 characters. Must be unique.</div>
        <?php if (isset($formErrors['username'])): ?>
            <div class="field-error"><?= e($formErrors['username']) ?></div>
        <?php endif; ?>
    </div>

    <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="190"
               value="<?= e($values['email']) ?>"
               class="form-control<?= isset($formErrors['email']) ? ' is-invalid' : '' ?>"
               autocomplete="email" required>
        <?php if (isset($formErrors['email'])): ?>
            <div class="field-error"><?= e($formErrors['email']) ?></div>
        <?php endif; ?>
    </div>

    <div class="field">
        <label for="password">Password</label>
        <div class="password-wrap">
            <input type="password" id="password" name="password" minlength="8"
                   class="form-control<?= isset($formErrors['password']) ? ' is-invalid' : '' ?>"
                   autocomplete="new-password" required>
            <?= password_toggle('password') ?>
        </div>
        <div class="hint">At least 8 characters.</div>
        <?php if (isset($formErrors['password'])): ?>
            <div class="field-error"><?= e($formErrors['password']) ?></div>
        <?php endif; ?>
    </div>

    <div class="field">
        <label for="password_confirm">Repeat password</label>
        <div class="password-wrap">
            <input type="password" id="password_confirm" name="password_confirm" minlength="8"
                   class="form-control<?= isset($formErrors['password_confirm']) ? ' is-invalid' : '' ?>"
                   autocomplete="new-password" required>
            <?= password_toggle('password_confirm') ?>
        </div>
        <?php if (isset($formErrors['password_confirm'])): ?>
            <div class="field-error"><?= e($formErrors['password_confirm']) ?></div>
        <?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary">Create account</button>
</form>

<div class="auth-foot">
    Already registered? <a href="<?= e(url('login.php')) ?>">Sign in</a>
</div>
<?php require __DIR__ . '/templates/auth_footer.php'; ?>
