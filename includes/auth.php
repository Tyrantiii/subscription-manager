<?php
/**
 * Accounts and sessions.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/** The signed-in user, or null. Cached for the request. */
function current_user(): ?array
{
    static $cached = null;
    static $loaded = false;

    if ($loaded) {
        return $cached;
    }
    $loaded = true;

    $id = (int) ($_SESSION['user_id'] ?? 0);
    if ($id <= 0) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT id, full_name, email, base_currency, reminder_lead_days, last_login_at, created_at
         FROM users WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$id]);
    $user = $stmt->fetch();

    $cached = $user ?: null;
    return $cached;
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
function attempt_login(string $email, string $password): ?string
{
    if (login_attempts() >= LOGIN_MAX_TRIES) {
        return 'Too many failed attempts. Wait ' . LOGIN_WINDOW_MINUTES . ' minutes and try again.';
    }

    $stmt = db()->prepare('SELECT id, password_hash FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([strtolower(trim($email))]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, $row['password_hash'])) {
        register_failed_login();
        return 'Email or password is not correct.';
    }

    // A new session id after sign-in stops session fixation.
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    $_SESSION['last_activity'] = time();
    unset($_SESSION['login_attempts']);
    csrf_rotate();

    $update = db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
    $update->execute([(int) $row['id']]);

    return null;
}

/** Create an account. Returns [userId, error]. */
function register_user(string $fullName, string $email, string $password): array
{
    $email = strtolower($email);

    $check = db()->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) {
        return [0, 'That email is already registered.'];
    }

    $sql = 'INSERT INTO users (full_name, email, password_hash, base_currency, reminder_lead_days)
            VALUES (?, ?, ?, ?, ?)';

    try {
        $stmt = db()->prepare($sql);
        $stmt->execute([
            $fullName,
            $email,
            password_hash($password, PASSWORD_DEFAULT),
            'USD',
            DEFAULT_REMINDER_DAYS,
        ]);
    } catch (PDOException $e) {
        // 23000 is the duplicate-key error, raised if two requests race.
        if ($e->getCode() === '23000') {
            return [0, 'That email is already registered.'];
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
