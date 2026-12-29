<?php
/**
 * Settings centre.
 *
 * Three tabs: Account, System and Security. Every form posts here, is
 * checked on the server, and writes to the database. Nothing sensitive is
 * printed: only hashes are stored for passwords and codes.
 */
require_once __DIR__ . '/includes/bootstrap.php';

$user = require_login();
$userId = (int) $user['id'];
$prefs = user_preferences($userId);

const SETTINGS_TABS = ['account', 'system', 'security'];

$tab = query_string('tab');
$tab = in_array($tab, SETTINGS_TABS, true) ? $tab : 'account';
$errors = [];

/** Load the account row again after a change. */
$loadAccount = static function (int $id): array {
    $stmt = db()->prepare(
        'SELECT id, full_name, username, email, backup_email, backup_email_verified_at,
                phone, phone_verified_at, twofa_enabled, twofa_method, twofa_secret,
                last_password_changed_at, last_login_at, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    return $stmt->fetch() ?: [];
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf('settings.php');

    $action = input_string('action');
    $postedTab = input_string('tab');
    $tab = in_array($postedTab, SETTINGS_TABS, true) ? $postedTab : $tab;

    // ---- Top bar theme button: cycle light -> dark -> system -> auto.
    if ($action === 'cycle_theme') {
        $order = ['light', 'dark', 'system', 'auto'];
        $current = $prefs['theme_mode'];
        $next = $order[(array_search($current, $order, true) + 1) % count($order)];
        save_preferences($userId, ['theme_mode' => $next]);
        $return = input_string('return');
        if ($return === '' || $return[0] !== '/' || str_starts_with($return, '//') || str_contains($return, '\\')) {
            $return = url('dashboard.php');
        }
        header('Location: ' . $return);
        exit;
    }

    $account = $loadAccount($userId);
    $hashStmt = db()->prepare('SELECT password_hash FROM users WHERE id = ? LIMIT 1');
    $hashStmt->execute([$userId]);
    $currentHash = (string) $hashStmt->fetchColumn();

    switch ($action) {

        /* ------------------------------------------------------- profile */
        case 'profile':
            [$clean, $errors] = validate_settings($_POST);
            if (!$errors) {
                db()->prepare('UPDATE users SET full_name = ?, base_currency = ?, reminder_lead_days = ? WHERE id = ?')
                    ->execute([$clean['full_name'], $clean['base_currency'], $clean['reminder_lead_days'], $userId]);
                flash('success', 'Profile saved.');
                redirect('settings.php?tab=account');
            }
            break;

        /* ------------------------------------------------------ username */
        case 'username':
            $name = strtolower(input_string('username'));
            if ($name === '') {
                $errors['username'] = 'Enter a username.';
            } elseif (!preg_match('/^[a-z0-9][a-z0-9_.]{2,29}$/', $name)) {
                $errors['username'] = 'Use 3 to 30 characters: letters, numbers, dot or underscore. Start with a letter or number.';
            } else {
                $check = db()->prepare('SELECT id FROM users WHERE username = ? AND id <> ? LIMIT 1');
                $check->execute([$name, $userId]);
                if ($check->fetch()) {
                    $errors['username'] = 'That username is already taken.';
                }
            }
            if (!$errors) {
                db()->prepare('UPDATE users SET username = ? WHERE id = ?')->execute([$name, $userId]);
                security_event($userId, 'username_changed', '@' . $name);
                flash('success', 'Username saved. It is shown in the top bar now.');
                redirect('settings.php?tab=account');
            }
            break;

        /* ------------------------------------------------------ password */
        case 'password':
            $current = (string) ($_POST['password_current'] ?? '');
            $new = (string) ($_POST['password_new'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');

            if ($current === '') {
                $errors['password_current'] = 'Enter your current password.';
            } elseif (!password_verify($current, $currentHash)) {
                $errors['password_current'] = 'That is not your current password.';
            } else {
                $problem = password_problem($new, $currentHash);
                if ($problem !== '') {
                    $errors['password_new'] = $problem;
                } elseif ($confirm !== $new) {
                    $errors['password_confirm'] = 'The two passwords do not match.';
                }
            }

            if (!$errors) {
                db()->prepare('UPDATE users SET password_hash = ?, last_password_changed_at = NOW() WHERE id = ?')
                    ->execute([password_hash($new, PASSWORD_DEFAULT), $userId]);
                $ended = sessions_revoke_others($userId);
                security_event($userId, 'password_changed', 'Other sessions ended: ' . $ended);
                flash('success', 'Password changed. Other devices were signed out.');
                redirect('settings.php?tab=account');
            }
            break;

        /* --------------------------------------------------------- email */
        case 'email_request':
            $newEmail = strtolower(trim(input_string('new_email')));
            $confirmEmail = strtolower(trim(input_string('confirm_email')));
            $password = (string) ($_POST['email_password'] ?? '');

            if ($newEmail === '') {
                $errors['new_email'] = 'Enter the new email address.';
            } elseif (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($newEmail) > 190) {
                $errors['new_email'] = 'Enter a valid email address.';
            } elseif ($newEmail === strtolower((string) $account['email'])) {
                $errors['new_email'] = 'That is already your email address.';
            } elseif ($newEmail !== $confirmEmail) {
                $errors['confirm_email'] = 'The two email addresses do not match.';
            } elseif (!password_verify($password, $currentHash)) {
                $errors['email_password'] = 'Enter your current password to change the email.';
            } else {
                $check = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $check->execute([$newEmail, $userId]);
                if ($check->fetch()) {
                    $errors['new_email'] = 'That email is already registered to another account.';
                }
            }

            if (!$errors) {
                $code = verification_create($userId, 'email_change', $newEmail);
                $mail = send_system_email(
                    $newEmail,
                    APP_NAME . ' email change code',
                    'Use this code to confirm your new email address: ' . $code . ". It expires in 15 minutes.\n\n"
                    . 'If you did not ask for this, ignore the message and your email stays the same.'
                );
                security_event($userId, 'email_change_requested', $newEmail);
                flash($mail['sent'] ? 'success' : 'error', $mail['sent']
                    ? 'A 6-digit code was sent to ' . $newEmail . '. ' . mail_delivery_hint()
                    : 'The code could not be sent. Try again.');
                redirect('settings.php?tab=account');
            }
            break;

        case 'email_verify':
            [$ok, $detail] = verification_check($userId, 'email_change', input_string('code'));
            if (!$ok) {
                $errors['code'] = $detail;
            } else {
                $check = db()->prepare('SELECT id FROM users WHERE email = ? AND id <> ? LIMIT 1');
                $check->execute([$detail, $userId]);
                if ($check->fetch()) {
                    $errors['code'] = 'That email is already registered to another account.';
                } else {
                    db()->prepare('UPDATE users SET email = ? WHERE id = ?')->execute([$detail, $userId]);
                    security_event($userId, 'email_changed', $detail);
                    flash('success', 'Email address updated to ' . $detail . '.');
                    redirect('settings.php?tab=account');
                }
            }
            break;

        case 'email_cancel':
            verification_cancel($userId, 'email_change');
            flash('info', 'The pending email change was cancelled.');
            redirect('settings.php?tab=account');

        /* -------------------------------------------------- backup email */
        case 'backup_request':
            $backup = strtolower(trim(input_string('backup_email')));
            $backupConfirm = strtolower(trim(input_string('backup_email_confirm')));

            if ($backup === '') {
                $errors['backup_email'] = 'Enter a backup email address.';
            } elseif (!filter_var($backup, FILTER_VALIDATE_EMAIL) || mb_strlen($backup) > 190) {
                $errors['backup_email'] = 'Enter a valid email address.';
            } elseif ($backup === strtolower((string) $account['email'])) {
                $errors['backup_email'] = 'Use a different address from your primary email.';
            } elseif ($backup === strtolower((string) ($account['backup_email'] ?? '')) && !empty($account['backup_email_verified_at'])) {
                $errors['backup_email'] = 'That backup email is already verified.';
            } elseif ($backup !== $backupConfirm) {
                $errors['backup_email_confirm'] = 'The two email addresses do not match.';
            }

            if (!$errors) {
                $code = verification_create($userId, 'backup_email', $backup);
                $mail = send_system_email(
                    $backup,
                    APP_NAME . ' backup email code',
                    'Use this code to confirm this address as your backup email: ' . $code . ". It expires in 15 minutes."
                );
                security_event($userId, 'backup_email_requested', $backup);
                flash($mail['sent'] ? 'success' : 'error', $mail['sent']
                    ? 'A 6-digit code was sent to ' . $backup . '. ' . mail_delivery_hint()
                    : 'The code could not be sent. Try again.');
                redirect('settings.php?tab=security');
            }
            break;

        case 'backup_verify':
            [$ok, $detail] = verification_check($userId, 'backup_email', input_string('code'));
            if (!$ok) {
                $errors['code'] = $detail;
            } else {
                db()->prepare('UPDATE users SET backup_email = ?, backup_email_verified_at = NOW() WHERE id = ?')
                    ->execute([$detail, $userId]);
                security_event($userId, 'backup_email_verified', $detail);
                flash('success', 'Backup email verified: ' . $detail . '.');
                redirect('settings.php?tab=security');
            }
            break;

        case 'backup_cancel':
            verification_cancel($userId, 'backup_email');
            flash('info', 'The pending backup email change was cancelled.');
            redirect('settings.php?tab=security');

        case 'backup_remove':
            db()->prepare('UPDATE users SET backup_email = NULL, backup_email_verified_at = NULL WHERE id = ?')
                ->execute([$userId]);
            verification_cancel($userId, 'backup_email');
            security_event($userId, 'backup_email_removed', '');
            flash('success', 'Backup email removed.');
            redirect('settings.php?tab=security');

        /* --------------------------------------------------------- phone */
        case 'phone_save':
            $dial = trim(input_string('phone_code'));
            $number = preg_replace('/[^0-9]/', '', input_string('phone_number'));
            $dial = preg_replace('/[^0-9]/', '', $dial);

            if ($dial === '' || strlen($dial) > 4) {
                $errors['phone_code'] = 'Choose a country code.';
            }
            if ($number === '') {
                $errors['phone_number'] = 'Enter your phone number.';
            } elseif (strlen($number) < 6 || strlen($number) > 14) {
                $errors['phone_number'] = 'Use 6 to 14 digits, without the country code.';
            }

            if (!$errors) {
                $full = '+' . $dial . $number;
                db()->prepare('UPDATE users SET phone = ?, phone_verified_at = NULL WHERE id = ?')
                    ->execute([$full, $userId]);
                security_event($userId, 'phone_updated', $full);
                flash('info', 'Phone number saved as ' . $full . '. It is not verified: no SMS provider is configured on this server, so this app does not send SMS codes.');
                redirect('settings.php?tab=security');
            }
            break;

        case 'phone_remove':
            db()->prepare('UPDATE users SET phone = NULL, phone_verified_at = NULL WHERE id = ?')->execute([$userId]);
            security_event($userId, 'phone_removed', '');
            flash('success', 'Phone number removed.');
            redirect('settings.php?tab=security');

        /* ---------------------------------------------------- appearance */
        case 'appearance':
            $mode = input_string('theme_mode');
            $theme = input_string('theme_name');
            $wallpaper = input_string('wallpaper');
            $density = input_string('density');
            // A browser that does not send a time keeps the saved value.
            $autoDark = input_string('auto_dark_from') ?: substr((string) $prefs['auto_dark_from'], 0, 5);
            $autoLight = input_string('auto_light_from') ?: substr((string) $prefs['auto_light_from'], 0, 5);
            $timeOk = static fn (string $t): bool => (bool) preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/', $t);

            if (!array_key_exists($mode, theme_mode_options())) {
                $errors['theme_mode'] = 'Choose a display mode.';
            }
            if (!theme_exists($theme)) {
                $errors['theme_name'] = 'Choose a theme from the library.';
            }
            if (!wallpaper_exists($wallpaper)) {
                $errors['wallpaper'] = 'Choose a wallpaper from the list.';
            }
            if (!in_array($density, ['comfortable', 'compact'], true)) {
                $errors['density'] = 'Choose a display density.';
            }
            if (!$timeOk($autoDark) || !$timeOk($autoLight)) {
                $errors['auto_time'] = 'Use a time like 19:00 for Auto theme.';
            }

            $clamp = static fn ($value, int $min, int $max, int $fallback): int =>
                is_numeric($value) ? max($min, min($max, (int) $value)) : $fallback;

            if (!$errors) {
                save_preferences($userId, [
                    'theme_mode'           => $mode,
                    'theme_name'           => $theme,
                    'wallpaper'            => $wallpaper,
                    'density'              => $density,
                    'auto_dark_from'       => $autoDark . ':00',
                    'auto_light_from'      => $autoLight . ':00',
                    'wallpaper_opacity'    => $clamp($_POST['wallpaper_opacity'] ?? null, 0, 100, 35),
                    'wallpaper_blur'       => $clamp($_POST['wallpaper_blur'] ?? null, 0, 40, 12),
                    'wallpaper_brightness' => $clamp($_POST['wallpaper_brightness'] ?? null, 50, 150, 100),
                    'wallpaper_saturation' => $clamp($_POST['wallpaper_saturation'] ?? null, 0, 200, 100),
                    'reduced_motion'       => isset($_POST['reduced_motion']) ? 1 : 0,
                ]);

                // Favourites: the ticked theme cards replace the saved list.
                $favourites = array_values(array_intersect(
                    array_map('strval', (array) ($_POST['favorites'] ?? [])),
                    array_keys(theme_catalogue())
                ));
                db()->prepare('DELETE FROM user_theme_favorites WHERE user_id = ?')->execute([$userId]);
                $insertFav = db()->prepare('INSERT IGNORE INTO user_theme_favorites (user_id, theme_name) VALUES (?, ?)');
                foreach ($favourites as $fav) {
                    $insertFav->execute([$userId, $fav]);
                }

                flash('success', 'Appearance saved. The theme applies on every page.');
                redirect('settings.php?tab=system');
            }
            break;

        /* --------------------------------------------------- preferences */
        case 'preferences':
            $timezone = input_string('timezone');
            $dateFormat = input_string('date_format');
            $cycle = input_string('default_cycle');

            if (!in_array($timezone, timezone_identifiers_list(), true)) {
                $errors['timezone'] = 'Choose a time zone from the list.';
            }
            if (!array_key_exists($dateFormat, date_format_options())) {
                $errors['date_format'] = 'Choose a date format.';
            }
            if (!in_array($cycle, billing_cycles(), true)) {
                $errors['default_cycle'] = 'Choose a default billing period.';
            }

            if (!$errors) {
                save_preferences($userId, [
                    'timezone'      => $timezone,
                    'date_format'   => $dateFormat,
                    'default_cycle' => $cycle,
                ]);
                flash('success', 'Preferences saved.');
                redirect('settings.php?tab=system');
            }
            break;

        /* --------------------------------------------------------- 2FA */
        case '2fa_start':
            $method = input_string('twofa_method');
            if (!in_array($method, ['totp', 'email'], true)) {
                $errors['twofa_method'] = 'Choose one of the supported methods.';
                break;
            }

            if ($method === 'totp') {
                $secret = totp_generate_secret();
                $_SESSION['2fa_setup'] = ['method' => 'totp', 'secret' => $secret];
                flash('info', 'Scan the key with your authenticator app, then enter the 6-digit code to finish.');
            } else {
                $code = verification_create($userId, '2fa_setup', (string) $account['email']);
                $mail = send_system_email(
                    (string) $account['email'],
                    APP_NAME . ' two-factor code',
                    'Use this code to turn on email verification: ' . $code . ". It expires in 15 minutes."
                );
                $_SESSION['2fa_setup'] = ['method' => 'email'];
                flash('info', $mail['sent']
                    ? 'A 6-digit code was sent to ' . $account['email'] . '. ' . mail_delivery_hint()
                    : 'The code could not be sent. Try again.');
            }
            redirect('settings.php?tab=security');

        case '2fa_confirm':
            $setup = $_SESSION['2fa_setup'] ?? null;
            if (!is_array($setup) || empty($setup['method'])) {
                $errors['code'] = 'Start the two-factor setup again.';
                break;
            }

            if ($setup['method'] === 'totp') {
                $ok = totp_verify((string) ($setup['secret'] ?? ''), input_string('code'));
                $detail = $ok ? '' : 'That code is not correct. Check the clock on your phone and try the next code.';
            } else {
                [$ok, $detail] = verification_check($userId, '2fa_setup', input_string('code'));
            }

            if (!$ok) {
                $errors['code'] = $detail;
                $tab = 'security';
                break;
            }

            db()->prepare('UPDATE users SET twofa_enabled = 1, twofa_method = ?, twofa_secret = ? WHERE id = ?')
                ->execute([$setup['method'], $setup['method'] === 'totp' ? $setup['secret'] : null, $userId]);
            $codes = recovery_codes_generate($userId);
            $_SESSION['show_recovery'] = $codes;
            unset($_SESSION['2fa_setup']);
            security_event($userId, $setup['method'] === 'totp' ? '2fa_totp_enabled' : '2fa_email_enabled', '');
            flash('success', 'Two-factor verification is on. Save the recovery codes below.');
            redirect('settings.php?tab=security');

        case '2fa_cancel':
            unset($_SESSION['2fa_setup']);
            verification_cancel($userId, '2fa_setup');
            flash('info', 'Two-factor setup cancelled. Nothing changed.');
            redirect('settings.php?tab=security');

        case '2fa_disable':
            if (!password_verify((string) ($_POST['password'] ?? ''), $currentHash)) {
                $errors['password'] = 'Enter your current password to turn off two-factor verification.';
            } else {
                db()->prepare('UPDATE users SET twofa_enabled = 0, twofa_method = NULL, twofa_secret = NULL WHERE id = ?')
                    ->execute([$userId]);
                db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);
                unset($_SESSION['2fa_setup']);
                security_event($userId, '2fa_disabled', '');
                flash('success', 'Two-factor verification is off.');
                redirect('settings.php?tab=security');
            }
            break;

        case 'recovery_regenerate':
            if (!password_verify((string) ($_POST['password'] ?? ''), $currentHash)) {
                $errors['password'] = 'Enter your current password to regenerate recovery codes.';
            } else {
                $_SESSION['show_recovery'] = recovery_codes_generate($userId);
                security_event($userId, 'recovery_codes_regenerated', '');
                flash('success', 'New recovery codes were generated. The old ones no longer work.');
                redirect('settings.php?tab=security');
            }
            break;

        /* ----------------------------------------------------- sessions */
        case 'session_revoke':
            $id = (int) ($_POST['session'] ?? 0);
            if (session_revoke($userId, $id)) {
                security_event($userId, 'session_revoked', 'Session ' . $id);
                flash('success', 'That session was signed out.');
            } else {
                flash('error', 'That session was not found.');
            }
            redirect('settings.php?tab=security');

        case 'sessions_revoke_others':
            $count = sessions_revoke_others($userId);
            security_event($userId, 'sessions_revoked_others', $count . ' ended');
            flash('success', $count === 0 ? 'No other sessions were open.' : $count . ' other session' . ($count === 1 ? '' : 's') . ' signed out.');
            redirect('settings.php?tab=security');

        default:
            flash('error', 'That action is not known.');
            redirect('settings.php?tab=' . $tab);
    }
}

$account = $loadAccount($userId);
$prefs = user_preferences($userId, true);
$favorites = user_favorite_themes($userId);
$pendingEmail = verification_pending($userId, 'email_change');
$pendingBackup = verification_pending($userId, 'backup_email');
$twofaSetup = $_SESSION['2fa_setup'] ?? null;
$showRecovery = $_SESSION['show_recovery'] ?? null;
unset($_SESSION['show_recovery']);
$activeSessions = user_sessions_active($userId);
$securityEvents = security_events_recent($userId, 12);
$eventLabels = security_event_labels();
$recoveryLeft = recovery_codes_remaining($userId);

$phoneCode = '';
$phoneNumber = '';
$dialCodes = ['255', '254', '256', '250', '257', '260', '263', '265', '234', '233', '27', '44', '1', '61', '49', '33', '91', '971'];
if (!empty($account['phone'])) {
    foreach ($dialCodes as $dial) {
        if (str_starts_with((string) $account['phone'], '+' . $dial)) {
            $phoneCode = $dial;
            $phoneNumber = substr((string) $account['phone'], strlen($dial) + 1);
            break;
        }
    }
    if ($phoneCode === '') {
        $phoneNumber = (string) $account['phone'];
    }
}

$pageTitle = 'Settings';
$activeNav = 'settings';
require __DIR__ . '/templates/header.php';
?>

<div class="page-head">
    <div>
        <h2>Settings</h2>
        <p>Manage your account, personalise the app, and control security.</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error" role="alert">
        <strong>Some fields need attention.</strong>
        <ul class="alert-list">
            <?php foreach (array_unique(array_values($errors)) as $message): ?>
                <li><?= e($message) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<div class="settings-shell">
    <nav class="settings-nav" aria-label="Settings sections">
        <?php
        $tabDefs = [
            'account'  => ['Account', 'M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8Z|M4.5 20a7.5 7.5 0 0 1 15 0'],
            'system'   => ['System', 'M4 7h10|M18 7h2|M16 5a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z|M4 17h4|M12 17h8|M8 15a2 2 0 1 0 0 4 2 2 0 0 0 0-4Z'],
            'security' => ['Security', 'M12 3 5 6v6c0 4 3 6.5 7 9 4-2.5 7-5 7-9V6l-7-3Z|m9 12 2 2 4-4'],
        ];
        foreach ($tabDefs as $key => [$label, $paths]):
            $isActive = $tab === $key;
        ?>
        <a class="settings-nav-link<?= $isActive ? ' is-active' : '' ?>"
           href="<?= e(url('settings.php?tab=' . $key)) ?>"
           <?= $isActive ? 'aria-current="page"' : '' ?>>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"
                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <?php foreach (explode('|', $paths) as $path): ?><path d="<?= e($path) ?>"/><?php endforeach; ?>
            </svg>
            <span><?= e($label) ?></span>
        </a>
        <?php endforeach; ?>
    </nav>

    <div class="settings-main">

    <?php if ($tab === 'account'): ?>

        <div class="panel">
            <div class="panel-head"><h3>Profile</h3></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="profile">
                    <input type="hidden" name="tab" value="account">
                    <div class="form-grid">
                        <div class="field">
                            <label for="full_name">Full name</label>
                            <input type="text" id="full_name" name="full_name" maxlength="100"
                                   value="<?= e($account['full_name']) ?>"
                                   class="form-control<?= isset($errors['full_name']) ? ' is-invalid' : '' ?>" required>
                            <?php if (isset($errors['full_name'])): ?><div class="field-error"><?= e($errors['full_name']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label>Email</label>
                            <input type="text" value="<?= e($account['email']) ?>" class="form-control" disabled>
                            <div class="hint">Change it in the Email address panel below.</div>
                        </div>
                        <div class="field">
                            <label for="base_currency">Report currency</label>
                            <input type="text" id="base_currency" name="base_currency" maxlength="3"
                                   value="<?= e($user['base_currency']) ?>"
                                   class="form-control<?= isset($errors['base_currency']) ? ' is-invalid' : '' ?>" required>
                            <?php if (isset($errors['base_currency'])): ?><div class="field-error"><?= e($errors['base_currency']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="reminder_lead_days">Reminder window (days)</label>
                            <input type="number" id="reminder_lead_days" name="reminder_lead_days" min="1" max="60"
                                   value="<?= (int) $user['reminder_lead_days'] ?>"
                                   class="form-control<?= isset($errors['reminder_lead_days']) ? ' is-invalid' : '' ?>" required>
                            <div class="hint">Remind me this many days before a renewal. 1 to 60.</div>
                            <?php if (isset($errors['reminder_lead_days'])): ?><div class="field-error"><?= e($errors['reminder_lead_days']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save profile</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Username</h3></div>
            <div class="panel-body">
                <p class="setting-note">Your username appears in the top bar. It must be unique.</p>
                <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="username">
                    <input type="hidden" name="tab" value="account">
                    <div class="form-grid">
                        <div class="field">
                            <label>Current username</label>
                            <input type="text" class="form-control" value="<?= $account['username'] ? '@' . e($account['username']) : 'Not set' ?>" disabled>
                        </div>
                        <div class="field">
                            <label for="username">New username</label>
                            <input type="text" id="username" name="username" maxlength="30" autocomplete="username"
                                   value="<?= e($account['username'] ?? '') ?>"
                                   class="form-control<?= isset($errors['username']) ? ' is-invalid' : '' ?>">
                            <div class="hint">3 to 30 characters: letters, numbers, dot or underscore.</div>
                            <?php if (isset($errors['username'])): ?><div class="field-error"><?= e($errors['username']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save username</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Email address</h3></div>
            <div class="panel-body">
                <div class="kv-row">
                    <span class="kv-label">Current email</span>
                    <span class="kv-value"><?= e($account['email']) ?></span>
                    <span class="pill ok">Verified by sign-in</span>
                </div>

                <?php if ($pendingEmail): ?>
                    <div class="notice-box">
                        <strong>Waiting for confirmation.</strong>
                        Enter the 6-digit code sent to <strong><?= e($pendingEmail['target']) ?></strong>.
                        The code expires at <?= e(date('H:i', strtotime((string) $pendingEmail['expires_at']))) ?>.
                        <form method="post" action="<?= e(url('settings.php')) ?>" data-once class="code-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="email_verify">
                            <input type="hidden" name="tab" value="account">
                            <div class="field">
                                <label for="code_email">Verification code</label>
                                <input type="text" id="code_email" name="code" inputmode="numeric" maxlength="6"
                                       class="form-control<?= isset($errors['code']) ? ' is-invalid' : '' ?>" required>
                                <?php if (isset($errors['code'])): ?><div class="field-error"><?= e($errors['code']) ?></div><?php endif; ?>
                            </div>
                            <button type="submit" class="btn btn-primary">Confirm new email</button>
                        </form>
                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="email_cancel">
                            <input type="hidden" name="tab" value="account">
                            <button type="submit" class="btn btn-sm">Cancel change</button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="email_request">
                        <input type="hidden" name="tab" value="account">
                        <div class="form-grid">
                            <div class="field">
                                <label for="new_email">New email address</label>
                                <input type="email" id="new_email" name="new_email" autocomplete="email"
                                       class="form-control<?= isset($errors['new_email']) ? ' is-invalid' : '' ?>" required>
                                <?php if (isset($errors['new_email'])): ?><div class="field-error"><?= e($errors['new_email']) ?></div><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="confirm_email">Confirm new email</label>
                                <input type="email" id="confirm_email" name="confirm_email"
                                       class="form-control<?= isset($errors['confirm_email']) ? ' is-invalid' : '' ?>" required>
                                <?php if (isset($errors['confirm_email'])): ?><div class="field-error"><?= e($errors['confirm_email']) ?></div><?php endif; ?>
                            </div>
                            <div class="field full">
                                <label for="email_password">Current password</label>
                                <div class="password-wrap">
                                    <input type="password" id="email_password" name="email_password" autocomplete="current-password"
                                           class="form-control<?= isset($errors['email_password']) ? ' is-invalid' : '' ?>" required>
                                    <button type="button" class="password-toggle" data-toggle-password="email_password">Show</button>
                                </div>
                                <?php if (isset($errors['email_password'])): ?><div class="field-error"><?= e($errors['email_password']) ?></div><?php endif; ?>
                            </div>
                        </div>
                        <p class="setting-note">A 6-digit code goes to the new address. The change happens only after that code is accepted. Email delivery is not configured on this server, so in development the message goes to <code>storage/mail.log</code>.</p>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Send verification code</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Change password</h3></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="password">
                    <input type="hidden" name="tab" value="account">
                    <div class="form-grid">
                        <div class="field full">
                            <label for="password_current">Current password</label>
                            <div class="password-wrap">
                                <input type="password" id="password_current" name="password_current" autocomplete="current-password"
                                       class="form-control<?= isset($errors['password_current']) ? ' is-invalid' : '' ?>" required>
                                <button type="button" class="password-toggle" data-toggle-password="password_current">Show</button>
                            </div>
                            <?php if (isset($errors['password_current'])): ?><div class="field-error"><?= e($errors['password_current']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="password_new">New password</label>
                            <div class="password-wrap">
                                <input type="password" id="password_new" name="password_new" autocomplete="new-password"
                                       class="form-control<?= isset($errors['password_new']) ? ' is-invalid' : '' ?>" required>
                                <button type="button" class="password-toggle" data-toggle-password="password_new">Show</button>
                            </div>
                            <div class="hint">At least 8 characters, with a letter and a number.</div>
                            <?php if (isset($errors['password_new'])): ?><div class="field-error"><?= e($errors['password_new']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="password_confirm">Confirm new password</label>
                            <div class="password-wrap">
                                <input type="password" id="password_confirm" name="password_confirm" autocomplete="new-password"
                                       class="form-control<?= isset($errors['password_confirm']) ? ' is-invalid' : '' ?>" required>
                                <button type="button" class="password-toggle" data-toggle-password="password_confirm">Show</button>
                            </div>
                            <?php if (isset($errors['password_confirm'])): ?><div class="field-error"><?= e($errors['password_confirm']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <p class="setting-note">A password change signs out every other device. This device stays signed in.</p>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Change password</button>
                    </div>
                </form>
            </div>
        </div>

    <?php elseif ($tab === 'system'): ?>

        <form method="post" action="<?= e(url('settings.php')) ?>" data-once id="appearanceForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="appearance">
            <input type="hidden" name="tab" value="system">

            <div class="panel">
                <div class="panel-head"><h3>Display mode</h3></div>
                <div class="panel-body">
                    <div class="mode-grid">
                        <?php foreach (theme_mode_options() as $modeKey => $modeLabel): ?>
                            <label class="mode-card<?= $prefs['theme_mode'] === $modeKey ? ' is-selected' : '' ?>">
                                <input type="radio" name="theme_mode" value="<?= e($modeKey) ?>"
                                       data-mode-preview="<?= e($modeKey) ?>" <?= $prefs['theme_mode'] === $modeKey ? 'checked' : '' ?>>
                                <span class="mode-dot mode-dot-<?= e($modeKey) ?>"></span>
                                <span><?= e($modeLabel) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="setting-note">System default follows your operating system. Auto theme uses the schedule below. These modes change the Default theme. A named theme from the library below has its own colours.</p>
                    <div class="form-grid auto-times">
                        <div class="field">
                            <label for="auto_dark_from">Auto theme: dark from</label>
                            <input type="time" id="auto_dark_from" name="auto_dark_from" class="form-control"
                                   value="<?= e(substr((string) $prefs['auto_dark_from'], 0, 5)) ?>">
                        </div>
                        <div class="field">
                            <label for="auto_light_from">Auto theme: light from</label>
                            <input type="time" id="auto_light_from" name="auto_light_from" class="form-control"
                                   value="<?= e(substr((string) $prefs['auto_light_from'], 0, 5)) ?>">
                        </div>
                    </div>
                    <?php if (isset($errors['auto_time'])): ?><div class="field-error"><?= e($errors['auto_time']) ?></div><?php endif; ?>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head">
                    <h3>Theme library</h3>
                    <span class="panel-link hint">Click a card to preview it, then save</span>
                </div>
                <div class="panel-body theme-library">
                    <?php foreach (theme_categories() as $category): ?>
                        <div class="theme-group">
                            <h4 class="theme-group-title"><?= e(theme_category_labels()[$category] ?? $category) ?></h4>
                            <div class="theme-grid">
                                <?php foreach (theme_catalogue() as $slug => $theme): ?>
                                    <?php if ($theme['category'] !== $category) { continue; } ?>
                                    <label class="theme-card<?= $prefs['theme_name'] === $slug ? ' is-selected' : '' ?>"
                                           data-theme-card="<?= e($slug) ?>">
                                        <input type="radio" name="theme_name" value="<?= e($slug) ?>"
                                               data-theme-preview="<?= e($slug) ?>" <?= $prefs['theme_name'] === $slug ? 'checked' : '' ?>>
                                        <span class="theme-swatches" aria-hidden="true">
                                            <i style="background:<?= e($theme['bg']) ?>"></i>
                                            <i style="background:<?= e($theme['surface']) ?>"></i>
                                            <i style="background:<?= e($theme['accent']) ?>"></i>
                                            <i style="background:<?= e($theme['text']) ?>"></i>
                                        </span>
                                        <span class="theme-name"><?= e($theme['label']) ?></span>
                                        <span class="theme-mode"><?= e(ucfirst($theme['mode'])) ?></span>
                                        <span class="theme-fav" title="Favourite">
                                            <input type="checkbox" name="favorites[]" value="<?= e($slug) ?>"
                                                   aria-label="Favourite <?= e($theme['label']) ?>"
                                                   <?= in_array($slug, $favorites, true) ? 'checked' : '' ?>>
                                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                                <path d="m12 3 2.9 5.9 6.5.9-4.7 4.6 1.1 6.5L12 17.8 6.2 20.9l1.1-6.5L2.6 9.8l6.5-.9L12 3Z"/>
                                            </svg>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="panel">
                <div class="panel-head"><h3>Wallpaper and background</h3></div>
                <div class="panel-body">
                    <div class="wall-grid">
                        <?php foreach (wallpaper_catalogue() as $slug => $wall): ?>
                            <label class="wall-card<?= $prefs['wallpaper'] === $slug ? ' is-selected' : '' ?>">
                                <input type="radio" name="wallpaper" value="<?= e($slug) ?>"
                                       data-wallpaper-preview="<?= e($slug) ?>" <?= $prefs['wallpaper'] === $slug ? 'checked' : '' ?>>
                                <span class="wall-thumb<?= $slug === 'none' ? ' is-none' : '' ?>"
                                      <?= $slug !== 'none' ? 'style="background:' . e($wall['css']) . '"' : '' ?>></span>
                                <span class="wall-label"><?= e($wall['label']) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="range-grid">
                        <div class="field">
                            <label for="wallpaper_opacity">Background opacity <output data-range-out="wallpaper_opacity"><?= (int) $prefs['wallpaper_opacity'] ?></output>%</label>
                            <input type="range" id="wallpaper_opacity" name="wallpaper_opacity" min="0" max="100" step="1"
                                   value="<?= (int) $prefs['wallpaper_opacity'] ?>" data-range="opacity">
                        </div>
                        <div class="field">
                            <label for="wallpaper_blur">Blur <output data-range-out="wallpaper_blur"><?= (int) $prefs['wallpaper_blur'] ?></output>px</label>
                            <input type="range" id="wallpaper_blur" name="wallpaper_blur" min="0" max="40" step="1"
                                   value="<?= (int) $prefs['wallpaper_blur'] ?>" data-range="blur">
                        </div>
                        <div class="field">
                            <label for="wallpaper_brightness">Brightness <output data-range-out="wallpaper_brightness"><?= (int) $prefs['wallpaper_brightness'] ?></output>%</label>
                            <input type="range" id="wallpaper_brightness" name="wallpaper_brightness" min="50" max="150" step="1"
                                   value="<?= (int) $prefs['wallpaper_brightness'] ?>" data-range="brightness">
                        </div>
                        <div class="field">
                            <label for="wallpaper_saturation">Saturation <output data-range-out="wallpaper_saturation"><?= (int) $prefs['wallpaper_saturation'] ?></output>%</label>
                            <input type="range" id="wallpaper_saturation" name="wallpaper_saturation" min="0" max="200" step="1"
                                   value="<?= (int) $prefs['wallpaper_saturation'] ?>" data-range="saturation">
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="field">
                            <label for="density">Display density</label>
                            <select id="density" name="density" class="form-select">
                                <option value="comfortable" <?= $prefs['density'] === 'comfortable' ? 'selected' : '' ?>>Comfortable</option>
                                <option value="compact" <?= $prefs['density'] === 'compact' ? 'selected' : '' ?>>Compact</option>
                            </select>
                        </div>
                        <div class="field">
                            <label>Motion</label>
                            <label class="checkbox-line">
                                <input type="checkbox" name="reduced_motion" value="1" <?= (int) $prefs['reduced_motion'] === 1 ? 'checked' : '' ?>>
                                <span>Reduce animation and movement</span>
                            </label>
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save appearance</button>
                    </div>
                </div>
            </div>
        </form>

        <div class="panel">
            <div class="panel-head"><h3>General preferences</h3></div>
            <div class="panel-body">
                <form method="post" action="<?= e(url('settings.php')) ?>" data-once>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="preferences">
                    <input type="hidden" name="tab" value="system">
                    <div class="form-grid">
                        <div class="field">
                            <label for="timezone">Time zone</label>
                            <select id="timezone" name="timezone" class="form-select<?= isset($errors['timezone']) ? ' is-invalid' : '' ?>">
                                <?php foreach (timezone_identifiers_list() as $zone): ?>
                                    <option value="<?= e($zone) ?>" <?= $prefs['timezone'] === $zone ? 'selected' : '' ?>><?= e($zone) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['timezone'])): ?><div class="field-error"><?= e($errors['timezone']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="date_format">Date format</label>
                            <select id="date_format" name="date_format" class="form-select<?= isset($errors['date_format']) ? ' is-invalid' : '' ?>">
                                <?php foreach (date_format_options() as $format => $example): ?>
                                    <option value="<?= e($format) ?>" <?= $prefs['date_format'] === $format ? 'selected' : '' ?>><?= e($example) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['date_format'])): ?><div class="field-error"><?= e($errors['date_format']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label for="default_cycle">Default billing period</label>
                            <select id="default_cycle" name="default_cycle" class="form-select<?= isset($errors['default_cycle']) ? ' is-invalid' : '' ?>">
                                <?php foreach (billing_cycles() as $cycle): ?>
                                    <option value="<?= e($cycle) ?>" <?= $prefs['default_cycle'] === $cycle ? 'selected' : '' ?>>
                                        <?= e(cycle_label($cycle, 30)) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div class="hint">Used when you add a subscription.</div>
                            <?php if (isset($errors['default_cycle'])): ?><div class="field-error"><?= e($errors['default_cycle']) ?></div><?php endif; ?>
                        </div>
                        <div class="field">
                            <label>Report currency</label>
                            <input type="text" class="form-control" value="<?= e($user['base_currency']) ?>" disabled>
                            <div class="hint">Change this in Account settings.</div>
                        </div>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save preferences</button>
                    </div>
                </form>
            </div>
        </div>

    <?php else: ?>

        <?php if ($showRecovery): ?>
            <div class="panel panel-highlight">
                <div class="panel-head"><h3>Recovery codes — save them now</h3></div>
                <div class="panel-body">
                    <p class="setting-note">These codes are shown once. Each code works once at sign-in, if you lose your second factor.</p>
                    <ol class="recovery-list">
                        <?php foreach ($showRecovery as $code): ?><li><code><?= e($code) ?></code></li><?php endforeach; ?>
                    </ol>
                    <div class="form-actions">
                        <button type="button" class="btn" data-copy-recovery="<?= e(implode("\n", $showRecovery)) ?>">Copy codes</button>
                        <button type="button" class="btn" data-download-recovery data-recovery-text="<?= e(implode("\n", $showRecovery)) ?>">Download .txt</button>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="panel">
            <div class="panel-head"><h3>Sign-in protection</h3></div>
            <div class="panel-body">
                <div class="kv-row">
                    <span class="kv-label">Two-factor verification</span>
                    <span class="kv-value">
                        <?php if ((int) $account['twofa_enabled'] === 1): ?>
                            <span class="pill ok">On</span>
                            <?= e($account['twofa_method'] === 'email' ? 'Email verification code' : 'Authenticator app (TOTP)') ?>
                        <?php else: ?>
                            <span class="pill muted">Off</span>
                        <?php endif; ?>
                    </span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Last password change</span>
                    <span class="kv-value"><?= e($account['last_password_changed_at'] ? format_date(substr((string) $account['last_password_changed_at'], 0, 10)) : 'Not recorded') ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Last successful sign-in</span>
                    <span class="kv-value"><?= e($account['last_login_at'] ? date('j M Y H:i', strtotime((string) $account['last_login_at'])) : 'Not recorded') ?></span>
                </div>

                <?php if ($twofaSetup): ?>
                    <div class="notice-box">
                        <strong>Finish the setup.</strong>
                        <?php if ($twofaSetup['method'] === 'totp'): ?>
                            <p class="setting-note">Add this key to your authenticator app, then enter the 6-digit code it shows.</p>
                            <p class="totp-key"><code><?= e(implode(' ', str_split((string) $twofaSetup['secret'], 4))) ?></code></p>
                            <p><a href="<?= e(totp_uri((string) $twofaSetup['secret'], (string) $account['email'])) ?>">Open in an authenticator app</a></p>
                        <?php else: ?>
                            <p class="setting-note">Enter the 6-digit code sent to <?= e($account['email']) ?>. <?= e(mail_delivery_hint()) ?></p>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('settings.php')) ?>" data-once class="code-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="2fa_confirm">
                            <input type="hidden" name="tab" value="security">
                            <div class="field">
                                <label for="code_2fa">6-digit code</label>
                                <input type="text" id="code_2fa" name="code" inputmode="numeric" maxlength="6"
                                       class="form-control<?= isset($errors['code']) ? ' is-invalid' : '' ?>" required>
                                <?php if (isset($errors['code'])): ?><div class="field-error"><?= e($errors['code']) ?></div><?php endif; ?>
                            </div>
                            <button type="submit" class="btn btn-primary">Turn on two-factor</button>
                        </form>
                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="2fa_cancel">
                            <input type="hidden" name="tab" value="security">
                            <button type="submit" class="btn btn-sm">Cancel setup</button>
                        </form>
                    </div>
                <?php elseif ((int) $account['twofa_enabled'] !== 1): ?>
                    <form method="post" action="<?= e(url('settings.php')) ?>" class="twofa-start">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="2fa_start">
                        <input type="hidden" name="tab" value="security">
                        <div class="form-grid">
                            <div class="field">
                                <label for="twofa_method">Method</label>
                                <select id="twofa_method" name="twofa_method" class="form-select">
                                    <option value="totp">Authenticator app (TOTP)</option>
                                    <option value="email">Email verification code</option>
                                </select>
                                <?php if (isset($errors['twofa_method'])): ?><div class="field-error"><?= e($errors['twofa_method']) ?></div><?php endif; ?>
                            </div>
                            <div class="field field-action">
                                <button type="submit" class="btn btn-primary">Set up two-factor</button>
                            </div>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="notice-box">
                        <p class="setting-note">Recovery codes left: <strong><?= (int) $recoveryLeft ?></strong>. Regenerate them after you use several.</p>
                        <form method="post" action="<?= e(url('settings.php')) ?>" data-once class="inline-block">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="recovery_regenerate">
                            <input type="hidden" name="tab" value="security">
                            <label class="sr-only" for="recovery_password">Current password</label>
                            <input type="password" id="recovery_password" name="password" class="form-control" placeholder="Current password" autocomplete="current-password" required>
                            <button type="submit" class="btn btn-sm">Regenerate recovery codes</button>
                        </form>
                    </div>
                    <form method="post" action="<?= e(url('settings.php')) ?>" data-once class="inline-block twofa-off"
                          data-confirm="Turn off two-factor verification? Sign-in will ask only for your password.">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="2fa_disable">
                        <input type="hidden" name="tab" value="security">
                        <label class="sr-only" for="twofa_off_password">Current password</label>
                        <input type="password" id="twofa_off_password" name="password" class="form-control" placeholder="Current password" autocomplete="current-password" required>
                        <button type="submit" class="btn btn-danger">Turn off two-factor</button>
                    </form>
                <?php endif; ?>
                <?php if (isset($errors['password'])): ?><div class="field-error"><?= e($errors['password']) ?></div><?php endif; ?>
                <p class="setting-note">SMS verification is not offered: no SMS provider is configured on this server, so the app cannot deliver or verify SMS codes.</p>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Backup email</h3></div>
            <div class="panel-body">
                <div class="kv-row">
                    <span class="kv-label">Primary email</span>
                    <span class="kv-value"><?= e($account['email']) ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Backup email</span>
                    <span class="kv-value">
                        <?php if (!empty($account['backup_email'])): ?>
                            <?= e($account['backup_email']) ?>
                            <?php if (!empty($account['backup_email_verified_at'])): ?>
                                <span class="pill ok">Verified <?= e(format_date(substr((string) $account['backup_email_verified_at'], 0, 10))) ?></span>
                            <?php else: ?>
                                <span class="pill warn">Not verified</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <span class="muted">Not set</span>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($account['backup_email'])): ?>
                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline"
                              data-confirm="Remove the backup email?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="backup_remove">
                            <input type="hidden" name="tab" value="security">
                            <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                        </form>
                    <?php endif; ?>
                </div>

                <?php if ($pendingBackup): ?>
                    <div class="notice-box">
                        Enter the code sent to <strong><?= e($pendingBackup['target']) ?></strong> to verify it.
                        <form method="post" action="<?= e(url('settings.php')) ?>" data-once class="code-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="backup_verify">
                            <input type="hidden" name="tab" value="security">
                            <div class="field">
                                <label for="code_backup">Verification code</label>
                                <input type="text" id="code_backup" name="code" inputmode="numeric" maxlength="6"
                                       class="form-control<?= isset($errors['code']) ? ' is-invalid' : '' ?>" required>
                                <?php if (isset($errors['code'])): ?><div class="field-error"><?= e($errors['code']) ?></div><?php endif; ?>
                            </div>
                            <button type="submit" class="btn btn-primary">Verify backup email</button>
                        </form>
                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="backup_cancel">
                            <input type="hidden" name="tab" value="security">
                            <button type="submit" class="btn btn-sm">Cancel</button>
                        </form>
                    </div>
                <?php else: ?>
                    <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="backup_request">
                        <input type="hidden" name="tab" value="security">
                        <div class="form-grid">
                            <div class="field">
                                <label for="backup_email">Backup email address</label>
                                <input type="email" id="backup_email" name="backup_email"
                                       class="form-control<?= isset($errors['backup_email']) ? ' is-invalid' : '' ?>"
                                       value="<?= e($account['backup_email'] ?? '') ?>">
                                <?php if (isset($errors['backup_email'])): ?><div class="field-error"><?= e($errors['backup_email']) ?></div><?php endif; ?>
                            </div>
                            <div class="field">
                                <label for="backup_email_confirm">Confirm backup email</label>
                                <input type="email" id="backup_email_confirm" name="backup_email_confirm"
                                       class="form-control<?= isset($errors['backup_email_confirm']) ? ' is-invalid' : '' ?>">
                                <?php if (isset($errors['backup_email_confirm'])): ?><div class="field-error"><?= e($errors['backup_email_confirm']) ?></div><?php endif; ?>
                            </div>
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-primary">Send verification code</button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Phone number</h3></div>
            <div class="panel-body">
                <div class="kv-row">
                    <span class="kv-label">Saved number</span>
                    <span class="kv-value">
                        <?php if (!empty($account['phone'])): ?>
                            <?= e($account['phone']) ?>
                            <span class="pill <?= !empty($account['phone_verified_at']) ? 'ok' : 'warn' ?>">
                                <?= !empty($account['phone_verified_at']) ? 'Verified' : 'Not verified' ?>
                            </span>
                        <?php else: ?>
                            <span class="muted">Not set</span>
                        <?php endif; ?>
                    </span>
                    <?php if (!empty($account['phone'])): ?>
                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline" data-confirm="Remove this phone number?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="phone_remove">
                            <input type="hidden" name="tab" value="security">
                            <button type="submit" class="btn btn-sm btn-danger">Remove</button>
                        </form>
                    <?php endif; ?>
                </div>
                <form method="post" action="<?= e(url('settings.php')) ?>" data-once novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="phone_save">
                    <input type="hidden" name="tab" value="security">
                    <div class="form-grid">
                        <div class="field">
                            <label for="phone_code">Country code</label>
                            <select id="phone_code" name="phone_code" class="form-select">
                                <?php foreach ($dialCodes as $dial): ?>
                                    <option value="<?= e($dial) ?>" <?= $phoneCode === $dial ? 'selected' : '' ?>>+<?= e($dial) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="field">
                            <label for="phone_number">New phone number</label>
                            <input type="tel" id="phone_number" name="phone_number" class="form-control<?= isset($errors['phone_number']) ? ' is-invalid' : '' ?>"
                                   value="<?= e($phoneNumber) ?>" placeholder="712 345 678">
                            <div class="hint">Digits only, without the country code.</div>
                            <?php if (isset($errors['phone_number'])): ?><div class="field-error"><?= e($errors['phone_number']) ?></div><?php endif; ?>
                        </div>
                    </div>
                    <?php if (isset($errors['phone_code'])): ?><div class="field-error"><?= e($errors['phone_code']) ?></div><?php endif; ?>
                    <p class="setting-note">This server has no SMS provider, so a saved number stays unverified. It is stored for your records only.</p>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-primary">Save phone number</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <h3>Active sessions</h3>
                <form method="post" action="<?= e(url('settings.php')) ?>" class="inline"
                      data-confirm="Sign out every other device?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="sessions_revoke_others">
                    <input type="hidden" name="tab" value="security">
                    <button type="submit" class="btn btn-sm">Log out other devices</button>
                </form>
            </div>
            <div class="panel-body tight">
                <div class="table-wrap">
                    <table class="data">
                        <thead>
                            <tr><th>Device</th><th>IP address</th><th>Last active</th><th class="row-actions">Action</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($activeSessions as $sessionRow): ?>
                            <?php $isCurrent = hash_equals((string) $sessionRow['session_id'], session_id()); ?>
                            <tr>
                                <td class="cell-strong">
                                    <?= e(session_device_label($sessionRow['user_agent'])) ?>
                                    <?php if ($isCurrent): ?><span class="pill ok">This device</span><?php endif; ?>
                                </td>
                                <td><?= e($sessionRow['ip'] ?: 'Unknown') ?></td>
                                <td class="nowrap"><?= e(date('j M Y H:i', strtotime((string) $sessionRow['last_seen']))) ?></td>
                                <td class="row-actions">
                                    <?php if (!$isCurrent): ?>
                                        <form method="post" action="<?= e(url('settings.php')) ?>" class="inline"
                                              data-confirm="Sign out this session?">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="session_revoke">
                                            <input type="hidden" name="tab" value="security">
                                            <input type="hidden" name="session" value="<?= (int) $sessionRow['id'] ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Sign out</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="muted">Current</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Recent security activity</h3></div>
            <div class="panel-body tight">
                <?php if (!$securityEvents): ?>
                    <div class="empty"><h4>No activity yet</h4><p>Security events appear here as you use the account.</p></div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data">
                            <thead><tr><th>Event</th><th>Detail</th><th>IP</th><th>When</th></tr></thead>
                            <tbody>
                            <?php foreach ($securityEvents as $event): ?>
                                <tr>
                                    <td class="cell-strong"><?= e($eventLabels[$event['event']] ?? $event['event']) ?></td>
                                    <td><?= e($event['detail'] ?: '—') ?></td>
                                    <td><?= e($event['ip'] ?: '—') ?></td>
                                    <td class="nowrap"><?= e(date('j M Y H:i', strtotime((string) $event['created_at']))) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head"><h3>Account recovery</h3></div>
            <div class="panel-body">
                <p class="setting-note">
                    To recover this account you need your email address and one of these:
                    a saved recovery code (when two-factor is on), or the backup email.
                    Password reset by email is not built yet; ask the administrator.
                </p>
            </div>
        </div>

    <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/templates/footer.php'; ?>
