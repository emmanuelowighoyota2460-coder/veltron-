<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use RuntimeException;

/**
 * Internal customer wallet. Amounts are integer minor units and every change is
 * posted to the double-entry ledger inside the same database transaction.
 */
final class WalletService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly NotificationService $notifications
    ) {
    }

    public function walletFor(int $userId): array
    {
        $wallet = Database::first('SELECT * FROM wallets WHERE user_id = :id', ['id' => $userId]);
        if ($wallet !== null) {
            return $wallet;
        }
        $id = Database::insert('wallets', [
            'user_id' => $userId,
            'currency' => (string) Config::get('app.currency', 'USD'),
            'balance_minor' => 0,
            'available_minor' => 0,
            'pending_minor' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return Database::first('SELECT * FROM wallets WHERE id = :id', ['id' => $id]) ?? [];
    }

    /**
     * Credit a customer wallet.
     *
     * @return array{transaction_id:int,balance_minor:int,duplicate:bool}
     */
    public function credit(
        int $userId,
        int $amountMinor,
        string $type,
        string $description,
        ?string $reference = null,
        ?string $idempotencyKey = null,
        ?int $actorId = null,
        string $counterAccount = 'platform:clearing'
    ): array {
        if ($amountMinor <= 0) {
            throw new RuntimeException('Credit amount must be greater than zero.');
        }
        $wallet = $this->walletFor($userId);

        return Database::transaction(function () use ($userId, $amountMinor, $type, $description, $reference, $idempotencyKey, $actorId, $counterAccount, $wallet): array {
            $reference ??= $this->ledger->reference('CR');
            $transaction = $this->ledger->record(
                $reference,
                $type,
                $description,
                $userId,
                [
                    ['account' => $counterAccount, 'direction' => 'debit', 'amount' => $amountMinor, 'type' => 'asset'],
                    ['account' => 'wallet:' . $userId, 'direction' => 'credit', 'amount' => $amountMinor, 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                ],
                $idempotencyKey,
                $actorId
            );

            if (!$transaction['duplicate']) {
                Database::execute(
                    'UPDATE wallets SET balance_minor = balance_minor + :amount, available_minor = available_minor + :available, updated_at = :now WHERE user_id = :uid',
                    ['amount' => $amountMinor, 'available' => $amountMinor, 'now' => now(), 'uid' => $userId]
                );
            }

            $fresh = Database::first('SELECT balance_minor FROM wallets WHERE user_id = :uid', ['uid' => $userId]);
            return [
                'transaction_id' => $transaction['id'],
                'balance_minor' => (int) ($fresh['balance_minor'] ?? ($wallet['balance_minor'] ?? 0)),
                'duplicate' => $transaction['duplicate'],
            ];
        });
    }

    /**
     * Debit a customer wallet, optionally to a specific counter account.
     *
     * @return array{transaction_id:int,balance_minor:int}
     * @throws InsufficientFundsException
     */
    public function debit(
        int $userId,
        int $amountMinor,
        string $type,
        string $description,
        ?string $reference = null,
        ?string $idempotencyKey = null,
        ?int $actorId = null,
        string $counterAccount = 'platform:escrow',
        string $counterType = 'liability'
    ): array {
        if ($amountMinor <= 0) {
            throw new RuntimeException('Debit amount must be greater than zero.');
        }
        $this->walletFor($userId);
        $reference ??= $this->ledger->reference('DR');

        return Database::transaction(function () use ($userId, $amountMinor, $type, $description, $reference, $idempotencyKey, $actorId, $counterAccount, $counterType): array {
            $existing = null;
            if ($idempotencyKey !== null) {
                $existing = Database::first('SELECT id FROM ledger_transactions WHERE idempotency_key = :key', ['key' => $idempotencyKey]);
            }
            if ($existing !== null) {
                $fresh = Database::first('SELECT balance_minor FROM wallets WHERE user_id = :uid', ['uid' => $userId]);
                return ['transaction_id' => (int) $existing['id'], 'balance_minor' => (int) ($fresh['balance_minor'] ?? 0)];
            }

            // Atomic guard: funds can never go negative, even under concurrency.
            $updated = Database::execute(
                'UPDATE wallets SET balance_minor = balance_minor - :amount, available_minor = available_minor - :available, updated_at = :now
                 WHERE user_id = :uid AND available_minor >= :guard',
                ['amount' => $amountMinor, 'available' => $amountMinor, 'now' => now(), 'uid' => $userId, 'guard' => $amountMinor]
            );
            if ($updated !== 1) {
                throw new InsufficientFundsException();
            }

            $transaction = $this->ledger->record(
                $reference,
                $type,
                $description,
                $userId,
                [
                    ['account' => 'wallet:' . $userId, 'direction' => 'debit', 'amount' => $amountMinor, 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                    ['account' => $counterAccount, 'direction' => 'credit', 'amount' => $amountMinor, 'type' => $counterType],
                ],
                $idempotencyKey,
                $actorId
            );

            $fresh = Database::first('SELECT balance_minor FROM wallets WHERE user_id = :uid', ['uid' => $userId]);
            return ['transaction_id' => $transaction['id'], 'balance_minor' => (int) ($fresh['balance_minor'] ?? 0)];
        });
    }

    /** Move customer funds into a savings goal account (still customer-owned). */
    public function savingsContribution(int $userId, int $goalId, int $amountMinor, string $reference, string $idempotencyKey): array
    {
        return Database::transaction(function () use ($userId, $goalId, $amountMinor, $reference, $idempotencyKey): array {
            $updated = Database::execute(
                'UPDATE wallets SET balance_minor = balance_minor - :amount, available_minor = available_minor - :available, updated_at = :now
                 WHERE user_id = :uid AND available_minor >= :guard',
                ['amount' => $amountMinor, 'available' => $amountMinor, 'now' => now(), 'uid' => $userId, 'guard' => $amountMinor]
            );
            if ($updated !== 1) {
                throw new InsufficientFundsException();
            }
            $transaction = $this->ledger->record(
                $reference,
                'savings.contribution',
                'Savings contribution',
                $userId,
                [
                    ['account' => 'wallet:' . $userId, 'direction' => 'debit', 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                    ['account' => 'savings:' . $userId . ':' . $goalId, 'direction' => 'credit', 'type' => 'liability', 'name' => 'Savings goal #' . $goalId],
                ],
                $idempotencyKey
            );
            return ['transaction_id' => $transaction['id']];
        });
    }

    /** Return savings funds to the customer wallet. */
    public function savingsRelease(int $userId, int $goalId, int $amountMinor, string $reference, string $idempotencyKey, string $description = 'Savings withdrawal'): array
    {
        return Database::transaction(function () use ($userId, $goalId, $amountMinor, $reference, $idempotencyKey, $description): array {
            $transaction = $this->ledger->record(
                $reference,
                'savings.release',
                $description,
                $userId,
                [
                    ['account' => 'savings:' . $userId . ':' . $goalId, 'direction' => 'debit', 'type' => 'liability', 'name' => 'Savings goal #' . $goalId],
                    ['account' => 'wallet:' . $userId, 'direction' => 'credit', 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                ],
                $idempotencyKey
            );
            if (!$transaction['duplicate']) {
                Database::execute(
                    'UPDATE wallets SET balance_minor = balance_minor + :amount, available_minor = available_minor + :available, updated_at = :now WHERE user_id = :uid',
                    ['amount' => $amountMinor, 'available' => $amountMinor, 'now' => now(), 'uid' => $userId]
                );
            }
            return ['transaction_id' => $transaction['id']];
        });
    }

    /** Approve a deposit and credit the wallet once, verified server-side. */
    public function confirmDeposit(int $depositId, ?string $gatewayReference = null): array
    {
        return Database::transaction(function () use ($depositId, $gatewayReference): array {
            $deposit = Database::first('SELECT * FROM deposits WHERE id = :id', ['id' => $depositId]);
            if ($deposit === null) {
                throw new RuntimeException('Deposit not found.');
            }
            if ($deposit['status'] === 'confirmed') {
                return ['ok' => true, 'duplicate' => true, 'deposit' => $deposit];
            }
            if ($deposit['status'] !== 'pending') {
                return ['ok' => false, 'duplicate' => false, 'message' => 'This deposit is ' . $deposit['status'] . '.', 'deposit' => $deposit];
            }

            Database::update('deposits', [
                'status' => 'confirmed',
                'gateway_reference' => $gatewayReference ?? $deposit['gateway_reference'],
                'confirmed_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $depositId]);

            $result = $this->credit(
                (int) $deposit['user_id'],
                (int) $deposit['amount_minor'],
                'deposit.confirmed',
                'Wallet funding via ' . $deposit['gateway'],
                (string) $deposit['reference'],
                'deposit:' . $deposit['uuid']
            );

            $this->notifications->notify(
                (int) $deposit['user_id'],
                'deposit.confirmed',
                'Deposit confirmed',
                'Your deposit of ' . money((int) $deposit['amount_minor']) . ' has been added to your wallet.',
                ['deposit' => $deposit['uuid']],
                true
            );

            return ['ok' => true, 'duplicate' => $result['duplicate'], 'deposit' => $deposit, 'transaction_id' => $result['transaction_id']];
        });
    }

    public function addWalletBalance(int $userId, int $amountMinor, ?int $actorId = null, string $reason = 'Wallet adjustment'): array
    {
        return $this->credit($userId, $amountMinor, 'admin.credit', $reason, null, null, $actorId, 'platform:adjustments');
    }

    public function deductWalletBalance(int $userId, int $amountMinor, ?int $actorId = null, string $reason = 'Wallet adjustment'): array
    {
        return $this->debit($userId, $amountMinor, 'admin.debit', $reason, null, null, $actorId, 'platform:adjustments', 'expense');
    }

    public function requestWithdrawal(int $userId, int $amountMinor, string $destination): array
    {
        $this->walletFor($userId);

        return Database::transaction(function () use ($userId, $amountMinor, $destination): array {
            $updated = Database::execute(
                'UPDATE wallets SET available_minor = available_minor - :amount, pending_minor = pending_minor + :pending, updated_at = :now
                 WHERE user_id = :uid AND available_minor >= :guard',
                ['amount' => $amountMinor, 'pending' => $amountMinor, 'now' => now(), 'uid' => $userId, 'guard' => $amountMinor]
            );
            if ($updated !== 1) {
                throw new InsufficientFundsException();
            }

            $reference = $this->ledger->reference('WD');
            $this->ledger->record(
                $reference,
                'withdrawal.requested',
                'Withdrawal request held',
                $userId,
                [
                    ['account' => 'wallet:' . $userId, 'direction' => 'debit', 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                    ['account' => 'pending:' . $userId, 'direction' => 'credit', 'type' => 'liability', 'name' => 'Pending withdrawal #' . $userId],
                ]
            );

            $id = Database::insert('withdrawals', [
                'uuid' => uuid(),
                'user_id' => $userId,
                'reference' => $reference,
                'amount_minor' => $amountMinor,
                'currency' => (string) Config::get('app.currency', 'USD'),
                'destination' => $destination,
                'status' => 'requested',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->notifications->notify(
                $userId,
                'withdrawal.requested',
                'Withdrawal requested',
                'Your withdrawal request for ' . money($amountMinor) . ' is awaiting review.',
                ['withdrawal' => $reference],
                true
            );

            return ['id' => $id, 'reference' => $reference];
        });
    }

    public function approveWithdrawal(int $withdrawalId, int $adminId): array
    {
        return Database::transaction(function () use ($withdrawalId, $adminId): array {
            $withdrawal = Database::first('SELECT * FROM withdrawals WHERE id = :id', ['id' => $withdrawalId]);
            if ($withdrawal === null || $withdrawal['status'] !== 'requested') {
                return ['ok' => false, 'message' => 'Only requested withdrawals can be approved.'];
            }
            $amount = (int) $withdrawal['amount_minor'];
            $userId = (int) $withdrawal['user_id'];

            Database::execute(
                'UPDATE wallets SET pending_minor = pending_minor - :amount, balance_minor = balance_minor - :amount2, updated_at = :now
                 WHERE user_id = :uid AND pending_minor >= :guard',
                ['amount' => $amount, 'amount2' => $amount, 'now' => now(), 'uid' => $userId, 'guard' => $amount]
            );
            $this->ledger->record(
                (string) $withdrawal['reference'] . '-PAID',
                'withdrawal.paid',
                'Withdrawal paid out',
                $userId,
                [
                    ['account' => 'pending:' . $userId, 'direction' => 'debit', 'type' => 'liability', 'name' => 'Pending withdrawal #' . $userId],
                    ['account' => 'platform:clearing', 'direction' => 'credit', 'type' => 'asset'],
                ]
            );
            Database::update('withdrawals', [
                'status' => 'paid',
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $withdrawalId]);

            $this->notifications->notify(
                $userId,
                'withdrawal.paid',
                'Withdrawal approved',
                'Your withdrawal of ' . money($amount) . ' has been approved.',
                ['withdrawal' => $withdrawal['reference']],
                true
            );

            return ['ok' => true];
        });
    }

    public function rejectWithdrawal(int $withdrawalId, int $adminId, string $reason): array
    {
        return Database::transaction(function () use ($withdrawalId, $adminId, $reason): array {
            $withdrawal = Database::first('SELECT * FROM withdrawals WHERE id = :id', ['id' => $withdrawalId]);
            if ($withdrawal === null || $withdrawal['status'] !== 'requested') {
                return ['ok' => false, 'message' => 'Only requested withdrawals can be rejected.'];
            }
            $amount = (int) $withdrawal['amount_minor'];
            $userId = (int) $withdrawal['user_id'];

            Database::execute(
                'UPDATE wallets SET pending_minor = pending_minor - :amount, available_minor = available_minor + :amount2, updated_at = :now
                 WHERE user_id = :uid AND pending_minor >= :guard',
                ['amount' => $amount, 'amount2' => $amount, 'now' => now(), 'uid' => $userId, 'guard' => $amount]
            );
            $this->ledger->record(
                (string) $withdrawal['reference'] . '-REJECTED',
                'withdrawal.rejected',
                'Withdrawal rejected — funds released',
                $userId,
                [
                    ['account' => 'pending:' . $userId, 'direction' => 'debit', 'type' => 'liability', 'name' => 'Pending withdrawal #' . $userId],
                    ['account' => 'wallet:' . $userId, 'direction' => 'credit', 'type' => 'liability', 'name' => 'Customer wallet #' . $userId],
                ]
            );
            Database::update('withdrawals', [
                'status' => 'rejected',
                'admin_note' => $reason,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $withdrawalId]);

            $this->notifications->notify(
                $userId,
                'withdrawal.rejected',
                'Withdrawal not approved',
                'Your withdrawal request was not approved. ' . $reason,
                ['withdrawal' => $withdrawal['reference']],
                true
            );

            return ['ok' => true];
        });
    }
}
