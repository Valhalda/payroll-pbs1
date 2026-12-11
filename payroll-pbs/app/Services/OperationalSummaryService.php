<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\PolicyModel;
use PDO;

/**
 * OperationalSummaryService (Phase 5)
 *
 * Menyediakan ringkasan operasional per periode & lookup referensi kebijakan Phase 4
 * (TANPA menghitung atau menyimpan payroll final Phase 6).
 */
final class OperationalSummaryService
{
    private PDO $db;
    private PolicyModel $policyModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->policyModel = new PolicyModel();
    }

    /**
     * Mengambil parameter referensi lembur dari kebijakan aktif divisi/global Phase 4
     * serta gaji acuan komponen (mis. GAJI_POKOK) milik karyawan untuk tampilan estimasi lembur.
     *
     * @return array{multiplier: float, divisor: int, base_code: string, base_salary: float, hourly_rate: float, minute_rate: float}
     */
    public function getOvertimeReferenceForEmployee(int $employeeId, int $divisionId, string $refDate): array
    {
        $policy = $this->policyModel->getActivePolicy($divisionId) ?? [];
        $multiplier = max(0.1, (float)($policy['overtime_multiplier'] ?? 1.5));
        $divisor = max(1, (int)($policy['overtime_divisor'] ?? 173));
        $baseCode = strtoupper((string)($policy['overtime_base_code'] ?? 'GAJI_POKOK'));

        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(esc.amount), 0)
             FROM employee_salary_components esc
             INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
             WHERE esc.employee_id = :employee_id
               AND esc.is_active = 1
               AND UPPER(sct.code) = :base_code
               AND esc.effective_from <= :ref_date
               AND (esc.effective_to IS NULL OR esc.effective_to >= :ref_date_end)'
        );
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':base_code' => $baseCode,
            ':ref_date' => $refDate,
            ':ref_date_end' => $refDate,
        ]);
        $baseSalary = max(0.0, (float)$stmt->fetchColumn());
        $hourlyRate = round($multiplier * (1.0 / $divisor) * $baseSalary, 4);
        $minuteRate = round($hourlyRate / 60.0, 4);

        return [
            'multiplier' => $multiplier,
            'divisor' => $divisor,
            'base_code' => $baseCode,
            'base_salary' => $baseSalary,
            'hourly_rate' => $hourlyRate,
            'minute_rate' => $minuteRate,
        ];
    }

    /**
     * Mengambil komponen gaji tetap karyawan untuk perhitungan kuota cicilan PERCENTAGE_SALARY kasbon.
     */
    public function getFixedSalaryBaseForEmployee(int $employeeId, int $divisionId, string $refDate): float
    {
        $policy = $this->policyModel->getActivePolicy($divisionId) ?? [];
        $fixedCodes = PolicyModel::decodeJsonList(
            $policy['absence_fixed_components'] ?? null,
            ['GAJI_POKOK', 'KINERJA', 'TRANSPORT', 'MAKAN']
        );
        if ($fixedCodes === []) {
            $fixedCodes = ['GAJI_POKOK'];
        }

        $placeholders = [];
        $params = [
            ':employee_id' => $employeeId,
            ':ref_date' => $refDate,
            ':ref_date_end' => $refDate,
        ];
        foreach ($fixedCodes as $idx => $code) {
            $k = ':code_' . $idx;
            $placeholders[] = $k;
            $params[$k] = $code;
        }

        $stmt = $this->db->prepare(
            'SELECT COALESCE(SUM(esc.amount), 0)
             FROM employee_salary_components esc
             INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
             WHERE esc.employee_id = :employee_id
               AND esc.is_active = 1
               AND UPPER(sct.code) IN (' . implode(', ', $placeholders) . ')
               AND esc.effective_from <= :ref_date
               AND (esc.effective_to IS NULL OR esc.effective_to >= :ref_date_end)'
        );
        $stmt->execute($params);
        return max(0.0, (float)$stmt->fetchColumn());
    }

    /**
     * Ringkasan operasional lintas modul untuk filter periode/divisi.
     */
    public function getOperationalOverview(?int $scopedDivisionId, ?int $periodId = null): array
    {
        $whereDiv = $scopedDivisionId !== null ? ' AND division_id = :div_id' : '';
        $wherePeriod = $periodId !== null ? ' AND payroll_period_id = :pid' : '';
        $params = [];
        if ($scopedDivisionId !== null) {
            $params[':div_id'] = $scopedDivisionId;
        }
        if ($periodId !== null) {
            $params[':pid'] = $periodId;
        }

        $stmtAtt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                SUM(CASE WHEN validation_status = 'APPROVED' THEN 1 ELSE 0 END) AS approved_rows,
                SUM(CASE WHEN validation_status IN ('DRAFT', 'SUBMITTED') THEN 1 ELSE 0 END) AS pending_rows,
                SUM(CASE WHEN status = 'TIDAK_HADIR' THEN 1 ELSE 0 END) AS unpaid_rows
             FROM attendance_records WHERE 1 = 1{$whereDiv}{$wherePeriod}"
        );
        $stmtAtt->execute($params);
        $att = $stmtAtt->fetch() ?: [];

        $stmtLate = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                COALESCE(SUM(CASE WHEN status = 'APPROVED' THEN late_minutes ELSE 0 END), 0) AS approved_minutes,
                SUM(CASE WHEN status IN ('DRAFT', 'SUBMITTED') THEN 1 ELSE 0 END) AS pending_rows
             FROM late_records WHERE 1 = 1{$whereDiv}{$wherePeriod}"
        );
        $stmtLate->execute($params);
        $late = $stmtLate->fetch() ?: [];

        $stmtAbs = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                COALESCE(SUM(CASE WHEN status = 'APPROVED' THEN days_count ELSE 0 END), 0) AS approved_days,
                SUM(CASE WHEN status IN ('DRAFT', 'SUBMITTED') THEN 1 ELSE 0 END) AS pending_rows
             FROM absence_records WHERE 1 = 1{$whereDiv}{$wherePeriod}"
        );
        $stmtAbs->execute($params);
        $abs = $stmtAbs->fetch() ?: [];

        $stmtOt = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                COALESCE(SUM(CASE WHEN status = 'APPROVED' THEN duration_minutes ELSE 0 END), 0) AS approved_minutes,
                SUM(CASE WHEN status IN ('DRAFT', 'SUBMITTED') THEN 1 ELSE 0 END) AS pending_rows
             FROM overtime_records WHERE 1 = 1{$whereDiv}{$wherePeriod}"
        );
        $stmtOt->execute($params);
        $ot = $stmtOt->fetch() ?: [];

        $stmtSpd = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_rows,
                SUM(CASE WHEN status IN ('DRAFT', 'APPROVED', 'DISBURSED') THEN 1 ELSE 0 END) AS open_rows,
                SUM(CASE WHEN status IN ('PAID_SEPARATELY', 'SETTLED') THEN 1 ELSE 0 END) AS settled_rows,
                SUM(CASE WHEN status = 'INCLUDED_IN_PAYROLL' THEN 1 ELSE 0 END) AS payroll_queued_rows
             FROM spd_transactions WHERE 1 = 1{$whereDiv}{$wherePeriod}"
        );
        $stmtSpd->execute($params);
        $spd = $stmtSpd->fetch() ?: [];

        $loanParams = [];
        $loanWhere = '';
        if ($scopedDivisionId !== null) {
            $loanWhere .= ' AND division_id = :div_id';
            $loanParams[':div_id'] = $scopedDivisionId;
        }
        $stmtLoan = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_loans,
                SUM(CASE WHEN status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_loans,
                COALESCE(SUM(CASE WHEN status = 'ACTIVE' THEN remaining_balance ELSE 0 END), 0) AS total_outstanding
             FROM loans WHERE 1 = 1{$loanWhere}"
        );
        $stmtLoan->execute($loanParams);
        $loan = $stmtLoan->fetch() ?: [];

        return [
            'attendance' => $att,
            'late' => $late,
            'absence' => $abs,
            'overtime' => $ot,
            'spd' => $spd,
            'loan' => $loan,
        ];
    }
}
