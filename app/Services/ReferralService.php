<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * Referral programme. A referral only qualifies after the referred customer has
 * a completed order, and the commission stays pending for a hold period before
 * an administrator can release it.
 */
final class ReferralService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly NotificationService $notifications
    ) {
    }

    public function codeFor(array $user): string
    {
        if (!empty($user['referral_code'])) {
            return (string) $user['referral_code'];
        }
        do {
            $code = strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
        } while (Database::scalar('SELECT COUNT(*) FROM users WHERE referral_code = :code', ['code' => $code]) > 0);

        Database::update('users', ['referral_code' => $code], 'id = :id', ['id' => $user['id']]);
        return $code;
    }

    /** Attach a new registration to its referrer (self-referrals are ignored). */
    public function register(?string $code, int $refereeId): void
    {
        if ($code === null || trim($code) === '') {
            return;
        }
        $referrer = Database::first('SELECT id, status FROM users WHERE referral_code = :code', ['code' => strtoupper(trim($code))]);
        if ($referrer === null || (int) $referrer['id'] === $refereeId || $referrer['status'] !== 'active') {
            return;
        }
        $existing = Database::scalar('SELECT COUNT(*) FROM referrals WHERE referee_id = :id', ['id' => $refereeId]);
        if ((int) $existing > 0) {
            return;
        }
        Database::insert('referrals', [
            'referrer_id' => (int) $referrer['id'],
            'referee_id' => $refereeId,
            'code' => strtoupper(trim($code)),
            'status' => 'pending',
            'created_at' => now(),
        ]);
        Database::update('users', ['referred_by' => (int) $referrer['id']], 'id = :id', ['id' => $refereeId]);
        $this->notifications->notify(
            (int) $referrer['id'],
            'referral.pending',
            'New referral',
            'A new customer registered with your referral link. Rewards unlock after their first completed order.',
            [],
            false
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function referrals(int $userId): array
    {
        return Database::all(
            "SELECT r.*, u.name AS referee_name, u.email AS referee_email,
                    (SELECT COALESCE(SUM(amount_minor), 0) FROM referral_commissions c WHERE c.referral_id = r.id AND c.status IN ('approved','paid')) AS earned_minor
             FROM referrals r
             JOIN users u ON u.id = r.referee_id
             WHERE r.referrer_id = :id
             ORDER BY r.id DESC",
            ['id' => $userId]
        );
    }

    public function stats(int $userId): array
    {
        $total = (int) Database::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = :id', ['id' => $userId]);
        $qualified = (int) Database::scalar("SELECT COUNT(*) FROM referrals WHERE referrer_id = :id AND status = 'qualified'", ['id' => $userId]);
        $earned = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM referral_commissions WHERE user_id = :id AND status IN ('approved','paid')",
            ['id' => $userId]
        );
        $pending = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM referral_commissions WHERE user_id = :id AND status = 'pending'",
            ['id' => $userId]
        );
        $code = $this->codeFor(Database::first('SELECT * FROM users WHERE id = :id', ['id' => $userId]) ?? []);
        return [
            'total' => $total,
            'qualified' => $qualified,
            'pending_count' => $total - $qualified,
            'earned_minor' => $earned,
            'pending_minor' => $pending,
            'code' => $code,
            'link' => url('/register?ref=' . $code),
        ];
    }

    /** @return array<int,array<string,mixed>> */
    public function commissions(int $userId): array
    {
        return Database::all(
            'SELECT c.*, r.referee_id, u.name AS referee_name
             FROM referral_commissions c
             JOIN referrals r ON r.id = c.referral_id
             JOIN users u ON u.id = r.referee_id
             WHERE c.user_id = :id
             ORDER BY c.id DESC',
            ['id' => $userId]
        );
    }

    /**
     * Qualify a pending referral once the referee has a delivered order older
     * than the configured hold period, and create the pending commission.
     */
    public function evaluate(int $refereeId): void
    {
        try {
            $referral = Database::first(
                "SELECT * FROM referrals WHERE referee_id = :id AND status = 'pending'",
                ['id' => $refereeId]
            );
            if ($referral === null) {
                return;
            }

            $order = Database::first(
                "SELECT * FROM orders WHERE user_id = :id AND status = 'completed' ORDER BY completed_at ASC LIMIT 1",
                ['id' => $refereeId]
            );
            if ($order === null) {
                return;
            }

            $holdDays = (int) (settings('referral_hold_days', (string) Config::get('app.referrals.hold_days', 7)) ?: 7);
            $qualifiedAt = strtotime((string) ($order['completed_at'] ?? $order['created_at'])) + ($holdDays * 86400);
            if ($qualifiedAt > time()) {
                return;
            }

            $pct = (float) (settings('referral_commission_pct', (string) Config::get('app.referrals.commission_pct', 5)) ?: 5);
            $commission = (int) round(((int) $order['amount_minor']) * $pct / 100);

            Database::transaction(function () use ($referral, $commission, $pct): void {
                Database::update('referrals', [
                    'status' => 'qualified',
                    'qualified_at' => now(),
                ], 'id = :id', ['id' => $referral['id']]);

                if ($commission > 0) {
                    Database::insert('referral_commissions', [
                        'referral_id' => (int) $referral['id'],
                        'user_id' => (int) $referral['referrer_id'],
                        'amount_minor' => $commission,
                        'currency' => (string) Config::get('app.currency', 'USD'),
                        'status' => 'pending',
                        'created_at' => now(),
                    ]);
                }

                $this->notifications->notify(
                    (int) $referral['referrer_id'],
                    'referral.qualified',
                    'Referral qualified',
                    'Your referral completed their first order. A ' . $pct . '% commission is awaiting approval.',
                    [],
                    true
                );
            });
        } catch (\Throwable $e) {
            Logger::error('referrals', 'Referral evaluation failed', ['exception' => $e->getMessage()]);
        }
    }

    public function approveCommission(int $commissionId, int $adminId): array
    {
        return Database::transaction(function () use ($commissionId, $adminId): array {
            $commission = Database::first('SELECT * FROM referral_commissions WHERE id = :id', ['id' => $commissionId]);
            if ($commission === null || $commission['status'] !== 'pending') {
                return ['ok' => false, 'message' => 'Only pending commissions can be approved.'];
            }
            $result = $this->wallet->credit(
                (int) $commission['user_id'],
                (int) $commission['amount_minor'],
                'referral.commission',
                'Referral commission released',
                null,
                'referral:commission:' . $commissionId,
                $adminId,
                'platform:referral_expense'
            );
            Database::update('referral_commissions', [
                'status' => 'approved',
                'approved_by' => $adminId,
                'approved_at' => now(),
                'ledger_transaction_id' => $result['transaction_id'],
            ], 'id = :id', ['id' => $commissionId]);

            $this->notifications->notify(
                (int) $commission['user_id'],
                'referral.paid',
                'Referral commission credited',
                money((int) $commission['amount_minor']) . ' was added to your wallet.',
                [],
                true
            );
            return ['ok' => true, 'message' => 'Commission approved and credited.'];
        });
    }

    public function rejectCommission(int $commissionId, int $adminId, string $reason): array
    {
        $commission = Database::first('SELECT * FROM referral_commissions WHERE id = :id', ['id' => $commissionId]);
        if ($commission === null || $commission['status'] !== 'pending') {
            return ['ok' => false, 'message' => 'Only pending commissions can be rejected.'];
        }
        Database::update('referral_commissions', [
            'status' => 'rejected',
            'approved_by' => $adminId,
            'approved_at' => now(),
        ], 'id = :id', ['id' => $commissionId]);
        return ['ok' => true, 'message' => 'Commission rejected.'];
    }
}
