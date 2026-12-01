<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;

/**
 * Savings goals backed by the internal wallet. Moving money into savings moves it
 * between two customer-owned ledger accounts; no external transfer is implied.
 */
final class SavingsService
{
    public function __construct(
        private readonly WalletService $wallet,
        private readonly LedgerService $ledger,
        private readonly NotificationService $notifications,
        private readonly SubscriptionService $subscriptions
    ) {
    }

    /** @return array<int,array<string,mixed>> */
    public function goals(int $userId): array
    {
        $goals = Database::all(
            "SELECT g.*, s.next_run_at, s.active AS schedule_active
             FROM savings_goals g
             LEFT JOIN savings_schedules s ON s.goal_id = g.id
             WHERE g.user_id = :id
             ORDER BY g.status ASC, g.id DESC",
            ['id' => $userId]
        );
        foreach ($goals as &$goal) {
            $goal['progress'] = (int) $goal['target_minor'] > 0
                ? min(100, (int) round(((int) $goal['balance_minor'] / (int) $goal['target_minor']) * 100))
                : 0;
        }
        unset($goal);
        return $goals;
    }

    public function goal(int $userId, int $goalId): ?array
    {
        return Database::first('SELECT * FROM savings_goals WHERE id = :id AND user_id = :user', ['id' => $goalId, 'user' => $userId]);
    }

    /** @return array{ok:bool,message:string,id:?int} */
    public function create(int $userId, array $data): array
    {
        $limit = $this->subscriptions->limit($userId, 'savings.limit');
        if ($limit !== null) {
            $count = (int) Database::scalar("SELECT COUNT(*) FROM savings_goals WHERE user_id = :id AND status = 'active'", ['id' => $userId]);
            if ($count >= $limit) {
                return ['ok' => false, 'message' => 'Your plan allows ' . $limit . ' active savings goals. Upgrade to add more.', 'id' => null];
            }
        }

        $target = (int) $data['target_minor'];
        $recurring = (int) ($data['recurring_amount_minor'] ?? 0);
        $interval = in_array($data['recurring_interval'] ?? 'monthly', ['weekly', 'monthly'], true)
            ? $data['recurring_interval']
            : 'monthly';

        $goalId = Database::transaction(function () use ($userId, $data, $target, $recurring, $interval): int {
            $id = Database::insert('savings_goals', [
                'uuid' => uuid(),
                'user_id' => $userId,
                'name' => $data['name'],
                'target_minor' => $target,
                'balance_minor' => 0,
                'currency' => $data['currency'],
                'deadline' => $data['deadline'] ?? null,
                'recurring_amount_minor' => $recurring,
                'recurring_interval' => $interval,
                'auto_debit' => !empty($data['auto_debit']) ? 1 : 0,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($recurring > 0) {
                Database::insert('savings_schedules', [
                    'goal_id' => $id,
                    'next_run_at' => $this->nextRun($interval),
                    'interval' => $interval,
                    'amount_minor' => $recurring,
                    'active' => !empty($data['auto_debit']) ? 1 : 0,
                    'created_at' => now(),
                ]);
            }
            return $id;
        });

        if ((int) ($data['initial_minor'] ?? 0) > 0) {
            $this->contribute($userId, $goalId, (int) $data['initial_minor'], 'wallet');
        }

        return ['ok' => true, 'message' => 'Savings goal created.', 'id' => $goalId];
    }

    public function contribute(int $userId, int $goalId, int $amountMinor, string $source = 'wallet'): array
    {
        $goal = $this->goal($userId, $goalId);
        if ($goal === null || $goal['status'] !== 'active') {
            return ['ok' => false, 'message' => 'That savings goal is not active.'];
        }
        if ($amountMinor <= 0) {
            return ['ok' => false, 'message' => 'Enter an amount greater than zero.'];
        }

        $reference = $this->ledger->reference('SAV');
        try {
            $result = $this->wallet->savingsContribution($userId, $goalId, $amountMinor, $reference, 'savings:' . $reference);
        } catch (InsufficientFundsException) {
            return ['ok' => false, 'message' => 'Your available wallet balance is too low for this contribution.'];
        }

        Database::transaction(function () use ($goal, $userId, $amountMinor, $source, $result, $goalId): void {
            Database::insert('savings_contributions', [
                'goal_id' => $goalId,
                'user_id' => $userId,
                'amount_minor' => $amountMinor,
                'source' => $source,
                'ledger_transaction_id' => $result['transaction_id'],
                'created_at' => now(),
            ]);
            Database::execute(
                'UPDATE savings_goals SET balance_minor = balance_minor + :amount, updated_at = :now WHERE id = :id',
                ['amount' => $amountMinor, 'now' => now(), 'id' => $goalId]
            );
        });

        $fresh = $this->goal($userId, $goalId);
        if ($fresh !== null && (int) $fresh['balance_minor'] >= (int) $fresh['target_minor']) {
            Database::update('savings_goals', ['status' => 'completed', 'updated_at' => now()], 'id = :id', ['id' => $goalId]);
            $this->notifications->notify(
                $userId,
                'savings.goal_reached',
                'Savings goal reached',
                'You reached your target for "' . $goal['name'] . '".',
                ['goal' => $goal['uuid']],
                true
            );
        }

        return ['ok' => true, 'message' => 'Contribution added to "' . $goal['name'] . '".'];
    }

    /** Return the remaining balance to the wallet and close the goal. */
    public function close(int $userId, int $goalId): array
    {
        $goal = $this->goal($userId, $goalId);
        if ($goal === null) {
            return ['ok' => false, 'message' => 'Savings goal not found.'];
        }
        $balance = (int) $goal['balance_minor'];

        Database::transaction(function () use ($userId, $goalId, $goal, $balance): void {
            if ($balance > 0) {
                $reference = $this->ledger->reference('SAVR');
                $this->wallet->savingsRelease(
                    $userId,
                    $goalId,
                    $balance,
                    $reference,
                    'savings:release:' . $goal['uuid'],
                    'Savings goal closed: ' . $goal['name']
                );
                Database::insert('savings_contributions', [
                    'goal_id' => $goalId,
                    'user_id' => $userId,
                    'amount_minor' => -$balance,
                    'source' => 'release',
                    'ledger_transaction_id' => null,
                    'note' => 'Balance returned to wallet',
                    'created_at' => now(),
                ]);
            }
            Database::update('savings_goals', [
                'status' => 'closed',
                'balance_minor' => 0,
                'updated_at' => now(),
            ], 'id = :id', ['id' => $goalId]);
            Database::execute('UPDATE savings_schedules SET active = 0 WHERE goal_id = :id', ['id' => $goalId]);
        });

        return [
            'ok' => true,
            'message' => $balance > 0
                ? money($balance) . ' was returned to your wallet.'
                : 'Savings goal closed.',
        ];
    }

    /** @return array{processed:int,credited:int,skipped:int} */
    public function runDueSchedules(): array
    {
        $processed = 0;
        $credited = 0;
        $skipped = 0;
        $due = Database::all(
            "SELECT s.*, g.user_id, g.name, g.status AS goal_status, g.uuid AS goal_uuid
             FROM savings_schedules s
             JOIN savings_goals g ON g.id = s.goal_id
             WHERE s.active = 1 AND s.next_run_at IS NOT NULL AND s.next_run_at <= :now AND g.status = 'active'",
            ['now' => now()]
        );

        foreach ($due as $schedule) {
            $processed++;
            $goalId = (int) $schedule['goal_id'];
            $userId = (int) $schedule['user_id'];
            try {
                $result = $this->contribute($userId, $goalId, (int) $schedule['amount_minor'], 'schedule');
                if ($result['ok']) {
                    $credited++;
                } else {
                    $skipped++;
                    $this->notifications->notify(
                        $userId,
                        'savings.contribution_failed',
                        'Savings contribution skipped',
                        $result['message'] . ' Goal: ' . $schedule['name'] . '.',
                        ['goal' => $schedule['goal_uuid']],
                        true
                    );
                }
            } catch (\Throwable $e) {
                $skipped++;
                Logger::error('savings', 'Scheduled contribution failed', ['goal' => $goalId, 'exception' => $e->getMessage()]);
            }
            Database::update('savings_schedules', [
                'last_run_at' => now(),
                'next_run_at' => $this->nextRun((string) $schedule['interval']),
            ], 'id = :id', ['id' => $schedule['id']]);
        }

        return ['processed' => $processed, 'credited' => $credited, 'skipped' => $skipped];
    }

    public function totalSaved(int $userId): int
    {
        return (int) Database::scalar(
            "SELECT COALESCE(SUM(balance_minor), 0) FROM savings_goals WHERE user_id = :id AND status IN ('active','completed')",
            ['id' => $userId]
        );
    }

    /** @return array<int,array<string,mixed>> */
    public function contributions(int $userId, int $limit = 50): array
    {
        return Database::all(
            'SELECT c.*, g.name AS goal_name FROM savings_contributions c
             JOIN savings_goals g ON g.id = c.goal_id
             WHERE c.user_id = :id ORDER BY c.id DESC LIMIT ' . max(1, min(200, $limit)),
            ['id' => $userId]
        );
    }

    private function nextRun(string $interval): string
    {
        return date('Y-m-d H:i:s', strtotime($interval === 'weekly' ? '+1 week' : '+1 month'));
    }
}
