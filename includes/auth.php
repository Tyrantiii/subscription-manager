<?php
/**
 * Accounts and sessions.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** The signed-in user, or null. Cached for the request. */
function current_user(): ?array
{
    if (!empty($GLOBALS['sms_user_loaded'])) {
        return $GLOBALS['sms_user_cache'] ?? null;
    }
    $GLOBALS['sms_user_loaded'] = true;

    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        $GLOBALS['sms_user_cache'] = null;
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, full_name, username, email, base_currency, reminder_lead_days,
                last_login_at, last_password_changed_at, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    $GLOBALS['sms_user_cache'] = $user ?: null;
    return $GLOBALS['sms_user_cache'];
}

/** Drop the request cache after a sign-in or sign-out inside a request. */
function current_user_forget(): void
{
    $GLOBALS['sms_user_loaded'] = false;
    $GLOBALS['sms_user_cache'] = null;
}

/**
 * Gate for every private page.
 * Also closes a session that has been idle too long.
 */
function require_login(): array
{
    $user = current_user();

    if ($user === null) {
        flash('error', 'Please sign in to continue.');
        redirect('login.php');
    }

    $last = (int) ($_SESSION['last_activity'] ?? time());
    if (time() - $last > SESSION_IDLE_MINUTES * 60) {
        session_unset();
        session_destroy();
        flash('error', 'You were signed out after a period of inactivity.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();

    // A session ended from the Security page is refused on its next request,
    // whatever store the session data uses.
    $sid = session_id();
    $row = null;
    if ($sid !== '') {
        $stmt = db()->prepare('SELECT id, user_id, revoked, last_seen FROM user_sessions WHERE session_id = ? LIMIT 1');
        $stmt->execute([$sid]);
        $row = $stmt->fetch() ?: null;
    }

    if ($row !== null) {
        if ((int) $row['user_id'] !== (int) $user['id'] || (int) $row['revoked'] === 1) {
            logout_user();
            redirect('login.php?ended=1');
        }
        if (time() - strtotime((string) $row['last_seen']) > 60) {
            db()->prepare('UPDATE user_sessions SET last_seen = NOW(), ip = ? WHERE id = ?')
                ->execute([client_ip(), (int) $row['id']]);
        }
    } else {
        // A session opened before this feature existed gets a row now.
        session_register((int) $user['id']);
    }

    apply_user_context($user);

    return $user;
}

/** How many failed sign-in attempts this session has made inside the window. */
function login_attempts(): int
{
    $data = $_SESSION['login_attempts'] ?? ['count' => 0, 'since' => time()];
    if (time() - (int) $data['since'] > LOGIN_WINDOW_MINUTES * 60) {
        unset($_SESSION['login_attempts']);
        return 0;
    }
    return (int) $data['count'];
}

function register_failed_login(): void
{
    $data = $_SESSION['login_attempts'] ?? ['count' => 0, 'since' => time()];
    if (time() - (int) $data['since'] > LOGIN_WINDOW_MINUTES * 60) {
        $data = ['count' => 0, 'since' => time()];
    }
    $data['count'] = (int) $data['count'] + 1;
    $_SESSION['login_attempts'] = $data;
}

/**
 * Check an email and password. Returns null on success, or a message.
 * The same message is used for a wrong email and a wrong password, so the
 * form cannot be used to discover which emails exist.
 */
function attempt_login(string $identifier, string $password): ?string
{
    if (login_attempts() >= LOGIN_MAX_TRIES) {
        return 'Too many failed attempts. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.';
    }

    $identifier = trim($identifier);
    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? OR username = ? LIMIT 1');
    $stmt->execute([strtolower($identifier), strtolower($identifier)]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, $row['password_hash'])) {
        register_failed_login();
        return 'Email or username and password is not correct.';
    }

    unset($_SESSION['login_attempts']);
    complete_login((int) $row['id']);
    return null;
}

/** Finish a sign-in: new session id, remember the user, record the session. */
function complete_login(int $userId, string $method = 'password'): void
{
    // A new session id after sign-in stops session fixation.
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_activity'] = time();
    unset($_SESSION['2fa_pending'], $_SESSION['login_attempts']);
    current_user_forget();
    csrf_rotate();

    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$userId]);
    session_register($userId);
    security_event($userId, $method === '2fa' ? 'login_2fa' : 'login', session_device_label(client_agent()));
}

/** Create an account. Returns [userId, error]. */
function register_user(string $fullName, string $username, string $email, string $password): array
{
    $email = strtolower($email);
    $username = strtolower(trim($username));

    $check = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) {
        return [0, 'That email is already registered.'];
    }

    if ($username !== '') {
        $check = db()->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
        $check->execute([$username]);
        if ($check->fetch()) {
            return [0, 'That username is already taken.'];
        }
    }

    $sql = 'INSERT INTO users (full_name, username, email, password_hash, base_currency, reminder_lead_days)
            VALUES (?, ?, ?, ?, ?, ?)';

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute([
            $fullName,
            $username !== '' ? $username : null,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
            'USD',
            DEFAULT_REMINDER_DAYS,
        ]);
    } catch (PDOException $e) {
        // 23000 is the duplicate-key error, raised if two requests race.
        if ($e->getCode() === '23000') {
            return [0, 'That email or username is already registered.'];
        }
        throw $e;
    }

    return [(int) db()->lastInsertId(), null];
}

function sign_in_user(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_activity'] = time();
    csrf_rotate();
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool) $p['secure'], (bool) $p['httponly']);
    }
    session_destroy();
}
