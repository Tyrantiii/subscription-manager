<?php
/**
 * Account settings: name, report currency, reminder window.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];

$formErrors = [];
$formValues = [
    'full_name'          => $user['full_name'],
    'base_currency'      => $user['base_currency'],
    'reminder_lead_days' => (string) $user['reminder_lead_days'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('settings.php');

    [$clean, $formErrors] = validate_settings($_POST);
    $formValues = array_merge($formValues, array_map('strval', $clean));

    if (!$formErrors) {
        $stmt = db()->prepare(
            'UPDATE users SET full_name = ?, base_currency = ?, reminder_lead_days = ? WHERE id = ?'
        );
        $stmt->execute([
            $clean['full_name'],
            $clean['base_currency'],
            $clean['reminder_lead_days'],
            $userId,
        ]);

        flash('success', 'Settings saved.');
        redirect('settings.php');
    }
}


$pageTitle = 'Settings';
$activeNav = 'settings';
require __DIR__ . '/templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Settings</h2>
        <p>These three values change how the dashboard and reports read your data.</p>
    </div>
</div>

<?php if ($formErrors): ?>
    <div class="alert alert-error">Check the marked fields and try again.</div>
<?php endif; ?>

<form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
    <?= csrf_field() ?>

    <div class="panel">
        <div class="panel-head"><h3>Account</h3></div>
        <div class="panel-body">
            <div class="form-grid">
                <div class="field">
                    <label for="full_name">Full name</label>
                    <input type="text" id="full_name" name="full_name" maxlength="100"
                           value="<?= e($formValues['full_name']) ?>"
                           class="form-control<?= isset($formErrors['full_name']) ? ' is-invalid' : '' ?>" required>
                    <?php if (isset($formErrors['full_name'])): ?>
                        <div class="field-error"><?= e($formErrors['full_name']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label>Email</label>
                    <input type="text" value="<?= e($user['email']) ?>" class="form-control" disabled>
                    <div class="hint">The email identifies your account and cannot be changed here.</div>
                </div>

                <div class="field">
                    <label for="base_currency">Report currency</label>
                    <input type="text" id="base_currency" name="base_currency" maxlength="3"
                           value="<?= e($formValues['base_currency']) ?>"
                           class="form-control<?= isset($formErrors['base_currency']) ? ' is-invalid' : '' ?>" required>
                    <div class="hint">Headline figures use this currency. A subscription that charges in another currency is reported separately.</div>
                    <?php if (isset($formErrors['base_currency'])): ?>
                        <div class="field-error"><?= e($formErrors['base_currency']) ?></div>
                    <?php endif; ?>
                </div>

                <div class="field">
                    <label for="reminder_lead_days">Remind me this many days before a renewal</label>
                    <input type="number" id="reminder_lead_days" name="reminder_lead_days" min="1" max="60"
                           value="<?= e($formValues['reminder_lead_days']) ?>"
                           class="form-control<?= isset($formErrors['reminder_lead_days']) ? ' is-invalid' : '' ?>" required>
                    <div class="hint">From 1 to 60 days.</div>
                    <?php if (isset($formErrors['reminder_lead_days'])): ?>
                        <div class="field-error"><?= e($formErrors['reminder_lead_days']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="form-actions">
        <a class="btn" href="<?= e(url('dashboard.php')) ?>">Cancel</a>
        <button type="submit" class="btn btn-primary">Save settings</button>
    </div>
</form>

<?php require __DIR__ . '/templates/footer.php'; ?>
