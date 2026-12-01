<?php
declare(strict_types=1);

use App\Core\Config;
use App\Core\Csrf;
use App\Core\Database;
use App\Core\Session;

if (!function_exists('e')) {
    /** Escape output for HTML context. */
    function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('url')) {
    function url(string $path = '/'): string
    {
        $base = rtrim((string) Config::get('app.url', ''), '/');
        if ($base === '') {
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = $scheme . '://' . $host;
        }
        if ($path === '' || $path === '/') {
            return $base . '/';
        }
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        return $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $path): string
    {
        // document root at /public (VPS, cPanel) or a flattened web root
        // where assets/ sits beside app/ (InfinityFree).
        $relative = ltrim($path, '/');
        $file = null;
        foreach ([BASE_PATH . '/public/assets/' . $relative, BASE_PATH . '/assets/' . $relative] as $candidate) {
            if (is_file($candidate)) {
                $file = $candidate;
                break;
            }
        }
        $version = $file !== null ? (string) filemtime($file) : '1';
        return url('/assets/' . ltrim($path, '/')) . '?v=' . $version;
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return Csrf::field();
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        return Csrf::token();
    }
}

if (!function_exists('old')) {
    function old(string $key, string $default = ''): string
    {
        global $__view_old;
        $old = $GLOBALS['__view_old'] ?? [];
        $value = $old[$key] ?? $default;
        return is_scalar($value) ? (string) $value : $default;
    }
}

if (!function_exists('error_for')) {
    function error_for(string $key): ?string
    {
        global $__view_errors;
        $errors = $GLOBALS['__view_errors'] ?? [];
        return $errors[$key] ?? null;
    }
}

if (!function_exists('money')) {
    function money(int|float|string|null $minor, ?string $currency = null): string
    {
        $currency ??= (string) Config::get('app.currency', 'USD');
        $amount = ((int) $minor) / 100;
        $formatted = number_format($amount, 2);
        return $formatted . ' ' . strtoupper($currency);
    }
}

if (!function_exists('money_plain')) {
    function money_plain(int|float|string|null $minor): string
    {
        return number_format(((int) $minor) / 100, 2);
    }
}

if (!function_exists('to_minor')) {
    /** Convert a user-entered amount to integer minor units without floats compounding. */
    function to_minor(string|float|int|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }
        $normalised = preg_replace('/[^0-9.\-]/', '', (string) $amount) ?? '0';
        if (!is_numeric($normalised)) {
            return 0;
        }
        return (int) round(((float) $normalised) * 100);
    }
}

if (!function_exists('now')) {
    function now(): string
    {
        return date('Y-m-d H:i:s');
    }
}

if (!function_exists('uuid')) {
    function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}

if (!function_exists('str_random')) {
    function str_random(int $length = 32): string
    {
        return bin2hex(random_bytes((int) ceil($length / 2)));
    }
}

if (!function_exists('dt')) {
    function dt(?string $value, string $format = 'd M Y, H:i'): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? '—' : date($format, $timestamp);
    }
}

if (!function_exists('dt_human')) {
    function dt_human(?string $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $timestamp = strtotime($value);
        if ($timestamp === false) {
            return '—';
        }
        $diff = time() - $timestamp;
        if ($diff < 60) {
            return 'just now';
        }
        if ($diff < 3600) {
            return (int) floor($diff / 60) . 'm ago';
        }
        if ($diff < 86400) {
            return (int) floor($diff / 3600) . 'h ago';
        }
        if ($diff < 604800) {
            return (int) floor($diff / 86400) . 'd ago';
        }
        return date('d M Y', $timestamp);
    }
}

if (!function_exists('status_badge')) {
    function status_badge(string $status): string
    {
        $map = [
            'active' => 'success', 'completed' => 'success', 'confirmed' => 'success', 'paid' => 'success',
            'approved' => 'success', 'delivered' => 'success', 'ready' => 'success', 'qualified' => 'success',
            'pending' => 'warning', 'processing' => 'info', 'requested' => 'warning', 'trialing' => 'info',
            'open' => 'info', 'awaiting_payment' => 'warning', 'in_grace' => 'warning', 'draft' => 'muted',
            'failed' => 'danger', 'rejected' => 'danger', 'suspended' => 'danger', 'cancelled' => 'muted',
            'refunded' => 'info', 'closed' => 'muted', 'past_due' => 'danger', 'revoked' => 'danger',
            'success' => 'success', 'error' => 'danger', 'posted' => 'success', 'reversed' => 'danger',
        ];
        $tone = $map[strtolower($status)] ?? 'muted';
        return '<span class="badge badge-' . $tone . '">' . e(ucfirst(str_replace('_', ' ', $status))) . '</span>';
    }
}

if (!function_exists('settings')) {
    /** Read a platform setting (system_settings table, cached per request). */
    function settings(string $key, mixed $default = null): mixed
    {
        static $cache = null;
        if ($cache === null) {
            $cache = [];
            try {
                foreach (Database::all('SELECT setting_key, setting_value FROM system_settings') as $row) {
                    $cache[$row['setting_key']] = $row['setting_value'];
                }
            } catch (\Throwable) {
                $cache = [];
            }
        }
        if (!array_key_exists($key, $cache)) {
            return $default;
        }
        $value = $cache[$key];
        // Settings are stored as strings; callers compare against '1'/'0'.
        // Do not coerce here or boolean checks silently fail.
        return $value === '' ? $default : $value;
    }
}

if (!function_exists('is_active_path')) {
    function is_active_path(string $prefix): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $prefix = '/' . trim($prefix, '/');
        if ($prefix === '/') {
            return $path === '/' ? 'active' : '';
        }
        return str_starts_with($path, $prefix) ? 'active' : '';
    }
}

if (!function_exists('user_initials')) {
    function user_initials(?string $name): string
    {
        if ($name === null || trim($name) === '') {
            return 'VD';
        }
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $initials = '';
        foreach (array_slice($parts, 0, 2) as $part) {
            $initials .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        return $initials !== '' ? $initials : 'VD';
    }
}

if (!function_exists('mask_secret')) {
    function mask_secret(?string $value): string
    {
        if ($value === null || $value === '') {
            return 'Not configured';
        }
        if (strlen($value) <= 8) {
            return '••••••••';
        }
        return substr($value, 0, 4) . '••••••••' . substr($value, -4);
    }
}

if (!function_exists('session_get')) {
    function session_get(string $key, mixed $default = null): mixed
    {
        return Session::get($key, $default);
    }
}
