<?php
declare(strict_types=1);

namespace App\Services\Payments;

use App\Core\Logger;

abstract class AbstractGateway implements PaymentGateway
{
    /**
     * @return array{status:int,body:array<string,mixed>,raw:string}|null
     */
    protected function httpJson(string $method, string $url, ?array $body = null, array $headers = []): ?array
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'Content-Type: application/json'], $headers),
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
        ];
        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
        }
        curl_setopt_array($ch, $options);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);

        if (!is_string($raw)) {
            Logger::error('payments', 'Gateway request failed', ['url' => $url]);
            return null;
        }
        $decoded = json_decode($raw, true);
        return ['status' => $status, 'body' => is_array($decoded) ? $decoded : [], 'raw' => $raw];
    }

    protected function header(array $headers, string $name): ?string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) === strtolower($name)) {
                return is_array($value) ? (string) ($value[0] ?? '') : (string) $value;
            }
        }
        return null;
    }

    protected function minorToMajor(int $minor): float
    {
        return round($minor / 100, 2);
    }
}
