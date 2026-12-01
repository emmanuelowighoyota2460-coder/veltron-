<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\SavingsService;
use App\Services\SubscriptionService;
use App\Services\WalletService;

final class SavingsController extends Controller
{
    public function __construct(
        Request $request,
        private readonly SavingsService $savings,
        private readonly WalletService $wallet,
        private readonly SubscriptionService $subscriptions
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];

        return $this->view('dashboard/savings', [
            'pageTitle' => 'Savings',
            'user' => $user,
            'goals' => $this->savings->goals($userId),
            'contributions' => $this->savings->contributions($userId, 25),
            'total' => $this->savings->totalSaved($userId),
            'wallet' => $this->wallet->walletFor($userId),
            'limit' => $this->subscriptions->limit($userId, 'savings.limit'),
            'currency' => (string) Config::get('app.currency', 'USD'),
        ], 'dashboard');
    }

    public function create(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'name' => 'required|min:2|max:120',
                'target' => 'required|amount|max:10000000',
                'deadline' => 'nullable|date|after',
                'initial' => 'nullable|amount|max:10000000',
                'recurring_amount' => 'nullable|amount|max:1000000',
                'recurring_interval' => 'nullable|in:weekly,monthly',
                'auto_debit' => 'nullable',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->savings->create((int) $user['id'], [
            'name' => (string) $data['name'],
            'target_minor' => to_minor($data['target']),
            'currency' => (string) Config::get('app.currency', 'USD'),
            'deadline' => !empty($data['deadline']) ? date('Y-m-d', strtotime((string) $data['deadline'])) : null,
            'initial_minor' => to_minor($data['initial'] ?? null),
            'recurring_amount_minor' => to_minor($data['recurring_amount'] ?? null),
            'recurring_interval' => $data['recurring_interval'] ?? 'monthly',
            'auto_debit' => $this->request->boolean('auto_debit'),
        ]);

        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/savings');
    }

    public function contribute(string $id): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate(['amount' => 'required|amount|max:1000000']);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->savings->contribute((int) $user['id'], (int) $id, to_minor($data['amount']));
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/savings');
    }

    public function close(string $id): Response
    {
        $user = $this->requireUser();
        $result = $this->savings->close((int) $user['id'], (int) $id);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/savings');
    }
}
