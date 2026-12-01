<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Env;
use Throwable;

/**
 * Registry for every credential the platform can hold.
 *
 * A secret is stored encrypted in `system_settings` (is_secret = 1) and is
 * only used when the matching environment variable is empty. The environment
 * always wins, so a value committed to the server configuration can never be
 * silently overridden from the admin panel.
 */
final class SecretsService
{
    /**
     * key => definition. `config` is the config path the value is published to,
     * `env` the environment variable that takes precedence.
     */
    private const DEFINITIONS = [
        'tudowebs_api_key' => [
            'label' => 'Tudowebs API key',
            'group' => 'Provider API',
            'store_group' => 'api',
            'env' => 'TUDOWEBS_API_KEY',
            'config' => 'services.tudowebs.api_key',
            'description' => 'Authenticates catalogue, plan and order calls. Live keys are issued in the Tudowebs dashboard.',
            'placeholder' => 'gg_live_…',
            'min_length' => 20,
            'max_length' => 512,
            'pattern' => '/^[A-Za-z0-9_\-\.]+$/',
            'required' => true,
        ],
        'tudowebs_webhook_secret' => [
            'label' => 'Tudowebs webhook signing secret',
            'group' => 'Provider API',
            'store_group' => 'api',
            'env' => 'TUDOWEBS_WEBHOOK_SECRET',
            'config' => 'services.tudowebs.webhook_secret',
            'description' => 'Verifies HMAC-SHA256 signatures on incoming provider webhooks. Without it every webhook is rejected.',
            'placeholder' => 'whsec_…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => true,
        ],
        'market_data_api_key' => [
            'label' => 'Market data API key',
            'group' => 'Market data',
            'store_group' => 'api',
            'env' => 'MARKET_DATA_API_KEY',
            'config' => 'services.market.api_key',
            'description' => 'Optional key for the CoinGecko market data feed. The public feed works without it.',
            'placeholder' => 'CG-…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'telegram_bot_token' => [
            'label' => 'Telegram bot token',
            'group' => 'Market data',
            'store_group' => 'security',
            'env' => 'TELEGRAM_BOT_TOKEN',
            'config' => 'app.telegram.bot_token',
            'description' => 'Optional bot token used for staff alerts. Leave empty to disable Telegram.',
            'placeholder' => '123456789:AA…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'paystack_secret_key' => [
            'label' => 'Paystack secret key',
            'group' => 'Payment gateways',
            'store_group' => 'payments',
            'env' => 'PAYSTACK_SECRET_KEY',
            'config' => 'services.payments.paystack.secret_key',
            'description' => 'Server-side Paystack key used to initialise and verify card deposits.',
            'placeholder' => 'sk_live_…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'paystack_public_key' => [
            'label' => 'Paystack public key',
            'group' => 'Payment gateways',
            'store_group' => 'payments',
            'env' => 'PAYSTACK_PUBLIC_KEY',
            'config' => 'services.payments.paystack.public_key',
            'description' => 'Publishable Paystack key (safe to expose in the checkout page).',
            'placeholder' => 'pk_live_…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'paystack_webhook_secret' => [
            'label' => 'Paystack webhook secret',
            'group' => 'Payment gateways',
            'store_group' => 'payments',
            'env' => 'PAYSTACK_WEBHOOK_SECRET',
            'config' => 'services.payments.paystack.webhook_secret',
            'description' => 'Optional separate HMAC key for Paystack callbacks. Defaults to the secret key.',
            'placeholder' => 'whsec_…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'flutterwave_secret_key' => [
            'label' => 'Flutterwave secret key',
            'group' => 'Payment gateways',
            'store_group' => 'payments',
            'env' => 'FLUTTERWAVE_SECRET_KEY',
            'config' => 'services.payments.flutterwave.secret_key',
            'description' => 'Server-side Flutterwave key used for deposits and payout verification.',
            'placeholder' => 'FLWSECK-…',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'flutterwave_webhook_hash' => [
            'label' => 'Flutterwave webhook hash',
            'group' => 'Payment gateways',
            'store_group' => 'payments',
            'env' => 'FLUTTERWAVE_WEBHOOK_HASH',
            'config' => 'services.payments.flutterwave.webhook_hash',
            'description' => 'Hash compared against the verif-hash header on Flutterwave callbacks.',
            'placeholder' => 'Your dashboard hash',
            'min_length' => 8,
            'max_length' => 512,
            'pattern' => null,
            'required' => false,
        ],
        'mail_password' => [
            'label' => 'SMTP password',
            'group' => 'Mail transport',
            'store_group' => 'security',
            'env' => 'MAIL_PASSWORD',
            'config' => 'app.mail.password',
            'description' => 'Password for the SMTP mailbox. The mail driver, host and username stay in .env.',
            'placeholder' => 'Mailbox password',
            'min_length' => 1,
            'max_length' => 255,
            'pattern' => null,
            'required' => false,
        ],
    ];

    /** @return array<string,array<string,mixed>> */
    public static function definitions(): array
    {
        return self::DEFINITIONS;
    }

    public static function has(string $key): bool
    {
        return isset(self::DEFINITIONS[$key]);
    }

    /**
     * Every secret with its configuration state. Values are never returned.
     *
     * @return array<string,array<string,mixed>>
     */
    public static function status(): array
    {
        $stored = self::storedRows();
        $rows = [];
        foreach (self::DEFINITIONS as $key => $definition) {
            $envValue = trim((string) Env::get($definition['env'], ''));
            $row = $stored[$key] ?? null;
            $hasStored = $row !== null && (string) ($row['setting_value'] ?? '') !== '';
            $rows[$key] = $definition + [
                'key' => $key,
                'managed_by_env' => $envValue !== '',
                'configured' => $envValue !== '' || $hasStored,
                'source' => $envValue !== '' ? 'environment' : ($hasStored ? 'database' : 'missing'),
                'updated_at' => $hasStored ? (string) ($row['updated_at'] ?? '') : null,
            ];
        }
        return $rows;
    }

    /**
     * Secrets grouped for display, in registry order.
     *
     * @return array<string,array<int,array<string,mixed>>>
     */
    public static function grouped(): array
    {
        $groups = [];
        foreach (self::status() as $row) {
            $groups[$row['group']][] = $row;
        }
        return $groups;
    }

    /**
     * Publish database-stored secrets into the config tree.
     *
     * Environment values always win; encrypted rows that cannot be decrypted
     * (for example after an APP_KEY rotation) are skipped.
     */
    public static function applyToConfig(): void
    {
        $stored = self::storedRows();
        if ($stored === []) {
            return;
        }
        foreach (self::DEFINITIONS as $key => $definition) {
            if (trim((string) Env::get($definition['env'], '')) !== '') {
                continue;
            }
            $payload = (string) ($stored[$key]['setting_value'] ?? '');
            if ($payload === '') {
                continue;
            }
            try {
                $plain = Crypto::decrypt($payload);
            } catch (Throwable) {
                $plain = null;
            }
            if ($plain !== null && $plain !== '') {
                Config::set($definition['config'], $plain);
            }
        }
    }

    /** @return array{ok:bool,message:string} */
    public static function save(string $key, string $value, SettingsService $settings): array
    {
        if (!self::has($key)) {
            return ['ok' => false, 'message' => 'Unknown secret.'];
        }
        $definition = self::DEFINITIONS[$key];
        if (trim((string) Env::get($definition['env'], '')) !== '') {
            return ['ok' => false, 'message' => $definition['label'] . ' is set by ' . $definition['env'] . ' in the environment and cannot be changed here.'];
        }

        $value = trim($value);
        if ($value === '') {
            return ['ok' => false, 'message' => 'Enter a value for ' . $definition['label'] . '.'];
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
            return ['ok' => false, 'message' => $definition['label'] . ' contains control characters. Paste the value exactly as issued.'];
        }
        if (strlen($value) < (int) $definition['min_length'] || strlen($value) > (int) $definition['max_length']) {
            return ['ok' => false, 'message' => $definition['label'] . ' must be between ' . $definition['min_length'] . ' and ' . $definition['max_length'] . ' characters.'];
        }
        if (is_string($definition['pattern']) && preg_match($definition['pattern'], $value) !== 1) {
            return ['ok' => false, 'message' => $definition['label'] . ' has an unexpected format. Paste it exactly as issued.'];
        }

        try {
            $settings->put($key, $value, (string) $definition['store_group'], true);
        } catch (Throwable $e) {
            // Only blame APP_KEY when encryption is what actually failed; a
            // database or filesystem fault must be reported as itself.
            if (!self::encryptionAvailable()) {
                return [
                    'ok' => false,
                    'message' => $definition['label'] . ' could not be saved because APP_KEY is missing or too short. Encryption needs a 32+ character APP_KEY — run: php bin/console key:generate',
                ];
            }
            $detail = trim(str_replace($value, '[redacted]', $e->getMessage()));
            return [
                'ok' => false,
                'message' => $definition['label'] . ' could not be saved: '
                    . ($detail !== '' ? $detail : 'an unexpected storage error occurred (APP_KEY is configured, so this is not a key problem).'),
            ];
        }
        return ['ok' => true, 'message' => $definition['label'] . ' saved encrypted.'];
    }

    /**
     * Whether the configured APP_KEY can actually encrypt. Used to attribute a
     * save failure to the key only when the key is really the cause.
     */
    private static function encryptionAvailable(): bool
    {
        try {
            Crypto::encrypt('veltron-encryption-probe');
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /** @return array{ok:bool,message:string} */
    public static function clear(string $key, SettingsService $settings): array
    {
        if (!self::has($key)) {
            return ['ok' => false, 'message' => 'Unknown secret.'];
        }
        $definition = self::DEFINITIONS[$key];
        if (trim((string) Env::get($definition['env'], '')) !== '') {
            return ['ok' => false, 'message' => $definition['label'] . ' is managed by the environment and cannot be removed here.'];
        }
        $settings->put($key, null, (string) $definition['store_group'], true);
        return ['ok' => true, 'message' => $definition['label'] . ' removed.'];
    }

    /** @return array<string,array<string,mixed>> */
    private static function storedRows(): array
    {
        try {
            $rows = Database::all(
                'SELECT setting_key, setting_value, updated_at FROM system_settings WHERE is_secret = 1'
            );
        } catch (Throwable) {
            return [];
        }
        $keyed = [];
        foreach ($rows as $row) {
            $keyed[(string) $row['setting_key']] = $row;
        }
        return $keyed;
    }
}
