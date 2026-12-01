<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Manually recorded multi-asset portfolios. Veltron does not hold or control
 * these assets — the module is a bookkeeping and performance view only.
 */
final class PortfolioService
{
    public function __construct(
        private readonly MarketDataService $market,
        private readonly SubscriptionService $subscriptions
    ) {
    }

    /** @return array<int,array<string,mixed>> */
    public function portfolios(int $userId): array
    {
        $portfolios = Database::all('SELECT * FROM portfolios WHERE user_id = :id ORDER BY is_default DESC, id ASC', ['id' => $userId]);
        foreach ($portfolios as &$portfolio) {
            $assets = $this->assets((int) $portfolio['id']);
            $prices = $this->market->pricesForSymbols(array_column($assets, 'symbol'));
            $value = 0;
            $cost = 0;
            foreach ($assets as $asset) {
                $price = (float) ($prices[strtoupper((string) $asset['symbol'])] ?? 0);
                $value += (int) round(((float) $asset['quantity']) * $price * 100);
                $cost += (int) $asset['cost_basis_minor'];
            }
            $portfolio['assets_count'] = count($assets);
            $portfolio['market_value_minor'] = $value;
            $portfolio['cost_basis_minor'] = $cost;
            $portfolio['unrealized_minor'] = $value - $cost;
        }
        unset($portfolio);
        return $portfolios;
    }

    /** @return array<int,array<string,mixed>> */
    public function assets(int $portfolioId): array
    {
        return Database::all('SELECT * FROM portfolio_assets WHERE portfolio_id = :id ORDER BY id ASC', ['id' => $portfolioId]);
    }

    public function find(int $portfolioId, int $userId): ?array
    {
        return Database::first('SELECT * FROM portfolios WHERE id = :id AND user_id = :user', ['id' => $portfolioId, 'user' => $userId]);
    }

    public function create(int $userId, string $name, string $currency, ?string $description): array
    {
        $limit = $this->subscriptions->limit($userId, 'portfolio.limit');
        if ($limit !== null) {
            $count = (int) Database::scalar('SELECT COUNT(*) FROM portfolios WHERE user_id = :id', ['id' => $userId]);
            if ($count >= $limit) {
                return ['ok' => false, 'message' => 'Your plan allows ' . $limit . ' portfolio(s). Upgrade to create more.'];
            }
        }
        $isFirst = (int) Database::scalar('SELECT COUNT(*) FROM portfolios WHERE user_id = :id', ['id' => $userId]) === 0;
        Database::insert('portfolios', [
            'uuid' => uuid(),
            'user_id' => $userId,
            'name' => $name,
            'base_currency' => $currency,
            'description' => $description,
            'is_default' => $isFirst ? 1 : 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return ['ok' => true, 'message' => 'Portfolio created.'];
    }

    public function addAsset(int $userId, int $portfolioId, array $data): array
    {
        $portfolio = $this->find($portfolioId, $userId);
        if ($portfolio === null) {
            return ['ok' => false, 'message' => 'Portfolio not found.'];
        }
        $symbol = strtoupper(trim((string) $data['symbol']));
        $quantity = $this->normaliseQuantity($data['quantity']);
        $priceMinor = (int) $data['price_minor'];
        if ($quantity <= 0 || $priceMinor <= 0) {
            return ['ok' => false, 'message' => 'Enter a quantity and price greater than zero.'];
        }

        Database::transaction(function () use ($portfolioId, $symbol, $data, $quantity, $priceMinor): void {
            $asset = Database::first(
                'SELECT * FROM portfolio_assets WHERE portfolio_id = :pid AND symbol = :symbol',
                ['pid' => $portfolioId, 'symbol' => $symbol]
            );
            $cost = (int) round($quantity * $priceMinor);
            if ($asset === null) {
                Database::insert('portfolio_assets', [
                    'portfolio_id' => $portfolioId,
                    'symbol' => $symbol,
                    'name' => (string) ($data['name'] ?? $symbol),
                    'asset_type' => (string) ($data['asset_type'] ?? 'crypto'),
                    'quantity' => $this->formatQuantity($quantity),
                    'cost_basis_minor' => $cost,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $assetId = (int) Database::connection()->lastInsertId();
            } else {
                $assetId = (int) $asset['id'];
                Database::update('portfolio_assets', [
                    'quantity' => $this->formatQuantity((float) $asset['quantity'] + $quantity),
                    'cost_basis_minor' => (int) $asset['cost_basis_minor'] + $cost,
                    'name' => (string) ($data['name'] ?? $asset['name']),
                    'updated_at' => now(),
                ], 'id = :id', ['id' => $assetId]);
            }
            Database::insert('portfolio_transactions', [
                'portfolio_id' => $portfolioId,
                'asset_id' => $assetId,
                'type' => 'buy',
                'quantity' => $this->formatQuantity($quantity),
                'price_minor' => $priceMinor,
                'fee_minor' => 0,
                'note' => 'Recorded purchase',
                'executed_at' => $data['executed_at'] ?? now(),
                'created_at' => now(),
            ]);
            Database::update('portfolios', ['updated_at' => now()], 'id = :id', ['id' => $portfolioId]);
        });

        return ['ok' => true, 'message' => $symbol . ' added to the portfolio.'];
    }

    public function sell(int $userId, int $portfolioId, int $assetId, string $quantity, int $priceMinor): array
    {
        $portfolio = $this->find($portfolioId, $userId);
        if ($portfolio === null) {
            return ['ok' => false, 'message' => 'Portfolio not found.'];
        }
        $asset = Database::first(
            'SELECT * FROM portfolio_assets WHERE id = :id AND portfolio_id = :pid',
            ['id' => $assetId, 'pid' => $portfolioId]
        );
        if ($asset === null) {
            return ['ok' => false, 'message' => 'Asset not found.'];
        }
        $sellQty = $this->normaliseQuantity($quantity);
        $held = (float) $asset['quantity'];
        if ($sellQty <= 0 || $sellQty > $held + 0.0000000001) {
            return ['ok' => false, 'message' => 'Enter a quantity between zero and your recorded holding.'];
        }
        if ($priceMinor <= 0) {
            return ['ok' => false, 'message' => 'Enter a sale price greater than zero.'];
        }

        Database::transaction(function () use ($asset, $assetId, $portfolioId, $sellQty, $priceMinor, $held): void {
            $remaining = max(0, $held - $sellQty);
            $costBasis = (int) $asset['cost_basis_minor'];
            $remainingCost = $held > 0 ? (int) round($costBasis * ($remaining / $held)) : 0;
            Database::update('portfolio_assets', [
                'quantity' => $this->formatQuantity($remaining),
                'cost_basis_minor' => $remainingCost,
                'updated_at' => now(),
            ], 'id = :id', ['id' => $assetId]);
            Database::insert('portfolio_transactions', [
                'portfolio_id' => $portfolioId,
                'asset_id' => $assetId,
                'type' => 'sell',
                'quantity' => $this->formatQuantity($sellQty),
                'price_minor' => $priceMinor,
                'fee_minor' => 0,
                'note' => 'Recorded sale',
                'executed_at' => now(),
                'created_at' => now(),
            ]);
        });

        return ['ok' => true, 'message' => 'Sale recorded for ' . $asset['symbol'] . '.'];
    }

    /** @return array<int,array<string,mixed>> */
    public function transactions(int $portfolioId, int $limit = 50): array
    {
        return Database::all(
            'SELECT t.*, a.symbol FROM portfolio_transactions t
             LEFT JOIN portfolio_assets a ON a.id = t.asset_id
             WHERE t.portfolio_id = :id ORDER BY t.id DESC LIMIT ' . max(1, min(200, $limit)),
            ['id' => $portfolioId]
        );
    }

    public function summary(int $portfolioId): array
    {
        $assets = $this->assets($portfolioId);
        $prices = $this->market->pricesForSymbols(array_column($assets, 'symbol'));
        $rows = [];
        $value = 0;
        $cost = 0;
        foreach ($assets as $asset) {
            $quantity = (float) $asset['quantity'];
            $price = (float) ($prices[strtoupper((string) $asset['symbol'])] ?? 0);
            $marketValue = (int) round($quantity * $price * 100);
            $assetCost = (int) $asset['cost_basis_minor'];
            $value += $marketValue;
            $cost += $assetCost;
            $rows[] = array_merge($asset, [
                'current_price' => $price,
                'market_value_minor' => $marketValue,
                'unrealized_minor' => $marketValue - $assetCost,
                'unrealized_pct' => $assetCost > 0 ? round((($marketValue - $assetCost) / $assetCost) * 100, 2) : 0,
            ]);
        }
        return [
            'assets' => $rows,
            'market_value_minor' => $value,
            'cost_basis_minor' => $cost,
            'unrealized_minor' => $value - $cost,
            'priced' => $prices !== [],
        ];
    }

    public function totalValue(int $userId): array
    {
        $value = 0;
        $cost = 0;
        foreach ($this->portfolios($userId) as $portfolio) {
            $value += (int) $portfolio['market_value_minor'];
            $cost += (int) $portfolio['cost_basis_minor'];
        }
        return ['value_minor' => $value, 'cost_minor' => $cost, 'unrealized_minor' => $value - $cost];
    }

    private function normaliseQuantity(string|float $quantity): float
    {
        $value = (float) preg_replace('/[^0-9.]/', '', (string) $quantity);
        return $value > 0 ? $value : 0.0;
    }

    private function formatQuantity(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 10, '.', ''), '0'), '.') ?: '0';
    }
}
