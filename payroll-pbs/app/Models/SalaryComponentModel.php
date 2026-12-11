<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class SalaryComponentModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public static function buildScopeKey(?int $divisionId): string
    {
        return $divisionId === null ? 'GLOBAL' : 'DIV_' . $divisionId;
    }

    public function listWithFilters(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = "SELECT sct.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       uc.username AS created_by_username,
                       uu.username AS updated_by_username
                FROM salary_component_types sct
                LEFT JOIN divisions d ON d.id = sct.division_id
                LEFT JOIN users uc ON uc.id = sct.created_by
                LEFT JOIN users uu ON uu.id = sct.updated_by
                WHERE 1 = 1";

        $params = [];

        if ($scopedDivisionId !== null) {
            // Admin divisi melihat komponen GLOBAL + komponen divisinya sendiri
            $sql .= ' AND (sct.division_id IS NULL OR sct.division_id = :scoped_division_id)';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['scope'])) {
            if ($filters['scope'] === 'GLOBAL') {
                $sql .= ' AND sct.division_id IS NULL';
            } elseif (str_starts_with((string)$filters['scope'], 'DIV_')) {
                $divId = (int)substr((string)$filters['scope'], 4);
                if ($divId > 0) {
                    $sql .= ' AND sct.division_id = :filter_division_id';
                    $params[':filter_division_id'] = $divId;
                }
            }
        }

        if (!empty($filters['category']) && in_array($filters['category'], ['EARNING', 'DEDUCTION'], true)) {
            $sql .= ' AND sct.category = :category';
            $params[':category'] = $filters['category'];
        }

        if (!empty($filters['component_group']) && in_array($filters['component_group'], ['FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION'], true)) {
            $sql .= ' AND sct.component_group = :component_group';
            $params[':component_group'] = $filters['component_group'];
        }

        $status = $filters['status'] ?? 'ACTIVE';
        if ($status === 'ACTIVE') {
            $sql .= ' AND sct.is_active = 1';
        } elseif ($status === 'INACTIVE') {
            $sql .= ' AND sct.is_active = 0';
        }

        $sql .= ' ORDER BY (sct.division_id IS NOT NULL) ASC, sct.division_id ASC, sct.sort_order ASC, sct.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getAvailableForDivision(int $divisionId, bool $activeOnly = true): array
    {
        $sql = "SELECT sct.*, d.code AS division_code, d.name AS division_name
                FROM salary_component_types sct
                LEFT JOIN divisions d ON d.id = sct.division_id
                WHERE (sct.division_id IS NULL OR sct.division_id = :division_id)";
        if ($activeOnly) {
            $sql .= ' AND sct.is_active = 1';
        }
        $sql .= ' ORDER BY (sct.division_id IS NOT NULL) ASC, sct.sort_order ASC, sct.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute([':division_id' => $divisionId]);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT sct.*,
                    d.code AS division_code,
                    d.name AS division_name,
                    uc.username AS created_by_username,
                    uu.username AS updated_by_username
             FROM salary_component_types sct
             LEFT JOIN divisions d ON d.id = sct.division_id
             LEFT JOIN users uc ON uc.id = sct.created_by
             LEFT JOIN users uu ON uu.id = sct.updated_by
             WHERE sct.id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function canAccess(array $component, string $role, ?int $scopedDivisionId): bool
    {
        if ($role === 'DIREKTUR') {
            return true;
        }
        if ($component['division_id'] === null) {
            return true; // read-only visibility untuk komponen global
        }
        return $scopedDivisionId !== null && (int)$component['division_id'] === $scopedDivisionId;
    }

    public function canManage(array $component, string $role, ?int $scopedDivisionId): bool
    {
        if ($role === 'DIREKTUR') {
            return true;
        }
        if ($component['division_id'] === null) {
            return false; // Komponen global hanya boleh dikelola Direktur
        }
        return $scopedDivisionId !== null && (int)$component['division_id'] === $scopedDivisionId;
    }

    /**
     * Memeriksa konflik kode komponen:
     * 1. Di scope yang sama (GLOBAL atau DIV_X), kode tidak boleh duplikat.
     * 2. Komponen divisi tidak boleh menimpa kode komponen sistem GLOBAL (is_system = 1),
     *    sedangkan komponen divisi Interior & Eksterior bebas memakai kode yang sama tanpa bentrok.
     */
    public function hasCodeConflict(string $code, ?int $divisionId, ?int $excludeId = null): ?string
    {
        $scopeKey = self::buildScopeKey($divisionId);
        $code = strtoupper(trim($code));

        $sql = 'SELECT id, scope_key, name FROM salary_component_types WHERE scope_key = :scope_key AND code = :code';
        $params = [':scope_key' => $scopeKey, ':code' => $code];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $sameScope = $stmt->fetch();
        if ($sameScope) {
            return 'Kode komponen "' . $code . '" sudah digunakan pada scope ' . ($divisionId === null ? 'Global' : 'divisi ini') . '.';
        }

        if ($divisionId !== null) {
            $stmtSys = $this->db->prepare(
                'SELECT id, name FROM salary_component_types WHERE scope_key = \'GLOBAL\' AND is_system = 1 AND code = :code LIMIT 1'
            );
            $stmtSys->execute([':code' => $code]);
            $sysRow = $stmtSys->fetch();
            if ($sysRow) {
                return 'Kode "' . $code . '" merupakan kode komponen sistem Global (' . $sysRow['name'] . ') yang dilindungi.';
            }
        }

        return null;
    }

    public function create(array $data): int
    {
        $divisionId = $data['division_id'] !== null ? (int)$data['division_id'] : null;
        $scopeKey = self::buildScopeKey($divisionId);

        $stmt = $this->db->prepare(
            'INSERT INTO salary_component_types (
                division_id, scope_key, code, name, category, component_group,
                is_fixed, calculation_method, description, is_system, is_active,
                sort_order, notes, created_by, updated_by
            ) VALUES (
                :division_id, :scope_key, :code, :name, :category, :component_group,
                :is_fixed, :calculation_method, :description, 0, :is_active,
                :sort_order, :notes, :created_by, :updated_by
            )'
        );

        $stmt->execute([
            ':division_id' => $divisionId,
            ':scope_key' => $scopeKey,
            ':code' => strtoupper(trim((string)$data['code'])),
            ':name' => $data['name'],
            ':category' => $data['category'],
            ':component_group' => $data['component_group'],
            ':is_fixed' => (int)$data['is_fixed'],
            ':calculation_method' => $data['calculation_method'],
            ':description' => $data['description'],
            ':is_active' => (int)$data['is_active'],
            ':sort_order' => (int)$data['sort_order'],
            ':notes' => $data['notes'],
            ':created_by' => $data['user_id'],
            ':updated_by' => $data['user_id'],
        ]);

        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE salary_component_types SET
                code = :code,
                name = :name,
                category = :category,
                component_group = :component_group,
                is_fixed = :is_fixed,
                calculation_method = :calculation_method,
                description = :description,
                is_active = :is_active,
                sort_order = :sort_order,
                notes = :notes,
                updated_by = :updated_by
             WHERE id = :id'
        );

        $stmt->execute([
            ':code' => strtoupper(trim((string)$data['code'])),
            ':name' => $data['name'],
            ':category' => $data['category'],
            ':component_group' => $data['component_group'],
            ':is_fixed' => (int)$data['is_fixed'],
            ':calculation_method' => $data['calculation_method'],
            ':description' => $data['description'],
            ':is_active' => (int)$data['is_active'],
            ':sort_order' => (int)$data['sort_order'],
            ':notes' => $data['notes'],
            ':updated_by' => $data['user_id'],
            ':id' => $id,
        ]);
    }

    public function setActiveStatus(int $id, int $isActive, int $userId, ?string $notes = null): void
    {
        $stmt = $this->db->prepare(
            'UPDATE salary_component_types
             SET is_active = :is_active,
                 notes = COALESCE(:notes, notes),
                 updated_by = :updated_by
             WHERE id = :id'
        );
        $stmt->execute([
            ':is_active' => $isActive ? 1 : 0,
            ':notes' => $notes,
            ':updated_by' => $userId,
            ':id' => $id,
        ]);
    }

    public function isUsedByEmployeeComponents(int $componentTypeId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM employee_salary_components WHERE component_type_id = :id AND is_active = 1'
        );
        $stmt->execute([':id' => $componentTypeId]);
        return (int)$stmt->fetchColumn();
    }
}
