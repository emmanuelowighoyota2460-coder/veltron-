<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\AnalyticsService;
use App\Services\MarketDataService;
use App\Services\NotificationService;
use App\Services\PortfolioService;
use App\Services\SavingsService;
use App\Services\SubscriptionService;
use App\Services\WalletService;

final class DashboardController extends Controller
{
    public function __construct(
        Request $request,
        private readonly WalletService $wallet,
        private readonly AnalyticsService $analytics,
        private readonly PortfolioService $portfolio,
        private readonly SavingsService $savings,
        private readonly SubscriptionService $subscriptions,
        private readonly NotificationService $notifications,
        private readonly MarketDataService $market
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $wallet = $this->wallet->walletFor($userId);

        $from = date('Y-m-d', strtotime('-30 days'));
        $to = date('Y-m-d');
        $overview = $this->analytics->userOverview($userId, $from, $to);

        $orderCounts = ['pending' => 0, 'processing' => 0, 'completed' => 0, 'failed' => 0];
        foreach (Database::all('SELECT status, COUNT(*) AS count FROM orders WHERE user_id = :id GROUP BY status', ['id' => $userId]) as $row) {
            $orderCounts[(string) $row['status']] = (int) $row['count'];
        }

        $recentTransactions = Database::all(
            'SELECT * FROM ledger_transactions WHERE user_id = :id ORDER BY id DESC LIMIT 6',
            ['id' => $userId]
        );
        $recentOrders = Database::all(
            'SELECT * FROM orders WHERE user_id = :id ORDER BY id DESC LIMIT 5',
            ['id' => $userId]
        );

        try {
            $market = $this->market->markets(5);
        } catch (\Throwable) {
            $market = ['ok' => false, 'data' => [], 'message' => 'Market data temporarily unavailable.'];
        }

        $chart = [];
        foreach ($overview['monthly'] as $month => $types) {
            $chart[] = [
                'month' => date('M', strtotime($month . '-01')),
                'spend' => (int) (($types['order.hold'] ?? 0) / 100),
                'deposits' => (int) (($types['deposit.confirmed'] ?? 0) / 100),
            ];
        }

        return $this->view('dashboard/index', [
            'pageTitle' => 'Dashboard',
            'user' => $user,
            'wallet' => $wallet,
            'overview' => $overview,
            'orderCounts' => $orderCounts,
            'recentTransactions' => $recentTransactions,
            'recentOrders' => $recentOrders,
            'portfolio' => $this->portfolio->totalValue($userId),
            'savingsTotal' => $this->savings->totalSaved($userId),
            'subscription' => $this->subscriptions->current($userId),
            'notifications' => $this->notifications->recent($userId, 6),
            'unread' => $this->notifications->unreadCount($userId),
            'market' => $market,
            'chart' => $chart,
            'marketAttribution' => (string) settings('market_attribution', 'Market data is informational only.'),
        ], 'dashboard');
    }
}
