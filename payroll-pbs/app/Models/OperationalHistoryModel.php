<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class OperationalHistoryModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function record(
        string $entityType,
        int $entityId,
        ?int $divisionId,
        string $actionType,
        ?string $oldStatus,
        ?string $newStatus,
        string $reason,
        ?array $oldSnapshot,
        ?array $newSnapshot,
        int $actedBy
    ): int {
        $stmt = $this->db->prepare(
            'INSERT INTO operational_change_histories (
                entity_type, entity_id, division_id, action_type,
                old_status, new_status, reason, old_snapshot, new_snapshot, acted_by
            ) VALUES (
                :entity_type, :entity_id, :division_id, :action_type,
                :old_status, :new_status, :reason, :old_snapshot, :new_snapshot, :acted_by
            )'
        );
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
            ':division_id' => $divisionId,
            ':action_type' => $actionType,
            ':old_status' => $oldStatus,
            ':new_status' => $newStatus,
            ':reason' => $reason,
            ':old_snapshot' => $oldSnapshot !== null ? json_encode($oldSnapshot, JSON_UNESCAPED_UNICODE) : null,
            ':new_snapshot' => $newSnapshot !== null ? json_encode($newSnapshot, JSON_UNESCAPED_UNICODE) : null,
            ':acted_by' => $actedBy,
        ]);
        return (int)$this->db->lastInsertId();
    }

    public function listByEntity(string $entityType, int $entityId, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $stmt = $this->db->prepare(
            'SELECT h.*, u.username AS actor_username, u.full_name AS actor_name, u.role AS actor_role
             FROM operational_change_histories h
             LEFT JOIN users u ON u.id = h.acted_by
             WHERE h.entity_type = :entity_type AND h.entity_id = :entity_id
             ORDER BY h.id DESC
             LIMIT ' . $limit
        );
        $stmt->execute([
            ':entity_type' => $entityType,
            ':entity_id' => $entityId,
        ]);
        return $stmt->fetchAll();
    }

    public function listRecent(?int $scopedDivisionId, array $entityTypes = [], int $limit = 40): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT h.*, d.code AS division_code, d.name AS division_name,
                       u.username AS actor_username, u.full_name AS actor_name, u.role AS actor_role
                FROM operational_change_histories h
                LEFT JOIN divisions d ON d.id = h.division_id
                LEFT JOIN users u ON u.id = h.acted_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND h.division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        }

        if ($entityTypes !== []) {
            $placeholders = [];
            foreach (array_values($entityTypes) as $idx => $type) {
                $key = ':etype_' . $idx;
                $placeholders[] = $key;
                $params[$key] = $type;
            }
            $sql .= ' AND h.entity_type IN (' . implode(', ', $placeholders) . ')';
        }

        $sql .= ' ORDER BY h.id DESC LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
