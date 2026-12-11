<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class DashboardModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getDivisionSummary(int $divisionId): array
    {
        $hasPhase6 = PolicyModel::hasPhase6Schema();

        $stmtEmp = $this->db->prepare(
            "SELECT
                COUNT(*) AS total_employees,
                SUM(CASE WHEN employment_status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_employees
             FROM employees
             WHERE division_id = :division_id"
        );
        $stmtEmp->execute([':division_id' => $divisionId]);
        $empStats = $stmtEmp->fetch() ?: ['total_employees' => 0, 'active_employees' => 0];

        $stmtPeriods = $this->db->prepare(
            'SELECT id, period_year, period_month, period_label, working_days, work_hours_per_day, total_work_minutes, status
             FROM payroll_periods
             WHERE division_id = :division_id
             ORDER BY period_year DESC, period_month DESC
             LIMIT 6'
        );
        $stmtPeriods->execute([':division_id' => $divisionId]);
        $periods = $stmtPeriods->fetchAll();

        $batchSelectExtra = $hasPhase6 ? ', pb.batch_code, pb.payment_status' : '';
        $stmtBatches = $this->db->prepare(
            "SELECT pb.id, pb.status, pb.current_revision_no, pb.total_employees,
                    pb.total_gross, pb.total_deductions, pb.total_net_pay, pb.updated_at{$batchSelectExtra},
                    pp.period_label, pp.period_year, pp.period_month
             FROM payroll_batches pb
             INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
             WHERE pb.division_id = :division_id
             ORDER BY pp.period_year DESC, pp.period_month DESC, pb.id DESC
             LIMIT 6"
        );
        $stmtBatches->execute([':division_id' => $divisionId]);
        $batches = $stmtBatches->fetchAll();

        $stmtHist = $this->db->prepare(
            "SELECT h.*, pb.current_revision_no, pp.period_label, u.full_name AS actor_name"
            . ($hasPhase6 ? ", pb.batch_code" : "")
            . " FROM payroll_status_histories h
             INNER JOIN payroll_batches pb ON pb.id = h.batch_id
             INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
             LEFT JOIN users u ON u.id = h.acted_by
             WHERE pb.division_id = :division_id
             ORDER BY h.id DESC
             LIMIT 8"
        );
        $stmtHist->execute([':division_id' => $divisionId]);
        $recentActivities = $stmtHist->fetchAll();

        return [
            'has_phase6' => $hasPhase6,
            'total_employees' => (int)($empStats['total_employees'] ?? 0),
            'active_employees' => (int)($empStats['active_employees'] ?? 0),
            'periods' => $periods,
            'open_periods_count' => count(array_filter($periods, static fn(array $p): bool => $p['status'] === 'OPEN')),
            'batches' => $batches,
            'recent_activities' => $recentActivities,
        ];
    }

    public function getCompanyOverviewForDirektur(): array
    {
        $hasPhase6 = PolicyModel::hasPhase6Schema();

        $stmtTotalEmp = $this->db->query(
            "SELECT
                COUNT(*) AS total_employees,
                SUM(CASE WHEN employment_status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_employees
             FROM employees"
        );
        $totalStats = $stmtTotalEmp->fetch() ?: ['total_employees' => 0, 'active_employees' => 0];

        $stmtByDiv = $this->db->query(
            "SELECT d.id, d.code, d.name,
                    COUNT(e.id) AS total_employees,
                    SUM(CASE WHEN e.employment_status = 'ACTIVE' THEN 1 ELSE 0 END) AS active_employees,
                    (SELECT COUNT(*) FROM payroll_periods pp WHERE pp.division_id = d.id AND pp.status = 'OPEN') AS open_periods
             FROM divisions d
             LEFT JOIN employees e ON e.division_id = d.id
             GROUP BY d.id, d.code, d.name
             ORDER BY d.id ASC"
        );
        $divisionRows = $stmtByDiv->fetchAll();

        $stmtBatchStatus = $this->db->query(
            'SELECT status, COUNT(*) AS total_batches
             FROM payroll_batches
             GROUP BY status'
        );
        $batchStatusRows = $stmtBatchStatus->fetchAll();

        $batchSelectExtra = $hasPhase6 ? ', pb.batch_code, pb.payment_status' : '';
        $stmtRecentBatches = $this->db->query(
            "SELECT pb.id, pb.status, pb.current_revision_no, pb.total_employees,
                    pb.total_gross, pb.total_deductions, pb.total_net_pay, pb.updated_at{$batchSelectExtra},
                    d.code AS division_code, d.name AS division_name,
                    pp.period_label, pp.working_days, pp.work_hours_per_day, pp.total_work_minutes
             FROM payroll_batches pb
             INNER JOIN divisions d ON d.id = pb.division_id
             INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
             ORDER BY pp.period_year DESC, pp.period_month DESC, pb.updated_at DESC
             LIMIT 10"
        );
        $recentBatches = $stmtRecentBatches->fetchAll();

        $stmtPeriods = $this->db->query(
            'SELECT pp.*, d.code AS division_code, d.name AS division_name
             FROM payroll_periods pp
             INNER JOIN divisions d ON d.id = pp.division_id
             ORDER BY pp.period_year DESC, pp.period_month DESC, d.id ASC
             LIMIT 10'
        );
        $periods = $stmtPeriods->fetchAll();

        $stmtHist = $this->db->query(
            "SELECT h.*, d.code AS division_code, d.name AS division_name,
                    pp.period_label, u.full_name AS actor_name"
            . ($hasPhase6 ? ", pb.batch_code" : "")
            . " FROM payroll_status_histories h
             INNER JOIN payroll_batches pb ON pb.id = h.batch_id
             INNER JOIN divisions d ON d.id = pb.division_id
             INNER JOIN payroll_periods pp ON pp.id = pb.payroll_period_id
             LEFT JOIN users u ON u.id = h.acted_by
             ORDER BY h.id DESC
             LIMIT 10"
        );
        $recentActivities = $stmtHist->fetchAll();

        return [
            'has_phase6' => $hasPhase6,
            'total_employees' => (int)($totalStats['total_employees'] ?? 0),
            'active_employees' => (int)($totalStats['active_employees'] ?? 0),
            'divisions' => $divisionRows,
            'batch_status_summary' => $batchStatusRows,
            'recent_batches' => $recentBatches,
            'periods' => $periods,
            'recent_activities' => $recentActivities,
        ];
    }
}
