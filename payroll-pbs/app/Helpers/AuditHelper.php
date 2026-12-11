<?php

declare(strict_types=1);

namespace App\Helpers;

use App\Core\Database;
use Throwable;

final class AuditHelper
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_hash',
        'current_password',
        'new_password',
        'confirm_password',
        '_csrf_token',
        'csrf_token',
        'token',
        'secret',
    ];

    public static function log(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $overrideUserId = null,
        ?int $overrideDivisionId = null
    ): void {
        try {
            $authUser = $_SESSION['auth_user'] ?? null;
            $userId = $overrideUserId ?? (isset($authUser['id']) ? (int)$authUser['id'] : null);
            $divisionId = $overrideDivisionId ?? (isset($authUser['division_id']) && $authUser['division_id'] !== null ? (int)$authUser['division_id'] : null);

            $sanitizedOld = $oldValues !== null ? self::sanitizePayload($oldValues) : null;
            $sanitizedNew = $newValues !== null ? self::sanitizePayload($newValues) : null;

            $pdo = Database::getConnection();
            $stmt = $pdo->prepare(
                'INSERT INTO audit_logs (user_id, division_id, action, entity_type, entity_id, old_values, new_values, ip_address, user_agent)
                 VALUES (:user_id, :division_id, :action, :entity_type, :entity_id, :old_values, :new_values, :ip_address, :user_agent)'
            );

            $stmt->execute([
                ':user_id' => $userId,
                ':division_id' => $divisionId,
                ':action' => $action,
                ':entity_type' => $entityType,
                ':entity_id' => $entityId,
                ':old_values' => $sanitizedOld !== null ? json_encode($sanitizedOld, JSON_UNESCAPED_UNICODE) : null,
                ':new_values' => $sanitizedNew !== null ? json_encode($sanitizedNew, JSON_UNESCAPED_UNICODE) : null,
                ':ip_address' => SecurityHelper::clientIp(),
                ':user_agent' => SecurityHelper::userAgent(),
            ]);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] Audit log write failed: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
        }
    }

    private static function sanitizePayload(array $payload): array
    {
        $clean = [];
        foreach ($payload as $key => $value) {
            $keyLower = strtolower((string)$key);
            if (in_array($keyLower, self::SENSITIVE_KEYS, true)) {
                $clean[$key] = '[REDACTED]';
                continue;
            }
            if (is_array($value)) {
                $clean[$key] = self::sanitizePayload($value);
            } else {
                $clean[$key] = $value;
            }
        }
        return $clean;
    }
}
