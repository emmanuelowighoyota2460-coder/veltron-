<?php
declare(strict_types=1);

namespace App\Core;

final class Session
{
    private static bool $started = false;

    public static function start(): void
    {
        if (self::$started || PHP_SAPI === 'cli') {
            return;
        }
        self::$started = true;

        $lifetime = max(5, (int) Config::get('app.session.lifetime', 120)) * 60;
        $secure = (bool) Config::get('app.session.secure', true);
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        if ($isHttps) {
            $secure = true;
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $lifetime);

        session_name((string) Config::get('app.session.name', 'veltron_session'));
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => (string) Config::get('app.session.samesite', 'Lax'),
        ]);
        session_start();

        // Rotate the identifier periodically to limit fixation windows.
        $rotatedAt = (int) ($_SESSION['_rotated_at'] ?? 0);
        if ($rotatedAt === 0 || (time() - $rotatedAt) > 900) {
            session_regenerate_id(true);
            $_SESSION['_rotated_at'] = time();
        }

        // Idle timeout.
        $idle = max(5, (int) Config::get('app.session.idle_timeout', 60)) * 60;
        $last = (int) ($_SESSION['_last_seen'] ?? time());
        if (isset($_SESSION['user_id']) && (time() - $last) > $idle) {
            self::destroyUserSession();
        }
        $_SESSION['_last_seen'] = time();

        // Rotate flash data: new -> old for this request.
        $_SESSION['_flash_old'] = $_SESSION['_flash_new'] ?? [];
        $_SESSION['_flash_new'] = [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function forget(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        if (PHP_SAPI !== 'cli') {
            session_regenerate_id(true);
            $_SESSION['_rotated_at'] = time();
        }
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash_new'][$type][] = $message;
    }

    /** @return array<string,array<int,string>> */
    public static function flashes(): array
    {
        $flashes = $_SESSION['_flash_old'] ?? [];
        return is_array($flashes) ? $flashes : [];
    }

    public static function flashInput(array $input): void
    {
        $sensitive = ['password', 'password_confirmation', 'current_password', 'code', 'token', 'secret'];
        foreach ($sensitive as $key) {
            unset($input[$key]);
        }
        $_SESSION['_old_input'] = $input;
    }

    public static function oldInput(): array
    {
        $old = $_SESSION['_old_input'] ?? [];
        unset($_SESSION['_old_input']);
        return is_array($old) ? $old : [];
    }

    public static function errors(array $errors): void
    {
        $_SESSION['_errors'] = $errors;
    }

    public static function pullErrors(): array
    {
        $errors = $_SESSION['_errors'] ?? [];
        unset($_SESSION['_errors']);
        return is_array($errors) ? $errors : [];
    }

    public static function destroyUserSession(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        unset($_SESSION['user_id']);
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
            session_destroy();
        }
        self::$started = false;
    }
}
