<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

/**
 * ReportModel (Phase 7 — Stage 1)
 *
 * Seluruh query pembacaan laporan & analitik berbasis PDO prepared statements:
 * - Parameter SQL unik di setiap kemunculan (kompatibel PDO::ATTR_EMULATE_PREPARES => false).
 * - Penegakan pembatasan divisi ($scopedDivisionId) pada level SQL WHERE.
 * - Tanpa N+1 query; seluruh agregasi atau detail ditarik per dataset.
 * - Memisahkan ketat batch FINALIZED/PAID (is_current = 1) dari batch non-final.
 */
final class ReportModel
{
    public const FINALIZED_BATCH_STATUSES = ['FINALIZED', 'PAID'];
    public const PIPELINE_BATCH_STATUSES = ['DRAFT', 'SUBMITTED', 'REVISION_REQUIRED', 'APPROVED', 'REOPENED'];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Menormalisasi parameter filter laporan dari request/service.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function normalizeFilters(array $filters): array
    {
        $divisionId = !empty($filters['division_id']) && (int)$filters['division_id'] > 0
            ? (int)$filters['division_id']
            : null;
        $payrollPeriodId = !empty($filters['payroll_period_id']) && (int)$filters['payroll_period_id'] > 0
            ? (int)$filters['payroll_period_id']
            : null;
        $batchId = !empty($filters['batch_id']) && (int)$filters['batch_id'] > 0
            ? (int)$filters['batch_id']
            : null;
        $employeeId = !empty($filters['employee_id']) && (int)$filters['employee_id'] > 0
            ? (int)$filters['employee_id']
            : null;

        $ymFrom = $this->parseYearMonthFilter($filters['period_from'] ?? ($filters['ym_from'] ?? null));
        if ($ymFrom === null && !empty($filters['year_from'])) {
            $yf = (int)$filters['year_from'];
            $mf = !empty($filters['month_from']) ? max(1, min(12, (int)$filters['month_from'])) : 1;
            if ($yf >= 2000 && $yf <= 2100) {
                $ymFrom = ($yf * 100) + $mf;
            }
        }

        $ymTo = $this->parseYearMonthFilter($filters['period_to'] ?? ($filters['ym_to'] ?? null));
        if ($ymTo === null && !empty($filters['year_to'])) {
            $yt = (int)$filters['year_to'];
            $mt = !empty($filters['month_to']) ? max(1, min(12, (int)$filters['month_to'])) : 12;
            if ($yt >= 2000 && $yt <= 2100) {
                $ymTo = ($yt * 100) + $mt;
            }
        }

        if ($ymFrom !== null && $ymTo !== null && $ymFrom > $ymTo) {
            [$ymFrom, $ymTo] = [$ymTo, $ymFrom];
        }

        $dateFrom = $this->parseDateFilter($filters['date_from'] ?? null);
        $dateTo = $this->parseDateFilter($filters['date_to'] ?? null);
        if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
            [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
        }

        $status = !empty($filters['status']) ? strtoupper(trim((string)$filters['status'])) : null;
        $paymentStatus = !empty($filters['payment_status']) ? strtoupper(trim((string)$filters['payment_status'])) : null;
        $absenceType = !empty($filters['absence_type']) ? strtoupper(trim((string)$filters['absence_type'])) : null;
        $spdCategory = !empty($filters['spd_category']) ? strtoupper(trim((string)$filters['spd_category'])) : null;
        $loanStatus = !empty($filters['loan_status']) ? strtoupper(trim((string)$filters['loan_status'])) : null;
        $disbursementStatus = !empty($filters['disbursement_status']) ? strtoupper(trim((string)$filters['disbursement_status'])) : null;

        return [
            'division_id' => $divisionId,
            'payroll_period_id' => $payrollPeriodId,
            'batch_id' => $batchId,
            'employee_id' => $employeeId,
            'ym_from' => $ymFrom,
            'ym_to' => $ymTo,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'status' => $status,
            'payment_status' => $paymentStatus,
            'absence_type' => $absenceType,
            'spd_category' => $spdCategory,
            'loan_status' => $loanStatus,
            'disbursement_status' => $disbursementStatus,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listDivisions(?int $scopedDivisionId): array
    {
        $sql = 'SELECT id, code, name, is_active FROM divisions WHERE is_active = 1';
        $params = [];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        }
        $sql .= ' ORDER BY id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listPeriodOptions(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = 'SELECT pp.*, d.code AS division_code, d.name AS division_name
                FROM payroll_periods pp
                INNER JOIN divisions d ON d.id = pp.division_id
                WHERE 1 = 1';
        $params = [];
        $this->appendDivisionFilter($sql, $params, 'pp.division_id', $scopedDivisionId, $norm['division_id'], 'opt_p_div');
        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pp.division_id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listEmployeeOptions(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = 'SELECT e.id, e.nik, e.full_name, e.position, e.department, e.division_id,
                       e.employment_status, d.code AS division_code, d.name AS division_name
                FROM employees e
                INNER JOIN divisions d ON d.id = e.division_id
                WHERE 1 = 1';
        $params = [];
        $this->appendDivisionFilter($sql, $params, 'e.division_id', $scopedDivisionId, $norm['division_id'], 'opt_e_div');
        $sql .= ' ORDER BY e.full_name ASC, e.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findPeriodScoped(int $periodId, ?int $scopedDivisionId): ?array
    {
        $sql = 'SELECT pp.*, d.code AS division_code, d.name AS division_name
                FROM payroll_periods pp
                INNER JOIN divisions d ON d.id = pp.division_id
                WHERE pp.id = :id';
        $params = [':id' => $periodId];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND pp.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findBatchScoped(int $batchId, ?int $scopedDivisionId): ?array
    {
        $sql = 'SELECT pb.*, d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.period_label, pp.start_date, pp.end_date, pp.status AS period_status
                FROM payroll_batches pb
                INNER JOIN divisions d ON d.id = pb.division_id
                INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                WHERE pb.id = :id';
        $params = [':id' => $batchId];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND pb.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findEmployeeScoped(int $employeeId, ?int $scopedDivisionId): ?array
    {
        $sql = 'SELECT e.*, d.code AS division_code, d.name AS division_name
                FROM employees e
                INNER JOIN divisions d ON d.id = e.division_id
                WHERE e.id = :id';
        $params = [':id' => $employeeId];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND e.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Daftar batch payroll (dipisahkan menurut status final vs non-final), tanpa N+1.
     *
     * @param array<int, string> $allowedStatuses
     * @return array<int, array<string, mixed>>
     */
    public function getPayrollBatches(?int $scopedDivisionId, array $filters = [], array $allowedStatuses = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT pb.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       pp.start_date,
                       pp.end_date,
                       pp.status AS period_status,
                       pol.policy_name,
                       ua.full_name AS approved_by_name,
                       uf.full_name AS finalized_by_name,
                       up.full_name AS paid_by_name,
                       ps_fin.snapshot_hash AS final_batch_snapshot_hash,
                       ps_fin.created_at AS final_snapshot_at,
                       COALESCE(pay_agg.current_rows_count, 0) AS current_rows_count,
                       COALESCE(pay_agg.payable_count, 0) AS payable_count,
                       COALESCE(pay_agg.paid_count, 0) AS paid_count,
                       COALESCE(pay_agg.unpaid_count, 0) AS unpaid_count,
                       COALESCE(pay_agg.reversed_count, 0) AS reversed_count,
                       COALESCE(pay_agg.sum_gross, 0.00) AS sum_gross,
                       COALESCE(pay_agg.sum_deductions, 0.00) AS sum_deductions,
                       COALESCE(pay_agg.sum_rounding, 0.00) AS sum_rounding,
                       COALESCE(pay_agg.sum_net_pay, 0.00) AS sum_net_pay,
                       COALESCE(pay_agg.sum_bpjs_tk_employer, 0.00) AS sum_bpjs_tk_employer,
                       COALESCE(pay_agg.sum_bpjs_kes_employer, 0.00) AS sum_bpjs_kes_employer,
                       COALESCE(pay_agg.sum_separate_spd, 0.00) AS sum_separate_spd
                FROM payroll_batches pb
                INNER JOIN divisions d ON d.id = pb.division_id
                INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                LEFT JOIN payroll_policies pol ON pol.id = pb.policy_id
                LEFT JOIN users ua ON ua.id = pb.approved_by
                LEFT JOIN users uf ON uf.id = pb.finalized_by
                LEFT JOIN users up ON up.id = pb.paid_by
                LEFT JOIN (
                    SELECT ps1.batch_id, ps1.revision_no, ps1.snapshot_hash, ps1.created_at
                    FROM payroll_snapshots ps1
                    INNER JOIN (
                        SELECT batch_id, revision_no, MAX(id) AS max_id
                        FROM payroll_snapshots
                        WHERE snapshot_type = 'FINAL_BATCH_SNAPSHOT'
                        GROUP BY batch_id, revision_no
                    ) ps_m ON ps_m.max_id = ps1.id
                ) ps_fin ON ps_fin.batch_id = pb.id AND ps_fin.revision_no = pb.current_revision_no
                LEFT JOIN (
                    SELECT p.batch_id,
                           COUNT(*) AS current_rows_count,
                           SUM(CASE WHEN p.net_pay > 0 THEN 1 ELSE 0 END) AS payable_count,
                           SUM(CASE WHEN p.net_pay > 0 AND p.payment_status = 'PAID' THEN 1 ELSE 0 END) AS paid_count,
                           SUM(CASE WHEN p.net_pay > 0 AND p.payment_status = 'UNPAID' THEN 1 ELSE 0 END) AS unpaid_count,
                           SUM(CASE WHEN p.net_pay > 0 AND p.payment_status = 'REVERSED' THEN 1 ELSE 0 END) AS reversed_count,
                           COALESCE(SUM(p.gross_income), 0.00) AS sum_gross,
                           COALESCE(SUM(p.total_deductions), 0.00) AS sum_deductions,
                           COALESCE(SUM(p.rounding_adjustment), 0.00) AS sum_rounding,
                           COALESCE(SUM(p.net_pay), 0.00) AS sum_net_pay,
                           COALESCE(SUM(p.bpjs_tk_employer), 0.00) AS sum_bpjs_tk_employer,
                           COALESCE(SUM(p.bpjs_kes_employer), 0.00) AS sum_bpjs_kes_employer,
                           COALESCE(SUM(p.separate_spd_amount), 0.00) AS sum_separate_spd
                    FROM payrolls p
                    WHERE p.is_current = 1
                    GROUP BY p.batch_id
                ) pay_agg ON pay_agg.batch_id = pb.id
                WHERE 1 = 1";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'pb.division_id', $scopedDivisionId, $norm['division_id'], 'pb_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'pb.payroll_period_id', $norm, 'pb_p');

        if ($norm['batch_id'] !== null) {
            $sql .= ' AND pb.id = :pb_batch_id';
            $params[':pb_batch_id'] = $norm['batch_id'];
        }
        if ($allowedStatuses !== []) {
            $this->appendInClause($sql, $params, 'pb.status', $allowedStatuses, 'pb_ast');
        }
        if ($norm['status'] !== null) {
            if ($allowedStatuses !== [] && !in_array($norm['status'], $allowedStatuses, true)) {
                $sql .= ' AND 1 = 0';
            } else {
                $sql .= ' AND pb.status = :pb_status';
                $params[':pb_status'] = $norm['status'];
            }
        }
        if ($norm['payment_status'] !== null) {
            $sql .= ' AND pb.payment_status = :pb_pay_status';
            $params[':pb_pay_status'] = $norm['payment_status'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pb.division_id ASC, pb.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Baris gaji resmi (payrolls.is_current = 1 pada batch FINALIZED/PAID).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFinalizedPayrollRows(?int $scopedDivisionId, array $filters = []): array
    {
        return $this->queryPayrollRows($scopedDivisionId, $filters, self::FINALIZED_BATCH_STATUSES, 'fin');
    }

    /**
     * Baris gaji non-final (DRAFT / SUBMITTED / REVISION_REQUIRED / APPROVED / REOPENED).
     * Tidak pernah dicampur ke angka resmi laporan final.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPipelinePayrollRows(?int $scopedDivisionId, array $filters = []): array
    {
        return $this->queryPayrollRows($scopedDivisionId, $filters, self::PIPELINE_BATCH_STATUSES, 'pip');
    }

    /**
     * Agregasi komponen pendapatan & potongan pada batch FINALIZED/PAID (is_current = 1).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFinalizedComponentAggregates(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT pi.item_code,
                       MAX(pi.item_name) AS item_name,
                       pi.category,
                       COALESCE(pi.component_group, CASE WHEN pi.category = 'DEDUCTION' THEN 'DEDUCTION' ELSE 'VARIABLE_EARNING' END) AS component_group,
                       MIN(pi.sort_order) AS min_sort_order,
                       COUNT(DISTINCT pi.payroll_id) AS employee_count,
                       COUNT(*) AS item_rows_count,
                       COALESCE(SUM(pi.quantity), 0.00) AS total_quantity,
                       COALESCE(SUM(pi.amount), 0.00) AS total_amount
                FROM payroll_items pi
                INNER JOIN payrolls p ON p.id = pi.payroll_id AND p.revision_no = pi.revision_no
                INNER JOIN payroll_batches pb ON pb.id = p.batch_id
                INNER JOIN payroll_periods pp ON pp.id = p.payroll_period_id
                WHERE p.is_current = 1
                  AND pb.status IN ('FINALIZED', 'PAID')";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'p.division_id', $scopedDivisionId, $norm['division_id'], 'comp_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'p.payroll_period_id', $norm, 'comp_p');

        if ($norm['batch_id'] !== null) {
            $sql .= ' AND p.batch_id = :comp_batch_id';
            $params[':comp_batch_id'] = $norm['batch_id'];
        }
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND p.employee_id = :comp_emp_id';
            $params[':comp_emp_id'] = $norm['employee_id'];
        }
        if ($norm['status'] !== null) {
            if (in_array($norm['status'], self::FINALIZED_BATCH_STATUSES, true)) {
                $sql .= ' AND pb.status = :comp_status';
                $params[':comp_status'] = $norm['status'];
            } else {
                $sql .= ' AND 1 = 0';
            }
        }
        if ($norm['payment_status'] !== null && in_array($norm['payment_status'], ['UNPAID', 'PAID', 'REVERSED'], true)) {
            $sql .= ' AND p.payment_status = :comp_pay_status';
            $params[':comp_pay_status'] = $norm['payment_status'];
        }

        $sql .= " GROUP BY pi.item_code, pi.category, COALESCE(pi.component_group, CASE WHEN pi.category = 'DEDUCTION' THEN 'DEDUCTION' ELSE 'VARIABLE_EARNING' END)
                  ORDER BY pi.category ASC, min_sort_order ASC, pi.item_code ASC";

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Riwayat payroll final milik satu karyawan (enforced scope divisi pada SQL).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEmployeePayrollHistory(int $employeeId, ?int $scopedDivisionId, array $filters = []): array
    {
        $filters['employee_id'] = $employeeId;
        return $this->queryPayrollRows($scopedDivisionId, $filters, self::FINALIZED_BATCH_STATUSES, 'emph');
    }

    /**
     * Mengambil item detail untuk sejumlah payroll_id dalam 1 query (zero N+1).
     *
     * @param array<int, int> $payrollIds
     * @return array<int, array<int, array<string, mixed>>>
     */
    public function getPayrollItemsGroupedByPayrollIds(array $payrollIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $payrollIds), static fn(int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $sql = 'SELECT pi.*
                FROM payroll_items pi
                INNER JOIN payrolls p ON p.id = pi.payroll_id AND p.revision_no = pi.revision_no
                WHERE p.is_current = 1';
        $params = [];
        $this->appendInClause($sql, $params, 'pi.payroll_id', $ids, 'pid_item');
        $sql .= ' ORDER BY pi.payroll_id ASC, pi.category ASC, pi.sort_order ASC, pi.id ASC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        $grouped = [];
        foreach ($stmt->fetchAll() as $row) {
            $grouped[(int)$row['payroll_id']][] = $row;
        }
        return $grouped;
    }

    /**
     * Mengambil seluruh transaksi PAYROLL_TRANSFER & PAYROLL_REVERSAL pada batch FINALIZED/PAID.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPayrollTransferAndReversalTransactions(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT pt.*,
                       pb.batch_code,
                       pb.status AS batch_status,
                       pb.payment_status AS batch_payment_status,
                       pb.payroll_period_id,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       p.employee_id,
                       p.revision_no AS payroll_revision_no,
                       p.is_current AS payroll_is_current,
                       p.net_pay AS payroll_net_pay,
                       p.payment_status AS payroll_payment_status,
                       e.nik,
                       e.full_name AS employee_name,
                       d.code AS division_code,
                       d.name AS division_name,
                       ba.bank_name,
                       ba.account_number,
                       ba.account_holder_name,
                       up.full_name AS paid_by_name,
                       ur.full_name AS reversed_by_name,
                       pref.payment_ref AS reference_payment_ref,
                       pref.payment_type AS reference_payment_type,
                       pref.status AS reference_payment_status
                FROM payment_transactions pt
                INNER JOIN payroll_batches pb ON pb.id = pt.batch_id
                INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                INNER JOIN divisions d ON d.id = pt.division_id
                LEFT JOIN payrolls p ON p.id = pt.payroll_id
                LEFT JOIN employees e ON e.id = p.employee_id
                LEFT JOIN bank_accounts ba ON ba.id = pt.bank_account_id
                LEFT JOIN users up ON up.id = pt.paid_by
                LEFT JOIN users ur ON ur.id = pt.reversed_by
                LEFT JOIN payment_transactions pref ON pref.id = pt.reference_payment_id
                WHERE pt.payment_type IN ('PAYROLL_TRANSFER', 'PAYROLL_REVERSAL')
                  AND pb.status IN ('FINALIZED', 'PAID')";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'pt.division_id', $scopedDivisionId, $norm['division_id'], 'pt_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'pb.payroll_period_id', $norm, 'pt_p');

        if ($norm['batch_id'] !== null) {
            $sql .= ' AND pt.batch_id = :pt_batch_id';
            $params[':pt_batch_id'] = $norm['batch_id'];
        }
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND p.employee_id = :pt_emp_id';
            $params[':pt_emp_id'] = $norm['employee_id'];
        }
        if ($norm['status'] !== null) {
            if (in_array($norm['status'], self::FINALIZED_BATCH_STATUSES, true)) {
                $sql .= ' AND pb.status = :pt_b_status';
                $params[':pt_b_status'] = $norm['status'];
            } else {
                $sql .= ' AND 1 = 0';
            }
        }
        if ($norm['date_from'] !== null) {
            $sql .= ' AND DATE(pt.payment_date) >= :pt_date_from';
            $params[':pt_date_from'] = $norm['date_from'];
        }
        if ($norm['date_to'] !== null) {
            $sql .= ' AND DATE(pt.payment_date) <= :pt_date_to';
            $params[':pt_date_to'] = $norm['date_to'];
        }

        $sql .= ' ORDER BY pt.payment_date DESC, pt.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Transaksi arus kas non-payroll (SPD terpisah & Kasbon) untuk pemisahan laporan kas.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getSeparateCashflowTransactions(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT pt.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       st.spd_number,
                       st.spd_category,
                       st.payroll_period_id AS spd_period_id,
                       l.loan_number,
                       l.start_payroll_period_id AS loan_start_period_id,
                       COALESCE(e_spd.id, e_loan.id) AS employee_id,
                       COALESCE(e_spd.nik, e_loan.nik) AS nik,
                       COALESCE(e_spd.full_name, e_loan.full_name) AS employee_name,
                       COALESCE(pp_spd.period_label, pp_loan.period_label) AS related_period_label,
                       ba.bank_name,
                       ba.account_number,
                       up.full_name AS paid_by_name
                FROM payment_transactions pt
                INNER JOIN divisions d ON d.id = pt.division_id
                LEFT JOIN spd_transactions st ON st.id = pt.spd_id
                LEFT JOIN payroll_periods pp_spd ON pp_spd.id = st.payroll_period_id
                LEFT JOIN employees e_spd ON e_spd.id = st.employee_id
                LEFT JOIN loans l ON l.id = pt.loan_id
                LEFT JOIN payroll_periods pp_loan ON pp_loan.id = l.start_payroll_period_id
                LEFT JOIN employees e_loan ON e_loan.id = l.employee_id
                LEFT JOIN bank_accounts ba ON ba.id = pt.bank_account_id
                LEFT JOIN users up ON up.id = pt.paid_by
                WHERE pt.payment_type IN (
                    'SPD_REIMBURSE_SEPARATE',
                    'SPD_ADVANCE_DISBURSEMENT',
                    'SPD_ADVANCE_REFUND',
                    'LOAN_DISBURSEMENT',
                    'LOAN_MANUAL_REPAYMENT'
                )";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'pt.division_id', $scopedDivisionId, $norm['division_id'], 'scf_div');

        if ($norm['payroll_period_id'] !== null) {
            $periodMeta = $this->findPeriodScoped($norm['payroll_period_id'], $scopedDivisionId);
            if ($periodMeta) {
                $sql .= ' AND (
                    st.payroll_period_id = :scf_pid_1
                    OR l.start_payroll_period_id = :scf_pid_2
                    OR (pt.loan_id IS NOT NULL AND l.start_payroll_period_id IS NULL AND YEAR(pt.payment_date) = :scf_p_year AND MONTH(pt.payment_date) = :scf_p_month)
                )';
                $params[':scf_pid_1'] = $norm['payroll_period_id'];
                $params[':scf_pid_2'] = $norm['payroll_period_id'];
                $params[':scf_p_year'] = (int)$periodMeta['period_year'];
                $params[':scf_p_month'] = (int)$periodMeta['period_month'];
            } else {
                $sql .= ' AND 1 = 0';
            }
        }
        if ($norm['ym_from'] !== null) {
            $sql .= ' AND COALESCE(
                            (pp_spd.period_year * 100 + pp_spd.period_month),
                            (pp_loan.period_year * 100 + pp_loan.period_month),
                            (YEAR(pt.payment_date) * 100 + MONTH(pt.payment_date))
                        ) >= :scf_ym_from';
            $params[':scf_ym_from'] = $norm['ym_from'];
        }
        if ($norm['ym_to'] !== null) {
            $sql .= ' AND COALESCE(
                            (pp_spd.period_year * 100 + pp_spd.period_month),
                            (pp_loan.period_year * 100 + pp_loan.period_month),
                            (YEAR(pt.payment_date) * 100 + MONTH(pt.payment_date))
                        ) <= :scf_ym_to';
            $params[':scf_ym_to'] = $norm['ym_to'];
        }
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND (st.employee_id = :scf_emp_1 OR l.employee_id = :scf_emp_2)';
            $params[':scf_emp_1'] = $norm['employee_id'];
            $params[':scf_emp_2'] = $norm['employee_id'];
        }
        if ($norm['date_from'] !== null) {
            $sql .= ' AND DATE(pt.payment_date) >= :scf_date_from';
            $params[':scf_date_from'] = $norm['date_from'];
        }
        if ($norm['date_to'] !== null) {
            $sql .= ' AND DATE(pt.payment_date) <= :scf_date_to';
            $params[':scf_date_to'] = $norm['date_to'];
        }

        $sql .= ' ORDER BY pt.payment_date DESC, pt.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Mengambil data kasbon beserta agregasi loan_ledger, loan_installments, & reservasi DRAFT dalam 1 query.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLoansWithLedgerSummary(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT l.*,
                       e.nik,
                       e.full_name,
                       e.position,
                       e.department,
                       e.loan_limit AS current_employee_loan_limit,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year AS start_period_year,
                       pp.period_month AS start_period_month,
                       pp.period_label AS start_period_label,
                       COALESCE(ll_agg.disbursed_ledger_amount, 0.00) AS disbursed_ledger_amount,
                       COALESCE(ll_agg.payroll_deduction_ledger, 0.00) AS payroll_deduction_ledger,
                       COALESCE(ll_agg.reopen_reversal_ledger, 0.00) AS reopen_reversal_ledger,
                       COALESCE(ll_agg.manual_payment_ledger, 0.00) AS manual_payment_ledger,
                       COALESCE(ll_agg.adjustment_ledger, 0.00) AS adjustment_ledger,
                       COALESCE(ll_agg.ledger_net_balance, 0.00) AS ledger_net_balance,
                       COALESCE(ll_agg.ledger_entry_count, 0) AS ledger_entry_count,
                       COALESCE(li_agg.total_installments, 0) AS total_installments,
                       COALESCE(li_agg.scheduled_installments, 0) AS scheduled_installments,
                       COALESCE(li_agg.deducted_installments, 0) AS deducted_installments,
                       COALESCE(li_agg.paid_manual_installments, 0) AS paid_manual_installments,
                       COALESCE(li_agg.total_installment_paid, 0.00) AS total_installment_paid,
                       COALESCE(lr_agg.reserved_installments_count, 0) AS reserved_installments_count,
                       COALESCE(lr_agg.reserved_amount_total, 0.00) AS reserved_amount_total
                FROM loans l
                INNER JOIN employees e ON e.id = l.employee_id
                INNER JOIN divisions d ON d.id = l.division_id
                LEFT JOIN payroll_periods pp ON pp.id = l.start_payroll_period_id
                LEFT JOIN (
                    SELECT ll.loan_id,
                           COUNT(*) AS ledger_entry_count,
                           COALESCE(SUM(CASE WHEN ll.entry_type = 'DISBURSEMENT' THEN ll.signed_amount ELSE 0 END), 0.00) AS disbursed_ledger_amount,
                           COALESCE(SUM(CASE WHEN ll.entry_type = 'PAYROLL_DEDUCTION' THEN ABS(ll.signed_amount) ELSE 0 END), 0.00) AS payroll_deduction_ledger,
                           COALESCE(SUM(CASE WHEN ll.entry_type = 'REOPEN_REVERSAL' THEN ll.signed_amount ELSE 0 END), 0.00) AS reopen_reversal_ledger,
                           COALESCE(SUM(CASE WHEN ll.entry_type = 'MANUAL_PAYMENT' THEN ABS(ll.signed_amount) ELSE 0 END), 0.00) AS manual_payment_ledger,
                           COALESCE(SUM(CASE WHEN ll.entry_type = 'ADJUSTMENT' THEN ll.signed_amount ELSE 0 END), 0.00) AS adjustment_ledger,
                           COALESCE(SUM(ll.signed_amount), 0.00) AS ledger_net_balance
                    FROM loan_ledger ll
                    GROUP BY ll.loan_id
                ) ll_agg ON ll_agg.loan_id = l.id
                LEFT JOIN (
                    SELECT li.loan_id,
                           COUNT(*) AS total_installments,
                           SUM(CASE WHEN li.status = 'SCHEDULED' THEN 1 ELSE 0 END) AS scheduled_installments,
                           SUM(CASE WHEN li.status = 'DEDUCTED' THEN 1 ELSE 0 END) AS deducted_installments,
                           SUM(CASE WHEN li.status = 'PAID_MANUAL' THEN 1 ELSE 0 END) AS paid_manual_installments,
                           COALESCE(SUM(li.paid_amount), 0.00) AS total_installment_paid
                    FROM loan_installments li
                    GROUP BY li.loan_id
                ) li_agg ON li_agg.loan_id = l.id
                LEFT JOIN (
                    SELECT lir.loan_id,
                           COUNT(*) AS reserved_installments_count,
                           COALESCE(SUM(lir.reserved_amount), 0.00) AS reserved_amount_total
                    FROM loan_installment_reservations lir
                    WHERE lir.status = 'RESERVED'
                    GROUP BY lir.loan_id
                ) lr_agg ON lr_agg.loan_id = l.id
                WHERE 1 = 1";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'l.division_id', $scopedDivisionId, $norm['division_id'], 'ln_div');

        if ($norm['employee_id'] !== null) {
            $sql .= ' AND l.employee_id = :ln_emp_id';
            $params[':ln_emp_id'] = $norm['employee_id'];
        }
        if ($norm['loan_status'] !== null) {
            $sql .= ' AND l.status = :ln_status';
            $params[':ln_status'] = $norm['loan_status'];
        }
        if ($norm['disbursement_status'] !== null) {
            $sql .= ' AND l.disbursement_status = :ln_disb_status';
            $params[':ln_disb_status'] = $norm['disbursement_status'];
        }

        $sql .= ' ORDER BY l.loan_date DESC, l.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Mutasi detail loan_ledger (append-only) dengan dukungan filter periode/tanggal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getLoanLedgerEntries(?int $scopedDivisionId, array $filters = [], int $limit = 500): array
    {
        $norm = $this->normalizeFilters($filters);
        $limit = max(1, min(2000, $limit));

        $sql = "SELECT ll.*,
                       l.loan_number,
                       l.division_id,
                       l.employee_id,
                       l.disbursement_status,
                       l.status AS loan_status,
                       e.nik,
                       e.full_name,
                       d.code AS division_code,
                       d.name AS division_name,
                       li.installment_no,
                       pb.batch_code,
                       pb.payroll_period_id,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       u.full_name AS created_by_name
                FROM loan_ledger ll
                INNER JOIN loans l ON l.id = ll.loan_id
                INNER JOIN employees e ON e.id = l.employee_id
                INNER JOIN divisions d ON d.id = l.division_id
                LEFT JOIN loan_installments li ON li.id = ll.installment_id
                LEFT JOIN payroll_batches pb ON pb.id = ll.batch_id
                LEFT JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                LEFT JOIN users u ON u.id = ll.created_by
                WHERE 1 = 1";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'l.division_id', $scopedDivisionId, $norm['division_id'], 'll_div');

        if ($norm['employee_id'] !== null) {
            $sql .= ' AND l.employee_id = :ll_emp_id';
            $params[':ll_emp_id'] = $norm['employee_id'];
        }
        if ($norm['batch_id'] !== null) {
            $sql .= ' AND ll.batch_id = :ll_batch_id';
            $params[':ll_batch_id'] = $norm['batch_id'];
        }
        if ($norm['payroll_period_id'] !== null) {
            $sql .= ' AND (pb.payroll_period_id = :ll_pid_1 OR (ll.batch_id IS NULL AND l.start_payroll_period_id = :ll_pid_2))';
            $params[':ll_pid_1'] = $norm['payroll_period_id'];
            $params[':ll_pid_2'] = $norm['payroll_period_id'];
        }
        if ($norm['ym_from'] !== null) {
            $sql .= ' AND COALESCE(
                            (pp.period_year * 100 + pp.period_month),
                            (YEAR(ll.created_at) * 100 + MONTH(ll.created_at))
                        ) >= :ll_ym_from';
            $params[':ll_ym_from'] = $norm['ym_from'];
        }
        if ($norm['ym_to'] !== null) {
            $sql .= ' AND COALESCE(
                            (pp.period_year * 100 + pp.period_month),
                            (YEAR(ll.created_at) * 100 + MONTH(ll.created_at))
                        ) <= :ll_ym_to';
            $params[':ll_ym_to'] = $norm['ym_to'];
        }
        if ($norm['date_from'] !== null) {
            $sql .= ' AND DATE(ll.created_at) >= :ll_date_from';
            $params[':ll_date_from'] = $norm['date_from'];
        }
        if ($norm['date_to'] !== null) {
            $sql .= ' AND DATE(ll.created_at) <= :ll_date_to';
            $params[':ll_date_to'] = $norm['date_to'];
        }

        $sql .= ' ORDER BY ll.id DESC LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Reservasi cicilan aktif pada tahap DRAFT/SUBMITTED (belum mengurangi saldo kasbon).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getActiveLoanReservations(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT lir.*,
                       l.loan_number,
                       l.remaining_balance AS current_loan_remaining,
                       li.installment_no,
                       li.scheduled_amount,
                       pb.batch_code,
                       pb.status AS batch_status,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       e.nik,
                       e.full_name,
                       d.code AS division_code,
                       d.name AS division_name
                FROM loan_installment_reservations lir
                INNER JOIN loans l ON l.id = lir.loan_id
                INNER JOIN loan_installments li ON li.id = lir.installment_id
                INNER JOIN payroll_batches pb ON pb.id = lir.batch_id
                INNER JOIN payroll_periods pp ON pp.id = lir.payroll_period_id
                INNER JOIN employees e ON e.id = lir.employee_id
                INNER JOIN divisions d ON d.id = lir.division_id
                WHERE lir.status = 'RESERVED'";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'lir.division_id', $scopedDivisionId, $norm['division_id'], 'lr_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'lir.payroll_period_id', $norm, 'lr_p');

        if ($norm['batch_id'] !== null) {
            $sql .= ' AND lir.batch_id = :lr_batch_id';
            $params[':lr_batch_id'] = $norm['batch_id'];
        }
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND lir.employee_id = :lr_emp_id';
            $params[':lr_emp_id'] = $norm['employee_id'];
        }

        $sql .= ' ORDER BY lir.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Rekap lembur per periode & karyawan (status APPROVED).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalOvertimeRows(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT ot.id,
                       ot.payroll_period_id,
                       ot.employee_id,
                       ot.division_id,
                       ot.overtime_date,
                       ot.duration_minutes,
                       ot.total_amount,
                       ot.status,
                       ot.is_locked,
                       ot.locked_by_batch_id,
                       e.nik,
                       e.full_name,
                       e.position,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label
                FROM overtime_records ot
                INNER JOIN employees e ON e.id = ot.employee_id
                INNER JOIN divisions d ON d.id = ot.division_id
                INNER JOIN payroll_periods pp ON pp.id = ot.payroll_period_id
                WHERE ot.status = 'APPROVED'";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'ot.division_id', $scopedDivisionId, $norm['division_id'], 'ot_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'ot.payroll_period_id', $norm, 'ot_p');
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND ot.employee_id = :ot_emp_id';
            $params[':ot_emp_id'] = $norm['employee_id'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, ot.overtime_date DESC, ot.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Rekap keterlambatan (status APPROVED).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalLateRows(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT lr.id,
                       lr.payroll_period_id,
                       lr.employee_id,
                       lr.division_id,
                       lr.late_date,
                       lr.shift_code,
                       lr.late_minutes,
                       lr.deduction_amount,
                       lr.status,
                       lr.is_locked,
                       lr.locked_by_batch_id,
                       e.nik,
                       e.full_name,
                       e.position,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label
                FROM late_records lr
                INNER JOIN employees e ON e.id = lr.employee_id
                INNER JOIN divisions d ON d.id = lr.division_id
                INNER JOIN payroll_periods pp ON pp.id = lr.payroll_period_id
                WHERE lr.status = 'APPROVED'";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'lr.division_id', $scopedDivisionId, $norm['division_id'], 'lt_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'lr.payroll_period_id', $norm, 'lt_p');
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND lr.employee_id = :lt_emp_id';
            $params[':lt_emp_id'] = $norm['employee_id'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, lr.late_date DESC, lr.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Rekap ketidakhadiran potongan gaji (status APPROVED).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalAbsenceRows(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT ar.id,
                       ar.payroll_period_id,
                       ar.employee_id,
                       ar.division_id,
                       ar.absence_date,
                       ar.absence_type,
                       ar.days_count,
                       ar.deduction_amount,
                       ar.status,
                       ar.is_locked,
                       ar.locked_by_batch_id,
                       e.nik,
                       e.full_name,
                       e.position,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label
                FROM absence_records ar
                INNER JOIN employees e ON e.id = ar.employee_id
                INNER JOIN divisions d ON d.id = ar.division_id
                INNER JOIN payroll_periods pp ON pp.id = ar.payroll_period_id
                WHERE ar.status = 'APPROVED'";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'ar.division_id', $scopedDivisionId, $norm['division_id'], 'ab_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'ar.payroll_period_id', $norm, 'ab_p');
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND ar.employee_id = :ab_emp_id';
            $params[':ab_emp_id'] = $norm['employee_id'];
        }
        if ($norm['absence_type'] !== null && in_array($norm['absence_type'], ['ALPHA', 'UNPAID_LEAVE', 'SICK_NO_NOTE'], true)) {
            $sql .= ' AND ar.absence_type = :ab_type';
            $params[':ab_type'] = $norm['absence_type'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, ar.absence_date DESC, ar.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Rekap kehadiran harian (attendance_records) dengan status validasi APPROVED untuk ringkasan HR.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalAttendanceSummaryRows(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT att.division_id,
                       d.code AS division_code,
                       d.name AS division_name,
                       att.payroll_period_id,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       COUNT(*) AS total_records,
                       SUM(CASE WHEN att.status = 'HADIR' THEN 1 ELSE 0 END) AS hadir_count,
                       SUM(CASE WHEN att.status = 'IZIN' THEN 1 ELSE 0 END) AS izin_count,
                       SUM(CASE WHEN att.status = 'SAKIT' THEN 1 ELSE 0 END) AS sakit_count,
                       SUM(CASE WHEN att.status = 'CUTI' THEN 1 ELSE 0 END) AS cuti_count,
                       SUM(CASE WHEN att.status = 'TIDAK_HADIR' THEN 1 ELSE 0 END) AS tidak_hadir_count,
                       COALESCE(SUM(att.work_duration_minutes), 0) AS total_work_minutes,
                       COALESCE(SUM(att.late_minutes), 0) AS total_late_minutes
                FROM attendance_records att
                INNER JOIN divisions d ON d.id = att.division_id
                INNER JOIN payroll_periods pp ON pp.id = att.payroll_period_id
                WHERE att.validation_status = 'APPROVED'";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'att.division_id', $scopedDivisionId, $norm['division_id'], 'att_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'att.payroll_period_id', $norm, 'att_p');
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND att.employee_id = :att_emp_id';
            $params[':att_emp_id'] = $norm['employee_id'];
        }

        $sql .= ' GROUP BY att.division_id, d.code, d.name, att.payroll_period_id, pp.period_year, pp.period_month, pp.period_label
                  ORDER BY pp.period_year DESC, pp.period_month DESC, att.division_id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Rekap SPD & Settlement (REIMBURSE vs ADVANCE, PAYROLL vs SEPARATE).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getOperationalSpdRows(?int $scopedDivisionId, array $filters = []): array
    {
        $norm = $this->normalizeFilters($filters);
        $sql = "SELECT st.*,
                       e.nik,
                       e.full_name,
                       e.position,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       ss.id AS settlement_id,
                       ss.settlement_number,
                       ss.advance_amount,
                       ss.realized_amount,
                       ss.variance_amount,
                       ss.settlement_direction,
                       ss.settlement_channel,
                       ss.settlement_status,
                       ss.cutoff_action,
                       ss.settlement_date
                FROM spd_transactions st
                INNER JOIN employees e ON e.id = st.employee_id
                INNER JOIN divisions d ON d.id = st.division_id
                INNER JOIN payroll_periods pp ON pp.id = st.payroll_period_id
                LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
                WHERE st.status NOT IN ('DRAFT', 'REJECTED', 'CANCELLED')";
        $params = [];

        $this->appendDivisionFilter($sql, $params, 'st.division_id', $scopedDivisionId, $norm['division_id'], 'spd_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'st.payroll_period_id', $norm, 'spd_p');
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND st.employee_id = :spd_emp_id';
            $params[':spd_emp_id'] = $norm['employee_id'];
        }
        if ($norm['spd_category'] !== null && in_array($norm['spd_category'], ['REIMBURSE', 'ADVANCE'], true)) {
            $sql .= ' AND st.spd_category = :spd_cat';
            $params[':spd_cat'] = $norm['spd_category'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, st.departure_date DESC, st.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Helper internal query baris payroll dengan filter status batch eksplisit (FINALIZED/PAID vs Pipeline).
     *
     * @param array<int, string> $allowedBatchStatuses
     * @return array<int, array<string, mixed>>
     */
    private function queryPayrollRows(
        ?int $scopedDivisionId,
        array $filters,
        array $allowedBatchStatuses,
        string $prefix
    ): array {
        $norm = $this->normalizeFilters($filters);

        $sql = "SELECT p.*,
                       pb.batch_code,
                       pb.status AS batch_status,
                       pb.payment_status AS batch_payment_status,
                       pb.current_revision_no,
                       pb.finalized_at,
                       pb.paid_at,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       pp.start_date,
                       pp.end_date,
                       pp.status AS period_status,
                       e.nik,
                       e.full_name,
                       e.position,
                       e.department,
                       e.employment_status,
                       d.code AS division_code,
                       d.name AS division_name,
                       ps_slip.snapshot_hash AS verified_slip_hash,
                       COALESCE(pt_agg.completed_transfer_count, 0) AS completed_transfer_count,
                       COALESCE(pt_agg.completed_transfer_amount, 0.00) AS completed_transfer_amount,
                       COALESCE(pt_agg.reversed_transfer_count, 0) AS reversed_transfer_count,
                       pt_agg.latest_payment_ref,
                       pt_agg.latest_payment_date
                FROM payrolls p
                INNER JOIN payroll_batches pb ON pb.id = p.batch_id
                INNER JOIN payroll_periods pp ON pp.id = p.payroll_period_id
                INNER JOIN employees e ON e.id = p.employee_id
                INNER JOIN divisions d ON d.id = p.division_id
                LEFT JOIN (
                    SELECT ps1.batch_id, ps1.revision_no, ps1.target_payroll_key, ps1.snapshot_hash
                    FROM payroll_snapshots ps1
                    INNER JOIN (
                        SELECT batch_id, revision_no, target_payroll_key, MAX(id) AS max_id
                        FROM payroll_snapshots
                        WHERE snapshot_type = 'EMPLOYEE_SLIP_SNAPSHOT'
                        GROUP BY batch_id, revision_no, target_payroll_key
                    ) ps_m ON ps_m.max_id = ps1.id
                ) ps_slip
                  ON ps_slip.batch_id = p.batch_id
                 AND ps_slip.revision_no = p.revision_no
                 AND ps_slip.target_payroll_key = p.id
                LEFT JOIN (
                    SELECT pt.payroll_id,
                           SUM(CASE WHEN pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'COMPLETED' THEN 1 ELSE 0 END) AS completed_transfer_count,
                           COALESCE(SUM(CASE WHEN pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'COMPLETED' THEN pt.amount ELSE 0 END), 0.00) AS completed_transfer_amount,
                           SUM(CASE WHEN pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'REVERSED' THEN 1 ELSE 0 END) AS reversed_transfer_count,
                           MAX(CASE WHEN pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'COMPLETED' THEN pt.payment_ref ELSE NULL END) AS latest_payment_ref,
                           MAX(CASE WHEN pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'COMPLETED' THEN pt.payment_date ELSE NULL END) AS latest_payment_date
                    FROM payment_transactions pt
                    WHERE pt.payroll_id IS NOT NULL
                    GROUP BY pt.payroll_id
                ) pt_agg ON pt_agg.payroll_id = p.id
                WHERE p.is_current = 1";
        $params = [];

        $this->appendInClause($sql, $params, 'pb.status', $allowedBatchStatuses, $prefix . '_bst');
        $this->appendDivisionFilter($sql, $params, 'p.division_id', $scopedDivisionId, $norm['division_id'], $prefix . '_div');
        $this->appendPeriodScopeFilters($sql, $params, 'pp', 'p.payroll_period_id', $norm, $prefix . '_p');

        if ($norm['batch_id'] !== null) {
            $sql .= ' AND p.batch_id = :' . $prefix . '_batch_id';
            $params[':' . $prefix . '_batch_id'] = $norm['batch_id'];
        }
        if ($norm['employee_id'] !== null) {
            $sql .= ' AND p.employee_id = :' . $prefix . '_emp_id';
            $params[':' . $prefix . '_emp_id'] = $norm['employee_id'];
        }
        if ($norm['status'] !== null) {
            if (in_array($norm['status'], $allowedBatchStatuses, true)) {
                $sql .= ' AND pb.status = :' . $prefix . '_status';
                $params[':' . $prefix . '_status'] = $norm['status'];
            } else {
                $sql .= ' AND 1 = 0';
            }
        }
        if ($norm['payment_status'] !== null && in_array($norm['payment_status'], ['UNPAID', 'PAID', 'REVERSED'], true)) {
            $sql .= ' AND p.payment_status = :' . $prefix . '_pay_status';
            $params[':' . $prefix . '_pay_status'] = $norm['payment_status'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, d.id ASC, e.full_name ASC, p.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string, mixed> $params
     */
    private function appendDivisionFilter(
        string &$sql,
        array &$params,
        string $column,
        ?int $scopedDivisionId,
        ?int $filterDivisionId,
        string $paramPrefix
    ): void {
        if ($scopedDivisionId !== null) {
            $sql .= " AND {$column} = :{$paramPrefix}_scoped";
            $params[":{$paramPrefix}_scoped"] = $scopedDivisionId;
        } elseif ($filterDivisionId !== null) {
            $sql .= " AND {$column} = :{$paramPrefix}_filter";
            $params[":{$paramPrefix}_filter"] = $filterDivisionId;
        }
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $norm
     */
    private function appendPeriodScopeFilters(
        string &$sql,
        array &$params,
        string $periodAlias,
        string $periodIdColumn,
        array $norm,
        string $paramPrefix
    ): void {
        if ($norm['payroll_period_id'] !== null) {
            $sql .= " AND {$periodIdColumn} = :{$paramPrefix}_pid";
            $params[":{$paramPrefix}_pid"] = $norm['payroll_period_id'];
        }
        if ($norm['ym_from'] !== null) {
            $sql .= " AND ({$periodAlias}.period_year * 100 + {$periodAlias}.period_month) >= :{$paramPrefix}_ym_from";
            $params[":{$paramPrefix}_ym_from"] = $norm['ym_from'];
        }
        if ($norm['ym_to'] !== null) {
            $sql .= " AND ({$periodAlias}.period_year * 100 + {$periodAlias}.period_month) <= :{$paramPrefix}_ym_to";
            $params[":{$paramPrefix}_ym_to"] = $norm['ym_to'];
        }
    }

    /**
     * @param array<string, mixed> $params
     * @param array<int, int|string> $values
     */
    private function appendInClause(
        string &$sql,
        array &$params,
        string $column,
        array $values,
        string $paramPrefix
    ): void {
        if ($values === []) {
            $sql .= ' AND 1 = 0';
            return;
        }
        $placeholders = [];
        foreach (array_values($values) as $idx => $val) {
            $key = ':' . $paramPrefix . '_' . $idx;
            $placeholders[] = $key;
            $params[$key] = $val;
        }
        $sql .= " AND {$column} IN (" . implode(', ', $placeholders) . ')';
    }

    private function parseYearMonthFilter(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $str = trim((string)$value);
        if (preg_match('/^(\d{4})-(\d{1,2})$/', $str, $m)) {
            $year = (int)$m[1];
            $month = (int)$m[2];
            if ($year >= 2000 && $year <= 2100 && $month >= 1 && $month <= 12) {
                return ($year * 100) + $month;
            }
        }
        return null;
    }

    private function parseDateFilter(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $str = trim((string)$value);
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $str) ? $str : null;
    }
}
