<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Config;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\PortfolioService;
use App\Services\SubscriptionService;

final class PortfolioController extends Controller
{
    public function __construct(
        Request $request,
        private readonly PortfolioService $portfolio,
        private readonly SubscriptionService $subscriptions
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $userId = (int) $user['id'];
        $portfolios = $this->portfolio->portfolios($userId);

        $selectedId = $this->request->int('portfolio', $portfolios[0]['id'] ?? 0);
        $selected = null;
        foreach ($portfolios as $portfolio) {
            if ((int) $portfolio['id'] === $selectedId) {
                $selected = $portfolio;
                break;
            }
        }
        if ($selected === null && $portfolios !== []) {
            $selected = $portfolios[0];
        }

        return $this->view('dashboard/portfolio', [
            'pageTitle' => 'Portfolio',
            'user' => $user,
            'portfolios' => $portfolios,
            'selected' => $selected,
            'summary' => $selected !== null ? $this->portfolio->summary((int) $selected['id']) : null,
            'transactions' => $selected !== null ? $this->portfolio->transactions((int) $selected['id'], 20) : [],
            'limit' => $this->subscriptions->limit($userId, 'portfolio.limit'),
            'currency' => (string) Config::get('app.currency', 'USD'),
        ], 'dashboard');
    }

    public function create(): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'name' => 'required|min:2|max:120',
                'description' => 'nullable|max:500',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->portfolio->create(
            (int) $user['id'],
            (string) $data['name'],
            (string) Config::get('app.currency', 'USD'),
            isset($data['description']) ? (string) $data['description'] : null
        );
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/portfolio');
    }

    public function addAsset(string $id): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'symbol' => 'required|min:2|max:20',
                'name' => 'nullable|max:120',
                'quantity' => 'required|numeric',
                'price' => 'required|amount',
                'asset_type' => 'nullable|in:crypto,stock,etf,commodity,cash',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->portfolio->addAsset((int) $user['id'], (int) $id, [
            'symbol' => strtoupper((string) $data['symbol']),
            'name' => $data['name'] ?? strtoupper((string) $data['symbol']),
            'quantity' => $data['quantity'],
            'price_minor' => to_minor($data['price']),
            'asset_type' => $data['asset_type'] ?? 'crypto',
        ]);
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/portfolio?portfolio=' . (int) $id);
    }

    public function sell(string $id, string $asset): Response
    {
        $user = $this->requireUser();
        try {
            $data = $this->validate([
                'quantity' => 'required|numeric',
                'price' => 'required|amount',
            ]);
        } catch (\App\Core\ValidationException $e) {
            return $this->failedValidation($e);
        }

        $result = $this->portfolio->sell(
            (int) $user['id'],
            (int) $id,
            (int) $asset,
            (string) $data['quantity'],
            to_minor($data['price'])
        );
        Session::flash($result['ok'] ? 'success' : 'danger', $result['message']);
        return $this->redirect('/portfolio?portfolio=' . (int) $id);
    }
}
