<?php
/**
 * Session data in a MySQL table.
 *
 * A normal web server keeps session files on its disk. Vercel runs several
 * copies of the app and has no shared disk, so file sessions would forget a
 * signed-in user between two requests. This handler stores the same session
 * data in the database instead. The rest of the code does not change: it
 * still reads and writes $_SESSION.
 */
defined('APP_BOOTSTRAP') or exit('Direct access is not allowed.');

final class DbSessionHandler implements SessionHandlerInterface
{
    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $stmt = db()->prepare('SELECT data FROM sessions WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            return '';
        }

        $touch = db()->prepare('UPDATE sessions SET last_activity = ? WHERE id = ?');
        $touch->execute([time(), $id]);

        return (string) $row['data'];
    }

    public function write(string $id, string $data): bool
    {
        $stmt = db()->prepare(
            'INSERT INTO sessions (id, data, last_activity)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = ?, last_activity = ?'
        );
        $now = time();
        $stmt->execute([$id, $data, $now, $data, $now]);

        return true;
    }

    public function destroy(string $id): bool
    {
        $stmt = db()->prepare('DELETE FROM sessions WHERE id = ?');
        $stmt->execute([$id]);

        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        $stmt = db()->prepare('DELETE FROM sessions WHERE last_activity < ?');
        $stmt->execute([time() - $max_lifetime]);

        return $stmt->rowCount();
    }
}
