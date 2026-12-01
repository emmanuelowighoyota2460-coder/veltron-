<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Config;
use App\Services\SettingsService;

final class PaymentGatewayManager
{
    /** @var array<string,PaymentGateway> */
    private array $gateways;

    public function __construct(SettingsService $settings)
    {
        $this->gateways = [
            'paystack' => new PaystackGateway(),
            'flutterwave' => new FlutterwaveGateway(),
            'manual' => new ManualBankGateway($settings),
        ];
    }

    /** @return array<int,PaymentGateway> */
    public function all(): array
    {
        return array_values($this->gateways);
    }

    /** @return array<int,PaymentGateway> */
    public function available(): array
    {
        return array_values(array_filter($this->gateways, static fn (PaymentGateway $gateway): bool => $gateway->isConfigured()));
    }

    public function get(string $slug): ?PaymentGateway
    {
        return $this->gateways[$slug] ?? null;
    }

    public function default(): ?PaymentGateway
    {
        $preferred = (string) Config::get('services.payments.default_gateway', '');
        if ($preferred !== '' && isset($this->gateways[$preferred]) && $this->gateways[$preferred]->isConfigured()) {
            return $this->gateways[$preferred];
        }
        $available = $this->available();
        return $available[0] ?? null;
    }

    public function depositsEnabled(): bool
    {
        return (bool) Config::get('services.payments.enabled', false);
    }
}
