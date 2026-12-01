<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\SubscriptionService;
use App\Services\WalletService;

final class SubscriptionController extends Controller
{
    public function __construct(
        Request $request,
        private readonly SubscriptionService $subscriptions,
        private readonly WalletService $wallet
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $current = $this->subscriptions->current($userId);

        return $this->view('dashboard/subscriptions', [
            'pageTitle' => 'Subscriptions',
            'user' => $user,
            'plans' => $this->subscriptions->plans(),
            'current' => $current,
            'wallet' => $this->wallet->walletFor($userId),
            'history' => \App\Core\Database::all(
                'SELECT s.*, p.name AS plan_name FROM subscriptions s
                 JOIN subscription_plans p ON p.id = s.plan_id
                 WHERE s.user_id = :id ORDER BY s.id DESC LIMIT 10',
                ['id' => $userId]
            ),
        ], 'dashboard');
    }

    public function subscribe(string $slug): Response
    {
        $user = $this->requireUser();
        $result = $this->subscriptions->subscribe((int) $user['id'], $slug);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/subscriptions');
    }

    public function cancel(): Response
    {
        $user = $this->requireUser();
        $result = $this->subscriptions->cancel((int) $user['id']);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/subscriptions');
    }
}
