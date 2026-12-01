<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Config;

final class PaystackGateway extends AbstractGateway
{
    private const API = 'https://api.paystack.co';

    public function slug(): string
    {
        return 'paystack';
    }

    public function label(): string
    {
        return 'Paystack (cards, bank transfer, USSD)';
    }

    public function isConfigured(): bool
    {
        return trim((string) $this->secret()) !== '' && (bool) Config::get('services.payments.enabled', false);
    }

    /**
     * Paystack does not expose a separate webhook secret: the HMAC key is the
     * secret key. PAYSTACK_WEBHOOK_SECRET is accepted as an override for setups
     * that front the endpoint with their own signing layer.
     */
    private function webhookKey(): string
    {
        $override = trim((string) Config::get('services.payments.paystack.webhook_secret', ''));
        return $override !== '' ? $override : trim((string) $this->secret());
    }

    private function secret(): ?string
    {
        $key = Config::get('services.payments.paystack.secret_key');
        return $key === null ? null : (string) $key;
    }

    public function initialize(array $deposit, array $user): array
    {
        $response = $this->httpJson('POST', self::API . '/transaction/initialize', [
            'email' => $user['email'],
            'amount' => (int) $deposit['amount_minor'],
            'currency' => $deposit['currency'],
            'reference' => $deposit['reference'],
            'callback_url' => url('/add-funds?reference=' . urlencode((string) $deposit['reference'])),
            'metadata' => [
                'customer' => $user['uuid'] ?? null,
                'platform' => 'veltron-digital',
            ],
        ], ['Authorization: Bearer ' . $this->secret()]);

        if ($response === null || $response['status'] !== 200 || empty($response['body']['status'])) {
            return [
                'ok' => false,
                'checkout_url' => null,
                'instructions' => null,
                'reference' => $deposit['reference'],
                'message' => (string) ($response['body']['message'] ?? 'Paystack could not start this payment.'),
            ];
        }

        return [
            'ok' => true,
            'checkout_url' => (string) ($response['body']['data']['authorization_url'] ?? ''),
            'instructions' => null,
            'reference' => (string) ($response['body']['data']['reference'] ?? $deposit['reference']),
            'message' => 'Redirecting to Paystack.',
        ];
    }

    public function verifyPayment(string $reference): array
    {
        $response = $this->httpJson('GET', self::API . '/transaction/verify/' . rawurlencode($reference), null, [
            'Authorization: Bearer ' . $this->secret(),
        ]);
        $data = $response['body']['data'] ?? [];
        $status = strtolower((string) ($data['status'] ?? ''));
        $success = $response !== null && $response['status'] === 200 && $status === 'success';

        return [
            'ok' => $success,
            'status' => $success ? 'success' : ($status !== '' ? $status : 'unknown'),
            'amount_minor' => (int) ($data['amount'] ?? 0),
            'currency' => strtoupper((string) ($data['currency'] ?? '')),
            'gateway_reference' => isset($data['reference']) ? (string) $data['reference'] : null,
            'event_id' => isset($data['id']) ? 'paystack:' . $data['id'] : null,
            'message' => $success ? 'Payment verified.' : (string) ($response['body']['message'] ?? 'Payment could not be verified.'),
        ];
    }

    public function verifyWebhook(string $rawBody, array $headers): ?array
    {
        $signature = $this->header($headers, 'x-paystack-signature');
        $key = $this->webhookKey();
        if ($signature === null || $key === '') {
            return null;
        }
        $expected = hash_hmac('sha512', $rawBody, $key);
        if (!hash_equals($expected, $signature)) {
            return null;
        }
        $payload = json_decode($rawBody, true);
        if (!is_array($payload)) {
            return null;
        }
        $event = (string) ($payload['event'] ?? '');
        if (!in_array($event, ['charge.success', 'transfer.success'], true)) {
            return ['event_id' => 'paystack:' . ($payload['data']['id'] ?? $event), 'reference' => null, 'status' => 'ignored'];
        }
        return [
            'event_id' => 'paystack:' . ($payload['data']['id'] ?? bin2hex(random_bytes(8))),
            'reference' => isset($payload['data']['reference']) ? (string) $payload['data']['reference'] : null,
            'status' => 'success',
        ];
    }
}
