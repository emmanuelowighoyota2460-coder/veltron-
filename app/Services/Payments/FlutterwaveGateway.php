<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Config;

final class FlutterwaveGateway extends AbstractGateway
{
    private const API = 'https://api.flutterwave.com/v3';

    public function slug(): string
    {
        return 'flutterwave';
    }

    public function label(): string
    {
        return 'Flutterwave (cards, bank transfer, mobile money)';
    }

    public function isConfigured(): bool
    {
        return trim((string) Config::get('services.payments.flutterwave.secret_key', '')) !== ''
            && (bool) Config::get('services.payments.enabled', false);
    }

    private function secret(): string
    {
        return (string) Config::get('services.payments.flutterwave.secret_key', '');
    }

    public function initialize(array $deposit, array $user): array
    {
        $response = $this->httpJson('POST', self::API . '/payments', [
            'tx_ref' => $deposit['reference'],
            'amount' => $this->minorToMajor((int) $deposit['amount_minor']),
            'currency' => $deposit['currency'],
            'redirect_url' => url('/add-funds?reference=' . urlencode((string) $deposit['reference'])),
            'customer' => [
                'email' => $user['email'],
                'name' => $user['name'] ?? '',
            ],
            'customizations' => [
                'title' => 'Veltron Digital',
                'description' => 'Wallet funding',
            ],
        ], ['Authorization: Bearer ' . $this->secret()]);

        if ($response === null || $response['status'] !== 200 || ($response['body']['status'] ?? '') !== 'success') {
            return [
                'ok' => false,
                'checkout_url' => null,
                'instructions' => null,
                'reference' => $deposit['reference'],
                'message' => (string) ($response['body']['message'] ?? 'Flutterwave could not start this payment.'),
            ];
        }

        return [
            'ok' => true,
            'checkout_url' => (string) ($response['body']['data']['link'] ?? ''),
            'instructions' => null,
            'reference' => (string) $deposit['reference'],
            'message' => 'Redirecting to Flutterwave.',
        ];
    }

    public function verifyPayment(string $reference): array
    {
        $response = $this->httpJson(
            'GET',
            self::API . '/transactions/verify_by_reference?tx_ref=' . rawurlencode($reference),
            null,
            ['Authorization: Bearer ' . $this->secret()]
        );
        $data = $response['body']['data'] ?? [];
        $status = strtolower((string) ($data['status'] ?? ''));
        $success = $response !== null && $response['status'] === 200 && $status === 'successful';

        return [
            'ok' => $success,
            'status' => $success ? 'success' : ($status !== '' ? $status : 'unknown'),
            'amount_minor' => (int) round(((float) ($data['amount'] ?? 0)) * 100),
            'currency' => strtoupper((string) ($data['currency'] ?? '')),
            'gateway_reference' => isset($data['id']) ? (string) $data['id'] : null,
            'event_id' => isset($data['id']) ? 'flutterwave:' . $data['id'] : null,
            'message' => $success ? 'Payment verified.' : (string) ($response['body']['message'] ?? 'Payment could not be verified.'),
        ];
    }

    public function verifyWebhook(string $rawBody, array $headers): ?array
    {
        $hash = (string) Config::get('services.payments.flutterwave.webhook_hash', '');
        $provided = $this->header($headers, 'verif-hash');
        if ($hash === '' || $provided === null || !hash_equals($hash, $provided)) {
            return null;
        }
        $payload = json_decode($rawBody, true);
        if (!is_array($payload) || !isset($payload['data']) || !is_array($payload['data'])) {
            return null;
        }
        $data = $payload['data'];
        $status = strtolower((string) ($data['status'] ?? ''));
        return [
            'event_id' => 'flutterwave:' . ($data['id'] ?? bin2hex(random_bytes(8))),
            'reference' => isset($data['tx_ref']) ? (string) $data['tx_ref'] : null,
            'status' => $status === 'successful' ? 'success' : 'ignored',
        ];
    }
}
