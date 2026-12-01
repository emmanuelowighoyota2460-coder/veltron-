<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

final class AnalyticsService
{
    /**
     * @return array<string,mixed>
     */
    public function userOverview(int $userId, string $from, string $to): array
    {
        $params = ['id' => $userId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59'];

        $deposits = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM deposits
             WHERE user_id = :id AND status = 'confirmed' AND created_at BETWEEN :from AND :to",
            $params
        );
        $spend = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM orders
             WHERE user_id = :id AND status IN ('completed','processing') AND created_at BETWEEN :from AND :to",
            $params
        );
        $refunds = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM refunds
             WHERE user_id = :id AND created_at BETWEEN :from AND :to",
            $params
        );
        $orders = Database::all(
            'SELECT status, COUNT(*) AS count, COALESCE(SUM(amount_minor), 0) AS amount
             FROM orders WHERE user_id = :id AND created_at BETWEEN :from AND :to GROUP BY status',
            $params
        );
        $byService = Database::all(
            'SELECT service_name, COUNT(*) AS count, COALESCE(SUM(amount_minor), 0) AS amount
             FROM orders WHERE user_id = :id AND created_at BETWEEN :from AND :to
             GROUP BY service_name ORDER BY amount DESC LIMIT 8',
            $params
        );
        $monthly = Database::all(
            "SELECT substr(created_at, 1, 7) AS month, type, COALESCE(SUM(amount_minor), 0) AS amount
             FROM ledger_transactions
             WHERE user_id = :id AND created_at BETWEEN :from AND :to
             GROUP BY month, type ORDER BY month ASC",
            $params
        );
        $savings = (int) Database::scalar(
            'SELECT COALESCE(SUM(balance_minor), 0) FROM savings_goals WHERE user_id = :id',
            ['id' => $userId]
        );

        return [
            'from' => $from,
            'to' => $to,
            'deposits_minor' => $deposits,
            'spend_minor' => $spend,
            'refunds_minor' => $refunds,
            'net_minor' => $deposits - $spend + $refunds,
            'orders_total' => array_sum(array_map(static fn (array $row): int => (int) $row['count'], $orders)),
            'orders' => $orders,
            'by_service' => $byService,
            'monthly' => $this->groupMonthly($monthly),
            'savings_minor' => $savings,
        ];
    }

    /** @return array<string,mixed> */
    public function adminOverview(string $from, string $to): array
    {
        $params = ['from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59'];

        $revenue = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM ledger_transactions
             WHERE type = 'order.settled' AND created_at BETWEEN :from AND :to",
            $params
        );
        $providerCost = (int) Database::scalar(
            "SELECT COALESCE(SUM(provider_cost_minor), 0) FROM orders
             WHERE status = 'completed' AND created_at BETWEEN :from AND :to",
            $params
        );
        $deposits = (int) Database::scalar(
            "SELECT COALESCE(SUM(amount_minor), 0) FROM deposits WHERE status = 'confirmed' AND created_at BETWEEN :from AND :to",
            $params
        );
        $orders = Database::all(
            'SELECT status, COUNT(*) AS count, COALESCE(SUM(amount_minor), 0) AS amount
             FROM orders WHERE created_at BETWEEN :from AND :to GROUP BY status',
            $params
        );
        $newUsers = (int) Database::scalar(
            'SELECT COUNT(*) FROM users WHERE created_at BETWEEN :from AND :to',
            $params
        );
        $activeUsers = (int) Database::scalar(
            "SELECT COUNT(DISTINCT user_id) FROM user_sessions WHERE last_activity BETWEEN :from AND :to AND revoked_at IS NULL",
            $params
        );
        $topServices = Database::all(
            'SELECT service_name, COUNT(*) AS count, COALESCE(SUM(amount_minor), 0) AS amount
             FROM orders WHERE created_at BETWEEN :from AND :to
             GROUP BY service_name ORDER BY amount DESC LIMIT 8',
            $params
        );
        $monthly = Database::all(
            "SELECT substr(created_at, 1, 7) AS month, type, COALESCE(SUM(amount_minor), 0) AS amount
             FROM ledger_transactions WHERE created_at BETWEEN :from AND :to
             GROUP BY month, type ORDER BY month ASC",
            $params
        );
        $subscriptions = Database::all(
            "SELECT p.name, COUNT(s.id) AS count FROM subscriptions s
             JOIN subscription_plans p ON p.id = s.plan_id
             WHERE s.status IN ('active','trialing') GROUP BY p.id, p.name"
        );
        $orderCount = array_sum(array_map(static fn (array $row): int => (int) $row['count'], $orders));

        return [
            'from' => $from,
            'to' => $to,
            'revenue_minor' => $revenue,
            'provider_cost_minor' => $providerCost,
            'margin_minor' => $revenue - $providerCost,
            'deposits_minor' => $deposits,
            'orders_total' => $orderCount,
            'average_order_minor' => $orderCount > 0 ? (int) round($revenue / $orderCount) : 0,
            'orders' => $orders,
            'new_users' => $newUsers,
            'active_users' => $activeUsers,
            'top_services' => $topServices,
            'monthly' => $this->groupMonthly($monthly),
            'subscriptions' => $subscriptions,
        ];
    }

    /**
     * @param array<int,array<string,mixed>> $rows
     * @return array<string,array<string,int>>
     */
    private function groupMonthly(array $rows): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $month = (string) $row['month'];
            $grouped[$month] ??= [];
            $grouped[$month][(string) $row['type']] = (int) $row['amount'];
        }
        return $grouped;
    }

    /** @return array<int,array<string,mixed>> */
    public function monthlyRevenueSeries(int $months = 6): array
    {
        $start = date('Y-m-01', strtotime('-' . ($months - 1) . ' months'));
        $rows = Database::all(
            "SELECT substr(created_at, 1, 7) AS month,
                    COALESCE(SUM(CASE WHEN type = 'order.settled' THEN amount_minor ELSE 0 END), 0) AS revenue,
                    COUNT(*) AS transactions
             FROM ledger_transactions
             WHERE created_at >= :start
             GROUP BY month ORDER BY month ASC",
            ['start' => $start . ' 00:00:00']
        );
        $series = [];
        for ($i = 0; $i < $months; $i++) {
            $month = date('Y-m', strtotime($start . ' +' . $i . ' months'));
            $series[$month] = ['month' => $month, 'revenue' => 0, 'transactions' => 0];
        }
        foreach ($rows as $row) {
            if (isset($series[$row['month']])) {
                $series[$row['month']]['revenue'] = (int) $row['revenue'];
                $series[$row['month']]['transactions'] = (int) $row['transactions'];
            }
        }
        return array_values($series);
    }

    /** @return array<int,array<string,mixed>> */
    public function servicePopularity(int $limit = 10): array
    {
        return Database::all(
            'SELECT service_name, COUNT(*) AS orders, COALESCE(SUM(amount_minor), 0) AS revenue
             FROM orders GROUP BY service_name ORDER BY orders DESC LIMIT ' . max(1, min(50, $limit))
        );
    }

    /** @return array<string,int|float> */
    public function platformTotals(): array
    {
        return [
            'users' => (int) Database::scalar('SELECT COUNT(*) FROM users'),
            'active_users' => (int) Database::scalar("SELECT COUNT(*) FROM users WHERE status = 'active'"),
            'orders' => (int) Database::scalar('SELECT COUNT(*) FROM orders'),
            'completed_orders' => (int) Database::scalar("SELECT COUNT(*) FROM orders WHERE status = 'completed'"),
            'pending_orders' => (int) Database::scalar("SELECT COUNT(*) FROM orders WHERE status IN ('pending','processing')"),
            'revenue_minor' => (int) Database::scalar("SELECT COALESCE(SUM(amount_minor), 0) FROM ledger_transactions WHERE type = 'order.settled'"),
            'wallet_liability_minor' => (int) Database::scalar('SELECT COALESCE(SUM(balance_minor), 0) FROM wallets'),
            'deposits_pending' => (int) Database::scalar("SELECT COUNT(*) FROM deposits WHERE status = 'pending'"),
            'withdrawals_pending' => (int) Database::scalar("SELECT COUNT(*) FROM withdrawals WHERE status = 'requested'"),
            'open_tickets' => (int) Database::scalar("SELECT COUNT(*) FROM support_tickets WHERE status IN ('open','pending')"),
            'failed_webhooks' => (int) Database::scalar("SELECT COUNT(*) FROM webhook_events WHERE status = 'failed'"),
            'api_errors_24h' => (int) Database::scalar(
                "SELECT COUNT(*) FROM api_logs WHERE status_code >= 400 AND created_at >= :since",
                ['since' => date('Y-m-d H:i:s', time() - 86400)]
            ),
        ];
    }
}
