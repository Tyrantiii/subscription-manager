<?php
/**
 * Password change with your email address. Public page.
 */
require_once __DIR__ . '/includes/bootstrap.php';

if (current_user() !== null) {
    redirect('dashboard.php');
}

$errors = [];
$email = '';
$new = '';
$confirm = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('forgot-password.php');

    $email = strtolower(trim(input_string('email')));
    $new = (string) ($_POST['password_new'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if ($email === '') {
        $errors['email'] = 'Enter your email address.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }

    $problem = password_problem($new);
    if ($problem !== '') {
        $errors['password_new'] = $problem;
    }
    if ($confirm !== $new) {
        $errors['password_confirm'] = 'The two passwords do not match.';
    }

    if (!$errors) {
        $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$email]);
        $account = $stmt->fetch();

        if (!$account) {
            $errors['email'] = 'That email address is not registered.';
        } else {
            db()->prepare('UPDATE users SET password_hash = ?, last_password_changed_at = NOW() WHERE id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), (int) $account['id']]);
            sessions_revoke_all((int) $account['id']);
            security_event((int) $account['id'], 'password_reset', 'Password changed from the reset page');
            flash('success', 'Your password was changed. Sign in with the new password.');
            redirect('login.php?reset=1');
        }
    }
}

$pageTitle = 'Forgot password';
require __DIR__ . '/templates/auth_header.php';
?>
<h2 class="auth-title">Forgot password</h2>
<p class="auth-note">Write your email address, then choose a new password.</p>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <?php foreach (array_unique(array_values($errors)) as $message): ?>
            <div><?= e($message) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= e(url('forgot-password.php')) ?>" data-once novalidate>
    <?= csrf_field() ?>

    <div class="field">
        <label for="email">Email</label>
        <input type="email" id="email" name="email" maxlength="190" autocomplete="email"
               value="<?= e($email) ?>"
               class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" required autofocus>
        <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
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
        <?php if (isset($errors['password_new'])): ?><div class="field-error"><?= e($errors['password_new']) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <label for="password_confirm">Confirm new password</label>
        <div class="password-wrap">
            <input type="password" id="password_confirm" name="password_confirm" minlength="8"
                   class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>"
                   autocomplete="new-password" required>
            <?= password_toggle('password_confirm') ?>
        </div>
        <?php if (isset($errors['password_confirm'])): ?><div class="field-error"><?= e($errors['password_confirm']) ?></div><?php endif; ?>
    </div>

    <button type="submit" class="btn btn-primary">Change password</button>
</form>

<div class="auth-foot">
    <a href="<?= e(url('login.php')) ?>">Back to sign in</a>
</div>
<?php require __DIR__ . '/templates/auth_footer.php'; ?>