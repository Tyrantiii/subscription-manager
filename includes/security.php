<?php
/**
 * Account security: sessions, security events, verification codes,
 * TOTP (authenticator app) and recovery codes.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

/* ------------------------------------------------------------ request info */

function client_ip(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function client_agent(): string
{
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
}

/* --------------------------------------------------------- security events */

function security_event(int $userId, string $event, string $detail = ''): void
{
    $stmt = db()->prepare(
        'INSERT INTO security_events (user_id, event, detail, ip, user_agent) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $event, mb_substr($detail, 0, 255), client_ip(), client_agent()]);
}

/** Labels for the activity list. */
function security_event_labels(): array
{
    return [
        'login'                    => 'Signed in',
        'login_2fa'                => 'Signed in with two-factor verification',
        'logout'                   => 'Signed out',
        'password_changed'         => 'Password changed',
        'password_reset'           => 'Password reset with an email code',
        'password_reset_requested' => 'Reset code requested',
        'username_changed'         => 'Username changed',
        'email_change_requested'   => 'Email change requested',
        'email_changed'            => 'Email address changed',
        'backup_email_requested'   => 'Backup email verification sent',
        'backup_email_verified'    => 'Backup email verified',
        'backup_email_removed'     => 'Backup email removed',
        'phone_updated'            => 'Phone number saved',
        'phone_removed'            => 'Phone number removed',
        '2fa_totp_enabled'         => 'Authenticator app turned on',
        '2fa_email_enabled'        => 'Email verification turned on',
        '2fa_disabled'             => 'Two-factor verification turned off',
        'recovery_codes_regenerated' => 'Recovery codes regenerated',
        'session_revoked'          => 'Session signed out',
        'sessions_revoked_others'  => 'Other sessions signed out',
    ];
}

function security_events_recent(int $userId, int $limit = 12): array
{
    $stmt = db()->prepare(
        'SELECT event, detail, ip, created_at FROM security_events
         WHERE user_id = ? ORDER BY id DESC LIMIT ' . max(1, min(50, $limit))
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/* ---------------------------------------------------------------- sessions */

/** Store or refresh the row for the current browser session. */
function session_register(int $userId): void
{
    $stmt = db()->prepare(
        'INSERT INTO user_sessions (user_id, session_id, ip, user_agent, created_at, last_seen, revoked)
         VALUES (?, ?, ?, ?, NOW(), NOW(), 0)
         ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), ip = VALUES(ip),
             user_agent = VALUES(user_agent), last_seen = NOW(), revoked = 0'
    );
    $stmt->execute([$userId, session_id(), client_ip(), client_agent()]);
}

function user_sessions_active(int $userId): array
{
    $stmt = db()->prepare(
        'SELECT id, session_id, ip, user_agent, created_at, last_seen, revoked
         FROM user_sessions WHERE user_id = ? AND revoked = 0
         ORDER BY last_seen DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

/** End one session of this user. Returns false if it is not theirs. */
function session_revoke(int $userId, int $sessionRowId): bool
{
    $stmt = db()->prepare('SELECT id, session_id FROM user_sessions WHERE id = ? AND user_id = ? AND revoked = 0 LIMIT 1');
    $stmt->execute([$sessionRowId, $userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return false;
    }

    db()->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = ?')->execute([(int) $row['id']]);

    // With database-backed sessions the row can be removed at once. With
    // file sessions the revoked flag is checked on the next request.
    if (SESSION_STORE === 'database') {
        db()->prepare('DELETE FROM sessions WHERE id = ?')->execute([$row['session_id']]);
    }

    return true;
}

/** End every other session of this user. Returns how many were ended. */
function sessions_revoke_others(int $userId): int
{
    $current = session_id();
    $stmt = db()->prepare('SELECT id, session_id FROM user_sessions WHERE user_id = ? AND revoked = 0 AND session_id <> ?');
    $stmt->execute([$userId, $current]);
    $rows = $stmt->fetchAll();

    $revoke = db()->prepare('UPDATE user_sessions SET revoked = 1 WHERE id = ?');
    $drop = db()->prepare('DELETE FROM sessions WHERE id = ?');
    foreach ($rows as $row) {
        $revoke->execute([(int) $row['id']]);
        if (SESSION_STORE === 'database') {
            $drop->execute([$row['session_id']]);
        }
    }

    return count($rows);
}

/** End every session of this user, for a password reset from a guest page. */
function sessions_revoke_all(int $userId): int
{
    $stmt = db()->prepare('SELECT session_id FROM user_sessions WHERE user_id = ? AND revoked = 0');
    $stmt->execute([$userId]);
    $ids = array_column($stmt->fetchAll(), 'session_id');

    db()->prepare('UPDATE user_sessions SET revoked = 1 WHERE user_id = ?')->execute([$userId]);
    if (SESSION_STORE === 'database') {
        $drop = db()->prepare('DELETE FROM sessions WHERE id = ?');
        foreach ($ids as $sid) {
            $drop->execute([$sid]);
        }
    }
    return count($ids);
}

/** A short readable name for a browser, from its user agent string. */
function session_device_label(?string $agent): string
{
    $agent = (string) $agent;
    $browser = 'Unknown browser';
    foreach (['Edg' => 'Edge', 'OPR' => 'Opera', 'Chrome' => 'Chrome', 'Firefox' => 'Firefox', 'Safari' => 'Safari'] as $needle => $name) {
        if (str_contains($agent, $needle)) {
            $browser = $name;
            break;
        }
    }
    $os = 'Unknown device';
    foreach (['Windows' => 'Windows', 'Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Mac OS' => 'macOS', 'Linux' => 'Linux'] as $needle => $name) {
        if (str_contains($agent, $needle)) {
            $os = $name;
            break;
        }
    }
    return $browser . ' on ' . $os;
}

/* ------------------------------------------------------- verification codes */

/** Create a 6-digit code for a purpose. Returns the plain code once. */
function verification_create(int $userId, string $purpose, string $target): string
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    db()->prepare('UPDATE verification_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$userId, $purpose]);

    db()->prepare(
        'INSERT INTO verification_codes (user_id, purpose, target, code_hash, expires_at)
         VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
    )->execute([$userId, $purpose, $target, password_hash($code, PASSWORD_DEFAULT)]);

    return $code;
}

/** The newest unused, unexpired code row for a purpose, or null. */
function verification_pending(int $userId, string $purpose): ?array
{
    $stmt = db()->prepare(
        'SELECT id, target, expires_at, attempts FROM verification_codes
         WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW()
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId, $purpose]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Check a code. Returns [ok, target or error message]. */
function verification_check(int $userId, string $purpose, string $code): array
{
    $row = verification_pending($userId, $purpose);
    if (!$row) {
        return [false, 'No active code. Request a new one.'];
    }
    if ((int) $row['attempts'] >= 5) {
        return [false, 'Too many wrong codes. Request a new one.'];
    }
    if (!preg_match('/^\d{6}$/', $code) || !password_verify($code, (string) verification_code_hash((int) $row['id']))) {
        db()->prepare('UPDATE verification_codes SET attempts = attempts + 1 WHERE id = ?')->execute([(int) $row['id']]);
        return [false, 'That code is not correct.'];
    }

    db()->prepare('UPDATE verification_codes SET used_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
    return [true, (string) $row['target']];
}

function verification_code_hash(int $id): string
{
    $stmt = db()->prepare('SELECT code_hash FROM verification_codes WHERE id = ? LIMIT 1');
    $stmt->execute([$id]);
    return (string) ($stmt->fetchColumn() ?: '');
}

function verification_cancel(int $userId, string $purpose): void
{
    db()->prepare('UPDATE verification_codes SET used_at = NOW() WHERE user_id = ? AND purpose = ? AND used_at IS NULL')
        ->execute([$userId, $purpose]);
}

/* --------------------------------------------------------------------- TOTP */

function base32_encode(string $data): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    $out = '';
    $len = strlen($data);
    for ($i = 0; $i < $len; $i++) {
        $bits .= str_pad(decbin(ord($data[$i])), 8, '0', STR_PAD_LEFT);
    }
    foreach (str_split($bits, 5) as $chunk) {
        $out .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
    }
    return $out;
}

function base32_decode(string $secret): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $secret));
    $bits = '';
    $len = strlen($secret);
    for ($i = 0; $i < $len; $i++) {
        $pos = strpos($alphabet, $secret[$i]);
        if ($pos === false) {
            continue;
        }
        $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) {
        if (strlen($byte) === 8) {
            $out .= chr(bindec($byte));
        }
    }
    return $out;
}

function totp_generate_secret(): string
{
    return base32_encode(random_bytes(20));
}

/** The 6-digit TOTP code for a 30-second slice (default: now). */
function totp_code(string $secret, ?int $time = null): string
{
    $counter = intdiv($time ?? time(), 30);
    $key = base32_decode($secret);
    $hash = hash_hmac('sha1', pack('N2', 0, $counter), $key, true);
    $offset = ord($hash[19]) & 0x0F;
    $value = ((ord($hash[$offset]) & 0x7F) << 24)
        | ((ord($hash[$offset + 1]) & 0xFF) << 16)
        | ((ord($hash[$offset + 2]) & 0xFF) << 8)
        | (ord($hash[$offset + 3]) & 0xFF);
    return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Accept the current slice and one slice on each side, for clock drift. */
function totp_verify(string $secret, string $code): bool
{
    $code = preg_replace('/\s+/', '', $code);
    if (!preg_match('/^\d{6}$/', $code)) {
        return false;
    }
    for ($i = -1; $i <= 1; $i++) {
        if (hash_equals(totp_code($secret, time() + $i * 30), $code)) {
            return true;
        }
    }
    return false;
}

function totp_uri(string $secret, string $account): string
{
    $label = rawurlencode(APP_NAME . ':' . $account);
    return 'otpauth://totp/' . $label . '?secret=' . $secret
        . '&issuer=' . rawurlencode(APP_NAME) . '&digits=6&period=30';
}

/* ----------------------------------------------------------- recovery codes */

/** Replace all recovery codes. Returns the new plain codes once. */
function recovery_codes_generate(int $userId, int $count = 10): array
{
    db()->prepare('DELETE FROM recovery_codes WHERE user_id = ?')->execute([$userId]);

    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $codes = [];
    $insert = db()->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
    for ($i = 0; $i < $count; $i++) {
        $plain = '';
        for ($j = 0; $j < 10; $j++) {
            $plain .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $pretty = substr($plain, 0, 5) . '-' . substr($plain, 5, 5);
        $codes[] = $pretty;
        $insert->execute([$userId, password_hash($plain, PASSWORD_DEFAULT)]);
    }
    return $codes;
}

function recovery_codes_remaining(int $userId): int
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

/** Use one recovery code. Returns true when it was valid and is now used. */
function recovery_code_use(int $userId, string $code): bool
{
    $plain = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code));
    if (strlen($plain) !== 10) {
        return false;
    }
    $stmt = db()->prepare('SELECT id, code_hash FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $row) {
        if (password_verify($plain, (string) $row['code_hash'])) {
            db()->prepare('UPDATE recovery_codes SET used_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
            return true;
        }
    }
    return false;
}

/** Does this user have two-factor turned on? */
function twofa_enabled_for(int $userId): bool
{
    $stmt = db()->prepare('SELECT twofa_enabled FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn() === 1;
}

/** Verify a 6-digit TOTP code or a recovery code at sign-in. */
function twofa_verify_second_factor(int $userId, string $code): array
{
    $stmt = db()->prepare('SELECT twofa_method, twofa_secret FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if (!$row) {
        return [false, 'Account not found.'];
    }

    if (($row['twofa_method'] ?? '') === 'totp' && !empty($row['twofa_secret']) && totp_verify((string) $row['twofa_secret'], $code)) {
        return [true, 'totp'];
    }
    if (recovery_code_use($userId, $code)) {
        return [true, 'recovery'];
    }
    return [false, 'That code is not correct. Try the next code from your app, or use a recovery code.'];
}

/** Password rules for a new password. Returns an error message or ''. */
function password_problem(string $password, string $currentHash = ''): string
{
    if (strlen($password) < 8) {
        return 'Use at least 8 characters.';
    }
    if (strlen($password) > 72) {
        return 'Use 72 characters or fewer.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        return 'Include at least one letter and one number.';
    }
    if ($currentHash !== '' && password_verify($password, $currentHash)) {
        return 'Choose a password that is different from the current one.';
    }
    return '';
}
