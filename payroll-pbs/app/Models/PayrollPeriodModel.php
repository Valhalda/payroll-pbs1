<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\FormatHelper;
use PDO;
use RuntimeException;
use Throwable;

final class PayrollPeriodModel
{
    private PDO $db;
    private OperationalHistoryModel $historyModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->historyModel = new OperationalHistoryModel();
    }

    public function listWithFilters(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT pp.*,
                       d.code AS division_code,
                       d.name AS division_name,
                       uc.full_name AS created_by_name,
                       uu.full_name AS updated_by_name,
                       ucl.full_name AS closed_by_name
                FROM payroll_periods pp
                INNER JOIN divisions d ON d.id = pp.division_id
                LEFT JOIN users uc ON uc.id = pp.created_by
                LEFT JOIN users uu ON uu.id = pp.updated_by
                LEFT JOIN users ucl ON ucl.id = pp.closed_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND pp.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND pp.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['OPEN', 'CLOSED'], true)) {
            $sql .= ' AND pp.status = :status';
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['year'])) {
            $sql .= ' AND pp.period_year = :year';
            $params[':year'] = (int)$filters['year'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pp.division_id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listOpenOptions(?int $scopedDivisionId, ?int $filterDivisionId = null): array
    {
        $sql = "SELECT pp.*, d.code AS division_code, d.name AS division_name
                FROM payroll_periods pp
                INNER JOIN divisions d ON d.id = pp.division_id
                WHERE pp.status = 'OPEN'";
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND pp.division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        } elseif ($filterDivisionId !== null) {
            $sql .= ' AND pp.division_id = :division_id';
            $params[':division_id'] = $filterDivisionId;
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pp.division_id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listAllOptions(?int $scopedDivisionId, ?int $filterDivisionId = null): array
    {
        $sql = 'SELECT pp.*, d.code AS division_code, d.name AS division_name
                FROM payroll_periods pp
                INNER JOIN divisions d ON d.id = pp.division_id
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND pp.division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        } elseif ($filterDivisionId !== null) {
            $sql .= ' AND pp.division_id = :division_id';
            $params[':division_id'] = $filterDivisionId;
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, pp.division_id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT pp.*, d.code AS division_code, d.name AS division_name
             FROM payroll_periods pp
             INNER JOIN divisions d ON d.id = pp.division_id
             WHERE pp.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function existsForDivisionMonth(int $divisionId, int $year, int $month, ?int $excludeId = null): bool
    {
        $sql = 'SELECT 1 FROM payroll_periods WHERE division_id = :division_id AND period_year = :year AND period_month = :month';
        $params = [
            ':division_id' => $divisionId,
            ':year' => $year,
            ':month' => $month,
        ];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (bool)$stmt->fetchColumn();
    }

    public function create(array $data, int $userId): int
    {
        $this->db->beginTransaction();
        try {
            if ($this->existsForDivisionMonth((int)$data['division_id'], (int)$data['period_year'], (int)$data['period_month'])) {
                throw new RuntimeException('Periode kerja untuk divisi, tahun, dan bulan tersebut sudah ada.');
            }

            $divisionId = (int)$data['division_id'];
            $year = (int)$data['period_year'];
            $month = (int)$data['period_month'];
            $workingDays = max(1, (int)$data['working_days']);
            $policy = (new PolicyModel())->getActivePolicy($divisionId) ?? [];
            $workHoursPerDay = max(1.0, (float)($policy['default_work_hours_per_day'] ?? 8.00));
            $totalWorkMinutes = max(1, (int)round($workingDays * $workHoursPerDay * 60));
            $periodLabel = FormatHelper::periodLabel($year, $month);

            $stmt = $this->db->prepare(
                "INSERT INTO payroll_periods (
                    division_id, period_year, period_month, period_label,
                    start_date, end_date, cutoff_date,
                    working_days, work_hours_per_day, total_work_minutes,
                    status, notes, created_by
                ) VALUES (
                    :division_id, :period_year, :period_month, :period_label,
                    :start_date, :end_date, :cutoff_date,
                    :working_days, :work_hours_per_day, :total_work_minutes,
                    'OPEN', :notes, :created_by
                )"
            );
            $stmt->execute([
                ':division_id' => $divisionId,
                ':period_year' => $year,
                ':period_month' => $month,
                ':period_label' => $periodLabel,
                ':start_date' => $data['start_date'],
                ':end_date' => $data['end_date'],
                ':cutoff_date' => $data['cutoff_date'],
                ':working_days' => $workingDays,
                ':work_hours_per_day' => $workHoursPerDay,
                ':total_work_minutes' => $totalWorkMinutes,
                ':notes' => $data['notes'],
                ':created_by' => $userId,
            ]);

            $periodId = (int)$this->db->lastInsertId();
            $created = $this->findById($periodId);

            $this->historyModel->record(
                'payroll_periods',
                $periodId,
                (int)$data['division_id'],
                'CREATED',
                null,
                'OPEN',
                'Pembuatan periode kerja baru',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $periodId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function updateOpenPeriod(int $periodId, array $data, string $reason, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $periodId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Periode kerja tidak ditemukan.');
            }
            if ((string)$old['status'] !== 'OPEN') {
                throw new RuntimeException('Periode kerja yang sudah CLOSED tidak dapat diubah.');
            }
            if (trim($reason) === '') {
                throw new RuntimeException('Alasan perubahan periode kerja wajib diisi.');
            }

            $workingDays = max(1, (int)$data['working_days']);
            $workHoursPerDay = max(1.0, (float)($old['work_hours_per_day'] ?? 8.00));
            $totalWorkMinutes = max(1, (int)round($workingDays * $workHoursPerDay * 60));

            $stmt = $this->db->prepare(
                'UPDATE payroll_periods
                 SET start_date = :start_date,
                     end_date = :end_date,
                     working_days = :working_days,
                     total_work_minutes = :total_work_minutes,
                     cutoff_date = :cutoff_date,
                     notes = :notes,
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmt->execute([
                ':start_date' => $data['start_date'],
                ':end_date' => $data['end_date'],
                ':working_days' => $workingDays,
                ':total_work_minutes' => $totalWorkMinutes,
                ':cutoff_date' => $data['cutoff_date'],
                ':notes' => $data['notes'],
                ':updated_by' => $userId,
                ':id' => $periodId,
            ]);

            $new = $this->findById($periodId) ?? $old;
            $this->historyModel->record(
                'payroll_periods',
                $periodId,
                (int)$old['division_id'],
                'UPDATED',
                'OPEN',
                'OPEN',
                trim($reason),
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Evaluasi kelengkapan operasional sebelum periode kerja diizinkan ditutup (CLOSED).
     *
     * @return array{can_close: bool, blockers: array<int, string>, metrics: array<string, int>}
     */
    public function evaluateClosureReadiness(int $periodId): array
    {
        $blockers = [];

        $stmtAtt = $this->db->prepare(
            "SELECT
                SUM(CASE WHEN validation_status IN ('DRAFT', 'SUBMITTED') THEN 1 ELSE 0 END) AS pending_att,
                COUNT(*) AS total_att
             FROM attendance_records WHERE payroll_period_id = :pid"
        );
        $stmtAtt->execute([':pid' => $periodId]);
        $attStats = $stmtAtt->fetch() ?: ['pending_att' => 0, 'total_att' => 0];

        $stmtLate = $this->db->prepare(
            "SELECT COUNT(*) FROM late_records WHERE payroll_period_id = :pid AND status IN ('DRAFT', 'SUBMITTED')"
        );
        $stmtLate->execute([':pid' => $periodId]);
        $pendingLate = (int)$stmtLate->fetchColumn();

        $stmtAbs = $this->db->prepare(
            "SELECT COUNT(*) FROM absence_records WHERE payroll_period_id = :pid AND status IN ('DRAFT', 'SUBMITTED')"
        );
        $stmtAbs->execute([':pid' => $periodId]);
        $pendingAbs = (int)$stmtAbs->fetchColumn();

        $stmtOt = $this->db->prepare(
            "SELECT COUNT(*) FROM overtime_records WHERE payroll_period_id = :pid AND status IN ('DRAFT', 'SUBMITTED')"
        );
        $stmtOt->execute([':pid' => $periodId]);
        $pendingOt = (int)$stmtOt->fetchColumn();

        $stmtSpd = $this->db->prepare(
            "SELECT COUNT(*) FROM spd_transactions WHERE payroll_period_id = :pid AND status IN ('DRAFT', 'APPROVED', 'DISBURSED')"
        );
        $stmtSpd->execute([':pid' => $periodId]);
        $pendingSpd = (int)$stmtSpd->fetchColumn();

        $stmtSettle = $this->db->prepare(
            "SELECT COUNT(*)
             FROM spd_settlements ss
             INNER JOIN spd_transactions st ON st.id = ss.spd_id
             WHERE st.payroll_period_id = :pid AND ss.settlement_status = 'PENDING_REPORT'"
        );
        $stmtSettle->execute([':pid' => $periodId]);
        $pendingSettle = (int)$stmtSettle->fetchColumn();

        $stmtLoan = $this->db->prepare(
            "SELECT COUNT(*) FROM loans WHERE start_payroll_period_id = :pid AND status IN ('DRAFT', 'SUBMITTED')"
        );
        $stmtLoan->execute([':pid' => $periodId]);
        $pendingLoan = (int)$stmtLoan->fetchColumn();

        $pendingAtt = (int)($attStats['pending_att'] ?? 0);

        if ($pendingAtt > 0) {
            $blockers[] = "Masih ada {$pendingAtt} catatan absensi harian berstatus DRAFT/SUBMITTED.";
        }
        if ($pendingLate > 0) {
            $blockers[] = "Masih ada {$pendingLate} catatan keterlambatan berstatus DRAFT/SUBMITTED.";
        }
        if ($pendingAbs > 0) {
            $blockers[] = "Masih ada {$pendingAbs} catatan ketidakhadiran berstatus DRAFT/SUBMITTED.";
        }
        if ($pendingOt > 0) {
            $blockers[] = "Masih ada {$pendingOt} catatan lembur berstatus DRAFT/SUBMITTED.";
        }
        if ($pendingSpd > 0) {
            $blockers[] = "Masih ada {$pendingSpd} transaksi SPD yang belum selesai/diselesaikan (masih DRAFT, APPROVED, atau DISBURSED).";
        }
        if ($pendingSettle > 0) {
            $blockers[] = "Masih ada {$pendingSettle} LPJ uang muka SPD berstatus PENDING_REPORT.";
        }
        if ($pendingLoan > 0) {
            $blockers[] = "Masih ada {$pendingLoan} pengajuan kasbon periode ini berstatus DRAFT/SUBMITTED.";
        }

        return [
            'can_close' => $blockers === [],
            'blockers' => $blockers,
            'metrics' => [
                'total_attendance' => (int)($attStats['total_att'] ?? 0),
                'pending_attendance' => $pendingAtt,
                'pending_late' => $pendingLate,
                'pending_absence' => $pendingAbs,
                'pending_overtime' => $pendingOt,
                'pending_spd' => $pendingSpd,
                'pending_settlement' => $pendingSettle,
                'pending_loan' => $pendingLoan,
            ],
        ];
    }

    public function closePeriod(int $periodId, string $reason, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $periodId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Periode kerja tidak ditemukan.');
            }
            if ((string)$old['status'] !== 'OPEN') {
                throw new RuntimeException('Periode kerja sudah berstatus CLOSED.');
            }
            if (trim($reason) === '') {
                throw new RuntimeException('Alasan penutupan periode kerja wajib diisi.');
            }

            $readiness = $this->evaluateClosureReadiness($periodId);
            if (!$readiness['can_close']) {
                throw new RuntimeException('Periode belum dapat ditutup: ' . implode(' ', $readiness['blockers']));
            }

            $stmtClose = $this->db->prepare(
                "UPDATE payroll_periods
                 SET status = 'CLOSED', closed_by = :closed_by, closed_at = NOW(), updated_by = :updated_by
                 WHERE id = :id"
            );
            $stmtClose->execute([
                ':closed_by' => $userId,
                ':updated_by' => $userId,
                ':id' => $periodId,
            ]);

            $this->db->prepare('UPDATE attendance SET is_locked = 1 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE attendance_records SET is_locked = 1 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE late_records SET is_locked = 1 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE absence_records SET is_locked = 1 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE overtime_records SET is_locked = 1 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);

            $new = $this->findById($periodId) ?? $old;
            $this->historyModel->record(
                'payroll_periods',
                $periodId,
                (int)$old['division_id'],
                'CLOSED',
                'OPEN',
                'CLOSED',
                trim($reason),
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function reopenPeriod(int $periodId, string $reason, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $periodId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Periode kerja tidak ditemukan.');
            }
            if ((string)$old['status'] !== 'CLOSED') {
                throw new RuntimeException('Hanya periode berstatus CLOSED yang dapat dibuka kembali.');
            }
            if (trim($reason) === '') {
                throw new RuntimeException('Alasan pembukaan kembali periode wajib diisi.');
            }

            $stmtBatch = $this->db->prepare('SELECT COUNT(*) FROM payroll_batches WHERE payroll_period_id = :pid');
            $stmtBatch->execute([':pid' => $periodId]);
            if ((int)$stmtBatch->fetchColumn() > 0) {
                throw new RuntimeException('Periode tidak dapat dibuka kembali karena sudah memiliki batch payroll.');
            }

            $stmtOpen = $this->db->prepare(
                "UPDATE payroll_periods
                 SET status = 'OPEN', closed_by = NULL, closed_at = NULL, updated_by = :updated_by
                 WHERE id = :id"
            );
            $stmtOpen->execute([
                ':updated_by' => $userId,
                ':id' => $periodId,
            ]);

            $this->db->prepare('UPDATE attendance SET is_locked = 0 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE attendance_records SET is_locked = 0 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE late_records SET is_locked = 0 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE absence_records SET is_locked = 0 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);
            $this->db->prepare('UPDATE overtime_records SET is_locked = 0 WHERE payroll_period_id = :pid')->execute([':pid' => $periodId]);

            $new = $this->findById($periodId) ?? $old;
            $this->historyModel->record(
                'payroll_periods',
                $periodId,
                (int)$old['division_id'],
                'REOPENED',
                'CLOSED',
                'OPEN',
                trim($reason),
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
