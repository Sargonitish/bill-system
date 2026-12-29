<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Request;

final class AuditService
{
    /**
     * @param array<string, mixed>|null $oldValues
     * @param array<string, mixed>|null $newValues
     */
    public static function log(
        ?int $userId,
        string $action,
        string $entityType,
        string|int|null $entityId,
        string $summary,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?Request $request = null
    ): void {
        Database::execute(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, summary, old_values_json, new_values_json, ip_address, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $action,
                $entityType,
                $entityId !== null ? (string) $entityId : null,
                mb_substr($summary, 0, 250),
                $oldValues !== null ? json_encode($oldValues, JSON_UNESCAPED_UNICODE) : null,
                $newValues !== null ? json_encode($newValues, JSON_UNESCAPED_UNICODE) : null,
                $request?->ip() ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'),
                $request?->userAgent() ?? substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250),
                Database::nowExpr(),
            ]
        );
    }
}
