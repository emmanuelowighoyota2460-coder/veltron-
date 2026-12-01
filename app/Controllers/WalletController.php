<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\ExportService;
use App\Services\PaymentService;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\SettingsService;
use App\Services\WalletService;

final class WalletController extends Controller
{
    public function __construct(
        Request $request,
        private readonly WalletService $wallet,
        private readonly PaymentService $payments,
        private readonly PaymentGatewayManager $gateways,
        private readonly SettingsService $settings,
        private readonly ExportService $exports
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $wallet = $this->wallet->walletFor($userId);

        $deposits = Database::all('SELECT * FROM deposits WHERE user_id = :id ORDER BY id DESC LIMIT 8', ['id' => $userId]);
        $withdrawals = Database::all('SELECT * FROM withdrawals WHERE user_id = :id ORDER BY id DESC LIMIT 5', ['id' => $userId]);
        $transactions = $this->walletTransactions($userId, null, null, 8);

        $totals = [
            'deposits' => (int) Database::scalar("SELECT COALESCE(SUM(amount_minor),0) FROM deposits WHERE user_id = :id AND status = 'confirmed'", ['id' => $userId]),
            'spend' => (int) Database::scalar("SELECT COALESCE(SUM(amount_minor),0) FROM orders WHERE user_id = :id AND status IN ('completed','processing')", ['id' => $userId]),
            'refunds' => (int) Database::scalar('SELECT COALESCE(SUM(amount_minor),0) FROM refunds WHERE user_id = :id', ['id' => $userId]),
        ];

        return $this->view('dashboard/wallet', [
            'pageTitle' => 'My Wallet',
            'user' => $user,
            'wallet' => $wallet,
            'deposits' => $deposits,
            'withdrawals' => $withdrawals,
            'transactions' => $transactions,
            'totals' => $totals,
            'depositsEnabled' => $this->settings->get('deposits_enabled', '0') === '1' && $this->gateways->depositsEnabled(),
            'withdrawalsEnabled' => $this->settings->get('withdrawals_enabled', '0') === '1',
        ], 'dashboard');
    }

    public function addFunds(): Response
    {
        $user = $this->requireUser();
        $reference = (string) $this->request->query('reference', '');

        $pendingDeposit = $reference !== ''
            ? Database::first('SELECT * FROM deposits WHERE reference = :ref AND user_id = :id', ['ref' => $reference, 'id' => $user['id']])
            : null;

        return $this->view('dashboard/add-funds', [
            'pageTitle' => 'Add Funds',
            'user' => $user,
            'wallet' => $this->wallet->walletFor((int) $user['id']),
            'gateways' => $this->gateways->available(),
            'depositsEnabled' => $this->gateways->depositsEnabled() && $this->settings->get('deposits_enabled', '0') === '1',
            'minimum' => (int) $this->settings->get('min_deposit_minor', '1000'),
            'maximum' => (int) $this->settings->get('max_deposit_minor', '1000000'),
            'pendingDeposit' => $pendingDeposit,
            'recent' => Database::all('SELECT * FROM deposits WHERE user_id = :id ORDER BY id DESC LIMIT 6', ['id' => $user['id']]),
        ], 'dashboard');
    }

    public function storeDeposit(): Response
    {
        $user = $this->requireUser();
        if (empty($user['email_verified_at']) && Config::get('app.registration.require_email_verification', true)) {
            Session::flash('danger', 'Verify your email address before adding funds.');
            return $this->redirect('/verify-email');
        }
        $limit = RateLimiter::hit('deposit:' . $user['id'], 6, 10);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many deposit attempts. Please wait a few minutes.');
            return $this->back('/add-funds');
        }

        try {
            $data = $this->validate([
                'amount' => 'required|amount|max:1000000',
                'gateway' => 'required|max:40',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $amount = to_minor($data['amount']);
        $result = $this->payments->initiate($user, $amount, (string) $data['gateway']);

        if (!$result['ok']) {
            Session::flash('danger', $result['message']);
            return $this->back('/add-funds');
        }

        if (!empty($result['checkout_url'])) {
            return Response::redirect((string) $result['checkout_url']);
        }

        Session::flash('info', $result['message']);
        if (!empty($result['instructions'])) {
            Session::flash('info', 'Reference: ' . $result['reference'] . ' — ' . $result['instructions']);
        }
        return $this->redirect('/add-funds?reference=' . urlencode((string) $result['reference']));
    }

    public function gatewayReturn(): Response
    {
        $user = $this->requireUser();
        $reference = (string) $this->request->query('reference', '');
        if ($reference === '') {
            Session::flash('danger', 'Missing payment reference.');
            return $this->redirect('/add-funds');
        }
        $deposit = Database::first('SELECT * FROM deposits WHERE reference = :ref AND user_id = :id', ['ref' => $reference, 'id' => $user['id']]);
        if ($deposit === null) {
            Session::flash('danger', 'We could not find that deposit.');
            return $this->redirect('/add-funds');
        }

        $result = $this->payments->verifyAndConfirm((string) $deposit['gateway'], $reference);
        Session::flash($result['ok'] ? 'success' : 'warning', $result['message']);
        return $this->redirect('/add-funds?reference=' . urlencode($reference));
    }

    public function transactions(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $from = $this->validDate((string) $this->request->query('from', ''), date('Y-m-d', strtotime('-90 days')));
        $to = $this->validDate((string) $this->request->query('to', ''), date('Y-m-d'));
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;

        $count = (int) Database::scalar(
            "SELECT COUNT(*) FROM ledger_transactions t
             JOIN ledger_entries e ON e.transaction_id = t.id
             JOIN ledger_accounts a ON a.id = e.account_id
             WHERE a.code = :code AND t.created_at BETWEEN :from AND :to",
            ['code' => 'wallet:' . $userId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
        );

        $transactions = Database::all(
            "SELECT t.*, e.direction, e.amount_minor AS wallet_amount
             FROM ledger_transactions t
             JOIN ledger_entries e ON e.transaction_id = t.id
             JOIN ledger_accounts a ON a.id = e.account_id
             WHERE a.code = :code AND t.created_at BETWEEN :from AND :to
             ORDER BY t.id DESC LIMIT " . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            ['code' => 'wallet:' . $userId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
        );

        return $this->view('dashboard/transactions', [
            'pageTitle' => 'Transactions',
            'user' => $user,
            'wallet' => $this->wallet->walletFor($userId),
            'transactions' => $transactions,
            'from' => $from,
            'to' => $to,
            'page' => $page,
            'pages' => max(1, (int) ceil($count / $perPage)),
            'total' => $count,
        ], 'dashboard');
    }

    public function exportTransactions(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $from = $this->validDate((string) $this->request->query('from', ''), date('Y-m-d', strtotime('-90 days')));
        $to = $this->validDate((string) $this->request->query('to', ''), date('Y-m-d'));
        $format = (string) $this->request->query('format', 'csv');

        $rows = $this->walletTransactions($userId, $from, $to, 5000);
        $export = [];
        foreach ($rows as $row) {
            $export[] = [
                'date' => $row['created_at'],
                'reference' => $row['reference'],
                'type' => $row['type'],
                'description' => $row['description'],
                'direction' => $row['direction'],
                'amount' => money_plain($row['wallet_amount']),
                'currency' => $row['currency'],
                'status' => $row['status'],
            ];
        }

        if ($format === 'pdf') {
            $statement = $this->exports->statement($user, $rows, $this->statementTotals($userId, $from, $to), $from, $to);
            return Response::download($statement['filename'], $statement['content'], 'application/pdf');
        }

        $csv = $this->exports->csv(
            ['date', 'reference', 'type', 'description', 'direction', 'amount', 'currency', 'status'],
            $export,
            'veltron-transactions-' . $from . '-to-' . $to . '.csv'
        );
        return Response::download($csv['filename'], $csv['content']);
    }

    public function downloadStatement(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $from = $this->validDate((string) $this->request->query('from', ''), date('Y-m-01'));
        $to = $this->validDate((string) $this->request->query('to', ''), date('Y-m-d'));
        $rows = $this->walletTransactions($userId, $from, $to, 5000);
        $statement = $this->exports->statement($user, $rows, $this->statementTotals($userId, $from, $to), $from, $to);
        return Response::download($statement['filename'], $statement['content'], 'application/pdf');
    }

    public function withdraw(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        return $this->view('dashboard/withdraw', [
            'pageTitle' => 'Withdraw',
            'user' => $user,
            'wallet' => $this->wallet->walletFor($userId),
            'enabled' => $this->settings->get('withdrawals_enabled', '0') === '1',
            'minimum' => (int) $this->settings->get('min_withdrawal_minor', '2000'),
            'fee' => (int) $this->settings->get('withdrawal_fee_minor', '0'),
            'requests' => Database::all('SELECT * FROM withdrawals WHERE user_id = :id ORDER BY id DESC LIMIT 20', ['id' => $userId]),
        ], 'dashboard');
    }

    public function requestWithdrawal(): Response
    {
        $user = $this->requireUser();
        if ($this->settings->get('withdrawals_enabled', '0') !== '1') {
            Session::flash('danger', 'Withdrawals are not enabled on this platform yet.');
            return $this->redirect('/wallet');
        }
        if (empty($user['email_verified_at'])) {
            Session::flash('danger', 'Verify your email before requesting a withdrawal.');
            return $this->redirect('/verify-email');
        }
        $limit = RateLimiter::hit('withdraw:' . $user['id'], 4, 30);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many withdrawal requests. Please try again later.');
            return $this->redirect('/withdraw');
        }

        try {
            $data = $this->validate([
                'amount' => 'required|amount|max:1000000',
                'destination' => 'required|min:6|max:255',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $amount = to_minor($data['amount']);
        $minimum = (int) $this->settings->get('min_withdrawal_minor', '2000');
        if ($amount < $minimum) {
            Session::flash('danger', 'The minimum withdrawal is ' . money($minimum) . '.');
            return $this->redirect('/withdraw');
        }

        try {
            $result = $this->wallet->requestWithdrawal((int) $user['id'], $amount, (string) $data['destination']);
            Session::flash('success', 'Withdrawal request ' . $result['reference'] . ' submitted for review.');
        } catch (\App\Services\InsufficientFundsException) {
            Session::flash('danger', 'Your available balance is too low for that withdrawal.');
        }
        return $this->redirect('/withdraw');
    }

    /** @return array<int,array<string,mixed>> */
    private function walletTransactions(int $userId, ?string $from, ?string $to, int $limit): array
    {
        $sql = "SELECT t.*, e.direction, e.amount_minor AS wallet_amount
                FROM ledger_transactions t
                JOIN ledger_entries e ON e.transaction_id = t.id
                JOIN ledger_accounts a ON a.id = e.account_id
                WHERE a.code = :code";
        $params = ['code' => 'wallet:' . $userId];
        if ($from !== null && $to !== null) {
            $sql .= ' AND t.created_at BETWEEN :from AND :to';
            $params['from'] = $from . ' 00:00:00';
            $params['to'] = $to . ' 23:59:59';
        }
        $sql .= ' ORDER BY t.id DESC LIMIT ' . max(1, min(5000, $limit));
        return Database::all($sql, $params);
    }

    /** @return array{opening_minor:int,credits_minor:int,debits_minor:int,closing_minor:int} */
    private function statementTotals(int $userId, string $from, string $to): array
    {
        $budget = Database::first(
            'SELECT
                COALESCE(SUM(CASE WHEN e.direction = \'credit\' THEN e.amount_minor ELSE 0 END), 0) AS credits,
                COALESCE(SUM(CASE WHEN e.direction = \'debit\' THEN e.amount_minor ELSE 0 END), 0) AS debits
             FROM ledger_transactions t
             JOIN ledger_entries e ON e.transaction_id = t.id
             JOIN ledger_accounts a ON a.id = e.account_id
             WHERE a.code = :code AND t.created_at BETWEEN :from AND :to',
            ['code' => 'wallet:' . $userId, 'from' => $from . ' 00:00:00', 'to' => $to . ' 23:59:59']
        );
        $credits = (int) ($budget['credits'] ?? 0);
        $debits = (int) ($budget['debits'] ?? 0);
        $closing = (int) Database::scalar('SELECT balance_minor FROM wallets WHERE user_id = :id', ['id' => $userId]);

        return [
            'opening_minor' => $closing - $credits + $debits,
            'credits_minor' => $credits,
            'debits_minor' => $debits,
            'closing_minor' => $closing,
        ];
    }

    private function validDate(string $value, string $fallback): string
    {
        $timestamp = strtotime($value);
        return $timestamp === false ? $fallback : date('Y-m-d', $timestamp);
    }
}
