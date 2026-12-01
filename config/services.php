<?php
declare(strict_types=1);

use App\Core\Env;

return [
    'tudowebs' => [
        'base_url' => rtrim((string) Env::get('TUDOWEBS_BASE_URL', 'https://tudowebs.com/api/v1'), '/'),
        'api_key' => Env::secret('TUDOWEBS_API_KEY'),
        'webhook_secret' => Env::secret('TUDOWEBS_WEBHOOK_SECRET'),
        'timeout' => Env::int('TUDOWEBS_TIMEOUT', 30),
        // Local-only read fixtures. Writes are always blocked in sandbox mode.
        'sandbox' => Env::bool('TUDOWEBS_SANDBOX', false) && Env::get('APP_ENV', 'production') === 'local',
    ],

    'market' => [
        'provider' => Env::get('MARKET_DATA_PROVIDER', 'coingecko'),
        'api_key' => Env::secret('MARKET_DATA_API_KEY'),
        'cache_ttl' => Env::int('MARKET_DATA_CACHE_TTL', 60),
        'attribution' => 'Market data by CoinGecko',
    ],

    'payments' => [
        'enabled' => Env::bool('PAYMENTS_ENABLED', false),
        'default_gateway' => Env::get('PAYMENT_DEFAULT_GATEWAY', ''),
        'currency' => strtoupper((string) Env::get('PAYMENT_CURRENCY', 'USD')),
        'paystack' => [
            'secret_key' => Env::secret('PAYSTACK_SECRET_KEY'),
            'public_key' => Env::secret('PAYSTACK_PUBLIC_KEY'),
            'webhook_secret' => Env::secret('PAYSTACK_WEBHOOK_SECRET'),
        ],
        'flutterwave' => [
            'secret_key' => Env::secret('FLUTTERWAVE_SECRET_KEY'),
            'webhook_hash' => Env::secret('FLUTTERWAVE_WEBHOOK_HASH'),
        ],
        'manual' => [
            'enabled' => Env::bool('MANUAL_BANK_ENABLED', false),
            'instructions' => (string) Env::get('MANUAL_BANK_INSTRUCTIONS', ''),
        ],
    ],
];
