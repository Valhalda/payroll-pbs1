<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class EmployeeSalaryComponentModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function listEmployeesSummary(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = "SELECT e.id, e.division_id, e.department, e.nik, e.full_name, e.position,
                       e.employment_status, e.ptkp_status, e.bpjs_tk_enabled, e.bpjs_kes_enabled,
                       d.code AS division_code, d.name AS division_name,
                       COUNT(CASE WHEN esc.is_active = 1 THEN 1 END) AS active_component_count,
                       COALESCE(SUM(CASE WHEN esc.is_active = 1 AND sct.code = 'GAJI_POKOK' THEN esc.amount ELSE 0 END), 0) AS base_salary,
                       COALESCE(SUM(CASE WHEN esc.is_active = 1 AND sct.component_group = 'FIXED_EARNING' THEN esc.amount ELSE 0 END), 0) AS fixed_salary_total,
                       COALESCE(SUM(CASE WHEN esc.is_active = 1 AND sct.category = 'EARNING' THEN esc.amount ELSE 0 END), 0) AS active_earning_total
                FROM employees e
                INNER JOIN divisions d ON d.id = e.division_id
                LEFT JOIN employee_salary_components esc ON esc.employee_id = e.id AND esc.is_active = 1
                LEFT JOIN salary_component_types sct ON sct.id = esc.component_type_id
                WHERE 1 = 1";

        $params = [];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND e.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND e.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        $status = $filters['employment_status'] ?? 'ACTIVE';
        if ($status !== 'ALL' && in_array($status, ['ACTIVE', 'INACTIVE', 'RESIGNED'], true)) {
            $sql .= ' AND e.employment_status = :employment_status';
            $params[':employment_status'] = $status;
        }

        $sql .= ' GROUP BY e.id, e.division_id, e.department, e.nik, e.full_name, e.position,
                           e.employment_status, e.ptkp_status, e.bpjs_tk_enabled, e.bpjs_kes_enabled,
                           d.code, d.name
                  ORDER BY d.id ASC, e.full_name ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listByEmployee(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            "SELECT esc.*,
                    sct.code AS component_code,
                    sct.name AS component_name,
                    sct.category AS component_category,
                    sct.component_group,
                    sct.calculation_method,
                    sct.division_id AS component_division_id,
                    uc.username AS created_by_username,
                    uu.username AS updated_by_username
             FROM employee_salary_components esc
             INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
             LEFT JOIN users uc ON uc.id = esc.created_by
             LEFT JOIN users uu ON uu.id = esc.updated_by
             WHERE esc.employee_id = :employee_id
             ORDER BY esc.is_active DESC, sct.sort_order ASC, esc.effective_from DESC, esc.id DESC"
        );
        $stmt->execute([':employee_id' => $employeeId]);
        return $stmt->fetchAll();
    }

    public function getActiveComponentsForEmployee(int $employeeId, ?string $asOfDate = null): array
    {
        $sql = "SELECT esc.*,
                       sct.code AS component_code,
                       sct.name AS component_name,
                       sct.category AS component_category,
                       sct.component_group,
                       sct.is_fixed,
                       sct.calculation_method
                FROM employee_salary_components esc
                INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
                WHERE esc.employee_id = :employee_id
                  AND esc.is_active = 1
                  AND sct.is_active = 1";
        $params = [':employee_id' => $employeeId];

        if ($asOfDate !== null && $asOfDate !== '') {
            $sql .= ' AND esc.effective_from <= :as_of_start
                      AND (esc.effective_to IS NULL OR esc.effective_to >= :as_of_end)';
            $params[':as_of_start'] = $asOfDate;
            $params[':as_of_end'] = $asOfDate;
        }

        $sql .= ' ORDER BY sct.sort_order ASC, esc.effective_from DESC, esc.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            "SELECT esc.*,
                    e.division_id AS employee_division_id,
                    e.full_name AS employee_name,
                    e.nik AS employee_nik,
                    sct.code AS component_code,
                    sct.name AS component_name,
                    sct.category AS component_category,
                    sct.component_group
             FROM employee_salary_components esc
             INNER JOIN employees e ON e.id = esc.employee_id
             INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
             WHERE esc.id = :id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Validasi anti-overlap tanggal efektif per (employee_id, component_type_id).
     * Mengecek seluruh rentang yang ada (baik aktif maupun historis) agar tidak ada tanggal ganda.
     */
    public function findOverlappingRange(
        int $employeeId,
        int $componentTypeId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?int $excludeId = null
    ): ?array {
        $targetEnd = ($effectiveTo !== null && $effectiveTo !== '') ? $effectiveTo : '9999-12-31';

        $sql = "SELECT id, amount, effective_from, effective_to, is_active
                FROM employee_salary_components
                WHERE employee_id = :employee_id
                  AND component_type_id = :component_type_id
                  AND effective_from <= :target_end
                  AND COALESCE(effective_to, '9999-12-31') >= :target_from";
        $params = [
            ':employee_id' => $employeeId,
            ':component_type_id' => $componentTypeId,
            ':target_end' => $targetEnd,
            ':target_from' => $effectiveFrom,
        ];

        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }

        $sql .= ' ORDER BY effective_from ASC LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function assignNew(array $data): int
    {
        $employeeId = (int)$data['employee_id'];
        $componentTypeId = (int)$data['component_type_id'];
        $divisionId = (int)$data['division_id'];
        $effectiveFrom = (string)$data['effective_from'];
        $effectiveTo = $data['effective_to'] ?: null;

        $overlap = $this->findOverlappingRange($employeeId, $componentTypeId, $effectiveFrom, $effectiveTo, null);
        if ($overlap) {
            throw new RuntimeException(
                'Tanggal efektif bertabrakan dengan catatan yang sudah ada (' .
                $overlap['effective_from'] . ' s.d. ' . ($overlap['effective_to'] ?? 'Aktif Terbuka') . '). ' .
                'Gunakan fitur Ubah Nominal (Versi Baru) jika ingin memperbarui komponen aktif.'
            );
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'INSERT INTO employee_salary_components (
                    employee_id, component_type_id, amount, effective_from, effective_to,
                    is_active, notes, created_by, updated_by
                ) VALUES (
                    :employee_id, :component_type_id, :amount, :effective_from, :effective_to,
                    1, :notes, :created_by, :updated_by
                )'
            );
            $stmt->execute([
                ':employee_id' => $employeeId,
                ':component_type_id' => $componentTypeId,
                ':amount' => $data['amount'],
                ':effective_from' => $effectiveFrom,
                ':effective_to' => $effectiveTo,
                ':notes' => $data['notes'],
                ':created_by' => $data['user_id'],
                ':updated_by' => $data['user_id'],
            ]);

            $newId = (int)$this->db->lastInsertId();

            $this->insertHistory([
                'employee_salary_component_id' => $newId,
                'employee_id' => $employeeId,
                'component_type_id' => $componentTypeId,
                'division_id' => $divisionId,
                'action_type' => 'CREATED',
                'old_amount' => null,
                'new_amount' => $data['amount'],
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo,
                'reason' => $data['reason'] ?: 'Penetapan awal komponen gaji karyawan',
                'acted_by' => $data['user_id'],
            ]);

            $this->db->commit();
            return $newId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pembaruan nominal berbasis versi:
     * Menutup baris aktif lama pada H-1 dari effective_from baru, lalu membuat baris baru + mencatat histori append-only.
     */
    public function updateAmountVersioned(int $existingId, array $data): int
    {
        $existing = $this->findById($existingId);
        if (!$existing || (int)$existing['is_active'] !== 1) {
            throw new RuntimeException('Komponen gaji aktif tidak ditemukan atau sudah dinonaktifkan.');
        }

        $employeeId = (int)$existing['employee_id'];
        $componentTypeId = (int)$existing['component_type_id'];
        $divisionId = (int)$existing['employee_division_id'];
        $newFrom = (string)$data['effective_from'];
        $newTo = $data['effective_to'] ?: null;

        if ($newFrom <= (string)$existing['effective_from']) {
            throw new RuntimeException(
                'Tanggal efektif versi baru (' . $newFrom . ') harus lebih besar dari tanggal mulai versi aktif saat ini (' .
                $existing['effective_from'] . ').'
            );
        }

        $newFromDt = new DateTimeImmutable($newFrom);
        $oldEndClosed = $newFromDt->modify('-1 day')->format('Y-m-d');

        // Cek apakah rentang versi baru atau potongan penutupan versi lama bertabrakan dengan histori lain
        $overlapNew = $this->findOverlappingRange($employeeId, $componentTypeId, $newFrom, $newTo, $existingId);
        if ($overlapNew) {
            throw new RuntimeException(
                'Tanggal efektif versi baru bertabrakan dengan rentang tanggal lain (' .
                $overlapNew['effective_from'] . ' s.d. ' . ($overlapNew['effective_to'] ?? 'Aktif Terbuka') . ').'
            );
        }

        $overlapClosedOld = $this->findOverlappingRange($employeeId, $componentTypeId, (string)$existing['effective_from'], $oldEndClosed, $existingId);
        if ($overlapClosedOld) {
            throw new RuntimeException(
                'Penutupan versi lama (' . $existing['effective_from'] . ' s.d. ' . $oldEndClosed . ') bertabrakan dengan riwayat lain.'
            );
        }

        $this->db->beginTransaction();
        try {
            $stmtClose = $this->db->prepare(
                'UPDATE employee_salary_components
                 SET effective_to = :effective_to,
                     is_active = 0,
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmtClose->execute([
                ':effective_to' => $oldEndClosed,
                ':updated_by' => $data['user_id'],
                ':id' => $existingId,
            ]);

            $stmtInsert = $this->db->prepare(
                'INSERT INTO employee_salary_components (
                    employee_id, component_type_id, amount, effective_from, effective_to,
                    is_active, notes, created_by, updated_by
                ) VALUES (
                    :employee_id, :component_type_id, :amount, :effective_from, :effective_to,
                    1, :notes, :created_by, :updated_by
                )'
            );
            $stmtInsert->execute([
                ':employee_id' => $employeeId,
                ':component_type_id' => $componentTypeId,
                ':amount' => $data['amount'],
                ':effective_from' => $newFrom,
                ':effective_to' => $newTo,
                ':notes' => $data['notes'],
                ':created_by' => $data['user_id'],
                ':updated_by' => $data['user_id'],
            ]);

            $newId = (int)$this->db->lastInsertId();

            $this->insertHistory([
                'employee_salary_component_id' => $newId,
                'employee_id' => $employeeId,
                'component_type_id' => $componentTypeId,
                'division_id' => $divisionId,
                'action_type' => 'UPDATED',
                'old_amount' => $existing['amount'],
                'new_amount' => $data['amount'],
                'effective_from' => $newFrom,
                'effective_to' => $newTo,
                'reason' => $data['reason'] ?: 'Pembaruan nominal komponen (menutup versi #' . $existingId . ' pada ' . $oldEndClosed . ')',
                'acted_by' => $data['user_id'],
            ]);

            $this->db->commit();
            return $newId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deactivate(int $existingId, int $userId, ?string $endDate = null, string $reason = ''): void
    {
        $existing = $this->findById($existingId);
        if (!$existing || (int)$existing['is_active'] !== 1) {
            throw new RuntimeException('Komponen aktif tidak ditemukan atau sudah nonaktif.');
        }

        $today = date('Y-m-d');
        $effectiveTo = $endDate ?: ($today >= (string)$existing['effective_from'] ? $today : (string)$existing['effective_from']);

        if ($effectiveTo < (string)$existing['effective_from']) {
            throw new RuntimeException('Tanggal akhir penonaktifan tidak boleh lebih awal dari tanggal mulai efektif.');
        }

        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'UPDATE employee_salary_components
                 SET is_active = 0,
                     effective_to = :effective_to,
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmt->execute([
                ':effective_to' => $effectiveTo,
                ':updated_by' => $userId,
                ':id' => $existingId,
            ]);

            $this->insertHistory([
                'employee_salary_component_id' => $existingId,
                'employee_id' => (int)$existing['employee_id'],
                'component_type_id' => (int)$existing['component_type_id'],
                'division_id' => (int)$existing['employee_division_id'],
                'action_type' => 'DEACTIVATED',
                'old_amount' => $existing['amount'],
                'new_amount' => '0.00',
                'effective_from' => (string)$existing['effective_from'],
                'effective_to' => $effectiveTo,
                'reason' => $reason !== '' ? $reason : 'Komponen gaji karyawan dinonaktifkan',
                'acted_by' => $userId,
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function getHistoriesForEmployee(int $employeeId, int $limit = 100): array
    {
        $limit = max(1, min(300, $limit));
        $stmt = $this->db->prepare(
            "SELECT h.*,
                    sct.code AS component_code,
                    sct.name AS component_name,
                    sct.category AS component_category,
                    u.username AS actor_username,
                    u.full_name AS actor_name,
                    u.role AS actor_role
             FROM employee_salary_component_histories h
             INNER JOIN salary_component_types sct ON sct.id = h.component_type_id
             LEFT JOIN users u ON u.id = h.acted_by
             WHERE h.employee_id = :employee_id
             ORDER BY h.id DESC
             LIMIT " . $limit
        );
        $stmt->execute([':employee_id' => $employeeId]);
        return $stmt->fetchAll();
    }

    private function insertHistory(array $row): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO employee_salary_component_histories (
                employee_salary_component_id, employee_id, component_type_id, division_id,
                action_type, old_amount, new_amount, effective_from, effective_to, reason, acted_by
            ) VALUES (
                :employee_salary_component_id, :employee_id, :component_type_id, :division_id,
                :action_type, :old_amount, :new_amount, :effective_from, :effective_to, :reason, :acted_by
            )'
        );
        $stmt->execute([
            ':employee_salary_component_id' => $row['employee_salary_component_id'],
            ':employee_id' => $row['employee_id'],
            ':component_type_id' => $row['component_type_id'],
            ':division_id' => $row['division_id'],
            ':action_type' => $row['action_type'],
            ':old_amount' => $row['old_amount'],
            ':new_amount' => $row['new_amount'],
            ':effective_from' => $row['effective_from'],
            ':effective_to' => $row['effective_to'],
            ':reason' => $row['reason'],
            ':acted_by' => $row['acted_by'],
        ]);
    }
}
