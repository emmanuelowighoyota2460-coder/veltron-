<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;

/**
 * Cryptocurrency market information (read-only).
 *
 * Veltron does not custody crypto. Prices are provided by a licensed third-party
 * data provider and are clearly labelled as informational in the interface.
 */
final class MarketDataService
{
    private const API = 'https://api.coingecko.com/api/v3';

    /**
     * @return array{ok:bool,data:array<int,array<string,mixed>>,fetched_at:?string,stale:bool,message:?string}
     */
    public function markets(int $perPage = 50): array
    {
        $key = 'markets_' . $perPage;
        $cached = $this->cache($key, (int) Config::get('services.market.cache_ttl', 60));
        if ($cached !== null) {
            return ['ok' => true, 'data' => $cached['payload'], 'fetched_at' => $cached['fetched_at'], 'stale' => false, 'message' => null];
        }

        $response = $this->request('/coins/markets', [
            'vs_currency' => 'usd',
            'order' => 'market_cap_desc',
            'per_page' => $perPage,
            'page' => 1,
            'sparkline' => 'true',
            'price_change_percentage' => '24h',
        ]);

        if ($response === null) {
            $stale = $this->cache($key, 0, true);
            return [
                'ok' => $stale !== null,
                'data' => $stale['payload'] ?? [],
                'fetched_at' => $stale['fetched_at'] ?? null,
                'stale' => $stale !== null,
                'message' => 'Live market data is temporarily unavailable' . ($stale !== null ? ' — showing the last cached snapshot.' : '.'),
            ];
        }

        $normalised = array_map(static fn (array $coin): array => [
            'id' => (string) ($coin['id'] ?? ''),
            'symbol' => strtoupper((string) ($coin['symbol'] ?? '')),
            'name' => (string) ($coin['name'] ?? ''),
            'image' => (string) ($coin['image'] ?? ''),
            'price' => (float) ($coin['current_price'] ?? 0),
            'market_cap' => (float) ($coin['market_cap'] ?? 0),
            'volume' => (float) ($coin['total_volume'] ?? 0),
            'change_24h' => (float) ($coin['price_change_percentage_24h'] ?? 0),
            'high_24h' => (float) ($coin['high_24h'] ?? 0),
            'low_24h' => (float) ($coin['low_24h'] ?? 0),
            'sparkline' => $coin['sparkline_in_7d']['price'] ?? [],
        ], is_array($response) ? $response : []);

        $this->store($key, $normalised);
        return ['ok' => true, 'data' => $normalised, 'fetched_at' => now(), 'stale' => false, 'message' => null];
    }

    /** @return array<int,float> */
    public function chart(string $coinId, int $days = 7): array
    {
        $coinId = preg_replace('/[^a-z0-9\-]/i', '', $coinId) ?? '';
        if ($coinId === '') {
            return [];
        }
        $key = 'chart_' . $coinId . '_' . $days;
        $cached = $this->cache($key, 300);
        if ($cached !== null) {
            return $cached['payload'];
        }
        $response = $this->request('/coins/' . $coinId . '/market_chart', [
            'vs_currency' => 'usd',
            'days' => $days,
        ]);
        $prices = [];
        if (is_array($response) && isset($response['prices']) && is_array($response['prices'])) {
            foreach (array_slice($response['prices'], -180) as $point) {
                if (is_array($point) && isset($point[1]) && is_numeric($point[1])) {
                    $prices[] = (float) $point[1];
                }
            }
        }
        if ($prices !== []) {
            $this->store($key, $prices);
        }
        return $prices;
    }

    /**
     * Latest USD price for each symbol, from the cached market table.
     *
     * @param array<int,string> $symbols
     * @return array<string,float>
     */
    public function pricesForSymbols(array $symbols): array
    {
        $markets = $this->markets(100)['data'];
        $map = [];
        foreach ($markets as $coin) {
            $map[strtoupper((string) $coin['symbol'])] = (float) $coin['price'];
            $map[strtolower((string) $coin['symbol'])] = (float) $coin['price'];
        }
        $result = [];
        foreach ($symbols as $symbol) {
            $upper = strtoupper($symbol);
            $result[$upper] = $map[$upper] ?? 0.0;
        }
        return $result;
    }

    public function findCoin(string $idOrSymbol): ?array
    {
        foreach ($this->markets(100)['data'] as $coin) {
            if (strtolower((string) $coin['id']) === strtolower($idOrSymbol)
                || strtoupper((string) $coin['symbol']) === strtoupper($idOrSymbol)) {
                return $coin;
            }
        }
        return null;
    }

    private function cache(string $key, int $ttlSeconds, bool $includeExpired = false): ?array
    {
        $row = Database::first('SELECT payload, fetched_at FROM market_cache WHERE cache_key = :key', ['key' => $key]);
        if ($row === null) {
            return null;
        }
        $age = time() - strtotime((string) $row['fetched_at']);
        if (!$includeExpired && $age > $ttlSeconds) {
            return null;
        }
        $payload = json_decode((string) $row['payload'], true);
        return is_array($payload) ? ['payload' => $payload, 'fetched_at' => $row['fetched_at']] : null;
    }

    private function store(string $key, array $payload): void
    {
        $now = now();
        $existing = Database::first('SELECT id FROM market_cache WHERE cache_key = :key', ['key' => $key]);
        $data = ['payload' => json_encode($payload, JSON_UNESCAPED_SLASHES), 'fetched_at' => $now];
        if ($existing === null) {
            Database::insert('market_cache', ['cache_key' => $key, 'payload' => $data['payload'], 'fetched_at' => $now]);
        } else {
            Database::update('market_cache', $data, 'id = :id', ['id' => $existing['id']]);
        }
    }

    private function request(string $path, array $query): ?array
    {
        $url = self::API . $path . '?' . http_build_query($query);
        $headers = ['Accept: application/json', 'User-Agent: VeltronDigital/1.0'];
        $apiKey = (string) Config::get('services.market.api_key', '');
        if ($apiKey !== '' && strtolower((string) Config::get('services.market.provider', 'coingecko')) === 'coingecko') {
            $headers[] = 'x-cg-demo-api-key: ' . $apiKey;
        }

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_CONNECTTIMEOUT => 8,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($raw) || $status < 200 || $status >= 300) {
            Logger::warning('market', 'Market data request failed', ['status' => $status]);
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
