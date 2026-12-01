<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\ValidationException;
use App\Services\AnalyticsService;
use App\Services\AuditService;
use App\Services\CatalogService;
use App\Services\LedgerService;
use App\Services\NotificationService;
use App\Services\PaymentService;
use App\Services\ReferralService;
use App\Services\SettingsService;
use App\Services\SubscriptionService;
use App\Services\WalletService;

final class AdminController extends Controller
{
    public function __construct(
        Request $request,
        private readonly AnalyticsService $analytics,
        private readonly CatalogService $catalog,
        private readonly WalletService $wallet,
        private readonly PaymentService $payments,
        private readonly SubscriptionService $subscriptions,
        private readonly ReferralService $referrals,
        private readonly NotificationService $notifications,
        private readonly SettingsService $settings,
        private readonly LedgerService $ledger
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $totals = $this->analytics->platformTotals();
        $monthStart = date('Y-m-01');
        $today = date('Y-m-d');
        $overview = $this->analytics->adminOverview($monthStart, $today);

        return $this->view('admin/index', [
            'pageTitle' => 'Admin overview',
            'totals' => $totals,
            'overview' => $overview,
            'series' => $this->analytics->monthlyRevenueSeries(6),
            'api' => $this->catalog->summary(),
            'recentOrders' => Database::all(
                'SELECT o.*, u.name AS user_name FROM orders o JOIN users u ON u.id = o.user_id ORDER BY o.id DESC LIMIT 6'
            ),
            'recentUsers' => Database::all('SELECT id, name, email, status, created_at FROM users ORDER BY id DESC LIMIT 6'),
            'pendingDeposits' => (int) Database::scalar("SELECT COUNT(*) FROM deposits WHERE status = 'pending'"),
            'pendingWithdrawals' => (int) Database::scalar("SELECT COUNT(*) FROM withdrawals WHERE status = 'requested'"),
        ], 'admin');
    }

    public function users(): Response
    {
        $this->authorize('users.view');
        $search = trim((string) $this->request->query('q', ''));
        $status = (string) $this->request->query('status', '');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;

        $where = '1 = 1';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (u.name LIKE :q OR u.email LIKE :q2 OR u.referral_code LIKE :q3)';
            $params['q'] = '%' . $search . '%';
            $params['q2'] = '%' . $search . '%';
            $params['q3'] = '%' . $search . '%';
        }
        if (in_array($status, ['active', 'pending', 'suspended', 'closed'], true)) {
            $where .= ' AND u.status = :status';
            $params['status'] = $status;
        }

        $total = (int) Database::scalar('SELECT COUNT(*) FROM users u WHERE ' . $where, $params);
        $rows = Database::all(
            'SELECT u.*, w.balance_minor FROM users u LEFT JOIN wallets w ON w.user_id = u.id
             WHERE ' . $where . ' ORDER BY u.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Users',
            'listing' => [
                'title' => 'Customers',
                'subtitle' => number_format($total) . ' registered account(s)',
                'actions' => '',
                'filters' => [
                    ['name' => 'status', 'label' => 'Status', 'options' => ['' => 'All statuses', 'active' => 'Active', 'pending' => 'Pending', 'suspended' => 'Suspended', 'closed' => 'Closed']],
                ],
                'search' => ['name' => 'q', 'value' => $search, 'placeholder' => 'Search name, email or referral code'],
                'columns' => [
                    ['label' => 'Customer', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Role', 'render' => fn (array $r): string => '<span class="badge badge-muted">' . e(ucfirst($r['role'])) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                    ['label' => 'Wallet', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) ($r['balance_minor'] ?? 0))) . '</span>'],
                    ['label' => 'Joined', 'render' => fn (array $r): string => e(dt($r['created_at'], 'd M Y'))],
                    ['label' => '', 'render' => fn (array $r): string => '<a class="btn btn-sm btn-outline" href="' . e(url('/admin/users/' . $r['id'])) . '">Manage</a>'],
                ],
                'rows' => $rows,
                'empty' => 'No customers match those filters.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/users'),
            ],
        ], 'admin');
    }

    public function showUser(string $id): Response
    {
        $this->authorize('users.view');
        $user = Database::first('SELECT * FROM users WHERE id = :id', ['id' => (int) $id]);
        if ($user === null) {
            $this->abort(404, 'Customer not found.');
        }
        $wallet = $this->wallet->walletFor((int) $user['id']);
        $profile = Database::first('SELECT * FROM user_profiles WHERE user_id = :id', ['id' => $user['id']]);

        return $this->view('admin/user', [
            'pageTitle' => $user['name'],
            'customer' => $user,
            'wallet' => $wallet,
            'profile' => $profile ?? [],
            'orders' => Database::all('SELECT * FROM orders WHERE user_id = :id ORDER BY id DESC LIMIT 10', ['id' => $user['id']]),
            'transactions' => Database::all('SELECT * FROM ledger_transactions WHERE user_id = :id ORDER BY id DESC LIMIT 10', ['id' => $user['id']]),
            'sessions' => Database::all('SELECT * FROM user_sessions WHERE user_id = :id ORDER BY id DESC LIMIT 8', ['id' => $user['id']]),
            'referralCount' => (int) Database::scalar('SELECT COUNT(*) FROM referrals WHERE referrer_id = :id', ['id' => $user['id']]),
            'subscription' => $this->subscriptions->current((int) $user['id']),
        ], 'admin');
    }

    public function updateUserStatus(string $id): Response
    {
        $this->authorize('users.manage');
        $admin = $this->requireUser();
        if ((int) $id === (int) $admin['id']) {
            Session::flash('danger', 'You cannot change your own account status.');
            return $this->redirect('/admin/users/' . $id);
        }
        try {
            $data = $this->validate(['status' => 'required|in:active,pending,suspended,closed', 'note' => 'nullable|max:500']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $customer = Database::first('SELECT * FROM users WHERE id = :id', ['id' => (int) $id]);
        if ($customer === null) {
            $this->abort(404);
        }
        Database::update('users', ['status' => $data['status'], 'updated_at' => now()], 'id = :id', ['id' => $customer['id']]);
        if ($data['status'] !== 'active') {
            Database::execute('UPDATE user_sessions SET revoked_at = :now WHERE user_id = :id AND revoked_at IS NULL', ['now' => now(), 'id' => $customer['id']]);
        }

        $this->notifications->notify(
            (int) $customer['id'],
            'account.status',
            'Account status updated',
            'Your account status is now ' . $data['status'] . '. ' . ($data['note'] ?? ''),
            [],
            true
        );
        AuditService::log((int) $admin['id'], 'admin.user_status', 'user', (int) $customer['id'], ['status' => $data['status']]);
        Session::flash('success', 'Customer status updated.');
        return $this->redirect('/admin/users/' . $customer['id']);
    }

    public function updateKyc(string $id): Response
    {
        $this->authorize('users.verify');
        $admin = $this->requireUser();
        try {
            $data = $this->validate(['kyc_status' => 'required|in:none,pending,verified,rejected']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }
        Database::update('users', ['kyc_status' => $data['kyc_status'], 'updated_at' => now()], 'id = :id', ['id' => (int) $id]);
        $this->notifications->notify((int) $id, 'account.kyc', 'Verification updated', 'Your identity verification status is now ' . $data['kyc_status'] . '.', [], true);
        AuditService::log((int) $admin['id'], 'admin.kyc_status', 'user', (int) $id, ['kyc_status' => $data['kyc_status']]);
        Session::flash('success', 'Verification status updated.');
        return $this->redirect('/admin/users/' . (int) $id);
    }

    public function verification(): Response
    {
        $this->authorize('users.verify');
        $rows = Database::all("SELECT * FROM users WHERE kyc_status IN ('pending','none') ORDER BY id DESC LIMIT 100");
        return $this->view('admin/listing', [
            'pageTitle' => 'User verification',
            'listing' => [
                'title' => 'User verification',
                'subtitle' => 'Review identity submissions and set a verification status.',
                'actions' => '',
                'columns' => [
                    ['label' => 'Customer', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'KYC', 'render' => fn (array $r): string => status_badge((string) $r['kyc_status'])],
                    ['label' => 'Email verified', 'render' => fn (array $r): string => empty($r['email_verified_at']) ? status_badge('pending') : status_badge('verified')],
                    ['label' => 'Joined', 'render' => fn (array $r): string => e(dt($r['created_at'], 'd M Y'))],
                    ['label' => '', 'render' => fn (array $r): string => '<a class="btn btn-sm btn-outline" href="' . e(url('/admin/users/' . $r['id'])) . '">Review</a>'],
                ],
                'rows' => $rows,
                'empty' => 'No verification requests are waiting.',
                'pagination' => null,
            ],
        ], 'admin');
    }

    public function wallets(): Response
    {
        $this->authorize('wallets.view');
        $search = trim((string) $this->request->query('q', ''));
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;
        $where = '1 = 1';
        $params = [];
        if ($search !== '') {
            $where .= ' AND (u.name LIKE :q OR u.email LIKE :q2)';
            $params = ['q' => '%' . $search . '%', 'q2' => '%' . $search . '%'];
        }
        $total = (int) Database::scalar('SELECT COUNT(*) FROM wallets w JOIN users u ON u.id = w.user_id WHERE ' . $where, $params);
        $rows = Database::all(
            'SELECT w.*, u.name, u.email FROM wallets w JOIN users u ON u.id = w.user_id
             WHERE ' . $where . ' ORDER BY w.balance_minor DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Wallets',
            'listing' => [
                'title' => 'Customer wallets',
                'subtitle' => 'Total customer liability: ' . money((int) Database::scalar('SELECT COALESCE(SUM(balance_minor),0) FROM wallets')),
                'actions' => '',
                'search' => ['name' => 'q', 'value' => $search, 'placeholder' => 'Search customer'],
                'columns' => [
                    ['label' => 'Customer', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Balance', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['balance_minor'])) . '</span>'],
                    ['label' => 'Available', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['available_minor'])) . '</span>'],
                    ['label' => 'Pending', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['pending_minor'])) . '</span>'],
                    ['label' => '', 'render' => fn (array $r): string => '<a class="btn btn-sm btn-outline" href="' . e(url('/admin/users/' . $r['user_id'])) . '">Ledger</a>'],
                ],
                'rows' => $rows,
                'empty' => 'No wallets found.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/wallets'),
            ],
        ], 'admin');
    }

    public function adjustWallet(string $id): Response
    {
        $this->authorize('wallets.manage');
        $admin = $this->requireUser();
        $wallet = Database::first('SELECT * FROM wallets WHERE id = :id', ['id' => (int) $id]);
        if ($wallet === null) {
            $this->abort(404, 'Wallet not found.');
        }
        try {
            $data = $this->validate([
                'direction' => 'required|in:credit,debit',
                'amount' => 'required|amount|max:1000000',
                'reason' => 'required|min:4|max:255',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $amount = to_minor($data['amount']);
        try {
            if ($data['direction'] === 'credit') {
                $this->wallet->addWalletBalance((int) $wallet['user_id'], $amount, (int) $admin['id'], (string) $data['reason']);
            } else {
                $this->wallet->deductWalletBalance((int) $wallet['user_id'], $amount, (int) $admin['id'], (string) $data['reason']);
            }
            AuditService::log((int) $admin['id'], 'admin.wallet_adjustment', 'wallet', (int) $wallet['id'], [
                'direction' => $data['direction'],
                'amount_minor' => $amount,
                'reason' => $data['reason'],
            ]);
            $this->notifications->notify(
                (int) $wallet['user_id'],
                'wallet.adjustment',
                'Wallet adjustment',
                ($data['direction'] === 'credit' ? 'A credit of ' : 'A debit of ') . money($amount) . ' was applied: ' . $data['reason'],
                [],
                true
            );
            Session::flash('success', 'Wallet adjusted and recorded in the ledger.');
        } catch (\App\Services\InsufficientFundsException) {
            Session::flash('danger', 'That debit exceeds the customer\'s available balance.');
        }
        return $this->redirect('/admin/users/' . $wallet['user_id']);
    }

    public function deposits(): Response
    {
        $this->authorize('deposits.manage');
        $status = (string) $this->request->query('status', '');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;
        $where = in_array($status, ['pending', 'confirmed', 'failed', 'cancelled'], true) ? 'WHERE d.status = :status' : '';
        $params = $where !== '' ? ['status' => $status] : [];
        $total = (int) Database::scalar('SELECT COUNT(*) FROM deposits d ' . $where, $params);
        $rows = Database::all(
            'SELECT d.*, u.name, u.email FROM deposits d JOIN users u ON u.id = d.user_id ' . $where .
            ' ORDER BY d.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Deposits',
            'listing' => [
                'title' => 'Deposits',
                'subtitle' => 'Wallet funding, verified server-side before crediting.',
                'actions' => '',
                'filters' => [
                    ['name' => 'status', 'label' => 'Status', 'options' => ['' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'failed' => 'Failed', 'cancelled' => 'Cancelled']],
                ],
                'columns' => [
                    ['label' => 'Reference', 'render' => fn (array $r): string => '<div class="cell-main mono">' . e($r['reference']) . '</div><div class="cell-sub">' . e(dt($r['created_at'])) . '</div>'],
                    ['label' => 'Customer', 'render' => fn (array $r): string => e($r['name']) . '<div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Gateway', 'render' => fn (array $r): string => '<span class="badge badge-muted">' . e($r['gateway']) . '</span>'],
                    ['label' => 'Amount', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['amount_minor'])) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                    ['label' => '', 'render' => fn (array $r): string => $r['status'] === 'pending'
                        ? '<div class="row-actions"><form method="post" action="' . e(url('/admin/deposits/' . $r['id'] . '/confirm')) . '">' . csrf_field() . '<button class="btn btn-sm btn-primary" type="submit">Confirm</button></form>'
                            . '<form method="post" action="' . e(url('/admin/deposits/' . $r['id'] . '/reject')) . '">' . csrf_field() . '<button class="btn btn-sm btn-outline" type="submit">Reject</button></form></div>'
                        : ''],
                ],
                'rows' => $rows,
                'empty' => 'No deposits recorded.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/deposits', $status !== '' ? ['status' => $status] : []),
            ],
        ], 'admin');
    }

    public function confirmDeposit(string $id): Response
    {
        $this->authorize('deposits.manage');
        $admin = $this->requireUser();
        $deposit = Database::first('SELECT * FROM deposits WHERE id = :id', ['id' => (int) $id]);
        if ($deposit === null) {
            $this->abort(404);
        }

        if ($deposit['gateway'] === 'manual') {
            $result = $this->wallet->confirmDeposit((int) $deposit['id'], 'manual:' . $admin['id']);
            Session::flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Deposit confirmed and wallet credited.' : (string) ($result['message'] ?? 'Unable to confirm.'));
        } else {
            $result = $this->payments->verifyAndConfirm((string) $deposit['gateway'], (string) $deposit['reference']);
            Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        }
        AuditService::log((int) $admin['id'], 'admin.deposit_confirmed', 'deposit', (int) $deposit['id']);
        return $this->redirect('/admin/deposits');
    }

    public function rejectDeposit(string $id): Response
    {
        $this->authorize('deposits.manage');
        $admin = $this->requireUser();
        $deposit = Database::first('SELECT * FROM deposits WHERE id = :id', ['id' => (int) $id]);
        if ($deposit === null) {
            $this->abort(404);
        }
        if ($deposit['status'] === 'pending') {
            Database::update('deposits', ['status' => 'failed', 'updated_at' => now()], 'id = :id', ['id' => $deposit['id']]);
            $this->notifications->notify((int) $deposit['user_id'], 'deposit.failed', 'Deposit not completed', 'Your deposit ' . $deposit['reference'] . ' was not completed. Contact support if funds were sent.', [], true);
        }
        AuditService::log((int) $admin['id'], 'admin.deposit_rejected', 'deposit', (int) $deposit['id']);
        Session::flash('success', 'Deposit marked as failed.');
        return $this->redirect('/admin/deposits');
    }

    public function withdrawals(): Response
    {
        $this->authorize('withdrawals.manage');
        $status = (string) $this->request->query('status', '');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;
        $where = in_array($status, ['requested', 'paid', 'rejected'], true) ? 'WHERE wd.status = :status' : '';
        $params = $where !== '' ? ['status' => $status] : [];
        $total = (int) Database::scalar('SELECT COUNT(*) FROM withdrawals wd ' . $where, $params);
        $rows = Database::all(
            'SELECT wd.*, u.name, u.email FROM withdrawals wd JOIN users u ON u.id = wd.user_id ' . $where .
            ' ORDER BY wd.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Withdrawals',
            'listing' => [
                'title' => 'Withdrawal requests',
                'subtitle' => 'Funds are held in a pending ledger account until a decision is recorded.',
                'actions' => '',
                'filters' => [
                    ['name' => 'status', 'label' => 'Status', 'options' => ['' => 'All', 'requested' => 'Requested', 'paid' => 'Paid', 'rejected' => 'Rejected']],
                ],
                'columns' => [
                    ['label' => 'Reference', 'render' => fn (array $r): string => '<div class="cell-main mono">' . e($r['reference']) . '</div><div class="cell-sub">' . e(dt($r['created_at'])) . '</div>'],
                    ['label' => 'Customer', 'render' => fn (array $r): string => e($r['name']) . '<div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Amount', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['amount_minor'])) . '</span>'],
                    ['label' => 'Destination', 'render' => fn (array $r): string => '<span class="cell-sub">' . e($r['destination']) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                    ['label' => '', 'render' => fn (array $r): string => $r['status'] === 'requested'
                        ? '<div class="row-actions"><form method="post" action="' . e(url('/admin/withdrawals/' . $r['id'] . '/review')) . '">' . csrf_field() . '<input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-primary" type="submit">Approve</button></form>'
                            . '<form method="post" action="' . e(url('/admin/withdrawals/' . $r['id'] . '/review')) . '">' . csrf_field() . '<input type="hidden" name="action" value="reject"><button class="btn btn-sm btn-outline" type="submit">Reject</button></form></div>'
                        : ''],
                ],
                'rows' => $rows,
                'empty' => 'No withdrawal requests.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/withdrawals', $status !== '' ? ['status' => $status] : []),
            ],
        ], 'admin');
    }

    public function reviewWithdrawal(string $id): Response
    {
        $this->authorize('withdrawals.manage');
        $admin = $this->requireUser();
        try {
            $data = $this->validate([
                'action' => 'required|in:approve,reject',
                'note' => 'nullable|max:500',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $data['action'] === 'approve'
            ? $this->wallet->approveWithdrawal((int) $id, (int) $admin['id'])
            : $this->wallet->rejectWithdrawal((int) $id, (int) $admin['id'], (string) ($data['note'] ?? 'Rejected by an administrator.'));

        AuditService::log((int) $admin['id'], 'admin.withdrawal_' . $data['action'], 'withdrawal', (int) $id);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['ok'] ? 'Withdrawal ' . $data['action'] . 'd.' : (string) ($result['message'] ?? 'Unable to review.'));
        return $this->redirect('/admin/withdrawals');
    }

    public function transactions(): Response
    {
        $this->authorize('wallets.view');
        $type = trim((string) $this->request->query('type', ''));
        $page = max(1, $this->request->int('page', 1));
        $perPage = 30;
        $where = $type !== '' ? 'WHERE t.type = :type' : '';
        $params = $type !== '' ? ['type' => $type] : [];
        $total = (int) Database::scalar('SELECT COUNT(*) FROM ledger_transactions t ' . $where, $params);
        $rows = Database::all(
            'SELECT t.*, u.name FROM ledger_transactions t LEFT JOIN users u ON u.id = t.user_id ' . $where .
            ' ORDER BY t.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Transactions',
            'listing' => [
                'title' => 'Ledger transactions',
                'subtitle' => 'Every entry is balanced. Total customer liability: ' . money((int) Database::scalar('SELECT COALESCE(SUM(balance_minor),0) FROM wallets')),
                'actions' => '<a class="btn btn-outline" href="' . e(url('/admin/analytics')) . '">Analytics</a>',
                'columns' => [
                    ['label' => 'Reference', 'render' => fn (array $r): string => '<div class="cell-main mono">' . e($r['reference']) . '</div><div class="cell-sub">' . e(dt($r['created_at'])) . '</div>'],
                    ['label' => 'Customer', 'render' => fn (array $r): string => e($r['name'] ?? 'Platform')],
                    ['label' => 'Type', 'render' => fn (array $r): string => '<span class="badge badge-muted">' . e($r['type']) . '</span>'],
                    ['label' => 'Description', 'render' => fn (array $r): string => '<span class="cell-sub">' . e($r['description']) . '</span>'],
                    ['label' => 'Amount', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['amount_minor'])) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                ],
                'rows' => $rows,
                'empty' => 'No transactions recorded.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/transactions', $type !== '' ? ['type' => $type] : []),
            ],
        ], 'admin');
    }

    public function services(): Response
    {
        $this->authorize('services.manage');
        $services = $this->catalog->allServices();

        return $this->view('admin/listing', [
            'pageTitle' => 'Services',
            'listing' => [
                'title' => 'Marketplace services',
                'subtitle' => count($services) . ' service(s) discovered through the provider catalogue.',
                'actions' => '<a class="btn btn-primary" href="' . e(url('/admin/api')) . '">API management</a>',
                'columns' => [
                    ['label' => 'Service', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub mono">' . e($r['provider_slug']) . '</div>'],
                    ['label' => 'Category', 'render' => fn (array $r): string => e($r['category_name'] ?? '—')],
                    ['label' => 'Plan', 'render' => fn (array $r): string => ((int) $r['in_plan'] === 1 ? status_badge('included') : status_badge('not_in_plan'))],
                    ['label' => 'Available', 'render' => fn (array $r): string => ((int) $r['available'] === 1 ? status_badge('active') : status_badge('unavailable'))],
                    ['label' => 'Price', 'render' => fn (array $r): string => $r['pricing']['configured'] ? '<span class="mono">' . e(money((int) $r['pricing']['customer_minor'])) . '</span>' : '<span class="cell-sub">Not priced</span>'],
                    ['label' => 'Storefront', 'render' => fn (array $r): string => ((int) $r['is_enabled'] === 1 ? status_badge('enabled') : status_badge('disabled'))],
                    ['label' => '', 'render' => fn (array $r): string => '<div class="row-actions"><a class="btn btn-sm btn-outline" href="' . e(url('/admin/pricing')) . '">Pricing</a>'
                        . '<form method="post" action="' . e(url('/admin/services/' . $r['id'] . '/toggle')) . '">' . csrf_field() . '<button class="btn btn-sm btn-outline" type="submit">' . ((int) $r['is_enabled'] === 1 ? 'Disable' : 'Enable') . '</button></form></div>'],
                ],
                'rows' => $services,
                'empty' => 'No services have been synchronised. Connect the API and run a sync.',
                'pagination' => null,
            ],
        ], 'admin');
    }

    public function toggleService(string $id): Response
    {
        $this->authorize('services.manage');
        $admin = $this->requireUser();
        $service = Database::first('SELECT * FROM services WHERE id = :id', ['id' => (int) $id]);
        if ($service === null) {
            $this->abort(404);
        }
        $newState = (int) $service['is_enabled'] === 1 ? 0 : 1;
        Database::update('services', ['is_enabled' => $newState, 'updated_at' => now()], 'id = :id', ['id' => $service['id']]);
        AuditService::log((int) $admin['id'], 'admin.service_toggled', 'service', (int) $service['id'], ['enabled' => $newState]);
        Session::flash('success', 'Service ' . ($newState === 1 ? 'enabled' : 'disabled') . ' on the storefront.');
        return $this->redirect('/admin/services');
    }

    public function updateServicePricing(string $id): Response
    {
        $this->authorize('services.manage');
        return $this->savePricingForService((int) $id, '/admin/services');
    }

    public function pricing(): Response
    {
        $this->authorize('services.manage');
        $services = $this->catalog->allServices();

        return $this->view('admin/pricing', [
            'pageTitle' => 'Pricing & margins',
            'services' => $services,
            'defaultMargin' => (float) settings('default_margin_pct', '15'),
        ], 'admin');
    }

    public function savePricing(string $id): Response
    {
        $this->authorize('services.manage');
        return $this->savePricingForService((int) $id, '/admin/pricing');
    }

    private function savePricingForService(int $serviceId, string $redirect): Response
    {
        $admin = $this->requireUser();
        $service = Database::first('SELECT * FROM services WHERE id = :id', ['id' => $serviceId]);
        if ($service === null) {
            $this->abort(404);
        }
        try {
            $data = $this->validate([
                'cost' => 'required|amount|max:1000000',
                'margin' => 'required|numeric|min:0|max:500',
                'fee' => 'nullable|numeric|min:0|max:100000',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $existing = Database::first('SELECT id FROM service_pricing WHERE service_id = :id', ['id' => $serviceId]);
        $payload = [
            'cost_usd_minor' => to_minor($data['cost']),
            'margin_pct' => (float) $data['margin'],
            'fixed_fee_minor' => to_minor($data['fee'] ?? 0),
            'currency' => (string) Config::get('app.currency', 'USD'),
            'updated_by' => (int) $admin['id'],
            'updated_at' => now(),
        ];
        if ($existing === null) {
            $payload['service_id'] = $serviceId;
            Database::insert('service_pricing', $payload);
        } else {
            Database::update('service_pricing', $payload, 'service_id = :id', ['id' => $serviceId]);
        }
        AuditService::log((int) $admin['id'], 'admin.pricing_updated', 'service', $serviceId, [
            'cost_minor' => $payload['cost_usd_minor'],
            'margin_pct' => $payload['margin_pct'],
        ]);
        Session::flash('success', 'Pricing updated for ' . $service['name'] . '.');
        return $this->redirect($redirect);
    }

    public function orders(): Response
    {
        $this->authorize('orders.view');
        $status = (string) $this->request->query('status', '');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 25;
        $where = in_array($status, ['pending', 'processing', 'completed', 'failed', 'refunded'], true) ? 'WHERE o.status = :status' : '';
        $params = $where !== '' ? ['status' => $status] : [];
        $total = (int) Database::scalar('SELECT COUNT(*) FROM orders o ' . $where, $params);
        $rows = Database::all(
            'SELECT o.*, u.name FROM orders o JOIN users u ON u.id = o.user_id ' . $where .
            ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Orders',
            'listing' => [
                'title' => 'Marketplace orders',
                'subtitle' => 'Provider order lifecycle with escrow and refunds.',
                'actions' => '',
                'filters' => [
                    ['name' => 'status', 'label' => 'Status', 'options' => ['' => 'All', 'pending' => 'Pending', 'processing' => 'Processing', 'completed' => 'Completed', 'failed' => 'Failed', 'refunded' => 'Refunded']],
                ],
                'columns' => [
                    ['label' => 'Order', 'render' => fn (array $r): string => '<div class="cell-main mono">#' . (int) $r['id'] . '</div><div class="cell-sub">' . e(dt($r['created_at'])) . '</div>'],
                    ['label' => 'Customer', 'render' => fn (array $r): string => e($r['name'])],
                    ['label' => 'Service', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['service_name']) . '</div><div class="cell-sub mono">' . e($r['service_slug']) . '</div>'],
                    ['label' => 'Amount', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['amount_minor'])) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                    ['label' => '', 'render' => fn (array $r): string => '<a class="btn btn-sm btn-outline" href="' . e(url('/admin/orders/' . $r['id'])) . '">Inspect</a>'],
                ],
                'rows' => $rows,
                'empty' => 'No orders yet.',
                'pagination' => $this->pagination($total, $perPage, $page, '/admin/orders', $status !== '' ? ['status' => $status] : []),
            ],
        ], 'admin');
    }

    public function order(string $id): Response
    {
        $this->authorize('orders.view');
        $order = Database::first('SELECT o.*, u.name, u.email FROM orders o JOIN users u ON u.id = o.user_id WHERE o.id = :id', ['id' => (int) $id]);
        if ($order === null) {
            $this->abort(404, 'Order not found.');
        }

        return $this->view('admin/order', [
            'pageTitle' => 'Order #' . $order['id'],
            'order' => $order,
            'history' => Database::all('SELECT * FROM order_status_history WHERE order_id = :id ORDER BY id ASC', ['id' => $order['id']]),
            'items' => Database::all('SELECT * FROM order_items WHERE order_id = :id ORDER BY id ASC', ['id' => $order['id']]),
            'refunds' => Database::all('SELECT * FROM refunds WHERE order_id = :id ORDER BY id DESC', ['id' => $order['id']]),
            'requestPayload' => json_decode((string) ($order['request_payload'] ?? ''), true),
            'responsePayload' => json_decode((string) ($order['response_payload'] ?? ''), true),
        ], 'admin');
    }

    public function plans(): Response
    {
        $this->authorize('subscriptions.manage');
        return $this->view('admin/plans', [
            'pageTitle' => 'Subscription plans',
            'plans' => $this->subscriptions->plans(),
            'activeSubscriptions' => Database::all(
                "SELECT p.name, COUNT(s.id) AS count FROM subscriptions s JOIN subscription_plans p ON p.id = s.plan_id
                 WHERE s.status IN ('active','trialing') GROUP BY p.id, p.name"
            ),
        ], 'admin');
    }

    public function savePlan(string $id): Response
    {
        $this->authorize('subscriptions.manage');
        $admin = $this->requireUser();
        try {
            $data = $this->validate([
                'price' => 'required|numeric|min:0|max:100000',
                'interval' => 'required|in:month,year',
                'trial_days' => 'required|integer|min:0|max:90',
                'is_active' => 'nullable',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }
        Database::update('subscription_plans', [
            'price_minor' => to_minor($data['price']),
            'interval' => $data['interval'],
            'trial_days' => (int) $data['trial_days'],
            'is_active' => $this->request->boolean('is_active') ? 1 : 0,
            'updated_at' => now(),
        ], 'id = :id', ['id' => (int) $id]);
        AuditService::log((int) $admin['id'], 'admin.plan_updated', 'subscription_plan', (int) $id);
        Session::flash('success', 'Plan updated.');
        return $this->redirect('/admin/plans');
    }

    public function referrals(): Response
    {
        $this->authorize('referrals.manage');
        $referrals = Database::all(
            "SELECT r.*, a.name AS referrer_name, b.name AS referee_name FROM referrals r
             JOIN users a ON a.id = r.referrer_id JOIN users b ON b.id = r.referee_id
             ORDER BY r.id DESC LIMIT 100"
        );
        $commissions = Database::all(
            "SELECT c.*, u.name AS user_name FROM referral_commissions c JOIN users u ON u.id = c.user_id
             ORDER BY c.id DESC LIMIT 100"
        );

        return $this->view('admin/referrals', [
            'pageTitle' => 'Referrals',
            'referrals' => $referrals,
            'commissions' => $commissions,
            'commissionPct' => settings('referral_commission_pct', '5'),
            'holdDays' => settings('referral_hold_days', '7'),
        ], 'admin');
    }

    public function approveCommission(string $id): Response
    {
        $this->authorize('referrals.manage');
        $admin = $this->requireUser();
        $result = $this->referrals->approveCommission((int) $id, (int) $admin['id']);
        AuditService::log((int) $admin['id'], 'admin.referral_commission_approved', 'referral_commission', (int) $id);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/admin/referrals');
    }

    public function rejectCommission(string $id): Response
    {
        $this->authorize('referrals.manage');
        $admin = $this->requireUser();
        $result = $this->referrals->rejectCommission((int) $id, (int) $admin['id'], 'Rejected by administrator');
        AuditService::log((int) $admin['id'], 'admin.referral_commission_rejected', 'referral_commission', (int) $id);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/admin/referrals');
    }

    public function portfolio(): Response
    {
        $this->authorize('users.view');
        $rows = Database::all(
            'SELECT p.*, u.name, u.email,
                    (SELECT COUNT(*) FROM portfolio_assets a WHERE a.portfolio_id = p.id) AS assets,
                    (SELECT COALESCE(SUM(a.cost_basis_minor),0) FROM portfolio_assets a WHERE a.portfolio_id = p.id) AS recorded_cost
             FROM portfolios p JOIN users u ON u.id = p.user_id ORDER BY p.id DESC LIMIT 100'
        );

        return $this->view('admin/listing', [
            'pageTitle' => 'Portfolios',
            'listing' => [
                'title' => 'Customer portfolios',
                'subtitle' => 'Manually recorded holdings — Veltron does not custody these assets.',
                'actions' => '',
                'columns' => [
                    ['label' => 'Portfolio', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Assets', 'render' => fn (array $r): string => (string) (int) $r['assets']],
                    ['label' => 'Recorded cost', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['recorded_cost'])) . '</span>'],
                    ['label' => 'Created', 'render' => fn (array $r): string => e(dt($r['created_at'], 'd M Y'))],
                ],
                'rows' => $rows,
                'empty' => 'No portfolios created yet.',
                'pagination' => null,
            ],
        ], 'admin');
    }

    public function savings(): Response
    {
        $this->authorize('users.view');
        $rows = Database::all(
            'SELECT g.*, u.name, u.email FROM savings_goals g JOIN users u ON u.id = g.user_id ORDER BY g.id DESC LIMIT 100'
        );
        return $this->view('admin/listing', [
            'pageTitle' => 'Savings goals',
            'listing' => [
                'title' => 'Customer savings goals',
                'subtitle' => 'Customer-owned balances held in dedicated ledger accounts.',
                'actions' => '',
                'columns' => [
                    ['label' => 'Goal', 'render' => fn (array $r): string => '<div class="cell-main">' . e($r['name']) . '</div><div class="cell-sub">' . e($r['email']) . '</div>'],
                    ['label' => 'Saved', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['balance_minor'])) . '</span>'],
                    ['label' => 'Target', 'render' => fn (array $r): string => '<span class="mono">' . e(money((int) $r['target_minor'])) . '</span>'],
                    ['label' => 'Status', 'render' => fn (array $r): string => status_badge((string) $r['status'])],
                    ['label' => 'Deadline', 'render' => fn (array $r): string => $r['deadline'] ? e(dt($r['deadline'], 'd M Y')) : '—'],
                ],
                'rows' => $rows,
                'empty' => 'No savings goals yet.',
                'pagination' => null,
            ],
        ], 'admin');
    }

    public function analytics(): Response
    {
        $this->authorize('analytics.view');
        $from = $this->date((string) $this->request->query('from', ''), date('Y-m-01'));
        $to = $this->date((string) $this->request->query('to', ''), date('Y-m-d'));
        $overview = $this->analytics->adminOverview($from, $to);

        return $this->view('admin/analytics', [
            'pageTitle' => 'Analytics',
            'overview' => $overview,
            'from' => $from,
            'to' => $to,
            'series' => $this->analytics->monthlyRevenueSeries(6),
            'popularity' => $this->analytics->servicePopularity(10),
            'totals' => $this->analytics->platformTotals(),
        ], 'admin');
    }

    public function notifications(): Response
    {
        $this->authorize('notifications.send');
        return $this->view('admin/notifications', [
            'pageTitle' => 'Notifications',
            'recent' => Database::all(
                "SELECT n.*, u.name FROM notifications n JOIN users u ON u.id = n.user_id
                 WHERE n.type LIKE 'broadcast%' ORDER BY n.id DESC LIMIT 30"
            ),
            'userCount' => (int) Database::scalar("SELECT COUNT(*) FROM users WHERE status = 'active'"),
        ], 'admin');
    }

    public function broadcast(): Response
    {
        $this->authorize('notifications.send');
        $admin = $this->requireUser();
        try {
            $data = $this->validate([
                'title' => 'required|min:3|max:160',
                'body' => 'required|min:5|max:2000',
                'audience' => 'required|in:all,staff',
            ]);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }

        $sql = $data['audience'] === 'staff'
            ? "SELECT id FROM users WHERE role IN ('admin','support','finance') AND status = 'active'"
            : "SELECT id FROM users WHERE status = 'active'";
        $recipients = Database::all($sql);
        foreach ($recipients as $recipient) {
            Database::insert('notifications', [
                'user_id' => (int) $recipient['id'],
                'type' => 'broadcast',
                'title' => (string) $data['title'],
                'body' => (string) $data['body'],
                'created_at' => now(),
            ]);
        }
        AuditService::log((int) $admin['id'], 'admin.broadcast', 'notification', null, [
            'audience' => $data['audience'],
            'recipients' => count($recipients),
        ]);
        Session::flash('success', 'Broadcast delivered to ' . count($recipients) . ' account(s).');
        return $this->redirect('/admin/notifications');
    }

    public function support(): Response
    {
        $this->authorize('support.manage');
        return $this->view('admin/support', [
            'pageTitle' => 'Support',
            'tickets' => Database::all(
                'SELECT t.*, u.name, u.email FROM support_tickets t JOIN users u ON u.id = t.user_id ORDER BY
                 CASE WHEN t.status IN (\'open\',\'pending\') THEN 0 ELSE 1 END, t.updated_at DESC LIMIT 100'
            ),
            'contacts' => Database::all('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 50'),
        ], 'admin');
    }

    public function ticket(string $id): Response
    {
        $this->authorize('support.manage');
        $ticket = Database::first('SELECT t.*, u.name, u.email FROM support_tickets t JOIN users u ON u.id = t.user_id WHERE t.id = :id', ['id' => (int) $id]);
        if ($ticket === null) {
            $this->abort(404, 'Ticket not found.');
        }
        return $this->view('admin/ticket', [
            'pageTitle' => 'Ticket #' . $ticket['id'],
            'ticket' => $ticket,
            'messages' => Database::all(
                'SELECT m.*, u.name AS author_name FROM support_messages m LEFT JOIN users u ON u.id = m.user_id
                 WHERE m.ticket_id = :id ORDER BY m.id ASC',
                ['id' => $ticket['id']]
            ),
        ], 'admin');
    }

    public function replyTicket(string $id): Response
    {
        $this->authorize('support.manage');
        $admin = $this->requireUser();
        try {
            $data = $this->validate(['message' => 'required|min:2|max:5000']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }
        $ticket = Database::first('SELECT * FROM support_tickets WHERE id = :id', ['id' => (int) $id]);
        if ($ticket === null) {
            $this->abort(404);
        }

        Database::transaction(function () use ($ticket, $admin, $data): void {
            Database::insert('support_messages', [
                'ticket_id' => (int) $ticket['id'],
                'user_id' => (int) $admin['id'],
                'is_staff' => 1,
                'body' => (string) $data['message'],
                'created_at' => now(),
            ]);
            Database::update('support_tickets', [
                'status' => 'pending',
                'last_reply_at' => now(),
                'updated_at' => now(),
            ], 'id = :id', ['id' => $ticket['id']]);
        });

        $this->notifications->notify(
            (int) $ticket['user_id'],
            'support.reply',
            'Support replied to your ticket',
            'Ticket #' . $ticket['id'] . ': ' . $ticket['subject'],
            ['ticket' => $ticket['id']],
            true
        );
        Session::flash('success', 'Reply sent to the customer.');
        return $this->redirect('/admin/support/' . $ticket['id']);
    }

    public function updateTicketStatus(string $id): Response
    {
        $this->authorize('support.manage');
        try {
            $data = $this->validate(['status' => 'required|in:open,pending,resolved,closed']);
        } catch (ValidationException $e) {
            return $this->failedValidation($e);
        }
        Database::update('support_tickets', ['status' => $data['status'], 'updated_at' => now()], 'id = :id', ['id' => (int) $id]);
        Session::flash('success', 'Ticket status updated.');
        return $this->redirect('/admin/support/' . (int) $id);
    }

    public function logs(): Response
    {
        $this->authorize('logs.view');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 40;
        $total = (int) Database::scalar('SELECT COUNT(*) FROM audit_logs');
        $logs = Database::all(
            'SELECT a.*, u.name FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id
             ORDER BY a.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage)
        );
        $apiLogs = Database::all('SELECT * FROM api_logs ORDER BY id DESC LIMIT 20');

        return $this->view('admin/logs', [
            'pageTitle' => 'Security & audit logs',
            'logs' => $logs,
            'apiLogs' => $apiLogs,
            'pagination' => $this->pagination($total, $perPage, $page, '/admin/logs'),
        ], 'admin');
    }

    public function webhooks(): Response
    {
        $this->authorize('logs.view');
        $events = Database::all('SELECT * FROM webhook_events ORDER BY id DESC LIMIT 60');
        return $this->view('admin/webhooks', [
            'pageTitle' => 'Webhooks',
            'events' => $events,
            'counts' => [
                'processed' => (int) Database::scalar("SELECT COUNT(*) FROM webhook_events WHERE status = 'processed'"),
                'failed' => (int) Database::scalar("SELECT COUNT(*) FROM webhook_events WHERE status = 'failed'"),
                'ignored' => (int) Database::scalar("SELECT COUNT(*) FROM webhook_events WHERE status = 'ignored'"),
            ],
            'configured' => (string) Config::get('services.tudowebs.webhook_secret', '') !== '',
        ], 'admin');
    }

    public function settings(): Response
    {
        $this->authorize('settings.manage');
        $groups = ['general', 'security', 'payments', 'marketplace', 'referrals', 'reports'];
        $settings = [];
        foreach ($groups as $group) {
            $settings[$group] = $this->settings->group($group);
        }

        return $this->view('admin/settings', [
            'pageTitle' => 'Platform settings',
            'settings' => $settings,
            'gatewayStatus' => [
                'payments_enabled' => (bool) Config::get('services.payments.enabled', false),
                'paystack' => trim((string) Config::get('services.payments.paystack.secret_key', '')) !== '',
                'flutterwave' => trim((string) Config::get('services.payments.flutterwave.secret_key', '')) !== '',
                'manual' => trim((string) $this->settings->get('manual_bank_instructions', '')) !== '',
                'webhook_secret' => trim((string) Config::get('services.tudowebs.webhook_secret', '')) !== '',
                'mail_driver' => (string) Config::get('app.mail.driver', 'log'),
            ],
        ], 'admin');
    }

    public function saveSettings(): Response
    {
        $this->authorize('settings.manage');
        $admin = $this->requireUser();

        $textKeys = [
            'support_email' => 'general', 'support_phone' => 'general', 'company_address' => 'general',
            'announcement' => 'general', 'market_attribution' => 'general', 'statement_footer' => 'reports',
            'manual_bank_instructions' => 'payments',
        ];
        $booleanKeys = [
            'maintenance_mode' => 'general', 'registration_enabled' => 'general',
            'email_verification_required' => 'security', 'deposits_enabled' => 'payments',
            'withdrawals_enabled' => 'payments', 'manual_bank_enabled' => 'payments',
        ];
        $moneyKeys = [
            'min_deposit_minor' => 'payments', 'max_deposit_minor' => 'payments',
            'min_withdrawal_minor' => 'payments', 'withdrawal_fee_minor' => 'payments',
        ];
        $numericKeys = [
            'default_margin_pct' => 'marketplace', 'referral_commission_pct' => 'referrals', 'referral_hold_days' => 'referrals',
        ];

        foreach ($textKeys as $key => $group) {
            $this->settings->put($key, substr((string) $this->request->input($key, ''), 0, 2000), $group);
        }
        foreach ($booleanKeys as $key => $group) {
            $this->settings->put($key, $this->request->boolean($key) ? '1' : '0', $group);
        }
        foreach ($moneyKeys as $key => $group) {
            $this->settings->put($key, (string) to_minor($this->request->input($key, 0)), $group);
        }
        foreach ($numericKeys as $key => $group) {
            $value = $this->request->input($key, 0);
            $this->settings->put($key, (string) (is_numeric($value) ? $value : 0), $group);
        }

        AuditService::log((int) $admin['id'], 'admin.settings_updated', 'system_settings', null, ['keys' => count($textKeys) + count($booleanKeys) + count($moneyKeys) + count($numericKeys)]);
        Session::flash('success', 'Platform settings saved.');
        return $this->redirect('/admin/settings');
    }

    public function roles(): Response
    {
        $this->authorize('roles.manage');
        $roles = Database::all("SELECT * FROM roles ORDER BY id");
        $permissions = Database::all('SELECT * FROM permissions ORDER BY group_name, slug');
        $matrix = [];
        foreach ($roles as $role) {
            $matrix[$role['slug']] = array_column(
                Database::all('SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = :id', ['id' => $role['id']]),
                'slug'
            );
        }

        return $this->view('admin/roles', [
            'pageTitle' => 'Admin roles',
            'roles' => $roles,
            'permissions' => $permissions,
            'matrix' => $matrix,
        ], 'admin');
    }

    public function updateRolePermissions(string $slug): Response
    {
        $this->authorize('roles.manage');
        $admin = $this->requireUser();
        $role = Database::first('SELECT * FROM roles WHERE slug = :slug', ['slug' => $slug]);
        if ($role === null) {
            $this->abort(404);
        }

        $selected = $this->request->input('permissions', []);
        $selected = is_array($selected) ? array_map('strval', $selected) : [];

        Database::transaction(function () use ($role, $selected): void {
            Database::execute('DELETE FROM role_permissions WHERE role_id = :id', ['id' => $role['id']]);
            foreach ($selected as $permissionSlug) {
                $permission = Database::first('SELECT id FROM permissions WHERE slug = :slug', ['slug' => $permissionSlug]);
                if ($permission !== null) {
                    Database::insert('role_permissions', ['role_id' => (int) $role['id'], 'permission_id' => (int) $permission['id']]);
                }
            }
        });

        AuditService::log((int) $admin['id'], 'admin.role_permissions', 'role', (int) $role['id'], ['permissions' => $selected]);
        Session::flash('success', 'Permissions updated for ' . $role['name'] . '.');
        return $this->redirect('/admin/roles');
    }

    public function health(): Response
    {
        $this->authorize('logs.view');
        $checks = [];
        $checks[] = ['label' => 'Database connection', 'ok' => $this->safeCheck(fn () => Database::scalar('SELECT 1') === 1 || Database::scalar('SELECT 1') === '1'), 'detail' => Database::driver()];
        $checks[] = ['label' => 'APP_KEY configured', 'ok' => strlen((string) Config::get('app.key', '')) >= 32, 'detail' => 'Required for encryption of secrets'];
        $checks[] = ['label' => 'Storage writable', 'ok' => is_writable(BASE_PATH . '/storage/logs'), 'detail' => 'storage/logs'];
        $checks[] = ['label' => 'Tudowebs API key', 'ok' => $this->catalog->summary()['configured'], 'detail' => $this->catalog->summary()['sandbox'] ? 'Sandbox mode' : ''];
        $checks[] = ['label' => 'Webhook signing secret', 'ok' => (string) Config::get('services.tudowebs.webhook_secret', '') !== '', 'detail' => 'TUDOWEBS_WEBHOOK_SECRET'];
        $checks[] = ['label' => 'Payment gateway', 'ok' => \count(array_filter((new \App\Services\Payments\PaymentGatewayManager($this->settings))->all(), static fn ($g): bool => $g->isConfigured())) > 0, 'detail' => 'At least one configured'];
        $checks[] = ['label' => 'Mail transport', 'ok' => (string) Config::get('app.mail.driver') !== 'log', 'detail' => 'driver: ' . Config::get('app.mail.driver')];
        $checks[] = ['label' => 'Ledger integrity', 'ok' => $this->ledger->verifyBalances()['ok'], 'detail' => 'Wallet balances match ledger'];
        $checks[] = ['label' => 'Queue: savings scheduler', 'ok' => true, 'detail' => 'Run bin/console savings:run hourly'];

        return $this->view('admin/health', [
            'pageTitle' => 'System health',
            'checks' => $checks,
            'info' => [
                'PHP' => PHP_VERSION,
                'Database' => Database::driver(),
                'App environment' => (string) Config::get('app.env'),
                'Debug mode' => Config::get('app.debug') ? 'On' : 'Off',
                'Server' => $_SERVER['SERVER_SOFTWARE'] ?? 'CLI',
                'Timezone' => (string) Config::get('app.timezone'),
                'Last catalogue sync' => (string) (settings('tudowebs_synced_at', '') ?: 'Never'),
                'Disk free' => is_writable(BASE_PATH) ? round(@disk_free_space(BASE_PATH) / 1048576) . ' MB' : 'Unknown',
            ],
        ], 'admin');
    }

    private function safeCheck(callable $check): bool
    {
        try {
            return (bool) $check();
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array{page:int,pages:int,base:string,query:array<string,mixed>} */
    private function pagination(int $total, int $perPage, int $page, string $base, array $extra = []): array
    {
        return [
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'base' => $base,
            'query' => array_merge($_GET, $extra),
        ];
    }

    private function date(string $value, string $fallback): string
    {
        $timestamp = strtotime($value);
        return $timestamp === false ? $fallback : date('Y-m-d', $timestamp);
    }
}
