<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * Tudowebs webhook receiver.
 *
 * signature = HMAC_SHA256(secret, timestamp + "." + rawBody)
 * The signature is checked against the raw bytes before any parsing, the
 * timestamp window limits replay, and event IDs are stored to prevent
 * duplicate processing.
 */
final class WebhookService
{
    private const MAX_AGE_SECONDS = 300;

    /** Order-bearing event prefixes exposed by the provider. */
    private const ORDER_EVENTS = [
        'sms.', 'email.', 'esim.', 'virtual_card.', 'marketplace.', 'buy_account.',
        'account_verification.', 'proxy.', 'domain.', 'photo_editor.', 'swap_person.',
        'buy_crypto.', 'mailbox.', 'website.',
    ];

    public function __construct(
        private readonly CatalogService $catalog,
        private readonly OrderService $orders,
        private readonly NotificationService $notifications
    ) {
    }

    /** @return array{status:int,body:array<string,mixed>} */
    public function handleTudowebs(string $rawBody, array $headers): array
    {
        $secret = (string) Config::get('services.tudowebs.webhook_secret', '');
        if ($secret === '') {
            Logger::warning('webhooks', 'Webhook received but no signing secret is configured');
            return ['status' => 503, 'body' => ['error' => 'webhook_not_configured']];
        }

        $signature = $this->header($headers, 'x-webhook-signature');
        $timestamp = $this->header($headers, 'x-webhook-timestamp');
        if ($signature === null || $timestamp === null || !ctype_digit($timestamp)) {
            return ['status' => 401, 'body' => ['error' => 'invalid_signature']];
        }
        if (abs(time() - (int) $timestamp) > self::MAX_AGE_SECONDS) {
            Logger::warning('webhooks', 'Stale webhook timestamp rejected', ['timestamp' => $timestamp]);
            return ['status' => 401, 'body' => ['error' => 'timestamp_out_of_window']];
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
        $provided = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;
        if (!hash_equals($expected, $provided)) {
            Logger::warning('webhooks', 'Webhook signature mismatch');
            return ['status' => 401, 'body' => ['error' => 'invalid_signature']];
        }

        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || empty($payload['id']) || empty($payload['event'])) {
            return ['status' => 400, 'body' => ['error' => 'malformed_payload']];
        }

        $eventId = substr((string) $payload['id'], 0, 120);
        $event = substr((string) $payload['event'], 0, 120);
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $existing = Database::first('SELECT * FROM webhook_events WHERE event_id = :id', ['id' => $eventId]);
        if ($existing !== null && $existing['status'] !== 'failed') {
            return ['status' => 200, 'body' => ['received' => true, 'duplicate' => true]];
        }

        if ($existing === null) {
            $webhookId = Database::insert('webhook_events', [
                'provider' => 'tudowebs',
                'event_id' => $eventId,
                'event' => $event,
                'payload' => substr($rawBody, 0, 65000),
                'signature_valid' => 1,
                'status' => 'processing',
                'received_at' => now(),
            ]);
        } else {
            $webhookId = (int) $existing['id'];
            Database::update('webhook_events', ['status' => 'processing', 'error' => null], 'id = :id', ['id' => $webhookId]);
        }

        try {
            $outcome = $this->dispatch($event, $data);
            Database::update('webhook_events', [
                'status' => $outcome === 'ignored' ? 'ignored' : 'processed',
                'processed_at' => now(),
            ], 'id = :id', ['id' => $webhookId]);
            return ['status' => 200, 'body' => ['received' => true, 'outcome' => $outcome]];
        } catch (\Throwable $e) {
            Logger::error('webhooks', 'Webhook processing failed', [
                'event' => $event,
                'event_id' => $eventId,
                'exception' => $e->getMessage(),
            ]);
            Database::update('webhook_events', [
                'status' => 'failed',
                'error' => substr($e->getMessage(), 0, 2000),
            ], 'id = :id', ['id' => $webhookId]);
            return ['status' => 500, 'body' => ['error' => 'processing_failed']];
        }
    }

    private function dispatch(string $event, array $data): string
    {
        $event = strtolower($event);

        if ($event === 'wallet.credited') {
            // This is the provider's own wallet, not a customer wallet. Record it
            // for operators without touching customer balances.
            $this->notifications->notifyAdmins(
                'provider.wallet_credited',
                'Provider wallet credited',
                sprintf(
                    'Provider wallet credited with %s %s (reference %s).',
                    isset($data['amount_usd']) ? '$' . $data['amount_usd'] : ($data['amount_ngn'] ?? '0'),
                    strtoupper((string) ($data['currency'] ?? '')),
                    (string) ($data['reference'] ?? 'n/a')
                ),
                ['event' => $event]
            );
            return 'noted';
        }

        if ($event === 'pricing.changed') {
            $this->catalog->sync();
            return 'catalog_synced';
        }

        if ($event === 'catalog.updated') {
            $this->catalog->sync();
            return 'catalog_synced';
        }

        $providerOrderId = $this->providerOrderId($event, $data);
        if ($providerOrderId === null) {
            return 'ignored';
        }

        $order = $this->orders->findByProviderId($providerOrderId);
        if ($order === null) {
            Logger::info('webhooks', 'Webhook did not match a local order', ['event' => $event, 'provider_order_id' => $providerOrderId]);
            return 'no_local_order';
        }

        return $this->orders->applyProviderEvent($order, $event, $data);
    }

    private function providerOrderId(string $event, array $data): ?string
    {
        $isOrderEvent = false;
        foreach (self::ORDER_EVENTS as $prefix) {
            if (str_starts_with($event, $prefix)) {
                $isOrderEvent = true;
                break;
            }
        }
        if (!$isOrderEvent) {
            return null;
        }

        foreach ([
            $data['order_id'] ?? null,
            $data['order']['id'] ?? null,
            $data['order']['order_id'] ?? null,
            $data['card']['order_id'] ?? null,
        ] as $candidate) {
            if (is_scalar($candidate) && (string) $candidate !== '') {
                return (string) $candidate;
            }
        }

        if (isset($data['id']) && is_scalar($data['id'])) {
            return (string) $data['id'];
        }
        return null;
    }

    private function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === strtolower($name)) {
                return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            }
        }
        return null;
    }
}
