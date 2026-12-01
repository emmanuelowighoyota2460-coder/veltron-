<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Services\Payments\PaymentGatewayManager;

final class PaymentService
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly WalletService $wallet,
        private readonly NotificationService $notifications,
        private readonly SettingsService $settings
    ) {
    }

    /** @return array{ok:bool,message:string,checkout_url:?string,instructions:?string,reference:?string} */
    public function initiate(array $user, int $amountMinor, string $gatewaySlug): array
    {
        if (!$this->gateways->depositsEnabled()) {
            return $this->failure('Wallet funding is not enabled on this platform yet.');
        }
        if ($this->settings->get('deposits_enabled', '0') !== '1') {
            return $this->failure('Deposits are currently paused. Please try again later.');
        }
        $minimum = (int) $this->settings->get('min_deposit_minor', '1000');
        $maximum = (int) $this->settings->get('max_deposit_minor', '1000000');
        if ($amountMinor < $minimum) {
            return $this->failure('The minimum deposit is ' . money($minimum) . '.');
        }
        if ($amountMinor > $maximum) {
            return $this->failure('The maximum deposit is ' . money($maximum) . '.');
        }

        $gateway = $this->gateways->get($gatewaySlug);
        if ($gateway === null || !$gateway->isConfigured()) {
            return $this->failure('That payment method is not configured. Choose another method or contact support.');
        }

        $reference = 'DEP-' . strtoupper(bin2hex(random_bytes(6)));
        $uuid = uuid();
        $depositId = Database::insert('deposits', [
            'uuid' => $uuid,
            'user_id' => (int) $user['id'],
            'reference' => $reference,
            'gateway' => $gateway->slug(),
            'amount_minor' => $amountMinor,
            'currency' => (string) Config::get('app.currency', 'USD'),
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $deposit = Database::first('SELECT * FROM deposits WHERE id = :id', ['id' => $depositId]);
        if ($deposit === null) {
            return $this->failure('The deposit could not be created.');
        }

        $result = $gateway->initialize($deposit, $user);
        if (!$result['ok']) {
            Database::update('deposits', [
                'status' => 'failed',
                'metadata' => json_encode(['error' => $result['message']]),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $depositId]);
            return $this->failure($result['message']);
        }

        Database::update('deposits', [
            'checkout_url' => $result['checkout_url'] !== null ? substr($result['checkout_url'], 0, 500) : null,
            'gateway_reference' => $result['reference'],
            'metadata' => $result['instructions'] !== null ? json_encode(['instructions' => $result['instructions']]) : null,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $depositId]);

        AuditService::log((int) $user['id'], 'deposit.initiated', 'deposit', $depositId, [
            'gateway' => $gateway->slug(),
            'amount_minor' => $amountMinor,
        ]);

        return [
            'ok' => true,
            'message' => $result['message'],
            'checkout_url' => $result['checkout_url'],
            'instructions' => $result['instructions'],
            'reference' => $reference,
        ];
    }

    /**
     * Confirm a deposit using server-side verification. Idempotent.
     *
     * @return array{ok:bool,message:string,status:string}
     */
    public function verifyAndConfirm(string $gatewaySlug, string $reference): array
    {
        $gateway = $this->gateways->get($gatewaySlug);
        if ($gateway === null) {
            return ['ok' => false, 'message' => 'Unknown payment method.', 'status' => 'failed'];
        }
        $deposit = Database::first('SELECT * FROM deposits WHERE reference = :reference AND gateway = :gateway', [
            'reference' => $reference,
            'gateway' => $gatewaySlug,
        ]);
        if ($deposit === null) {
            return ['ok' => false, 'message' => 'Deposit not found.', 'status' => 'failed'];
        }
        if ($deposit['status'] === 'confirmed') {
            return ['ok' => true, 'message' => 'This deposit is already confirmed.', 'status' => 'confirmed'];
        }
        if ($deposit['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'This deposit is ' . $deposit['status'] . '.', 'status' => (string) $deposit['status']];
        }

        $verification = $gateway->verifyPayment((string) ($deposit['gateway_reference'] ?: $deposit['reference']));
        if (!$verification['ok']) {
            Logger::warning('payments', 'Deposit verification did not succeed', [
                'reference' => $reference,
                'status' => $verification['status'],
            ]);
            if (in_array($verification['status'], ['failed', 'reversed', 'cancelled'], true)) {
                Database::update('deposits', ['status' => 'failed', 'updated_at' => now()], 'id = :id', ['id' => $deposit['id']]);
            }
            return ['ok' => false, 'message' => $verification['message'], 'status' => $verification['status']];
        }

        if ((int) $verification['amount_minor'] !== (int) $deposit['amount_minor']) {
            Logger::error('payments', 'Deposit amount mismatch', [
                'reference' => $reference,
                'expected' => $deposit['amount_minor'],
                'received' => $verification['amount_minor'],
            ]);
            Database::update('deposits', [
                'status' => 'failed',
                'metadata' => json_encode(['reason' => 'amount_mismatch', 'received_minor' => $verification['amount_minor']]),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $deposit['id']]);
            return ['ok' => false, 'message' => 'The verified amount does not match this deposit. Nothing was credited.', 'status' => 'failed'];
        }
        if ($verification['currency'] !== '' && strtoupper($verification['currency']) !== strtoupper((string) $deposit['currency'])) {
            Database::update('deposits', [
                'status' => 'failed',
                'metadata' => json_encode(['reason' => 'currency_mismatch', 'received_currency' => $verification['currency']]),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $deposit['id']]);
            return ['ok' => false, 'message' => 'The verified currency does not match this deposit. Nothing was credited.', 'status' => 'failed'];
        }

        $result = $this->wallet->confirmDeposit((int) $deposit['id'], $verification['gateway_reference']);
        AuditService::log((int) $deposit['user_id'], 'deposit.confirmed', 'deposit', (int) $deposit['id'], [
            'gateway' => $gatewaySlug,
            'amount_minor' => (int) $deposit['amount_minor'],
        ]);
        return [
            'ok' => (bool) $result['ok'],
            'message' => $result['ok'] ? 'Deposit confirmed and added to your wallet.' : (string) ($result['message'] ?? 'Unable to confirm.'),
            'status' => $result['ok'] ? 'confirmed' : 'failed',
        ];
    }

    /** @return array{ok:bool,message:string,checkout_url:null,instructions:null,reference:null} */
    private function failure(string $message): array
    {
        return ['ok' => false, 'message' => $message, 'checkout_url' => null, 'instructions' => null, 'reference' => null];
    }
}
