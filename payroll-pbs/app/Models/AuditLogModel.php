<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class AuditLogModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getLatestLogs(int $limit = 100, ?string $actionFilter = null): array
    {
        $limit = max(1, min(500, $limit));

        if ($actionFilter !== null && $actionFilter !== '') {
            $stmt = $this->db->prepare(
                'SELECT a.*, u.username, u.full_name, u.role, d.code AS division_code
                 FROM audit_logs a
                 LEFT JOIN users u ON u.id = a.user_id
                 LEFT JOIN divisions d ON d.id = a.division_id
                 WHERE a.action = :action
                 ORDER BY a.id DESC
                 LIMIT ' . $limit
            );
            $stmt->execute([':action' => $actionFilter]);
            return $stmt->fetchAll();
        }

        $stmt = $this->db->query(
            'SELECT a.*, u.username, u.full_name, u.role, d.code AS division_code
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             LEFT JOIN divisions d ON d.id = a.division_id
             ORDER BY a.id DESC
             LIMIT ' . $limit
        );
        return $stmt->fetchAll();
    }

    public function getDistinctActions(): array
    {
        $stmt = $this->db->query('SELECT DISTINCT action FROM audit_logs ORDER BY action ASC');
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
