<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Services\SettingsService;

/**
 * Bank-transfer deposits confirmed by an administrator. No external call is made;
 * funding is only credited after a human has matched the transfer.
 */
final class ManualBankGateway extends AbstractGateway
{
    public function __construct(private readonly SettingsService $settings)
    {
    }

    public function slug(): string
    {
        return 'manual';
    }

    public function label(): string
    {
        return 'Bank transfer (manual confirmation)';
    }

    public function isConfigured(): bool
    {
        return $this->settings->get('manual_bank_enabled', '0') === '1'
            && trim((string) $this->settings->get('manual_bank_instructions', '')) !== '';
    }

    public function initialize(array $deposit, array $user): array
    {
        return [
            'ok' => true,
            'checkout_url' => null,
            'instructions' => (string) $this->settings->get('manual_bank_instructions', ''),
            'reference' => (string) $deposit['reference'],
            'message' => 'Transfer the exact amount using the reference shown. Your wallet is credited after the transfer is confirmed.',
        ];
    }

    public function verifyPayment(string $reference): array
    {
        return [
            'ok' => false,
            'status' => 'pending',
            'amount_minor' => 0,
            'currency' => '',
            'gateway_reference' => null,
            'event_id' => null,
            'message' => 'Manual transfers are confirmed by an administrator.',
        ];
    }

    public function verifyWebhook(string $rawBody, array $headers): ?array
    {
        return null;
    }
}
