<?php
declare(strict_types=1);

/**
 * VELTRON DIGITAL — automated test suite.
 *
 *   php tests/run.php
 *
 * Runs against a throw-away SQLite database so it never touches real data and
 * never calls the Tudowebs API. Exit code 0 = all tests passed.
 */

use App\Core\Config;
use App\Core\Container;
use App\Core\Database;
use App\Core\Env;
use App\Core\Migrator;
use App\Core\Schema;
use App\Services\AdminAccountService;
use App\Services\CatalogService;
use App\Services\InsufficientFundsException;
use App\Services\LedgerService;
use App\Services\OrderService;
use App\Services\SecretsService;
use App\Services\SettingsService;
use App\Services\WalletService;
use App\Services\WebhookService;

require dirname(__DIR__) . '/app/bootstrap.php';
require dirname(__DIR__) . '/database/seeders/DatabaseSeeder.php';

$databasePath = sys_get_temp_dir() . '/veltron-test-' . bin2hex(random_bytes(4)) . '.sqlite';
Config::set('database.driver', 'sqlite');
Config::set('database.sqlite', $databasePath);
Config::set('app.currency', 'USD');

// ---------------------------------------------------------------------------
// Tiny harness
// ---------------------------------------------------------------------------
$passed = 0;
$failed = 0;
$failures = [];

function test(string $name, callable $fn): void
{
    global $passed, $failed, $failures;
    try {
        $fn();
        $passed++;
        fwrite(STDOUT, "  \033[32mPASS\033[0m  {$name}\n");
    } catch (Throwable $e) {
        $failed++;
        $failures[] = $name . ': ' . $e->getMessage();
        fwrite(STDOUT, "  \033[31mFAIL\033[0m  {$name}\n        " . $e->getMessage() . "\n");
    }
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertSame(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ')');
    }
}

function assertThrows(string $class, callable $fn, string $message): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return;
        }
        throw new RuntimeException($message . ' (threw ' . $e::class . ': ' . $e->getMessage() . ')');
    }
    throw new RuntimeException($message . ' (nothing thrown)');
}

// ---------------------------------------------------------------------------
// Bootstrap the isolated schema
// ---------------------------------------------------------------------------
// The bootstrap installs a web-style exception handler; make failures loud and
// make the process exit non-zero when a test *file* itself cannot run.
set_exception_handler(static function (Throwable $e): void {
    fwrite(STDERR, 'FATAL: ' . $e::class . ': ' . $e->getMessage() . "\n");
    exit(1);
});

$container = new Container();
(new Migrator(new Schema(Database::connection())))->up();
(new DatabaseSeeder())->run();

$ledger = $container->get(LedgerService::class);
$wallet = $container->get(WalletService::class);
$catalog = $container->get(CatalogService::class);
$orders = $container->get(OrderService::class);
$webhooks = $container->get(WebhookService::class);

$userId = Database::insert('users', [
    'uuid' => uuid(),
    'name' => 'Test Customer',
    'email' => 'tester-' . bin2hex(random_bytes(3)) . '@example.test',
    'password_hash' => password_hash('Testing123!', PASSWORD_DEFAULT),
    'role' => 'user',
    'status' => 'active',
    'email_verified_at' => now(),
    'kyc_status' => 'none',
    'referral_code' => 'TST' . strtoupper(bin2hex(random_bytes(3))),
    'currency' => 'USD',
    'timezone' => 'UTC',
    'created_at' => now(),
    'updated_at' => now(),
]);
$user = Database::first('SELECT * FROM users WHERE id = :id', ['id' => $userId]);

fwrite(STDOUT, "\nSchema\n");
test('all migrations apply to an empty database', function () use ($userId): void {
    assertTrue($userId > 0, 'seeded user should have an id');
    $tables = ['users', 'wallets', 'ledger_transactions', 'ledger_entries', 'services', 'orders',
        'webhook_events', 'support_tickets', 'contact_messages', 'system_settings', 'subscription_plans'];
    foreach ($tables as $table) {
        $found = Database::scalar("SELECT name FROM sqlite_master WHERE type = 'table' AND name = :t", ['t' => $table]);
        assertSame($table, $found, 'missing table ' . $table);
    }
});

test('seeder installs plans, permissions and chart of accounts', function (): void {
    assertTrue((int) Database::scalar('SELECT COUNT(*) FROM subscription_plans') >= 3, 'expected at least three plans');
    assertTrue((int) Database::scalar('SELECT COUNT(*) FROM permissions') > 0, 'expected permissions');
    assertTrue((int) Database::scalar('SELECT COUNT(*) FROM ledger_accounts') > 0, 'expected ledger accounts');
});

fwrite(STDOUT, "\nWallet & double-entry ledger\n");
test('credit posts a balanced transaction and updates the cached balance', function () use ($wallet, $userId, $ledger): void {
    $result = $wallet->credit($userId, 5000, 'deposit', 'Test deposit', 'TEST-DEP-1', 'test-credit-1');
    assertTrue($result['duplicate'] === false, 'first credit must not be a duplicate');
    $fresh = $wallet->walletFor($userId);
    assertSame(5000, (int) $fresh['balance_minor'], 'wallet balance');
    assertSame(5000, (int) $fresh['available_minor'], 'available balance');
    $check = $ledger->verifyBalances();
    assertTrue(($check['ok'] ?? false) === true, 'ledger should reconcile: ' . implode('; ', $check['issues'] ?? []));
});

test('replaying the same idempotency key does not double credit', function () use ($wallet, $userId): void {
    $before = (int) $wallet->walletFor($userId)['balance_minor'];
    $result = $wallet->credit($userId, 5000, 'deposit', 'Test deposit', 'TEST-DEP-1', 'test-credit-1');
    assertTrue($result['duplicate'] === true, 'replay should be reported as duplicate');
    assertSame($before, (int) $wallet->walletFor($userId)['balance_minor'], 'balance must not change');
    assertSame(1, (int) Database::scalar('SELECT COUNT(*) FROM ledger_transactions WHERE idempotency_key = :k', ['k' => 'test-credit-1']), 'one transaction only');
});

test('debit reduces the balance and keeps the ledger balanced', function () use ($wallet, $userId, $ledger): void {
    $wallet->debit($userId, 2000, 'purchase', 'Test purchase', 'TEST-DR-1', 'test-debit-1');
    assertSame(3000, (int) $wallet->walletFor($userId)['balance_minor'], 'balance after debit');
    $check = $ledger->verifyBalances();
    assertTrue(($check['ok'] ?? false) === true, 'ledger should still reconcile: ' . implode('; ', $check['issues'] ?? []));
});

test('debit beyond the available balance is rejected', function () use ($wallet, $userId): void {
    assertThrows(InsufficientFundsException::class, function () use ($wallet, $userId): void {
        $wallet->debit($userId, 999999, 'purchase', 'Overdraft attempt', 'TEST-DR-2', 'test-debit-2');
    }, 'overdraft should throw');
    assertSame(3000, (int) $wallet->walletFor($userId)['balance_minor'], 'balance must be untouched');
});

test('ledger rejects an unbalanced transaction', function () use ($ledger, $userId): void {
    assertThrows(RuntimeException::class, function () use ($ledger, $userId): void {
        $ledger->record('TEST-UNBALANCED', 'test', 'Unbalanced', $userId, [
            ['account' => 'wallet:' . $userId, 'direction' => 'debit', 'amount' => 100],
            ['account' => 'platform:clearing', 'direction' => 'credit', 'amount' => 90],
        ]);
    }, 'unbalanced entries should throw');
});

test('each wallet transaction has exactly two ledger entries', function (): void {
    $rows = Database::all(
        "SELECT t.id, COUNT(e.id) AS entries FROM ledger_transactions t
         JOIN ledger_entries e ON e.transaction_id = t.id
         WHERE t.idempotency_key IN ('test-credit-1', 'test-debit-1') GROUP BY t.id"
    );
    assertSame(2, count($rows), 'expected two transactions');
    foreach ($rows as $row) {
        assertSame(2, (int) $row['entries'], 'every transaction needs two entries');
    }
});

fwrite(STDOUT, "\nPricing\n");
test('catalog price = cost − discount + margin + fixed fee', function () use ($catalog): void {
    $price = $catalog->priceFor([
        'cost_usd_minor' => 1000,
        'margin_pct' => 20,
        'discount_pct' => 10,
        'fixed_fee_minor' => 50,
    ]);
    assertSame(1000, $price['cost_minor'], 'cost');
    assertSame(100, $price['discount_minor'], 'discount');
    assertSame(1130, $price['customer_minor'], 'customer price');
    assertTrue($price['configured'] === true, 'price should be configured');
});

test('unpriced services are not marked as configured', function () use ($catalog): void {
    $price = $catalog->priceFor(['cost_usd_minor' => 0, 'margin_pct' => 15]);
    assertTrue($price['configured'] === false, 'zero cost must not be sellable');
});

test('service slugs are URL safe', function () use ($catalog): void {
    assertSame('buy-instagram-followers', $catalog->slugify('Buy Instagram Followers!'), 'slug');
});

fwrite(STDOUT, "\nOrders\n");
test('purchase fails cleanly for an unknown service without calling the provider', function () use ($orders, $user): void {
    $result = $orders->purchase($user, 'definitely-not-a-service', 'default', [], 'order-test-1');
    assertTrue($result['ok'] === false, 'purchase should fail');
    assertSame('service_not_found', $result['error'], 'error code');
    assertSame(0, (int) Database::scalar('SELECT COUNT(*) FROM orders'), 'no order may be created');
    assertSame(3000, (int) Database::scalar('SELECT balance_minor FROM wallets WHERE user_id = :id', ['id' => $user['id']]), 'no funds may move');
});

fwrite(STDOUT, "\nWebhooks\n");
test('valid signatures are accepted and replayed event IDs ignored', function () use ($webhooks): void {
    Config::set('services.tudowebs.webhook_secret', 'test_webhook_secret');
    $body = json_encode(['id' => 'evt_test_1', 'event' => 'wallet.credited', 'data' => ['amount_usd' => '12.50', 'currency' => 'USD', 'reference' => 'PRV-1']], JSON_THROW_ON_ERROR);
    $timestamp = (string) time();
    $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'test_webhook_secret');

    $first = $webhooks->handleTudowebs($body, ['x-webhook-signature' => $signature, 'x-webhook-timestamp' => $timestamp]);
    assertSame(200, $first['status'], 'first delivery status');
    assertSame('noted', $first['body']['outcome'], 'wallet.credited is noted, never applied to customer wallets');

    $second = $webhooks->handleTudowebs($body, ['x-webhook-signature' => $signature, 'x-webhook-timestamp' => $timestamp]);
    assertSame(200, $second['status'], 'replay status');
    assertTrue(($second['body']['duplicate'] ?? false) === true, 'replay must be reported as duplicate');
    assertSame(1, (int) Database::scalar("SELECT COUNT(*) FROM webhook_events WHERE event_id = 'evt_test_1'"), 'one stored event');
});

test('a forged signature is rejected', function () use ($webhooks): void {
    Config::set('services.tudowebs.webhook_secret', 'test_webhook_secret');
    $body = json_encode(['id' => 'evt_forged', 'event' => 'sms.completed', 'data' => []], JSON_THROW_ON_ERROR);
    $result = $webhooks->handleTudowebs($body, [
        'x-webhook-signature' => hash_hmac('sha256', time() . '.' . $body, 'wrong_secret'),
        'x-webhook-timestamp' => (string) time(),
    ]);
    assertSame(401, $result['status'], 'forged signature status');
    assertSame('invalid_signature', $result['body']['error'], 'error code');
});

test('a stale timestamp is rejected to prevent replay attacks', function () use ($webhooks): void {
    Config::set('services.tudowebs.webhook_secret', 'test_webhook_secret');
    $timestamp = (string) (time() - 3600);
    $body = json_encode(['id' => 'evt_stale', 'event' => 'sms.completed', 'data' => []], JSON_THROW_ON_ERROR);
    $result = $webhooks->handleTudowebs($body, [
        'x-webhook-signature' => hash_hmac('sha256', $timestamp . '.' . $body, 'test_webhook_secret'),
        'x-webhook-timestamp' => $timestamp,
    ]);
    assertSame(401, $result['status'], 'stale timestamp status');
    assertSame('timestamp_out_of_window', $result['body']['error'], 'error code');
});

test('webhooks are refused when no signing secret is configured', function () use ($webhooks): void {
    Config::set('services.tudowebs.webhook_secret', '');
    $result = $webhooks->handleTudowebs('{}', ['x-webhook-signature' => 'x', 'x-webhook-timestamp' => (string) time()]);
    assertSame(503, $result['status'], 'unconfigured status');
});

test('order events for unknown provider orders are acknowledged, not applied', function () use ($webhooks): void {
    Config::set('services.tudowebs.webhook_secret', 'test_webhook_secret');
    $timestamp = (string) time();
    $body = json_encode(['id' => 'evt_unknown_order', 'event' => 'sms.completed', 'data' => ['order_id' => 'provider-does-not-exist']], JSON_THROW_ON_ERROR);
    $result = $webhooks->handleTudowebs($body, [
        'x-webhook-signature' => hash_hmac('sha256', $timestamp . '.' . $body, 'test_webhook_secret'),
        'x-webhook-timestamp' => $timestamp,
    ]);
    assertSame(200, $result['status'], 'unknown order should still be acknowledged');
    assertSame('no_local_order', $result['body']['outcome'], 'outcome');
});

fwrite(STDOUT, "\nSecrets\n");
$settings = $container->get(SettingsService::class);
$testAppKey = str_repeat('veltron-test-key-', 3);
$secretEnvOriginal = getenv('MARKET_DATA_API_KEY');

function restoreSecretEnv(string|false $original): void
{
    if ($original === false) {
        putenv('MARKET_DATA_API_KEY');
        return;
    }
    putenv('MARKET_DATA_API_KEY=' . $original);
}

test('a secret is encrypted at rest and never stored as plaintext', function () use ($settings, $testAppKey): void {
    Config::set('app.key', $testAppKey);
    $result = SecretsService::save('market_data_api_key', 'cg_plaintext_secret_123456', $settings);
    assertTrue($result['ok'], 'secret should save: ' . $result['message']);

    $row = Database::first('SELECT setting_value, is_secret FROM system_settings WHERE setting_key = :k', ['k' => 'market_data_api_key']);
    assertTrue($row !== null, 'setting row should exist');
    assertSame(1, (int) $row['is_secret'], 'row must be flagged secret');
    assertTrue(!str_contains((string) $row['setting_value'], 'cg_plaintext'), 'ciphertext must not contain the plaintext');
    assertSame('cg_plaintext_secret_123456', $settings->getSecret('market_data_api_key'), 'stored value must decrypt with APP_KEY');
});

test('a stored secret reaches config when no environment value is set', function (): void {
    putenv('MARKET_DATA_API_KEY');
    Config::set('app.key', str_repeat('veltron-test-key-', 3));
    Config::set('services.market.api_key', null);
    SecretsService::applyToConfig();
    assertSame('cg_plaintext_secret_123456', Config::get('services.market.api_key'), 'database value should be published to config');
    assertSame('database', SecretsService::status()['market_data_api_key']['source'], 'source should be database');
});

test('an environment value takes precedence over the stored secret', function () use ($secretEnvOriginal): void {
    putenv('MARKET_DATA_API_KEY=env_wins_value_98765');
    // A developer .env may define its own value; Env resolves .env first, so use whatever it reports.
    $effective = (string) Env::get('MARKET_DATA_API_KEY', 'env_wins_value_98765');
    Config::set('services.market.api_key', $effective);
    SecretsService::applyToConfig();
    assertSame($effective, Config::get('services.market.api_key'), 'stored secret must not override the environment value');
    assertSame('environment', SecretsService::status()['market_data_api_key']['source'], 'source should be environment');
    restoreSecretEnv($secretEnvOriginal);
});

test('clearing a secret removes its value and the config fallback', function () use ($settings): void {
    $result = SecretsService::clear('market_data_api_key', $settings);
    assertTrue($result['ok'], 'clear should succeed: ' . $result['message']);
    assertSame(null, Database::scalar('SELECT setting_value FROM system_settings WHERE setting_key = :k', ['k' => 'market_data_api_key']), 'stored value must be gone');
    Config::set('services.market.api_key', null);
    SecretsService::applyToConfig();
    assertSame(null, Config::get('services.market.api_key'), 'config must not be repopulated after clearing');
    assertSame('missing', SecretsService::status()['market_data_api_key']['source'], 'source should be missing');
});

test('saving without APP_KEY returns a clear error instead of throwing', function () use ($settings): void {
    $original = Config::get('app.key');
    Config::set('app.key', '');
    try {
        $result = SecretsService::save('telegram_bot_token', '123456789:AA_test_token_value', $settings);
    } finally {
        Config::set('app.key', (string) $original);
    }
    assertTrue($result['ok'] === false, 'save must fail without APP_KEY');
    assertTrue(str_contains($result['message'], 'APP_KEY'), 'error must name APP_KEY: ' . $result['message']);
    assertSame(0, (int) Database::scalar("SELECT COUNT(*) FROM system_settings WHERE setting_key = 'telegram_bot_token'"), 'nothing may be stored');
});

test('a storage failure is not blamed on APP_KEY and never echoes the secret', function () use ($settings): void {
    $original = Config::get('app.key');
    Config::set('app.key', str_repeat('veltron-test-key-', 3));
    Database::execute('ALTER TABLE system_settings RENAME TO system_settings_unavailable');
    try {
        $result = SecretsService::save('mail_password', 'mailbox-password-value', $settings);
    } finally {
        Database::execute('ALTER TABLE system_settings_unavailable RENAME TO system_settings');
        Config::set('app.key', (string) $original);
    }
    assertTrue($result['ok'] === false, 'save must fail while the settings table is missing');
    assertTrue(!str_contains($result['message'], 'APP_KEY'), 'error must not blame APP_KEY: ' . $result['message']);
    assertTrue(!str_contains($result['message'], 'mailbox-password-value'), 'error must not echo the secret');
});

// ---------------------------------------------------------------------------
// Administrator provisioning (shared by bin/console and the web installer)
// ---------------------------------------------------------------------------
test('administrator provisioning creates once, then promotes without duplicating', function (): void {
    $service = new AdminAccountService();
    $email = 'shared.admin@example.com';

    $first = $service->createOrPromote($email, 'Sup3rSecretPass', 'Shared Admin');
    assertTrue($first['ok'], 'first call should succeed: ' . $first['message']);
    assertTrue($first['created'], 'first call should create the account');
    $userId = (int) $first['user_id'];
    assertSame('admin', Database::scalar('SELECT role FROM users WHERE id = :id', ['id' => $userId]), 'user must be an administrator');
    assertSame(1, (int) Database::scalar('SELECT COUNT(*) FROM wallets WHERE user_id = :id', ['id' => $userId]), 'new administrator must get a wallet');

    $second = $service->createOrPromote($email, 'An0therSecretPass', 'Shared Admin');
    assertTrue($second['ok'], 'second call should succeed: ' . $second['message']);
    assertSame(false, $second['created'], 'second call must promote instead of creating');
    assertSame($userId, (int) $second['user_id'], 'promotion must reuse the existing account');
    assertSame(1, (int) Database::scalar('SELECT COUNT(*) FROM wallets WHERE user_id = :id', ['id' => $userId]), 'promotion must not duplicate the wallet');
    assertSame('admin', Database::scalar('SELECT role FROM users WHERE id = :id', ['id' => $userId]), 'role must stay administrator');
});

test('administrator provisioning validates input the same way for both entry points', function (): void {
    $service = new AdminAccountService();

    $badEmail = $service->createOrPromote('not-an-email', 'Sup3rSecretPass');
    assertTrue($badEmail['ok'] === false, 'invalid email must be rejected');
    assertSame(null, $badEmail['user_id'], 'rejected input must not return a user');

    // The web installer calls this before its migration run.
    assertSame(null, $service->validateInput(' Owner@Example.com ', 'Sup3rSecretPass'), 'valid input must pass pre-flight validation');
    assertTrue($service->validateInput('not-an-email', 'Sup3rSecretPass') !== null, 'pre-flight validation must reject a bad email');
    assertTrue($service->validateInput('owner@example.com', 'short') !== null, 'pre-flight validation must reject a weak password');

    $weakPassword = $service->createOrPromote('weak.admin@example.com', 'short');
    assertTrue($weakPassword['ok'] === false, 'weak password must be rejected');
    assertTrue(str_contains($weakPassword['message'], '10'), 'error must state the minimum length: ' . $weakPassword['message']);
    assertSame(0, (int) Database::scalar("SELECT COUNT(*) FROM users WHERE email = 'weak.admin@example.com'"), 'rejected signup must not create a user');
});

// ---------------------------------------------------------------------------
// Summary
// ---------------------------------------------------------------------------
Database::connection()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
@unlink($databasePath);
@unlink($databasePath . '-wal');
@unlink($databasePath . '-shm');

fwrite(STDOUT, sprintf("\n%s\n%d passed, %d failed\n", str_repeat('-', 52), $passed, $failed));
if ($failed > 0) {
    foreach ($failures as $failure) {
        fwrite(STDERR, '- ' . $failure . "\n");
    }
    exit(1);
}
exit(0);
