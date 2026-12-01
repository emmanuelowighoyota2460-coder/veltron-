<?php
declare(strict_types=1);

namespace App\Core;

use App\Services\AuditService;

final class Auth
{
    private static ?array $user = null;
    private static bool $resolved = false;
    private static ?array $permissions = null;

    public static function user(): ?array
    {
        if (self::$resolved) {
            return self::$user;
        }
        self::$resolved = true;
        $id = Session::get('user_id');
        if (!$id) {
            return null;
        }
        $user = Database::first(
            'SELECT * FROM users WHERE id = :id LIMIT 1',
            ['id' => (int) $id]
        );
        // Unverified accounts are 'pending' and must still reach the dashboard so
        // they can resend verification; features gate on email_verified_at.
        if ($user === null || !in_array($user['status'], ['active', 'pending'], true)) {
            Session::destroyUserSession();
            return null;
        }
        self::$user = $user;
        return $user;
    }

    public static function id(): ?int
    {
        $user = self::user();
        return $user === null ? null : (int) $user['id'];
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function isStaff(): bool
    {
        $user = self::user();
        return $user !== null && in_array($user['role'], ['admin', 'support', 'finance'], true);
    }

    public static function isAdmin(): bool
    {
        $user = self::user();
        return $user !== null && $user['role'] === 'admin';
    }

    public static function can(string $permission): bool
    {
        $user = self::user();
        if ($user === null) {
            return false;
        }
        if ($user['role'] === 'admin') {
            return true;
        }
        if (!in_array($user['role'], ['support', 'finance'], true)) {
            return false;
        }
        if (self::$permissions === null) {
            $rows = Database::all(
                'SELECT p.slug FROM permissions p
                 JOIN role_permissions rp ON rp.permission_id = p.id
                 JOIN roles r ON r.id = rp.role_id
                 WHERE r.slug = :role',
                ['role' => $user['role']]
            );
            self::$permissions = array_column($rows, 'slug');
        }
        return in_array($permission, self::$permissions, true);
    }

    /**
     * Verify credentials. Returns the user row on success or an error code.
     */
    public static function attempt(string $email, string $password): array|string
    {
        $user = Database::first('SELECT * FROM users WHERE email = :email LIMIT 1', ['email' => strtolower(trim($email))]);
        if ($user === null) {
            // Equalise timing so unknown addresses are not distinguishable.
            password_verify($password, '$2y$12$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
            return 'invalid_credentials';
        }
        if (!password_verify($password, (string) $user['password_hash'])) {
            return 'invalid_credentials';
        }
        if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
            Database::update('users', ['password_hash' => password_hash($password, PASSWORD_DEFAULT)], 'id = :id', ['id' => $user['id']]);
        }
        if ($user['status'] === 'suspended') {
            return 'account_suspended';
        }
        if ($user['status'] === 'pending' && !Config::get('app.registration.require_email_verification', true)) {
            Database::update('users', ['status' => 'active'], 'id = :id', ['id' => $user['id']]);
        }
        if (in_array($user['status'], ['closed'], true)) {
            return 'account_closed';
        }
        return $user;
    }

    public static function login(array $user): void
    {
        Session::regenerate();
        Session::set('user_id', (int) $user['id']);
        Session::set('_last_seen', time());
        Csrf::rotate();

        $token = bin2hex(random_bytes(32));
        Session::set('_session_token', $token);
        Database::insert('user_sessions', [
            'token_hash' => hash('sha256', $token),
            'user_id' => (int) $user['id'],
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'last_activity' => date('Y-m-d H:i:s'),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        Database::update('users', ['last_login_at' => date('Y-m-d H:i:s'), 'last_login_ip' => $_SERVER['REMOTE_ADDR'] ?? null], 'id = :id', ['id' => $user['id']]);

        self::$resolved = true;
        self::$user = $user;
        self::$permissions = null;

        AuditService::log((int) $user['id'], 'auth.login', 'user', (int) $user['id']);
    }

    public static function logout(): void
    {
        $user = self::user();
        $token = Session::get('_session_token');
        if (is_string($token) && $token !== '') {
            Database::execute('UPDATE user_sessions SET revoked_at = :now WHERE token_hash = :hash', [
                'now' => date('Y-m-d H:i:s'),
                'hash' => hash('sha256', $token),
            ]);
        }
        if ($user !== null) {
            AuditService::log((int) $user['id'], 'auth.logout', 'user', (int) $user['id']);
        }
        self::$user = null;
        self::$resolved = true;
        Session::destroy();
    }

    public static function refresh(): void
    {
        self::$resolved = false;
        self::$user = null;
        self::$permissions = null;
    }

    public static function touch(): void
    {
        if (!self::check()) {
            return;
        }
        $token = Session::get('_session_token');
        if (!is_string($token) || $token === '') {
            return;
        }
        $last = (int) Session::get('_session_touched_at', 0);
        if (time() - $last < 60) {
            return;
        }
        Session::set('_session_touched_at', time());
        Database::execute(
            'UPDATE user_sessions SET last_activity = :now WHERE token_hash = :hash AND revoked_at IS NULL',
            ['now' => date('Y-m-d H:i:s'), 'hash' => hash('sha256', $token)]
        );
    }
}
