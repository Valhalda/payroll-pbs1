<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class PayrollBatchModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function listBatches(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT pb.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       pp.start_date,
                       pp.end_date,
                       pp.working_days,
                       pp.work_hours_per_day,
                       pp.total_work_minutes,
                       pp.status AS period_status,
                       pol.policy_name,
                       uc.full_name AS created_by_name,
                       us.full_name AS submitted_by_name,
                       ua.full_name AS approved_by_name,
                       uf.full_name AS finalized_by_name,
                       up.full_name AS paid_by_name,
                       ur.full_name AS reopened_by_name
                FROM payroll_batches pb
                INNER JOIN divisions d ON d.id = pb.division_id
                INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                LEFT JOIN payroll_policies pol ON pol.id = pb.policy_id
                LEFT JOIN users uc ON uc.id = pb.created_by
                LEFT JOIN users us ON us.id = pb.submitted_by
                LEFT JOIN users ua ON ua.id = pb.approved_by
                LEFT JOIN users uf ON uf.id = pb.finalized_by
                LEFT JOIN users up ON up.id = pb.paid_by
                LEFT JOIN users ur ON ur.id = pb.reopened_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND pb.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND pb.division_id = :filter_div';
            $params[':filter_div'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND pb.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['status'])) {
            $sql .= ' AND pb.status = :status';
            $params[':status'] = (string)$filters['status'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pb.division_id ASC, pb.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $batchId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pb.*,
                    d.code AS division_code,
                    d.name AS division_name,
                    pp.period_year,
                    pp.period_month,
                    pp.period_label,
                    pp.start_date,
                    pp.end_date,
                    pp.cutoff_date,
                    pp.working_days,
                    pp.work_hours_per_day,
                    pp.total_work_minutes,
                    pp.status AS period_status,
                    pol.policy_name,
                    uc.full_name AS created_by_name,
                    us.full_name AS submitted_by_name,
                    ua.full_name AS approved_by_name,
                    uf.full_name AS finalized_by_name,
                    up.full_name AS paid_by_name,
                    ur.full_name AS reopened_by_name,
                    ul.full_name AS locked_by_name
             FROM payroll_batches pb
             INNER JOIN divisions d ON d.id = pb.division_id
             INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
             LEFT JOIN payroll_policies pol ON pol.id = pb.policy_id
             LEFT JOIN users uc ON uc.id = pb.created_by
             LEFT JOIN users us ON us.id = pb.submitted_by
             LEFT JOIN users ua ON ua.id = pb.approved_by
             LEFT JOIN users uf ON uf.id = pb.finalized_by
             LEFT JOIN users up ON up.id = pb.paid_by
             LEFT JOIN users ur ON ur.id = pb.reopened_by
             LEFT JOIN users ul ON ul.id = pb.locked_by
             WHERE pb.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $batchId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findByPeriodAndDivision(int $periodId, int $divisionId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM payroll_batches WHERE payroll_period_id = :pid AND division_id = :div_id LIMIT 1'
        );
        $stmt->execute([':pid' => $periodId, ':div_id' => $divisionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listPayrollsForBatch(int $batchId, ?int $revisionNo = null): array
    {
        $sql = "SELECT p.*,
                       e.nik,
                       e.full_name,
                       e.position,
                       e.department,
                       e.employment_status,
                       e.join_date,
                       e.archived_at,
                       e.ptkp_status,
                       e.npwp,
                       d.code AS division_code,
                       d.name AS division_name,
                       ba.id AS current_primary_bank_id,
                       ba.bank_name AS current_primary_bank_name,
                       ba.account_holder_name AS current_primary_holder,
                       ba.account_number AS current_primary_number,
                       (
                           SELECT pt.id
                           FROM payment_transactions pt
                           WHERE pt.payroll_id = p.id
                             AND pt.payment_type = 'PAYROLL_TRANSFER'
                             AND pt.status = 'COMPLETED'
                           ORDER BY pt.id DESC
                           LIMIT 1
                       ) AS completed_payment_id,
                       (
                           SELECT pt.payment_ref
                           FROM payment_transactions pt
                           WHERE pt.payroll_id = p.id
                             AND pt.payment_type = 'PAYROLL_TRANSFER'
                             AND pt.status = 'COMPLETED'
                           ORDER BY pt.id DESC
                           LIMIT 1
                       ) AS completed_payment_ref
                FROM payrolls p
                INNER JOIN employees e ON e.id = p.employee_id
                INNER JOIN divisions d ON d.id = p.division_id
                LEFT JOIN bank_accounts ba ON ba.employee_id = e.id AND ba.is_primary = 1 AND ba.is_active = 1
                WHERE p.batch_id = :batch_id";
        $params = [':batch_id' => $batchId];

        if ($revisionNo !== null) {
            $sql .= ' AND p.revision_no = :rev';
            $params[':rev'] = $revisionNo;
        } else {
            $sql .= ' AND p.is_current = 1';
        }

        $sql .= ' ORDER BY e.full_name ASC, p.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findPayrollById(int $payrollId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*,
                    pb.batch_code,
                    pb.status AS batch_status,
                    pb.payment_status AS batch_payment_status,
                    pb.current_revision_no,
                    pb.finalized_at,
                    pb.policy_snapshot,
                    pp.period_year,
                    pp.period_month,
                    pp.period_label,
                    pp.start_date,
                    pp.end_date,
                    pp.working_days,
                    pp.work_hours_per_day,
                    pp.total_work_minutes,
                    pp.status AS period_status,
                    e.nik,
                    e.full_name,
                    e.position,
                    e.department,
                    e.employment_status,
                    e.join_date,
                    e.archived_at,
                    e.ptkp_status,
                    e.npwp,
                    e.bpjs_tk_enabled,
                    e.bpjs_kes_enabled,
                    d.code AS division_code,
                    d.name AS division_name
             FROM payrolls p
             INNER JOIN payroll_batches pb ON pb.id = p.batch_id
             INNER JOIN payroll_periods pp ON pp.id = p.payroll_period_id
             INNER JOIN employees e ON e.id = p.employee_id
             INNER JOIN divisions d ON d.id = p.division_id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $payrollId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listItemsForPayroll(int $payrollId, ?int $revisionNo = null): array
    {
        $sql = 'SELECT pi.*, sct.name AS component_type_name
                FROM payroll_items pi
                LEFT JOIN salary_component_types sct ON sct.id = pi.component_type_id
                WHERE pi.payroll_id = :payroll_id';
        $params = [':payroll_id' => $payrollId];
        if ($revisionNo !== null) {
            $sql .= ' AND pi.revision_no = :rev';
            $params[':rev'] = $revisionNo;
        }
        $sql .= ' ORDER BY pi.category ASC, pi.sort_order ASC, pi.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listStatusHistories(int $batchId): array
    {
        $stmt = $this->db->prepare(
            'SELECT h.*, u.full_name AS actor_name, u.username AS actor_username, u.role AS actor_role
             FROM payroll_status_histories h
             LEFT JOIN users u ON u.id = h.acted_by
             WHERE h.batch_id = :batch_id
             ORDER BY h.id DESC'
        );
        $stmt->execute([':batch_id' => $batchId]);
        return $stmt->fetchAll();
    }

    public function listRevisionsForBatch(int $batchId): array
    {
        $stmt = $this->db->prepare(
            'SELECT revision_no,
                    MAX(is_current) AS is_current,
                    COUNT(*) AS employee_count,
                    COALESCE(SUM(gross_income), 0) AS sum_gross,
                    COALESCE(SUM(total_deductions), 0) AS sum_deductions,
                    COALESCE(SUM(net_pay), 0) AS sum_net_pay,
                    MIN(created_at) AS calculated_at
             FROM payrolls
             WHERE batch_id = :batch_id
             GROUP BY revision_no
             ORDER BY revision_no DESC'
        );
        $stmt->execute([':batch_id' => $batchId]);
        return $stmt->fetchAll();
    }

    public function listLoanReservationsForBatch(int $batchId, ?int $revisionNo = null): array
    {
        $sql = 'SELECT lir.*,
                       l.loan_number,
                       l.principal_amount,
                       l.remaining_balance AS current_loan_remaining,
                       l.status AS current_loan_status,
                       li.installment_no,
                       li.scheduled_amount,
                       li.paid_amount AS current_installment_paid,
                       li.status AS current_installment_status,
                       e.nik,
                       e.full_name
                FROM loan_installment_reservations lir
                INNER JOIN loans l ON l.id = lir.loan_id
                INNER JOIN loan_installments li ON li.id = lir.installment_id
                INNER JOIN employees e ON e.id = lir.employee_id
                WHERE lir.batch_id = :batch_id';
        $params = [':batch_id' => $batchId];
        if ($revisionNo !== null) {
            $sql .= ' AND lir.revision_no = :rev';
            $params[':rev'] = $revisionNo;
        }
        $sql .= ' ORDER BY lir.revision_no DESC, e.full_name ASC, li.installment_no ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listEligibleBatchesForPayment(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = "SELECT pb.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       uf.full_name AS finalized_by_name,
                       up.full_name AS paid_by_name,
                       (
                           SELECT COUNT(*)
                           FROM payrolls p
                           WHERE p.batch_id = pb.id AND p.is_current = 1 AND p.net_pay > 0
                       ) AS payable_employees_count,
                       (
                           SELECT COUNT(*)
                           FROM payrolls p
                           WHERE p.batch_id = pb.id AND p.is_current = 1 AND p.net_pay > 0 AND p.payment_status = 'PAID'
                       ) AS paid_employees_count,
                       (
                           SELECT COALESCE(SUM(pt.amount), 0)
                           FROM payment_transactions pt
                           WHERE pt.batch_id = pb.id AND pt.payment_type = 'PAYROLL_TRANSFER' AND pt.status = 'COMPLETED'
                       ) AS total_paid_amount
                FROM payroll_batches pb
                INNER JOIN divisions d ON d.id = pb.division_id
                INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
                LEFT JOIN users uf ON uf.id = pb.finalized_by
                LEFT JOIN users up ON up.id = pb.paid_by
                WHERE pb.status IN ('FINALIZED', 'PAID')";
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND pb.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND pb.division_id = :filter_div';
            $params[':filter_div'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payment_status'])) {
            $sql .= ' AND pb.payment_status = :pay_status';
            $params[':pay_status'] = (string)$filters['payment_status'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pb.division_id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listPaymentsForBatch(int $batchId): array
    {
        $stmt = $this->db->prepare(
            "SELECT pt.*,
                    e.nik,
                    e.full_name AS employee_name,
                    p.revision_no AS payroll_revision_no,
                    p.net_pay AS payroll_net_pay,
                    ba.bank_name,
                    ba.account_number,
                    ba.account_holder_name,
                    up.full_name AS paid_by_name,
                    ur.full_name AS reversed_by_name,
                    pref.payment_ref AS reference_payment_ref
             FROM payment_transactions pt
             LEFT JOIN payrolls p ON p.id = pt.payroll_id
             LEFT JOIN employees e ON e.id = p.employee_id
             LEFT JOIN bank_accounts ba ON ba.id = pt.bank_account_id
             LEFT JOIN users up ON up.id = pt.paid_by
             LEFT JOIN users ur ON ur.id = pt.reversed_by
             LEFT JOIN payment_transactions pref ON pref.id = pt.reference_payment_id
             WHERE pt.batch_id = :batch_id
               AND pt.payment_type IN ('PAYROLL_TRANSFER', 'PAYROLL_REVERSAL')
             ORDER BY pt.id DESC"
        );
        $stmt->execute([':batch_id' => $batchId]);
        return $stmt->fetchAll();
    }

    public function listPayslips(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = "SELECT p.*,
                       pb.batch_code,
                       pb.status AS batch_status,
                       pb.payment_status AS batch_payment_status,
                       pb.finalized_at,
                       pp.period_year,
                       pp.period_month,
                       pp.period_label,
                       e.nik,
                       e.full_name,
                       e.position,
                       d.code AS division_code,
                       d.name AS division_name,
                       (
                           SELECT ps.snapshot_hash
                           FROM payroll_snapshots ps
                           WHERE ps.batch_id = p.batch_id
                             AND ps.revision_no = p.revision_no
                             AND ps.target_payroll_key = p.id
                             AND ps.snapshot_type = 'EMPLOYEE_SLIP_SNAPSHOT'
                           ORDER BY ps.snapshot_seq DESC, ps.id DESC
                           LIMIT 1
                       ) AS verified_slip_hash
                FROM payrolls p
                INNER JOIN payroll_batches pb ON pb.id = p.batch_id
                INNER JOIN payroll_periods pp ON pp.id = p.payroll_period_id
                INNER JOIN employees e ON e.id = p.employee_id
                INNER JOIN divisions d ON d.id = p.division_id
                WHERE p.is_current = 1
                  AND pb.status IN ('FINALIZED', 'PAID')";
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND p.division_id = :scoped_div';
            $params[':scoped_div'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND p.division_id = :filter_div';
            $params[':filter_div'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND p.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['batch_id'])) {
            $sql .= ' AND p.batch_id = :batch_id';
            $params[':batch_id'] = (int)$filters['batch_id'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, d.id ASC, e.full_name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listSeparateSpdForPeriodEmployee(int $periodId, int $employeeId): array
    {
        $stmt = $this->db->prepare(
            "SELECT st.*,
                    ss.settlement_status,
                    ss.settlement_channel,
                    ss.settlement_direction,
                    ss.variance_amount,
                    ss.realized_amount
             FROM spd_transactions st
             LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
             WHERE st.payroll_period_id = :pid
               AND st.employee_id = :emp_id
               AND st.status <> 'CANCELLED'
               AND st.status <> 'REJECTED'
               AND (st.payment_channel = 'SEPARATE' OR ss.settlement_channel = 'SEPARATE')
             ORDER BY st.id ASC"
        );
        $stmt->execute([':pid' => $periodId, ':emp_id' => $employeeId]);
        return $stmt->fetchAll();
    }
}
