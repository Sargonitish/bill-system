<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class AuthService
{
    /** @param array<string, mixed> $appConfig */
    public static function startSession(array $appConfig): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $sessionDir = (string) ($appConfig['session_dir'] ?? dirname(__DIR__, 2) . '/storage/sessions');
        if (!is_dir($sessionDir)) {
            mkdir($sessionDir, 0775, true);
        }

        session_save_path($sessionDir);
        session_name((string) ($appConfig['session_name'] ?? 'hcb_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => (bool) ($appConfig['session_secure'] ?? false),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_start();
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || strlen($_SESSION['csrf_token']) < 32) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /** @return array<string, mixed>|null */
    public static function currentUser(): ?array
    {
        $userId = $_SESSION['user_id'] ?? null;
        if (!$userId) {
            return null;
        }

        $user = Database::fetchOne(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.is_active, u.can_view_all_bills, u.last_login_at, u.created_at,
                    r.name AS role_name, r.label AS role_label, r.permissions_json
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = ?',
            [(int) $userId]
        );

        if ($user === null || (int) $user['is_active'] !== 1) {
            self::logout();
            return null;
        }

        $user['is_active'] = (bool) $user['is_active'];
        $user['can_view_all_bills'] = (bool) $user['can_view_all_bills'];
        $user['permissions'] = json_decode((string) ($user['permissions_json'] ?? '[]'), true) ?: [];
        unset($user['permissions_json']);
        return $user;
    }

    /** @return array{blocked: bool, retry_after: int} */
    public static function checkRateLimit(string $email, string $ip, int $maxAttempts = 5, int $windowMinutes = 15): array
    {
        $cutoff = date('Y-m-d H:i:s', time() - ($windowMinutes * 60));
        $row = Database::fetchOne(
            'SELECT COUNT(*) AS cnt, MIN(attempted_at) AS oldest
             FROM login_attempts
             WHERE LOWER(email) = LOWER(?) AND ip_address = ? AND succeeded = 0 AND attempted_at >= ?',
            [$email, $ip, $cutoff]
        );

        $count = (int) ($row['cnt'] ?? 0);
        if ($count >= $maxAttempts) {
            $oldestTs = isset($row['oldest']) ? strtotime((string) $row['oldest']) : time();
            $retryAfter = max(60, ($oldestTs + ($windowMinutes * 60)) - time());
            return ['blocked' => true, 'retry_after' => $retryAfter];
        }

        return ['blocked' => false, 'retry_after' => 0];
    }

    public static function recordAttempt(string $email, string $ip, bool $succeeded): void
    {
        Database::execute(
            'INSERT INTO login_attempts (email, ip_address, attempted_at, succeeded) VALUES (?, ?, ?, ?)',
            [strtolower(trim($email)), $ip, Database::nowExpr(), $succeeded ? 1 : 0]
        );
    }

    public static function clearFailedAttempts(string $email, string $ip): void
    {
        Database::execute(
            'DELETE FROM login_attempts WHERE LOWER(email) = LOWER(?) AND ip_address = ? AND succeeded = 0',
            [$email, $ip]
        );
    }

    /** @return array<string, mixed>|null */
    public static function attemptLogin(string $email, string $password): ?array
    {
        $user = Database::fetchOne(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.password_hash, u.is_active, u.can_view_all_bills,
                    r.name AS role_name, r.label AS role_label
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE LOWER(u.email) = LOWER(?)',
            [trim($email)]
        );

        if ($user === null || (int) $user['is_active'] !== 1) {
            return null;
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }

        $_SESSION['user_id'] = (int) $user['id'];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        Database::execute(
            'UPDATE users SET last_login_at = ?, updated_at = ? WHERE id = ?',
            [Database::nowExpr(), Database::nowExpr(), (int) $user['id']]
        );

        return self::currentUser();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'] ?? '/',
                $params['domain'] ?? '',
                (bool) ($params['secure'] ?? false),
                (bool) ($params['httponly'] ?? true)
            );
            session_destroy();
        }
    }

    public static function hashPassword(string $plain): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        return password_hash($plain, $algo);
    }
}
