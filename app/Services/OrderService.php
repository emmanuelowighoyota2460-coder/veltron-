<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * Marketplace order workflow.
 *
 * Funds are held in escrow before the provider is called, settled to revenue
 * only on a confirmed provider result, and returned to the wallet on any
 * failure. Every step is written to the ledger and the order history.
 */
final class OrderService
{
    public function __construct(
        private readonly TudowebsClient $client,
        private readonly CatalogService $catalog,
        private readonly WalletService $wallet,
        private readonly NotificationService $notifications,
        private readonly ReferralService $referrals
    ) {
    }

    /**
     * @return array{ok:bool,order:?array,error:?string,message:string,fields:array<int,string>}
     */
    public function purchase(
        array $user,
        string $serviceSlug,
        string $actionName,
        array $input,
        ?string $idempotencyKey = null
    ): array {
        $service = $this->catalog->find($serviceSlug);
        if ($service === null) {
            return $this->failure('service_not_found', 'That service is not available.');
        }
        if ((int) $service['is_enabled'] !== 1) {
            return $this->failure('service_disabled', 'This service has been switched off by the platform.');
        }
        if ((int) $service['in_plan'] !== 1) {
            return $this->failure('not_in_plan', 'This service is not included in the platform API plan.');
        }
        if ((int) $service['available'] !== 1) {
            return $this->failure('service_unavailable', 'The provider has temporarily switched this service off.');
        }
        if ((int) $service['key_has_scope'] !== 1) {
            return $this->failure('missing_scope', 'The platform API key does not have the scope required for this service.');
        }
        if (!$this->client->canWrite()) {
            return $this->failure(
                'api_not_configured',
                $this->client->sandbox()
                    ? 'Sandbox mode is read-only. Configure a live API key before placing provider orders.'
                    : 'The provider API is not configured yet. Please try again later.'
            );
        }
        if (Config::get('app.registration.require_email_verification', true) && empty($user['email_verified_at'])) {
            return $this->failure('email_unverified', 'Verify your email address before placing an order.');
        }

        $action = $this->selectAction($service, $actionName);
        if ($action === null) {
            return $this->failure('no_action', 'The provider catalogue does not expose an order action for this service yet.');
        }

        $required = array_values(array_filter(
            is_array($action['required'] ?? null) ? $action['required'] : [],
            static fn ($field): bool => is_string($field) && $field !== ''
        ));
        $missing = [];
        foreach ($required as $field) {
            $value = $input[$field] ?? null;
            if ($value === null || (is_string($value) && trim($value) === '')) {
                $missing[] = $field;
            }
        }
        if ($missing !== []) {
            return [
                'ok' => false,
                'order' => null,
                'error' => 'validation_error',
                'message' => 'Please complete the required fields.',
                'fields' => $missing,
            ];
        }

        $payload = $this->buildPayload($input, $required);
        $price = $service['pricing'];
        if (!$price['configured']) {
            return $this->failure('pricing_unavailable', 'Pricing for this service has not been configured yet. Please contact support.');
        }

        $amount = (int) $price['customer_minor'];
        $cost = (int) $price['cost_minor'];
        if ($amount <= 0) {
            return $this->failure('pricing_unavailable', 'The configured price for this service is invalid.');
        }

        $key = $this->normaliseIdempotencyKey($idempotencyKey);
        $existing = Database::first('SELECT * FROM orders WHERE idempotency_key = :key LIMIT 1', ['key' => $key]);
        if ($existing !== null) {
            if ((int) $existing['user_id'] !== (int) $user['id']) {
                return $this->failure('duplicate_reference', 'That request reference is already in use.');
            }
            $isOk = !in_array($existing['status'], ['failed'], true);
            return [
                'ok' => $isOk,
                'order' => $existing,
                'error' => $isOk ? null : ($existing['error_code'] ?? 'failed'),
                'message' => $isOk ? 'This order was already submitted.' : (string) ($existing['error_message'] ?? 'The previous attempt failed.'),
                'fields' => [],
            ];
        }

        $orderUuid = uuid();
        $orderId = Database::insert('orders', [
            'uuid' => $orderUuid,
            'user_id' => (int) $user['id'],
            'service_id' => (int) $service['id'],
            'service_slug' => (string) $service['provider_slug'],
            'service_name' => (string) $service['name'],
            'action' => (string) ($action['path'] ?? ''),
            'status' => 'pending',
            'amount_minor' => $amount,
            'provider_cost_minor' => $cost,
            'currency' => (string) Config::get('app.currency', 'USD'),
            'idempotency_key' => $key,
            'request_payload' => json_encode($this->redact($payload), JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->history($orderId, null, 'pending', 'Order created; funds are held in escrow.', 'system');

        foreach ($required as $field) {
            $value = $input[$field] ?? null;
            Database::insert('order_items', [
                'order_id' => $orderId,
                'label' => (string) $field,
                'value' => is_scalar($value) ? substr((string) $value, 0, 500) : null,
                'created_at' => now(),
            ]);
        }

        // Hold the customer's funds atomically before contacting the provider.
        try {
            $this->wallet->debit(
                (int) $user['id'],
                $amount,
                'order.hold',
                'Funds held for order ' . $orderUuid,
                $orderUuid . '-HOLD',
                'order:hold:' . $orderUuid,
                null,
                'platform:escrow',
                'liability'
            );
        } catch (InsufficientFundsException) {
            $this->fail($orderId, 'insufficient_balance', 'Your available wallet balance is too low for this order.');
            return $this->failure('insufficient_balance', 'Your available balance is too low. Add funds to complete this order.');
        }

        Database::update('orders', ['status' => 'processing', 'updated_at' => now()], 'id = :id', ['id' => $orderId]);
        $this->history($orderId, 'pending', 'processing', 'Funds held; provider request submitted.', 'system');

        if (in_array('expected_price_usd', $required, true)) {
            $payload['expected_price_usd'] = round($cost / 100, 2);
        }

        try {
            $response = $this->client->post((string) $action['path'], $payload, $orderUuid, (int) $user['id']);
        } catch (\Throwable $e) {
            Logger::error('orders', 'Provider call threw', ['order' => $orderUuid, 'exception' => $e->getMessage()]);
            $this->refund($orderId, 'Provider request could not be completed.');
            return $this->failure('provider_error', 'The provider could not be reached. Your funds have been returned to your wallet.');
        }

        return $this->handleProviderResponse($orderId, $response);
    }

    private function handleProviderResponse(int $orderId, ApiResponse $response): array
    {
        $order = Database::first('SELECT * FROM orders WHERE id = :id', ['id' => $orderId]);
        if ($order === null) {
            return $this->failure('order_missing', 'The order could not be loaded.');
        }

        if (!$response->ok()) {
            if ($response->isPriceChanged()) {
                $current = $response->currentPriceUsd();
                $note = 'The provider price changed before the order was placed. Nothing was charged.';
                if ($current !== null) {
                    $note .= ' Current provider price: $' . number_format($current, 2) . '.';
                }
                $this->refund($orderId, $note);
                Database::update('orders', [
                    'error_code' => 'price_changed',
                    'error_message' => $note,
                ], 'id = :id', ['id' => $orderId]);
                return $this->failure('price_changed', $note);
            }

            $code = $response->errorCode ?? ('provider_http_' . $response->status);
            $this->refund($orderId, 'Provider declined the order: ' . $response->message());
            Database::update('orders', [
                'error_code' => $code,
                'error_message' => $response->message(),
                'response_payload' => $this->encodeResponse($response->data),
            ], 'id = :id', ['id' => $orderId]);
            return $this->failure($code, $response->message() . ' Your funds have been returned to your wallet.');
        }

        $data = $response->data;
        $providerStatus = strtolower((string) (
            $data['status']
            ?? $data['order']['status']
            ?? $data['data']['status']
            ?? ''
        ));
        $providerOrderId = $this->extractProviderOrderId($data);

        $completedStatuses = ['completed', 'complete', 'delivered', 'success', 'successful', 'ready', 'active', 'sent', 'paid'];
        $failedStatuses = ['failed', 'rejected', 'cancelled', 'canceled', 'error', 'declined'];

        if (in_array($providerStatus, $failedStatuses, true)) {
            $reason = (string) ($data['message'] ?? $data['reason'] ?? 'The provider could not complete this order.');
            $this->refund($orderId, $reason);
            return $this->failure('provider_failed', $reason);
        }

        $status = in_array($providerStatus, $completedStatuses, true) ? 'completed' : 'processing';
        Database::update('orders', [
            'status' => $status,
            'provider_order_id' => $providerOrderId,
            'response_payload' => $this->encodeResponse($data),
            'updated_at' => now(),
            'completed_at' => $status === 'completed' ? now() : null,
        ], 'id = :id', ['id' => $orderId]);

        if ($status === 'completed') {
            $this->settle($order, $data);
        }

        $this->history($orderId, 'processing', $status, $status === 'completed'
            ? 'Provider confirmed delivery.'
            : 'Provider accepted the order; awaiting confirmation.', 'system');

        $summary = $this->deliverySummary($data);
        $this->notifications->notify(
            (int) $order['user_id'],
            $status === 'completed' ? 'order.completed' : 'order.processing',
            $status === 'completed' ? 'Order completed' : 'Order is processing',
            $order['service_name'] . ($summary !== null ? ': ' . $summary : ' has been submitted to the provider.'),
            ['order' => $order['uuid']],
            true
        );

        if ($status === 'completed') {
            $this->referrals->evaluate((int) $order['user_id']);
        }

        return [
            'ok' => true,
            'order' => Database::first('SELECT * FROM orders WHERE id = :id', ['id' => $orderId]),
            'error' => null,
            'message' => $status === 'completed'
                ? 'Order completed successfully.'
                : 'Order submitted. The provider is processing it; your funds remain held until it completes.',
            'fields' => [],
        ];
    }

    /** Move escrowed funds to platform revenue after confirmed delivery. */
    private function settle(array $order, array $data): void
    {
        Database::transaction(function () use ($order): void {
            $this->ledgerRecordSettlement($order);
        });
    }

    private function ledgerRecordSettlement(array $order): void
    {
        $reference = $order['uuid'] . '-SETTLE';
        try {
            (new LedgerService())->record(
                $reference,
                'order.settled',
                'Order settled: ' . $order['service_name'],
                (int) $order['user_id'],
                [
                    ['account' => 'platform:escrow', 'direction' => 'debit', 'type' => 'liability'],
                    ['account' => 'platform:revenue', 'direction' => 'credit', 'type' => 'revenue'],
                ],
                'order:settle:' . $order['uuid']
            );
        } catch (\Throwable $e) {
            Logger::error('ledger', 'Order settlement failed', ['order' => $order['uuid'], 'exception' => $e->getMessage()]);
            throw $e;
        }
    }

    /**
     * Refund an order: escrow is returned when funds are still held, revenue when
     * the order had already settled.
     */
    public function refund(int $orderId, string $reason): bool
    {
        $order = Database::first('SELECT * FROM orders WHERE id = :id', ['id' => $orderId]);
        if ($order === null) {
            return false;
        }
        if (in_array($order['status'], ['failed', 'refunded'], true)) {
            return false;
        }
        $wasSettled = $order['status'] === 'completed';
        $amount = (int) $order['amount_minor'];

        return Database::transaction(function () use ($order, $reason, $wasSettled, $amount, $orderId): bool {
            $existing = Database::first('SELECT id FROM refunds WHERE order_id = :id', ['id' => $orderId]);
            if ($existing === null) {
                $result = $this->wallet->credit(
                    (int) $order['user_id'],
                    $amount,
                    'order.refund',
                    'Refund for order ' . $order['uuid'],
                    $order['uuid'] . '-REFUND',
                    'order:refund:' . $order['uuid'],
                    null,
                    $wasSettled ? 'platform:revenue' : 'platform:escrow'
                );
                Database::insert('refunds', [
                    'order_id' => $orderId,
                    'user_id' => (int) $order['user_id'],
                    'amount_minor' => $amount,
                    'currency' => $order['currency'],
                    'status' => 'completed',
                    'reason' => substr($reason, 0, 255),
                    'ledger_transaction_id' => $result['transaction_id'],
                    'created_at' => now(),
                ]);
            }

            Database::update('orders', [
                'status' => 'refunded',
                'error_message' => $reason,
                'updated_at' => now(),
            ], 'id = :id', ['id' => $orderId]);
            $this->history($orderId, $order['status'], 'refunded', $reason, 'system');

            $this->notifications->notify(
                (int) $order['user_id'],
                'order.refunded',
                'Order refunded',
                money($amount) . ' has been returned to your wallet. ' . $reason,
                ['order' => $order['uuid']],
                true
            );

            return true;
        });
    }

    private function fail(int $orderId, string $code, string $message): void
    {
        $order = Database::first('SELECT * FROM orders WHERE id = :id', ['id' => $orderId]);
        if ($order === null) {
            return;
        }
        Database::update('orders', [
            'status' => 'failed',
            'error_code' => $code,
            'error_message' => $message,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $orderId]);
        $this->history($orderId, (string) $order['status'], 'failed', $message, 'system');
        $this->notifications->notify(
            (int) $order['user_id'],
            'order.failed',
            'Order could not be completed',
            $message,
            ['order' => $order['uuid']],
            true
        );
    }

    /** @return array{ok:bool,order:null,error:string,message:string,fields:array<int,string>} */
    private function failure(string $code, string $message): array
    {
        return ['ok' => false, 'order' => null, 'error' => $code, 'message' => $message, 'fields' => []];
    }

    private function selectAction(array $service, string $actionName): ?array
    {
        $actions = $service['actions_list'];
        if ($actions === []) {
            return null;
        }
        if ($actionName !== '') {
            foreach ($actions as $action) {
                $path = (string) ($action['path'] ?? '');
                if ($path === $actionName || basename($path) === $actionName) {
                    return $action;
                }
            }
        }
        return $this->catalog->primaryAction($service);
    }

    /** Only allow safe scalar/array fields; never forward control parameters. */
    private function buildPayload(array $input, array $required): array
    {
        $payload = [];
        $blocked = ['_token', '_method', 'idempotency_key', 'action', 'submit'];
        foreach ($input as $key => $value) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_.\-]{1,60}$/', $key)) {
                continue;
            }
            if (in_array($key, $blocked, true)) {
                continue;
            }
            if (is_array($value)) {
                $payload[$key] = $this->cleanNested($value);
                continue;
            }
            if (is_bool($value) || is_int($value) || is_float($value)) {
                $payload[$key] = $value;
                continue;
            }
            if (is_string($value)) {
                $payload[$key] = substr(trim($value), 0, 2000);
            }
            if (count($payload) >= 40) {
                break;
            }
        }
        return $payload;
    }

    private function cleanNested(array $value, int $depth = 0): array
    {
        if ($depth > 2) {
            return [];
        }
        $clean = [];
        foreach (array_slice($value, 0, 25) as $key => $item) {
            if (!is_string($key) || !preg_match('/^[a-zA-Z0-9_.\-]{1,60}$/', $key)) {
                continue;
            }
            if (is_array($item)) {
                $clean[$key] = $this->cleanNested($item, $depth + 1);
            } elseif (is_scalar($item)) {
                $clean[$key] = substr((string) $item, 0, 500);
            }
        }
        return $clean;
    }

    private function normaliseIdempotencyKey(?string $key): string
    {
        if ($key === null || !preg_match('/^[a-zA-Z0-9\-]{8,120}$/', $key)) {
            return uuid();
        }
        return $key;
    }

    private function extractProviderOrderId(array $data): ?string
    {
        foreach ([
            $data['id'] ?? null,
            $data['order_id'] ?? null,
            $data['order']['id'] ?? null,
            $data['order']['order_id'] ?? null,
            $data['data']['id'] ?? null,
        ] as $candidate) {
            if (is_scalar($candidate) && (string) $candidate !== '') {
                return substr((string) $candidate, 0, 120);
            }
        }
        return null;
    }

    private function deliverySummary(array $data): ?string
    {
        foreach ([
            $data['code'] ?? null,
            $data['otp'] ?? null,
            $data['qr_url'] ?? null,
            $data['activation_code'] ?? null,
            $data['phone_number'] ?? null,
            $data['email'] ?? null,
            $data['card']['mask'] ?? null,
            $data['result_url'] ?? null,
        ] as $value) {
            if (is_scalar($value) && (string) $value !== '') {
                return substr((string) $value, 0, 120);
            }
        }
        return null;
    }

    private function encodeResponse(array $data): string
    {
        $clean = $this->redact($data);
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES);
        return $json === false ? '{}' : substr($json, 0, 32000);
    }

    private function redact(array $data): array
    {
        $blocked = ['password', 'card_number', 'cvv', 'cvc', 'secret', 'api_key', 'authorization', 'token'];
        $clean = [];
        foreach ($data as $key => $value) {
            $lower = strtolower((string) $key);
            foreach ($blocked as $needle) {
                if (str_contains($lower, $needle)) {
                    $clean[$key] = '[redacted]';
                    continue 2;
                }
            }
            $clean[$key] = is_array($value) ? $this->redact($value) : $value;
        }
        return $clean;
    }

    private function history(int $orderId, ?string $from, string $to, ?string $note, string $actor): void
    {
        Database::insert('order_status_history', [
            'order_id' => $orderId,
            'from_status' => $from,
            'to_status' => $to,
            'note' => $note,
            'actor' => $actor,
            'created_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ webhooks

    public function findByProviderId(string $providerOrderId): ?array
    {
        return Database::first(
            'SELECT * FROM orders WHERE provider_order_id = :id ORDER BY id DESC LIMIT 1',
            ['id' => $providerOrderId]
        );
    }

    /** Apply a provider webhook event to a local order. */
    public function applyProviderEvent(array $order, string $event, array $data): string
    {
        $event = strtolower($event);
        $orderId = (int) $order['id'];

        $isFailure = str_contains($event, 'rejected')
            || str_contains($event, 'failed')
            || str_contains($event, 'refunded')
            || str_contains($event, 'banned')
            || str_contains($event, 'blocked');

        if ($isFailure) {
            if (in_array($order['status'], ['failed', 'refunded'], true) || (int) $order['amount_minor'] <= 0) {
                return 'ignored';
            }
            $this->refund($orderId, (string) ($data['reason'] ?? $data['message'] ?? 'Provider reported a failure.'));

            if (isset($data['refunded_usd']) || isset($data['refunded_ngn']) || isset($data['refund_status'])) {
                Database::update('orders', ['status' => 'refunded', 'updated_at' => now()], 'id = :id', ['id' => $orderId]);
            }
            return 'refunded';
        }

        if ($order['status'] === 'completed') {
            return 'ignored';
        }

        Database::update('orders', [
            'status' => 'completed',
            'completed_at' => now(),
            'updated_at' => now(),
            'response_payload' => $this->encodeResponse($data),
        ], 'id = :id', ['id' => $orderId]);
        $this->settle($order, $data);
        $this->history($orderId, (string) $order['status'], 'completed', 'Provider webhook: ' . $event, 'webhook');
        $this->notifications->notify(
            (int) $order['user_id'],
            'order.completed',
            'Order completed',
            (string) $order['service_name'] . ' has been delivered.',
            ['order' => $order['uuid']],
            true
        );
        $this->referrals->evaluate((int) $order['user_id']);
        return 'completed';
    }
}
