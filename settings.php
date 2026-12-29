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
            $emailInput = strtolower(trim(input_string('email')));
            $new = (string) ($_POST['password_new'] ?? '');
            $confirm = (string) ($_POST['password_confirm'] ?? '');

            if ($emailInput === '') {
                $errors['email'] = 'Enter your email address.';
            } elseif ($emailInput !== strtolower((string) $account['email'])) {
                $errors['email'] = 'That is not your email address.';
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
$activeSessions = user_sessions_active($userId);
$securityEvents = security_events_recent($userId, 12);
$eventLabels = security_event_labels();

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
                            <label for="password_email">Your email address</label>
                            <input type="email" id="password_email" name="email" autocomplete="email"
                                   value="<?= e($account['email']) ?>"
                                   class="form-control<?= isset($errors['email']) ? ' is-invalid' : '' ?>" required>
                            <div class="hint">Write the email on this account to confirm the change.</div>
                            <?php if (isset($errors['email'])): ?><div class="field-error"><?= e($errors['email']) ?></div><?php endif; ?>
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

        <div class="panel">
            <div class="panel-head"><h3>Sign-in protection</h3></div>
            <div class="panel-body">
                <div class="kv-row">
                    <span class="kv-label">Last password change</span>
                    <span class="kv-value"><?= e($account['last_password_changed_at'] ? format_date(substr((string) $account['last_password_changed_at'], 0, 10)) : 'Not recorded') ?></span>
                </div>
                <div class="kv-row">
                    <span class="kv-label">Last successful sign-in</span>
                    <span class="kv-value"><?= e($account['last_login_at'] ? date('j M Y H:i', strtotime((string) $account['last_login_at'])) : 'Not recorded') ?></span>
                </div>
                <p class="setting-note">Two-factor verification, backup email and phone recovery are not used.</p>
            </div>
        </div>

        <!-- removed recovery panels -->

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

    <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/templates/footer.php'; ?>
