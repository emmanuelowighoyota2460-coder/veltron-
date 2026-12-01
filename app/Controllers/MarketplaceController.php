<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\RateLimiter;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\CatalogService;
use App\Services\OrderService;
use App\Services\WalletService;

final class MarketplaceController extends Controller
{
    public function __construct(
        Request $request,
        private readonly CatalogService $catalog,
        private readonly OrderService $orders,
        private readonly WalletService $wallet
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $search = trim((string) $this->request->query('q', ''));
        $categories = $this->catalog->categories();
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $categories = array_values(array_filter(array_map(static function (array $category) use ($needle): array {
                $category['services'] = array_values(array_filter($category['services'], static function (array $service) use ($needle): bool {
                    return str_contains(mb_strtolower((string) $service['name']), $needle)
                        || str_contains(mb_strtolower((string) ($service['category_name'] ?? '')), $needle);
                }));
                return $category;
            }, $categories), static fn (array $category): bool => $category['services'] !== []));
        }

        return $this->view('dashboard/marketplace', [
            'pageTitle' => 'Services',
            'user' => $user,
            'categories' => $categories,
            'wallet' => $this->wallet->walletFor((int) $user['id']),
            'search' => $search,
            'summary' => $this->catalog->summary(),
            'totalAvailable' => count($this->catalog->services(true)),
        ], 'dashboard');
    }

    public function show(string $slug): Response
    {
        $user = $this->requireUser();
        $service = $this->catalog->find($slug);
        if ($service === null) {
            $this->abort(404, 'That service is not in the catalogue.');
        }

        $action = $service['writer_action'];
        $reason = null;
        if (!$service['is_available']) {
            $reason = $this->unavailableReason($service);
        } elseif ($action === null) {
            $reason = 'The provider catalogue does not expose an order action for this service yet.';
        } elseif (!$this->catalog->summary()['can_write']) {
            $reason = 'Provider ordering is not configured on this platform yet. Catalogue information is shown for reference.';
        }

        $required = is_array($action['required'] ?? null) ? $action['required'] : [];

        return $this->view('dashboard/service', [
            'pageTitle' => (string) $service['name'],
            'user' => $user,
            'service' => $service,
            'action' => $action,
            'required' => $required,
            'reason' => $reason,
            'wallet' => $this->wallet->walletFor((int) $user['id']),
            'idempotencyKey' => uuid(),
            'recentOrders' => Database::all(
                'SELECT * FROM orders WHERE user_id = :uid AND service_slug = :slug ORDER BY id DESC LIMIT 5',
                ['uid' => $user['id'], 'slug' => $service['provider_slug']]
            ),
        ], 'dashboard');
    }

    public function purchase(string $slug): Response
    {
        $user = $this->requireUser();
        $limit = RateLimiter::hit('purchase:' . $user['id'], 10, 5);
        if (!$limit['allowed']) {
            Session::flash('danger', 'Too many order attempts. Please wait a moment.');
            return $this->back('/marketplace/' . $slug);
        }

        $input = $this->request->all();
        $result = $this->orders->purchase(
            $user,
            $slug,
            (string) $this->request->string('action'),
            $input,
            (string) $this->request->string('idempotency_key')
        );

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        if (!$result['ok'] && $result['fields'] !== []) {
            Session::flash('warning', 'Missing: ' . implode(', ', $result['fields']));
        }

        if ($result['ok'] && $result['order'] !== null) {
            return $this->redirect('/orders/' . $result['order']['id']);
        }
        Session::flashInput($input);
        return $this->back('/marketplace/' . $slug);
    }

    public function orders(): Response
    {
        $user = $this->requireUser();
        $status = (string) $this->request->query('status', '');
        $page = max(1, $this->request->int('page', 1));
        $perPage = 20;

        $where = 'user_id = :uid';
        $params = ['uid' => $user['id']];
        if (in_array($status, ['pending', 'processing', 'completed', 'failed', 'refunded'], true)) {
            $where .= ' AND status = :status';
            $params['status'] = $status;
        }
        $total = (int) Database::scalar('SELECT COUNT(*) FROM orders WHERE ' . $where, $params);
        $orders = Database::all(
            'SELECT * FROM orders WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage),
            $params
        );

        return $this->view('dashboard/orders', [
            'pageTitle' => 'My Orders',
            'user' => $user,
            'orders' => $orders,
            'status' => $status,
            'page' => $page,
            'pages' => max(1, (int) ceil($total / $perPage)),
            'total' => $total,
        ], 'dashboard');
    }

    public function order(string $id): Response
    {
        $user = $this->requireUser();
        $order = Database::first('SELECT * FROM orders WHERE id = :id AND user_id = :uid', [
            'id' => (int) $id,
            'uid' => $user['id'],
        ]);
        if ($order === null) {
            $this->abort(404, 'Order not found.');
        }

        $history = Database::all('SELECT * FROM order_status_history WHERE order_id = :id ORDER BY id ASC', ['id' => $order['id']]);
        $items = Database::all('SELECT * FROM order_items WHERE order_id = :id ORDER BY id ASC', ['id' => $order['id']]);
        $response = json_decode((string) ($order['response_payload'] ?? ''), true);

        return $this->view('dashboard/order', [
            'pageTitle' => 'Order ' . $order['uuid'],
            'user' => $user,
            'order' => $order,
            'history' => $history,
            'items' => $items,
            'response' => is_array($response) ? $response : [],
            'refund' => Database::first('SELECT * FROM refunds WHERE order_id = :id LIMIT 1', ['id' => $order['id']]),
        ], 'dashboard');
    }

    private function unavailableReason(array $service): string
    {
        if ((int) $service['in_plan'] !== 1) {
            return 'This service is not included in the platform API plan.';
        }
        if ((int) $service['available'] !== 1) {
            return 'The provider has temporarily switched this service off.';
        }
        if ((int) $service['key_has_scope'] !== 1) {
            return 'The platform API key is missing the scope required for this service.';
        }
        if ((int) $service['is_enabled'] !== 1) {
            return 'This service has been switched off by Veltron Digital.';
        }
        return 'This service is currently unavailable.';
    }
}
