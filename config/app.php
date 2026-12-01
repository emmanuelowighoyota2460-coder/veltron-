<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'name' => Env::get('APP_NAME', 'Veltron Digital'),
    'tagline' => Env::get('APP_TAGLINE', 'Your Digital World. One Powerful Platform.'),
    'env' => Env::get('APP_ENV', 'production'),
    'debug' => Env::bool('APP_DEBUG', false),
    'url' => rtrim((string) Env::get('APP_URL', ''), '/'),
    'key' => Env::get('APP_KEY', ''),
    'timezone' => Env::get('APP_TIMEZONE', 'Africa/Lagos'),
    'currency' => strtoupper((string) Env::get('APP_CURRENCY', 'USD')),

    'session' => [
        'name' => Env::get('SESSION_NAME', 'veltron_session'),
        'lifetime' => Env::int('SESSION_LIFETIME', 120),
        'secure' => Env::bool('SESSION_SECURE', true),
        'samesite' => Env::get('SESSION_SAMESITE', 'Lax'),
        'idle_timeout' => Env::int('SESSION_IDLE_TIMEOUT', 60),
    ],

    'registration' => [
        'enabled' => Env::bool('REGISTRATION_ENABLED', true),
        'require_email_verification' => Env::bool('REQUIRE_EMAIL_VERIFICATION', true),
        'default_plan' => Env::get('DEFAULT_PLAN', 'free'),
    ],

    'security' => [
        'login_attempts' => Env::int('RATE_LIMIT_LOGIN', 5),
        'login_window' => Env::int('RATE_LIMIT_WINDOW', 15),
        'trusted_proxies' => array_filter(array_map('trim', explode(',', (string) Env::get('TRUSTED_PROXIES', '')))),
    ],

    'mail' => [
        'driver' => Env::get('MAIL_DRIVER', 'log'),
        'host' => Env::get('MAIL_HOST', ''),
        'port' => Env::int('MAIL_PORT', 587),
        'username' => Env::get('MAIL_USERNAME', ''),
        'password' => Env::get('MAIL_PASSWORD', ''),
        'encryption' => Env::get('MAIL_ENCRYPTION', 'tls'),
        'from_address' => Env::get('MAIL_FROM_ADDRESS', 'no-reply@localhost'),
        'from_name' => Env::get('MAIL_FROM_NAME', 'Veltron Digital'),
    ],

    'referrals' => [
        'commission_pct' => (float) Env::get('REFERRAL_COMMISSION_PCT', 5),
        'hold_days' => Env::int('REFERRAL_HOLD_DAYS', 7),
    ],

    'telegram' => [
        'bot_token' => Env::secret('TELEGRAM_BOT_TOKEN'),
    ],
];
