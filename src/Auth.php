<?php
/** Session-based login with two roles: "main" (full) and "guest" (view-only). */
declare(strict_types=1);

final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    // ---- Login rate limiting / lockout -----------------------------------
    // After MAX_FAILS failed logins for the same username OR the same IP
    // inside WINDOW_MINUTES, login is refused for LOCKOUT_MINUTES.
    private const MAX_FAILS       = 5;
    private const WINDOW_MINUTES  = 15;
    private const LOCKOUT_MINUTES = 15;

    private static function clientIp(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    public static function isLockedOut(string $username): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT COUNT(*) FROM login_attempts
                  WHERE (username = ? OR ip_address = ?)
                    AND attempted_at > (NOW() - INTERVAL ' . self::WINDOW_MINUTES . ' MINUTE)'
            );
            $stmt->execute([$username, self::clientIp()]);
            return (int)$stmt->fetchColumn() >= self::MAX_FAILS;
        } catch (Throwable $ignored) {
            return false; // counter table missing — login itself still needs DB
        }
    }

    private static function recordFailure(string $username): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT INTO login_attempts (username, ip_address) VALUES (?, ?)'
            );
            $stmt->execute([$username, self::clientIp()]);
        } catch (Throwable $ignored) {
        }
    }

    private static function clearFailures(string $username): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'DELETE FROM login_attempts WHERE username = ? OR ip_address = ?'
            );
            $stmt->execute([$username, self::clientIp()]);
        } catch (Throwable $ignored) {
        }
    }

    public static function attempt(string $username, string $password): bool
    {
        self::startSession();
        if (self::isLockedOut($username)) {
            return false;
        }
        $stmt = Database::pdo()->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            self::recordFailure($username);
            return false;
        }
        self::clearFailures($username);
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id'           => (int)$user['id'],
            'username'     => $user['username'],
            'role'         => $user['role'],
            'display_name' => $user['display_name'],
        ];
        $upd = Database::pdo()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?');
        $upd->execute([(int)$user['id']]);
        return true;
    }

    public static function user(): ?array
    {
        self::startSession();
        return $_SESSION['user'] ?? null;
    }

    public static function requireLogin(): array
    {
        $user = self::user();
        if (!$user) {
            header('Location: login.php');
            exit;
        }
        return $user;
    }

    /** Gate for create/edit actions. Guests never even see these controls. */
    public static function requireMain(): array
    {
        $user = self::requireLogin();
        if ($user['role'] !== 'main') {
            http_response_code(403);
            exit('View-only account: this action is not available.');
        }
        return $user;
    }

    public static function isMain(): bool
    {
        $user = self::user();
        return $user && $user['role'] === 'main';
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'] ?? '', (bool)$p['secure'], (bool)$p['httponly']);
        }
        session_destroy();
    }
}
