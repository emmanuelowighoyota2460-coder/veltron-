<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Services\MarketDataService;

final class MarketController extends Controller
{
    public function __construct(
        Request $request,
        private readonly MarketDataService $market
    ) {
        parent::__construct($request);
    }

    public function index(): Response
    {
        $user = $this->requireUser();
        $search = trim((string) $this->request->query('q', ''));
        $markets = $this->market->markets(60);

        $coins = $markets['data'];
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $coins = array_values(array_filter($coins, static function (array $coin) use ($needle): bool {
                return str_contains(mb_strtolower((string) $coin['name']), $needle)
                    || str_contains(mb_strtolower((string) $coin['symbol']), $needle);
            }));
        }

        $watchlist = Database::all('SELECT * FROM watchlists WHERE user_id = :id ORDER BY id DESC', ['id' => $user['id']]);

        return $this->view('dashboard/market', [
            'pageTitle' => 'Crypto Markets',
            'user' => $user,
            'coins' => $coins,
            'watchlist' => $watchlist,
            'search' => $search,
            'meta' => $markets,
            'attribution' => (string) settings('market_attribution', 'Market data is informational only. Veltron does not custody crypto.'),
            'totalMarketCap' => array_sum(array_column($coins, 'market_cap')),
        ], 'dashboard');
    }

    public function chart(): Response
    {
        $this->requireUser();
        $coin = (string) $this->request->query('coin', 'bitcoin');
        $days = (int) $this->request->query('days', 7);
        $days = in_array($days, [1, 7, 30, 90], true) ? $days : 7;

        $prices = $this->market->chart($coin, $days);
        $labels = [];
        $step = max(1, (int) floor(count($prices) / 40));
        $sampled = [];
        foreach ($prices as $index => $price) {
            if ($index % $step === 0) {
                $sampled[] = round($price, 2);
                $labels[] = date('d M H:i', time() - (count($prices) - $index) * 1800);
            }
        }

        return $this->json([
            'ok' => $sampled !== [],
            'coin' => $coin,
            'labels' => $labels,
            'prices' => $sampled,
            'source' => 'CoinGecko',
        ]);
    }

    public function watch(): Response
    {
        $user = $this->requireUser();
        $symbol = strtoupper(trim((string) $this->request->string('symbol')));
        $coinId = trim((string) $this->request->string('coin_id'));
        if ($symbol === '') {
            Session::flash('danger', 'Choose a currency to follow.');
            return $this->back('/crypto');
        }
        $exists = Database::first('SELECT id FROM watchlists WHERE user_id = :id AND symbol = :symbol', [
            'id' => $user['id'],
            'symbol' => $symbol,
        ]);
        if ($exists === null) {
            Database::insert('watchlists', [
                'user_id' => (int) $user['id'],
                'symbol' => substr($symbol, 0, 20),
                'coin_id' => $coinId !== '' ? substr($coinId, 0, 80) : null,
                'created_at' => now(),
            ]);
            Session::flash('success', $symbol . ' added to your watchlist.');
        }
        return $this->back('/crypto');
    }

    public function unwatch(string $symbol): Response
    {
        $user = $this->requireUser();
        Database::execute('DELETE FROM watchlists WHERE user_id = :id AND symbol = :symbol', [
            'id' => $user['id'],
            'symbol' => strtoupper($symbol),
        ]);
        Session::flash('success', 'Removed from your watchlist.');
        return $this->back('/crypto');
    }
}
