<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use App\Core\Database;

final class AuditService
{
    public static function log(
        ?int $userId,
        string $action,
        ?string $entity = null,
        int|string|null $entityId = null,
        array $meta = []
    ): void {
        try {
            Database::insert('audit_logs', [
                'user_id' => $userId,
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId === null ? null : (string) $entityId,
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
                'meta' => $meta === [] ? null : json_encode(Logger::redact($meta), JSON_UNESCAPED_SLASHES),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Logger::error('audit', 'Unable to write audit log', ['exception' => $e->getMessage()]);
        }
    }
}
