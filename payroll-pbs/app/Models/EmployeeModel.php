<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class EmployeeModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function listWithFilters(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = "SELECT e.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       ba.bank_name AS primary_bank_name,
                       ba.account_number AS primary_account_number
                FROM employees e
                INNER JOIN divisions d ON d.id = e.division_id
                LEFT JOIN bank_accounts ba ON ba.employee_id = e.id AND ba.is_primary = 1 AND ba.is_active = 1
                WHERE 1 = 1";

        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND e.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND e.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['department'])) {
            $sql .= ' AND e.department = :department';
            $params[':department'] = $filters['department'];
        }

        if (!empty($filters['position'])) {
            $sql .= ' AND e.position = :position';
            $params[':position'] = $filters['position'];
        }

        $status = $filters['employment_status'] ?? 'ACTIVE';
        if ($status !== 'ALL' && in_array($status, ['ACTIVE', 'INACTIVE', 'RESIGNED'], true)) {
            $sql .= ' AND e.employment_status = :employment_status';
            $params[':employment_status'] = $status;
        }

        $sql .= ' ORDER BY e.id DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getFilterOptions(?int $scopedDivisionId): array
    {
        $where = '';
        $params = [];
        if ($scopedDivisionId !== null) {
            $where = ' WHERE division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        }

        $stmtDept = $this->db->prepare(
            "SELECT DISTINCT department FROM employees{$where}" .
            ($where === '' ? ' WHERE' : ' AND') .
            " department IS NOT NULL AND department <> '' ORDER BY department ASC"
        );
        $stmtDept->execute($params);

        $stmtPos = $this->db->prepare(
            "SELECT DISTINCT position FROM employees{$where}" .
            ($where === '' ? ' WHERE' : ' AND') .
            " position IS NOT NULL AND position <> '' ORDER BY position ASC"
        );
        $stmtPos->execute($params);

        return [
            'departments' => $stmtDept->fetchAll(PDO::FETCH_COLUMN),
            'positions' => $stmtPos->fetchAll(PDO::FETCH_COLUMN),
        ];
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT e.*,
                    d.code AS division_code,
                    d.name AS division_name,
                    u.username AS archived_by_username,
                    u.full_name AS archived_by_name
             FROM employees e
             INNER JOIN divisions d ON d.id = e.division_id
             LEFT JOIN users u ON u.id = e.archived_by
             WHERE e.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function nikExists(string $nik, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->db->prepare('SELECT 1 FROM employees WHERE nik = :nik AND id <> :id LIMIT 1');
            $stmt->execute([':nik' => $nik, ':id' => $excludeId]);
        } else {
            $stmt = $this->db->prepare('SELECT 1 FROM employees WHERE nik = :nik LIMIT 1');
            $stmt->execute([':nik' => $nik]);
        }
        return (bool)$stmt->fetchColumn();
    }

    public function emailExists(string $email, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->db->prepare('SELECT 1 FROM employees WHERE email = :email AND id <> :id LIMIT 1');
            $stmt->execute([':email' => $email, ':id' => $excludeId]);
        } else {
            $stmt = $this->db->prepare('SELECT 1 FROM employees WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $email]);
        }
        return (bool)$stmt->fetchColumn();
    }

    public function create(array $data): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO employees (
                division_id, department, nik, full_name, photo_path,
                birth_place, birth_date, gender, position, contract_type,
                join_date, contract_end_date, employment_status,
                phone, email, npwp, ptkp_status, address
            ) VALUES (
                :division_id, :department, :nik, :full_name, :photo_path,
                :birth_place, :birth_date, :gender, :position, :contract_type,
                :join_date, :contract_end_date, :employment_status,
                :phone, :email, :npwp, :ptkp_status, :address
            )'
        );

        $stmt->execute([
            ':division_id' => $data['division_id'],
            ':department' => $data['department'],
            ':nik' => $data['nik'],
            ':full_name' => $data['full_name'],
            ':photo_path' => $data['photo_path'],
            ':birth_place' => $data['birth_place'],
            ':birth_date' => $data['birth_date'],
            ':gender' => $data['gender'],
            ':position' => $data['position'],
            ':contract_type' => $data['contract_type'],
            ':join_date' => $data['join_date'],
            ':contract_end_date' => $data['contract_end_date'],
            ':employment_status' => $data['employment_status'],
            ':phone' => $data['phone'],
            ':email' => $data['email'],
            ':npwp' => $data['npwp'],
            ':ptkp_status' => $data['ptkp_status'],
            ':address' => $data['address'],
        ]);

        return (int)$this->db->lastInsertId();
    }

    public function update(int $id, array $data): void
    {
        $stmt = $this->db->prepare(
            'UPDATE employees SET
                division_id = :division_id,
                department = :department,
                nik = :nik,
                full_name = :full_name,
                photo_path = :photo_path,
                birth_place = :birth_place,
                birth_date = :birth_date,
                gender = :gender,
                position = :position,
                contract_type = :contract_type,
                join_date = :join_date,
                contract_end_date = :contract_end_date,
                employment_status = :employment_status,
                phone = :phone,
                email = :email,
                npwp = :npwp,
                ptkp_status = :ptkp_status,
                address = :address
             WHERE id = :id'
        );

        $stmt->execute([
            ':division_id' => $data['division_id'],
            ':department' => $data['department'],
            ':nik' => $data['nik'],
            ':full_name' => $data['full_name'],
            ':photo_path' => $data['photo_path'],
            ':birth_place' => $data['birth_place'],
            ':birth_date' => $data['birth_date'],
            ':gender' => $data['gender'],
            ':position' => $data['position'],
            ':contract_type' => $data['contract_type'],
            ':join_date' => $data['join_date'],
            ':contract_end_date' => $data['contract_end_date'],
            ':employment_status' => $data['employment_status'],
            ':phone' => $data['phone'],
            ':email' => $data['email'],
            ':npwp' => $data['npwp'],
            ':ptkp_status' => $data['ptkp_status'],
            ':address' => $data['address'],
            ':id' => $id,
        ]);
    }

    public function archive(int $id, int $archivedByUserId, string $status = 'INACTIVE'): void
    {
        $targetStatus = in_array($status, ['INACTIVE', 'RESIGNED'], true) ? $status : 'INACTIVE';

        $stmt = $this->db->prepare(
            'UPDATE employees
             SET employment_status = :status,
                 archived_at = NOW(),
                 archived_by = :archived_by
             WHERE id = :id'
        );
        $stmt->execute([
            ':status' => $targetStatus,
            ':archived_by' => $archivedByUserId,
            ':id' => $id,
        ]);
    }

    public function getAuditHistoryForEmployee(int $employeeId, int $limit = 35): array
    {
        $limit = max(1, min(100, $limit));
        $stmt = $this->db->prepare(
            "SELECT a.*, u.username, u.full_name, u.role
             FROM audit_logs a
             LEFT JOIN users u ON u.id = a.user_id
             WHERE (a.entity_type = 'employees' AND a.entity_id = :emp_id)
                OR (a.entity_type = 'bank_accounts' AND a.entity_id IN (
                    SELECT id FROM bank_accounts WHERE employee_id = :emp_id_ba
                ))
                OR (a.entity_type = 'employee_salary_components' AND a.entity_id IN (
                    SELECT id FROM employee_salary_components WHERE employee_id = :emp_id_sc
                ))
             ORDER BY a.id DESC
             LIMIT " . $limit
        );
        $stmt->execute([
            ':emp_id' => $employeeId,
            ':emp_id_ba' => $employeeId,
            ':emp_id_sc' => $employeeId,
        ]);
        return $stmt->fetchAll();
    }
}
