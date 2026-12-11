<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\SecurityHelper;
use App\Services\OperationalSummaryService;
use PDO;
use RuntimeException;
use Throwable;

final class LateAbsenceModel
{
    private PDO $db;
    private OperationalHistoryModel $historyModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->historyModel = new OperationalHistoryModel();
    }

    public function listLateRecords(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT lr.*,
                       e.nik, e.full_name, e.position,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.status AS period_status,
                       ua.full_name AS approved_by_name
                FROM late_records lr
                INNER JOIN employees e ON e.id = lr.employee_id
                INNER JOIN divisions d ON d.id = lr.division_id
                INNER JOIN payroll_periods pp ON pp.id = lr.payroll_period_id
                LEFT JOIN users ua ON ua.id = lr.approved_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND lr.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND lr.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND lr.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            $sql .= ' AND lr.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY lr.late_date DESC, lr.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listAbsenceRecords(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT ab.*,
                       e.nik, e.full_name, e.position,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.status AS period_status,
                       ua.full_name AS approved_by_name
                FROM absence_records ab
                INNER JOIN employees e ON e.id = ab.employee_id
                INNER JOIN divisions d ON d.id = ab.division_id
                INNER JOIN payroll_periods pp ON pp.id = ab.payroll_period_id
                LEFT JOIN users ua ON ua.id = ab.approved_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND ab.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND ab.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND ab.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            $sql .= ' AND ab.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY ab.absence_date DESC, ab.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findLateById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM late_records WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findAbsenceById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM absence_records WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createLateRecord(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM late_records WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $exist = $stmtDup->fetchColumn();
            if ($exist) {
                return (int)$exist;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('late');
        }

        $this->db->beginTransaction();
        try {
            $period = $this->lockOpenPeriod((int)$input['payroll_period_id'], (int)$input['division_id'], (string)$input['late_date']);
            $employee = $this->validateActiveEmployee((int)$input['employee_id'], (int)$input['division_id']);

            $shiftCode = strtoupper(SecurityHelper::sanitizeString((string)($input['shift_code'] ?? 'REGULER'), 30)) ?: 'REGULER';
            $lateDate = (string)$input['late_date'];
            $lateMinutes = (int)($input['late_minutes'] ?? 0);
            if ($lateMinutes <= 0) {
                throw new RuntimeException('Menit keterlambatan harus lebih besar dari 0.');
            }

            // Cegah duplikasi pada (employee_id, late_date, shift_code)
            $stmtCheck = $this->db->prepare(
                'SELECT id FROM late_records WHERE employee_id = :emp AND late_date = :ldate AND shift_code = :shift LIMIT 1'
            );
            $stmtCheck->execute([':emp' => $employee['id'], ':ldate' => $lateDate, ':shift' => $shiftCode]);
            if ($stmtCheck->fetchColumn()) {
                throw new RuntimeException("Keterlambatan untuk tanggal {$lateDate} dan shift {$shiftCode} sudah tercatat.");
            }

            // Hubungkan ke attendance_record jika sudah ada entri absensi harian dengan shift sama
            $stmtAtt = $this->db->prepare(
                "SELECT id, status FROM attendance_records WHERE employee_id = :emp AND work_date = :wdate AND shift_code = :shift AND validation_status <> 'REJECTED' LIMIT 1"
            );
            $stmtAtt->execute([':emp' => $employee['id'], ':wdate' => $lateDate, ':shift' => $shiftCode]);
            $attRow = $stmtAtt->fetch();
            $attId = null;
            if ($attRow) {
                if ((string)$attRow['status'] !== 'HADIR') {
                    throw new RuntimeException('Tidak dapat mencatat keterlambatan karena status absensi harian pada tanggal tersebut bukan HADIR.');
                }
                $attId = (int)$attRow['id'];
            }

            $policy = (new PolicyModel())->getActivePolicy((int)$employee['division_id']) ?? [];
            $workHours = max(1.0, (float)($policy['default_work_hours_per_day'] ?? 8.0));
            $totalWorkMinutesRef = !empty($policy['late_work_minutes_monthly'])
                ? max(1, (int)$policy['late_work_minutes_monthly'])
                : (int)round(max(1, (int)$period['working_days']) * $workHours * 60);

            $status = in_array($input['status'] ?? 'DRAFT', ['DRAFT', 'SUBMITTED'], true) ? (string)$input['status'] : 'DRAFT';
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 255);

            // Phase 5 TIDAK menghitung potongan gaji final (deduction_amount = 0.00)
            $stmt = $this->db->prepare(
                'INSERT INTO late_records (
                    payroll_period_id, employee_id, division_id, attendance_record_id,
                    late_date, shift_code, late_minutes, total_work_minutes_ref,
                    allowance_base_ref, deduction_amount, status, notes, idempotency_key, created_by
                ) VALUES (
                    :pid, :emp_id, :div_id, :att_id,
                    :ldate, :shift_code, :late_minutes, :work_min_ref,
                    0.00, 0.00, :status, :notes, :idem, :created_by
                )'
            );
            $stmt->execute([
                ':pid' => (int)$period['id'],
                ':emp_id' => (int)$employee['id'],
                ':div_id' => (int)$employee['division_id'],
                ':att_id' => $attId,
                ':ldate' => $lateDate,
                ':shift_code' => $shiftCode,
                ':late_minutes' => $lateMinutes,
                ':work_min_ref' => $totalWorkMinutesRef,
                ':status' => $status,
                ':notes' => $notes !== '' ? $notes : null,
                ':idem' => $idem,
                ':created_by' => $userId,
            ]);

            $lateId = (int)$this->db->lastInsertId();
            $created = $this->findLateById($lateId);

            $this->historyModel->record(
                'late_records',
                $lateId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                $status,
                'Pencatatan keterlambatan (' . $lateMinutes . ' menit)',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $lateId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function correctLateRecord(int $id, int $lateMinutes, string $notes, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan koreksi keterlambatan wajib diisi.');
        }
        if ($lateMinutes <= 0) {
            throw new RuntimeException('Menit keterlambatan harus lebih besar dari 0.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM late_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data keterlambatan tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data keterlambatan sudah terkunci karena periode telah ditutup.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data keterlambatan sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . ' dan tidak dapat diubah.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['late_date']);

            $newStatus = in_array((string)$old['status'], ['APPROVED', 'REJECTED'], true) ? 'SUBMITTED' : (string)$old['status'];
            $this->db->prepare(
                'UPDATE late_records
                 SET late_minutes = :late_minutes,
                     notes = :notes,
                     status = :status,
                     correction_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':late_minutes' => $lateMinutes,
                ':notes' => SecurityHelper::sanitizeString($notes, 255) ?: null,
                ':status' => $newStatus,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $new = $this->findLateById($id) ?? $old;
            $this->historyModel->record(
                'late_records',
                $id,
                (int)$old['division_id'],
                'CORRECTED',
                (string)$old['status'],
                $newStatus,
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

    public function transitionLateStatus(int $id, string $targetStatus, string $reason, int $userId): array
    {
        if (!in_array($targetStatus, ['SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            throw new RuntimeException('Status tujuan tidak valid.');
        }
        if ($targetStatus === 'REJECTED' && trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan keterlambatan wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM late_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data keterlambatan tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data keterlambatan sudah terkunci.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data keterlambatan sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . '.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['late_date']);

            $this->db->prepare(
                'UPDATE late_records
                 SET status = :status,
                     approved_by = :approved_by,
                     approved_at = :approved_at,
                     rejection_reason = :rejection_reason,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':status' => $targetStatus,
                ':approved_by' => in_array($targetStatus, ['APPROVED', 'REJECTED'], true) ? $userId : null,
                ':approved_at' => in_array($targetStatus, ['APPROVED', 'REJECTED'], true) ? date('Y-m-d H:i:s') : null,
                ':rejection_reason' => $targetStatus === 'REJECTED' ? trim($reason) : null,
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $new = $this->findLateById($id) ?? $old;
            $this->historyModel->record(
                'late_records',
                $id,
                (int)$old['division_id'],
                $targetStatus,
                (string)$old['status'],
                $targetStatus,
                $reason !== '' ? trim($reason) : 'Perubahan status validasi keterlambatan',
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

    public function createAbsenceRecord(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM absence_records WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $exist = $stmtDup->fetchColumn();
            if ($exist) {
                return (int)$exist;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('abs');
        }

        $this->db->beginTransaction();
        try {
            $absenceDate = (string)($input['absence_date'] ?? '');
            $this->lockOpenPeriod((int)$input['payroll_period_id'], (int)$input['division_id'], $absenceDate);
            $employee = $this->validateActiveEmployee((int)$input['employee_id'], (int)$input['division_id']);

            // Anti double-counting dengan attendance_records harian
            $stmtAtt = $this->db->prepare(
                "SELECT id, status FROM attendance_records WHERE employee_id = :emp AND work_date = :adate AND validation_status <> 'REJECTED' LIMIT 1"
            );
            $stmtAtt->execute([':emp' => $employee['id'], ':adate' => $absenceDate]);
            if ($stmtAtt->fetch()) {
                throw new RuntimeException("Tanggal {$absenceDate} sudah tercatat di Absensi Harian. Ubah status melalui halaman Absensi Harian agar tidak terjadi double-counting.");
            }

            $stmtExist = $this->db->prepare('SELECT id FROM absence_records WHERE employee_id = :emp AND absence_date = :adate LIMIT 1');
            $stmtExist->execute([':emp' => $employee['id'], ':adate' => $absenceDate]);
            if ($stmtExist->fetchColumn()) {
                throw new RuntimeException("Ketidakhadiran untuk tanggal {$absenceDate} sudah tercatat.");
            }

            $absenceType = strtoupper(trim((string)($input['absence_type'] ?? 'ALPHA')));
            if (!in_array($absenceType, ['ALPHA', 'UNPAID_LEAVE', 'SICK_NO_NOTE'], true)) {
                throw new RuntimeException('Jenis ketidakhadiran tidak valid.');
            }

            $daysCount = round((float)($input['days_count'] ?? 1.0), 2);
            if ($daysCount <= 0 || $daysCount > 31) {
                throw new RuntimeException('Jumlah hari ketidakhadiran harus antara 0.50 sampai 31 hari.');
            }

            $policy = (new PolicyModel())->getActivePolicy((int)$employee['division_id']) ?? [];
            $divisorRef = max(1, (int)($policy['absence_divisor'] ?? 26));
            $fixedRef = (new OperationalSummaryService())->getFixedSalaryBaseForEmployee((int)$employee['id'], (int)$employee['division_id'], $absenceDate);
            $status = in_array($input['status'] ?? 'DRAFT', ['DRAFT', 'SUBMITTED'], true) ? (string)$input['status'] : 'DRAFT';
            $reason = SecurityHelper::sanitizeString((string)($input['reason'] ?? ''), 255);

            // Phase 5 tidak menghitung nominal potongan gaji final (deduction_amount = 0.00)
            $stmt = $this->db->prepare(
                'INSERT INTO absence_records (
                    payroll_period_id, employee_id, division_id, attendance_record_id,
                    absence_date, absence_type, days_count, fixed_salary_ref, divisor_ref,
                    deduction_amount, status, reason, idempotency_key, created_by
                ) VALUES (
                    :pid, :emp_id, :div_id, NULL,
                    :adate, :atype, :days_count, :fixed_ref, :div_ref,
                    0.00, :status, :reason, :idem, :created_by
                )'
            );
            $stmt->execute([
                ':pid' => (int)$input['payroll_period_id'],
                ':emp_id' => (int)$employee['id'],
                ':div_id' => (int)$employee['division_id'],
                ':adate' => $absenceDate,
                ':atype' => $absenceType,
                ':days_count' => $daysCount,
                ':fixed_ref' => $fixedRef,
                ':div_ref' => $divisorRef,
                ':status' => $status,
                ':reason' => $reason !== '' ? $reason : null,
                ':idem' => $idem,
                ':created_by' => $userId,
            ]);

            $absId = (int)$this->db->lastInsertId();
            $created = $this->findAbsenceById($absId);

            $this->historyModel->record(
                'absence_records',
                $absId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                $status,
                'Pencatatan ketidakhadiran (' . $absenceType . ', ' . $daysCount . ' hari)',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $absId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function correctAbsenceRecord(int $id, string $absenceType, float $daysCount, string $noteReason, string $correctionReason, int $userId): array
    {
        if (trim($correctionReason) === '') {
            throw new RuntimeException('Alasan koreksi ketidakhadiran wajib diisi.');
        }
        if (!in_array($absenceType, ['ALPHA', 'UNPAID_LEAVE', 'SICK_NO_NOTE'], true)) {
            throw new RuntimeException('Jenis ketidakhadiran tidak valid.');
        }
        if ($daysCount <= 0 || $daysCount > 31) {
            throw new RuntimeException('Jumlah hari ketidakhadiran tidak valid.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM absence_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data ketidakhadiran tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data ketidakhadiran sudah terkunci.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data ketidakhadiran sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . '.');
            }
            if ($old['attendance_record_id'] !== null) {
                throw new RuntimeException('Entri ini tertaut otomatis dengan Absensi Harian #' . $old['attendance_record_id'] . '. Lakukan koreksi melalui halaman Absensi Harian agar tetap sinkron.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['absence_date']);

            $newStatus = in_array((string)$old['status'], ['APPROVED', 'REJECTED'], true) ? 'SUBMITTED' : (string)$old['status'];
            $this->db->prepare(
                'UPDATE absence_records
                 SET absence_type = :atype,
                     days_count = :days_count,
                     reason = :note_reason,
                     status = :status,
                     correction_reason = :corr_reason,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':atype' => $absenceType,
                ':days_count' => round($daysCount, 2),
                ':note_reason' => SecurityHelper::sanitizeString($noteReason, 255) ?: null,
                ':status' => $newStatus,
                ':corr_reason' => trim($correctionReason),
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $new = $this->findAbsenceById($id) ?? $old;
            $this->historyModel->record(
                'absence_records',
                $id,
                (int)$old['division_id'],
                'CORRECTED',
                (string)$old['status'],
                $newStatus,
                trim($correctionReason),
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

    public function transitionAbsenceStatus(int $id, string $targetStatus, string $reason, int $userId): array
    {
        if (!in_array($targetStatus, ['SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            throw new RuntimeException('Status tujuan tidak valid.');
        }
        if ($targetStatus === 'REJECTED' && trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM absence_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data ketidakhadiran tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data ketidakhadiran sudah terkunci.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data ketidakhadiran sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . '.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['absence_date']);

            $this->db->prepare(
                'UPDATE absence_records
                 SET status = :status,
                     approved_by = :approved_by,
                     approved_at = :approved_at,
                     rejection_reason = :rejection_reason,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':status' => $targetStatus,
                ':approved_by' => in_array($targetStatus, ['APPROVED', 'REJECTED'], true) ? $userId : null,
                ':approved_at' => in_array($targetStatus, ['APPROVED', 'REJECTED'], true) ? date('Y-m-d H:i:s') : null,
                ':rejection_reason' => $targetStatus === 'REJECTED' ? trim($reason) : null,
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $new = $this->findAbsenceById($id) ?? $old;
            $this->historyModel->record(
                'absence_records',
                $id,
                (int)$old['division_id'],
                $targetStatus,
                (string)$old['status'],
                $targetStatus,
                $reason !== '' ? trim($reason) : 'Perubahan status validasi ketidakhadiran',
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

    private function lockOpenPeriod(int $periodId, int $divisionId, string $targetDate): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $targetDate)) {
            throw new RuntimeException('Format tanggal tidak valid.');
        }
        $stmt = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $periodId]);
        $period = $stmt->fetch();
        if (!$period) {
            throw new RuntimeException('Periode kerja tidak ditemukan.');
        }
        if ((int)$period['division_id'] !== $divisionId) {
            throw new RuntimeException('Periode kerja tidak sesuai dengan divisi karyawan.');
        }
        if ((string)$period['status'] !== 'OPEN') {
            throw new RuntimeException('Periode kerja sudah CLOSED dan tidak dapat diubah.');
        }
        if ($targetDate < (string)$period['start_date'] || $targetDate > (string)$period['end_date']) {
            throw new RuntimeException("Tanggal {$targetDate} di luar rentang periode ({$period['start_date']} s.d. {$period['end_date']}).");
        }
        return $period;
    }

    private function validateActiveEmployee(int $employeeId, int $divisionId): array
    {
        $stmt = $this->db->prepare('SELECT id, division_id, employment_status FROM employees WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $employeeId]);
        $emp = $stmt->fetch();
        if (!$emp) {
            throw new RuntimeException('Karyawan tidak ditemukan.');
        }
        if ((int)$emp['division_id'] !== $divisionId) {
            throw new RuntimeException('Karyawan tidak terdaftar pada divisi ini.');
        }
        if ((string)$emp['employment_status'] !== 'ACTIVE') {
            throw new RuntimeException('Karyawan tidak berstatus ACTIVE.');
        }
        return $emp;
    }
}
