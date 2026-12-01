<?php
declare(strict_types=1);

namespace App\Core;

final class RateLimiter
{
    /**
     * Record a hit and report whether the caller is still within the limit.
     *
     * @return array{allowed:bool,remaining:int,retry_after:int}
     */
    public static function hit(string $bucket, int $max, int $windowMinutes): array
    {
        $key = hash('sha256', $bucket);
        $now = time();
        $windowSeconds = max(60, $windowMinutes * 60);

        try {
            // Reset the bucket when the window has elapsed.
            Database::execute(
                'UPDATE rate_limits SET hits = 0, reset_at = :reset WHERE bucket = :bucket AND reset_at <= :now',
                ['reset' => $now + $windowSeconds, 'bucket' => $key, 'now' => $now]
            );
            try {
                Database::insert('rate_limits', [
                    'bucket' => $key,
                    'hits' => 0,
                    'reset_at' => $now + $windowSeconds,
                    'updated_at' => $now,
                ]);
            } catch (\PDOException) {
                // Row already exists (or a concurrent request created it).
            }
            Database::execute(
                'UPDATE rate_limits SET hits = hits + 1, updated_at = :now WHERE bucket = :bucket',
                ['now' => $now, 'bucket' => $key]
            );
            $row = Database::first('SELECT hits, reset_at FROM rate_limits WHERE bucket = :bucket', ['bucket' => $key]);
            if ($row === null) {
                return ['allowed' => true, 'remaining' => $max, 'retry_after' => 0];
            }
            $hits = (int) $row['hits'];
            return [
                'allowed' => $hits <= $max,
                'remaining' => max(0, $max - $hits),
                'retry_after' => max(0, (int) $row['reset_at'] - $now),
            ];
        } catch (\Throwable) {
            // Never let the limiter take the platform down; log and allow.
            Logger::warning('security', 'Rate limiter unavailable', ['bucket' => $bucket]);
            return ['allowed' => true, 'remaining' => $max, 'retry_after' => 0];
        }
    }

    public static function clear(string $bucket): void
    {
        Database::execute('DELETE FROM rate_limits WHERE bucket = :bucket', ['bucket' => hash('sha256', $bucket)]);
    }

    public static function prune(): void
    {
        Database::execute('DELETE FROM rate_limits WHERE reset_at < :now', ['now' => time() - 3600]);
    }
}
