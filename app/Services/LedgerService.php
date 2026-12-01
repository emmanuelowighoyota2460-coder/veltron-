<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use RuntimeException;

/**
 * Double-entry ledger.
 *
 * Every financial movement is recorded as a balanced transaction: total debits
 * must equal total credits. Wallet balances are cached on the wallets table for
 * fast reads but are always derived from these entries.
 */
final class LedgerService
{
    /** @var array<string,int> */
    private array $accountCache = [];

    /**
     * @param array<int,array{account:string,direction:string,amount:int,name?:string,type?:string}> $entries
     * @return array{id:int,reference:string,duplicate:bool}
     */
    public function record(
        string $reference,
        string $type,
        string $description,
        ?int $userId,
        array $entries,
        ?string $idempotencyKey = null,
        ?int $actorId = null
    ): array {
        if ($entries === []) {
            throw new RuntimeException('A ledger transaction requires at least two entries.');
        }

        $debits = 0;
        $credits = 0;
        foreach ($entries as $entry) {
            $amount = (int) $entry['amount'];
            if ($amount <= 0) {
                throw new RuntimeException('Ledger entry amounts must be positive.');
            }
            if (!in_array($entry['direction'], ['debit', 'credit'], true)) {
                throw new RuntimeException('Invalid ledger direction.');
            }
            $entry['direction'] === 'debit' ? $debits += $amount : $credits += $amount;
        }
        if ($debits !== $credits) {
            throw new RuntimeException(sprintf('Unbalanced ledger transaction (%d debit vs %d credit).', $debits, $credits));
        }

        $existing = null;
        if ($idempotencyKey !== null) {
            $existing = Database::first('SELECT id FROM ledger_transactions WHERE idempotency_key = :key', ['key' => $idempotencyKey]);
        }
        if ($existing === null) {
            $existing = Database::first('SELECT id FROM ledger_transactions WHERE reference = :reference', ['reference' => $reference]);
        }
        if ($existing !== null) {
            return ['id' => (int) $existing['id'], 'reference' => $reference, 'duplicate' => true];
        }

        $currency = (string) Config::get('app.currency', 'USD');
        $transactionId = Database::insert('ledger_transactions', [
            'uuid' => uuid(),
            'reference' => $reference,
            'user_id' => $userId,
            'type' => $type,
            'description' => $description,
            'amount_minor' => $debits,
            'currency' => $currency,
            'status' => 'posted',
            'idempotency_key' => $idempotencyKey,
            'created_by' => $actorId,
            'created_at' => now(),
        ]);

        foreach ($entries as $entry) {
            $accountId = $this->accountId($entry, $userId);
            Database::insert('ledger_entries', [
                'transaction_id' => $transactionId,
                'account_id' => $accountId,
                'direction' => $entry['direction'],
                'amount_minor' => (int) $entry['amount'],
                'currency' => $currency,
                'created_at' => now(),
            ]);
        }

        return ['id' => $transactionId, 'reference' => $reference, 'duplicate' => false];
    }

    /**
     * Resolve an account by code, creating per-user accounts on demand.
     */
    public function accountId(array $entry, ?int $userId = null): int
    {
        $code = (string) $entry['account'];
        if (isset($this->accountCache[$code])) {
            return $this->accountCache[$code];
        }
        $existing = Database::first('SELECT id FROM ledger_accounts WHERE code = :code', ['code' => $code]);
        if ($existing !== null) {
            return $this->accountCache[$code] = (int) $existing['id'];
        }
        $accountUser = $userId;
        if (preg_match('/^(wallet|pending|savings):(\d+)(?::\d+)?$/', $code, $matches)) {
            $accountUser = (int) $matches[2];
        }
        return $this->accountCache[$code] = Database::insert('ledger_accounts', [
            'code' => $code,
            'name' => (string) ($entry['name'] ?? ucfirst(str_replace([':', '-'], [' — ', ' '], $code))),
            'type' => (string) ($entry['type'] ?? 'liability'),
            'user_id' => $accountUser,
            'currency' => (string) Config::get('app.currency', 'USD'),
            'created_at' => now(),
        ]);
    }

    /** Signed balance for an account: positive means the account holds value in its normal direction. */
    public function balanceOf(string $code): int
    {
        $row = Database::first(
            "SELECT a.type,
                    COALESCE(SUM(CASE WHEN e.direction = 'debit' THEN e.amount_minor ELSE 0 END), 0) AS debits,
                    COALESCE(SUM(CASE WHEN e.direction = 'credit' THEN e.amount_minor ELSE 0 END), 0) AS credits
             FROM ledger_accounts a
             LEFT JOIN ledger_entries e ON e.account_id = a.id
             WHERE a.code = :code
             GROUP BY a.id, a.type",
            ['code' => $code]
        );
        if ($row === null) {
            return 0;
        }
        $debits = (int) $row['debits'];
        $credits = (int) $row['credits'];
        return in_array($row['type'], ['asset', 'expense'], true) ? $debits - $credits : $credits - $debits;
    }

    /**
     * Recompute every wallet from the ledger and compare with cached balances.
     *
     * @return array{ok:bool,issues:array<int,string>}
     */
    public function verifyBalances(): array
    {
        $issues = [];
        foreach (Database::all('SELECT * FROM wallets') as $wallet) {
            $userId = (int) $wallet['user_id'];
            $expected = $this->balanceOf('wallet:' . $userId);
            if ($expected !== (int) $wallet['balance_minor']) {
                $issues[] = sprintf(
                    'Wallet %d: cached %d, ledger %d',
                    $userId,
                    (int) $wallet['balance_minor'],
                    $expected
                );
            }
            $pending = $this->balanceOf('pending:' . $userId);
            if ($pending !== (int) $wallet['pending_minor']) {
                $issues[] = sprintf(
                    'Wallet %d pending: cached %d, ledger %d',
                    $userId,
                    (int) $wallet['pending_minor'],
                    $pending
                );
            }
        }

        // Every transaction must balance.
        $unbalanced = Database::all(
            "SELECT t.id, t.reference
             FROM ledger_transactions t
             JOIN ledger_entries e ON e.transaction_id = t.id
             GROUP BY t.id, t.reference
             HAVING SUM(CASE WHEN e.direction = 'debit' THEN e.amount_minor ELSE -e.amount_minor END) <> 0"
        );
        foreach ($unbalanced as $row) {
            $issues[] = 'Unbalanced transaction: ' . $row['reference'];
        }

        if ($issues !== []) {
            Logger::error('ledger', 'Ledger verification failed', ['issues' => $issues]);
        }

        return ['ok' => $issues === [], 'issues' => $issues];
    }

    public function reference(string $prefix): string
    {
        return strtoupper($prefix) . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4)));
    }
}
