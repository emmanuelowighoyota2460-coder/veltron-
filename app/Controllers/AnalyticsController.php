<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Services\AnalyticsService;
use App\Services\ExportService;
use App\Services\SubscriptionService;
use App\Services\WalletService;

final class AnalyticsController extends Controller
{
    public function __construct(
        Request $request,
        private readonly AnalyticsService $analytics,
        private readonly SubscriptionService $subscriptions,
        private readonly WalletService $wallet,
        private readonly ExportService $exports
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $from = $this->date((string) $this->request->query('from', ''), date('Y-m-d', strtotime('-90 days')));
        $to = $this->date((string) $this->request->query('to', ''), date('Y-m-d'));
        $overview = $this->analytics->userOverview($userId, $from, $to);

        $chart = [];
        foreach ($overview['monthly'] as $month => $types) {
            $chart[] = [
                'month' => date('M Y', strtotime($month . '-01')),
                'spend' => (int) (($types['order.hold'] ?? 0) / 100),
                'deposits' => (int) (($types['deposit.confirmed'] ?? 0) / 100),
            ];
        }

        return $this->view('dashboard/analytics', [
            'pageTitle' => 'Analytics',
            'user' => $user,
            'overview' => $overview,
            'chart' => $chart,
            'from' => $from,
            'to' => $to,
            'wallet' => $this->wallet->walletFor($userId),
            'advanced' => $this->subscriptions->hasFeature($userId, 'analytics.advanced'),
        ], 'dashboard');
    }

    public function export(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $from = $this->date((string) $this->request->query('from', ''), date('Y-m-d', strtotime('-90 days')));
        $to = $this->date((string) $this->request->query('to', ''), date('Y-m-d'));
        $format = (string) $this->request->query('format', 'csv');
        $overview = $this->analytics->userOverview($userId, $from, $to);

        $rows = [];
        foreach ($overview['by_service'] as $service) {
            $rows[] = [
                'service' => $service['service_name'],
                'orders' => $service['count'],
                'amount' => money_plain($service['amount']),
            ];
        }

        if ($format === 'pdf') {
            $report = $this->exports->report('Spending report', array_map(static fn (array $row): array => [
                'text' => sprintf('%-34s  %4d orders  %12s', $row['service'], $row['orders'], $row['amount']),
            ], $rows), [
                'Period' => $from . ' to ' . $to,
                'Total spend' => money((int) $overview['spend_minor']),
                'Deposits' => money((int) $overview['deposits_minor']),
                'Refunds' => money((int) $overview['refunds_minor']),
                'Orders' => (string) $overview['orders_total'],
            ]);
            return Response::download($report['filename'], $report['content'], 'application/pdf');
        }

        $csv = $this->exports->csv(['service', 'orders', 'amount'], $rows, 'veltron-spending-' . $from . '-to-' . $to . '.csv');
        return Response::download($csv['filename'], $csv['content']);
    }

    private function date(string $value, string $fallback): string
    {
        $timestamp = strtotime($value);
        return $timestamp === false ? $fallback : date('Y-m-d', $timestamp);
    }
}
