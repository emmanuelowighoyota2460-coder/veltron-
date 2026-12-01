<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\Crypto;
use App\Core\Database;
use App\Core\Logger;

/**
 * Server-side client for the Globalgle / Tudowebs REST API.
 *
 * The API key is read from the environment or from an encrypted database
 * setting. It is never returned by any HTTP response or rendered into a view.
 */
final class TudowebsClient
{
    private ?string $resolvedKey = null;
    private bool $keyResolved = false;

    public function __construct(private readonly ?string $explicitKey = null)
    {
    }

    public function baseUrl(): string
    {
        return rtrim((string) Config::get('services.tudowebs.base_url', 'https://tudowebs.com/api/v1'), '/');
    }

    public function origin(): string
    {
        $parts = parse_url($this->baseUrl());
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) {
            return 'https://tudowebs.com';
        }
        return $parts['scheme'] . '://' . $parts['host'];
    }

    public function sandbox(): bool
    {
        return (bool) Config::get('services.tudowebs.sandbox', false);
    }

    public function apiKey(): ?string
    {
        if ($this->keyResolved) {
            return $this->resolvedKey;
        }
        $this->keyResolved = true;

        $key = $this->explicitKey ?? (string) Config::get('services.tudowebs.api_key', '');
        if ($key === '') {
            $stored = Database::first(
                "SELECT setting_value FROM system_settings WHERE setting_key = 'tudowebs_api_key' AND is_secret = 1"
            );
            if ($stored !== null && !empty($stored['setting_value'])) {
                $decrypted = Crypto::decrypt((string) $stored['setting_value']);
                $key = $decrypted ?? '';
            }
        }
        $this->resolvedKey = $key === '' ? null : $key;
        return $this->resolvedKey;
    }

    public function configured(): bool
    {
        return $this->apiKey() !== null;
    }

    /** Writes require a genuine key — the local sandbox never simulates charges. */
    public function canWrite(): bool
    {
        return $this->configured() && !$this->sandbox();
    }

    /** Resolve an API path against the base URL without hard-coding service routes. */
    public function resolveUrl(string $path): string
    {
        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }
        if (str_starts_with($path, '/v1/') || str_starts_with($path, '/api/')) {
            return $this->origin() . $path;
        }
        return $this->baseUrl() . '/' . ltrim($path, '/');
    }

    public function get(string $path, array $query = [], ?int $userId = null): ApiResponse
    {
        return $this->request('GET', $path, ['query' => $query, 'user_id' => $userId]);
    }

    public function post(string $path, array $body, ?string $idempotencyKey = null, ?int $userId = null): ApiResponse
    {
        return $this->request('POST', $path, [
            'body' => $body,
            'idempotency_key' => $idempotencyKey,
            'user_id' => $userId,
        ]);
    }

    public function request(string $method, string $path, array $options = []): ApiResponse
    {
        $method = strtoupper($method);
        $query = $options['query'] ?? [];
        $body = $options['body'] ?? null;
        $userId = isset($options['user_id']) ? (int) $options['user_id'] : null;
        $idempotencyKey = $options['idempotency_key'] ?? null;

        if ($this->sandbox()) {
            return $this->sandboxResponse($method, $path);
        }

        if (!$this->configured()) {
            return new ApiResponse(503, [], 'api_not_configured', 'The Tudowebs API key is not configured. Add TUDOWEBS_API_KEY on the server.');
        }

        $url = $this->resolveUrl($path);
        if ($query !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }

        $headers = [
            'Authorization: Bearer ' . $this->apiKey(),
            'Accept: application/json',
            'User-Agent: VeltronDigital/1.0',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $headers[] = 'Idempotency-Key: ' . $idempotencyKey;
        }

        $responseHeaders = [];
        $started = microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => max(5, (int) Config::get('services.tudowebs.timeout', 30)),
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, (string) json_encode($body, JSON_UNESCAPED_SLASHES));
        }

        $raw = curl_exec($ch);
        $error = curl_error($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        $duration = (int) round((microtime(true) - $started) * 1000);
        $decoded = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
        $data = is_array($decoded) ? $decoded : [];

        if ($raw === false) {
            $this->log($userId, $method, $path, 0, $duration, 'network_error', $error);
            Logger::error('tudowebs', 'Network error', ['endpoint' => $path, 'error' => $error]);
            return new ApiResponse(0, [], 'network_error', 'Could not reach the provider. Please try again.', 0, $duration);
        }

        $errorCode = isset($data['error']) && is_scalar($data['error']) ? (string) $data['error'] : null;
        $errorMessage = isset($data['message']) && is_scalar($data['message']) ? (string) $data['message'] : null;
        $retryAfter = isset($data['retry_after_seconds']) && is_numeric($data['retry_after_seconds'])
            ? (int) $data['retry_after_seconds']
            : (int) ($responseHeaders['retry-after'] ?? 0);

        if ($status >= 400) {
            $this->log($userId, $method, $path, $status, $duration, $errorCode, $errorMessage);
            Logger::warning('tudowebs', 'Provider error', [
                'endpoint' => $path, 'status' => $status, 'error' => $errorCode,
            ]);
        } else {
            $this->log($userId, $method, $path, $status, $duration, null, null);
        }

        $requestId = $responseHeaders['x-request-id'] ?? null;

        return new ApiResponse($status, $data, $errorCode, $errorMessage, $retryAfter, $duration, $requestId);
    }

    private function sandboxResponse(string $method, string $path): ApiResponse
    {
        $normalised = '/' . ltrim(preg_replace('#^/api#', '', $path) ?? $path, '/');

        if ($method === 'GET' && in_array($normalised, ['/v1/catalog', '/catalog'], true)) {
            return new ApiResponse(200, $this->fixture('catalog.json'));
        }
        if ($method === 'GET' && in_array($normalised, ['/v1/plan', '/plan'], true)) {
            return new ApiResponse(200, $this->fixture('plan.json'));
        }
        if ($method !== 'GET') {
            return new ApiResponse(
                503,
                [],
                'sandbox_write_blocked',
                'Sandbox mode is read-only. Configure a live API key to submit provider orders.'
            );
        }
        return new ApiResponse(200, []);
    }

    private function fixture(string $name): array
    {
        $file = BASE_PATH . '/database/fixtures/' . $name;
        if (!is_file($file)) {
            return [];
        }
        $decoded = json_decode((string) file_get_contents($file), true);
        return is_array($decoded) ? $decoded : [];
    }

    private function log(?int $userId, string $method, string $path, int $status, int $duration, ?string $errorCode, ?string $message): void
    {
        try {
            Database::insert('api_logs', [
                'user_id' => $userId,
                'method' => $method,
                'endpoint' => substr(preg_replace('/\?.*$/', '', $path) ?? $path, 0, 255),
                'status_code' => $status,
                'duration_ms' => $duration,
                'error_code' => $errorCode,
                'message' => $message === null ? null : substr($message, 0, 255),
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Logging must never break an API call.
        }
    }
}
