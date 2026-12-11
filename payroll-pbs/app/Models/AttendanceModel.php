<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\SecurityHelper;
use App\Services\OperationalSummaryService;
use PDO;
use RuntimeException;
use Throwable;

final class AttendanceModel
{
    private PDO $db;
    private OperationalHistoryModel $historyModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->historyModel = new OperationalHistoryModel();
    }

    public function listDailyRecords(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT ar.*,
                       e.nik, e.full_name, e.position, e.department,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.status AS period_status,
                       uv.full_name AS validated_by_name
                FROM attendance_records ar
                INNER JOIN employees e ON e.id = ar.employee_id
                INNER JOIN divisions d ON d.id = ar.division_id
                INNER JOIN payroll_periods pp ON pp.id = ar.payroll_period_id
                LEFT JOIN users uv ON uv.id = ar.validated_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND ar.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND ar.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND ar.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['employee_id'])) {
            $sql .= ' AND ar.employee_id = :employee_id';
            $params[':employee_id'] = (int)$filters['employee_id'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['HADIR', 'IZIN', 'SAKIT', 'CUTI', 'TIDAK_HADIR'], true)) {
            $sql .= ' AND ar.status = :status';
            $params[':status'] = $filters['status'];
        }

        if (!empty($filters['validation_status']) && in_array($filters['validation_status'], ['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            $sql .= ' AND ar.validation_status = :validation_status';
            $params[':validation_status'] = $filters['validation_status'];
        }

        $sql .= ' ORDER BY ar.work_date DESC, ar.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listPeriodRecaps(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT a.*,
                       e.nik, e.full_name, e.position,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.working_days, pp.status AS period_status
                FROM attendance a
                INNER JOIN employees e ON e.id = a.employee_id
                INNER JOIN divisions d ON d.id = a.division_id
                INNER JOIN payroll_periods pp ON pp.id = a.payroll_period_id
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND a.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND a.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND a.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        $sql .= ' ORDER BY pp.period_year DESC, pp.period_month DESC, e.full_name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT ar.*, e.nik, e.full_name, d.code AS division_code, d.name AS division_name,
                    pp.period_year, pp.period_month, pp.status AS period_status, pp.working_days
             FROM attendance_records ar
             INNER JOIN employees e ON e.id = ar.employee_id
             INNER JOIN divisions d ON d.id = ar.division_id
             INNER JOIN payroll_periods pp ON pp.id = ar.payroll_period_id
             WHERE ar.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createRecord(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM attendance_records WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $existingId = $stmtDup->fetchColumn();
            if ($existingId) {
                return (int)$existingId;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('att');
        }

        $this->db->beginTransaction();
        try {
            $period = $this->lockAndValidateOpenPeriod((int)$input['payroll_period_id'], (int)$input['division_id'], (string)$input['work_date']);
            $employee = $this->validateEmployeeInDivision((int)$input['employee_id'], (int)$input['division_id']);

            $stmtExists = $this->db->prepare('SELECT id FROM attendance_records WHERE employee_id = :emp AND work_date = :wdate LIMIT 1');
            $stmtExists->execute([':emp' => $employee['id'], ':wdate' => $input['work_date']]);
            if ($stmtExists->fetchColumn()) {
                throw new RuntimeException('Absensi karyawan pada tanggal ' . $input['work_date'] . ' sudah tercatat. Gunakan fitur koreksi jika perlu mengubah.');
            }

            // Anti double-counting terhadap absence_records manual
            $stmtManualAbs = $this->db->prepare(
                "SELECT id FROM absence_records
                 WHERE employee_id = :emp AND absence_date = :wdate AND attendance_record_id IS NULL AND status <> 'REJECTED'
                 LIMIT 1"
            );
            $stmtManualAbs->execute([':emp' => $employee['id'], ':wdate' => $input['work_date']]);
            if ($stmtManualAbs->fetchColumn()) {
                throw new RuntimeException('Tanggal ' . $input['work_date'] . ' sudah memiliki catatan ketidakhadiran manual. Tolak/sesuaikan entri manual terlebih dahulu agar tidak terjadi double-counting.');
            }

            $normalized = $this->normalizeAttendancePayload($input);
            $valStatus = in_array($input['validation_status'] ?? 'DRAFT', ['DRAFT', 'SUBMITTED'], true)
                ? (string)$input['validation_status']
                : 'DRAFT';

            $stmt = $this->db->prepare(
                'INSERT INTO attendance_records (
                    payroll_period_id, employee_id, division_id, work_date, shift_code,
                    status, check_in_time, check_out_time, work_duration_minutes,
                    late_minutes, is_unpaid_absence, validation_status, source_type,
                    notes, idempotency_key, created_by
                ) VALUES (
                    :payroll_period_id, :employee_id, :division_id, :work_date, :shift_code,
                    :status, :check_in_time, :check_out_time, :work_duration_minutes,
                    :late_minutes, :is_unpaid_absence, :validation_status, :source_type,
                    :notes, :idempotency_key, :created_by
                )'
            );
            $stmt->execute([
                ':payroll_period_id' => (int)$period['id'],
                ':employee_id' => (int)$employee['id'],
                ':division_id' => (int)$employee['division_id'],
                ':work_date' => $normalized['work_date'],
                ':shift_code' => $normalized['shift_code'],
                ':status' => $normalized['status'],
                ':check_in_time' => $normalized['check_in_time'],
                ':check_out_time' => $normalized['check_out_time'],
                ':work_duration_minutes' => $normalized['work_duration_minutes'],
                ':late_minutes' => $normalized['late_minutes'],
                ':is_unpaid_absence' => $normalized['is_unpaid_absence'],
                ':validation_status' => $valStatus,
                ':source_type' => ($input['source_type'] ?? 'MANUAL') === 'IMPORT' ? 'IMPORT' : 'MANUAL',
                ':notes' => $normalized['notes'],
                ':idempotency_key' => $idem,
                ':created_by' => $userId,
            ]);

            $recId = (int)$this->db->lastInsertId();
            $created = $this->findById($recId);

            $this->syncDerivedOperationalRecords($created, $period, $userId);
            $this->syncPeriodAttendanceSummary((int)$period['id'], (int)$employee['id'], (int)$employee['division_id'], $userId);

            $this->historyModel->record(
                'attendance_records',
                $recId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                $valStatus,
                'Pencatatan absensi harian (' . $normalized['status'] . ')',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $recId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function correctRecord(int $recordId, array $input, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan koreksi absensi wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM attendance_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $recordId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Catatan absensi tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Catatan absensi terkunci karena periode kerja sudah ditutup.');
            }
            $this->assertNotLockedByPayrollBatch($recordId, (int)$old['payroll_period_id']);

            $period = $this->lockAndValidateOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['work_date']);

            $mergedInput = array_merge($input, ['work_date' => $old['work_date']]);
            $normalized = $this->normalizeAttendancePayload($mergedInput);
            $newValStatus = ((string)$old['validation_status'] === 'APPROVED' || (string)$old['validation_status'] === 'REJECTED')
                ? 'SUBMITTED'
                : (string)$old['validation_status'];

            $stmtUpd = $this->db->prepare(
                'UPDATE attendance_records
                 SET shift_code = :shift_code,
                     status = :status,
                     check_in_time = :check_in_time,
                     check_out_time = :check_out_time,
                     work_duration_minutes = :work_duration_minutes,
                     late_minutes = :late_minutes,
                     is_unpaid_absence = :is_unpaid_absence,
                     validation_status = :validation_status,
                     correction_count = correction_count + 1,
                     last_correction_reason = :reason,
                     notes = :notes,
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmtUpd->execute([
                ':shift_code' => $normalized['shift_code'],
                ':status' => $normalized['status'],
                ':check_in_time' => $normalized['check_in_time'],
                ':check_out_time' => $normalized['check_out_time'],
                ':work_duration_minutes' => $normalized['work_duration_minutes'],
                ':late_minutes' => $normalized['late_minutes'],
                ':is_unpaid_absence' => $normalized['is_unpaid_absence'],
                ':validation_status' => $newValStatus,
                ':reason' => trim($reason),
                ':notes' => $normalized['notes'],
                ':updated_by' => $userId,
                ':id' => $recordId,
            ]);

            $new = $this->findById($recordId) ?? $old;
            $this->syncDerivedOperationalRecords($new, $period, $userId);
            $this->syncPeriodAttendanceSummary((int)$old['payroll_period_id'], (int)$old['employee_id'], (int)$old['division_id'], $userId);

            $this->historyModel->record(
                'attendance_records',
                $recordId,
                (int)$old['division_id'],
                'CORRECTED',
                (string)$old['validation_status'],
                $newValStatus,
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

    public function transitionStatus(int $recordId, string $targetStatus, string $reason, int $userId): array
    {
        if (!in_array($targetStatus, ['SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            throw new RuntimeException('Status tujuan tidak valid.');
        }
        if ($targetStatus === 'REJECTED' && trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan absensi wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM attendance_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $recordId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Catatan absensi tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Absensi sudah terkunci karena periode telah CLOSED.');
            }
            $this->assertNotLockedByPayrollBatch($recordId, (int)$old['payroll_period_id']);

            $period = $this->lockAndValidateOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['work_date']);

            $stmtUpd = $this->db->prepare(
                'UPDATE attendance_records
                 SET validation_status = :status,
                     rejection_reason = :rejection_reason,
                     validated_by = :validated_by,
                     validated_at = NOW(),
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmtUpd->execute([
                ':status' => $targetStatus,
                ':rejection_reason' => $targetStatus === 'REJECTED' ? trim($reason) : null,
                ':validated_by' => in_array($targetStatus, ['APPROVED', 'REJECTED'], true) ? $userId : null,
                ':updated_by' => $userId,
                ':id' => $recordId,
            ]);

            $new = $this->findById($recordId) ?? $old;
            $this->syncDerivedOperationalRecords($new, $period, $userId);
            $this->syncPeriodAttendanceSummary((int)$old['payroll_period_id'], (int)$old['employee_id'], (int)$old['division_id'], $userId);

            $this->historyModel->record(
                'attendance_records',
                $recordId,
                (int)$old['division_id'],
                $targetStatus,
                (string)$old['validation_status'],
                $targetStatus,
                $reason !== '' ? trim($reason) : 'Perubahan status validasi absensi',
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
     * Impor batch baris absensi (CSV / Excel). Berjalan atomik dalam transaksi DB.
     *
     * @param array<int, array<string, mixed>> $rows
     */
    public function importBatchRows(int $periodId, ?int $scopedDivisionId, array $rows, int $userId): array
    {
        if ($rows === []) {
            throw new RuntimeException('File impor tidak memiliki baris data.');
        }

        $this->db->beginTransaction();
        try {
            $stmtPeriod = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
            $stmtPeriod->execute([':id' => $periodId]);
            $period = $stmtPeriod->fetch();
            if (!$period) {
                throw new RuntimeException('Periode kerja tidak ditemukan.');
            }
            if ((string)$period['status'] !== 'OPEN') {
                throw new RuntimeException('Impor ditolak karena periode kerja berstatus CLOSED.');
            }
            if ($scopedDivisionId !== null && (int)$period['division_id'] !== $scopedDivisionId) {
                throw new RuntimeException('Akses lintas divisi pada periode kerja ditolak.');
            }

            $insertedCount = 0;
            $touchedEmployees = [];

            foreach ($rows as $idx => $rawRow) {
                $lineNo = $idx + 2;
                $nik = trim((string)($rawRow['nik'] ?? ''));
                $workDate = trim((string)($rawRow['work_date'] ?? ''));
                if ($nik === '' || $workDate === '') {
                    throw new RuntimeException("Baris {$lineNo}: NIK dan tanggal wajib diisi.");
                }
                if ($workDate < (string)$period['start_date'] || $workDate > (string)$period['end_date']) {
                    throw new RuntimeException("Baris {$lineNo}: Tanggal {$workDate} berada di luar rentang periode ({$period['start_date']} s.d. {$period['end_date']}).");
                }

                $stmtEmp = $this->db->prepare(
                    "SELECT id, division_id, employment_status FROM employees WHERE nik = :nik LIMIT 1"
                );
                $stmtEmp->execute([':nik' => $nik]);
                $emp = $stmtEmp->fetch();
                if (!$emp) {
                    throw new RuntimeException("Baris {$lineNo}: Karyawan dengan NIK {$nik} tidak ditemukan.");
                }
                if ((int)$emp['division_id'] !== (int)$period['division_id']) {
                    throw new RuntimeException("Baris {$lineNo}: Karyawan NIK {$nik} bukan anggota divisi periode ini.");
                }
                if ((string)$emp['employment_status'] !== 'ACTIVE') {
                    throw new RuntimeException("Baris {$lineNo}: Karyawan NIK {$nik} tidak berstatus ACTIVE.");
                }

                $stmtExist = $this->db->prepare('SELECT id FROM attendance_records WHERE employee_id = :emp AND work_date = :wdate LIMIT 1');
                $stmtExist->execute([':emp' => $emp['id'], ':wdate' => $workDate]);
                if ($stmtExist->fetchColumn()) {
                    throw new RuntimeException("Baris {$lineNo}: Absensi NIK {$nik} tanggal {$workDate} sudah tercatat sebelumnya.");
                }

                $stmtManualAbs = $this->db->prepare(
                    "SELECT id FROM absence_records WHERE employee_id = :emp AND absence_date = :wdate AND attendance_record_id IS NULL AND status <> 'REJECTED' LIMIT 1"
                );
                $stmtManualAbs->execute([':emp' => $emp['id'], ':wdate' => $workDate]);
                if ($stmtManualAbs->fetchColumn()) {
                    throw new RuntimeException("Baris {$lineNo}: Tanggal {$workDate} untuk NIK {$nik} sudah punya entri ketidakhadiran manual.");
                }

                $normalized = $this->normalizeAttendancePayload($rawRow);
                $valStatus = strtoupper(trim((string)($rawRow['validation_status'] ?? 'SUBMITTED')));
                if (!in_array($valStatus, ['DRAFT', 'SUBMITTED'], true)) {
                    $valStatus = 'SUBMITTED';
                }

                $stmtIns = $this->db->prepare(
                    "INSERT INTO attendance_records (
                        payroll_period_id, employee_id, division_id, work_date, shift_code,
                        status, check_in_time, check_out_time, work_duration_minutes,
                        late_minutes, is_unpaid_absence, validation_status, source_type,
                        notes, idempotency_key, created_by
                    ) VALUES (
                        :payroll_period_id, :employee_id, :division_id, :work_date, :shift_code,
                        :status, :check_in_time, :check_out_time, :work_duration_minutes,
                        :late_minutes, :is_unpaid_absence, :validation_status, 'IMPORT',
                        :notes, :idempotency_key, :created_by
                    )"
                );
                $stmtIns->execute([
                    ':payroll_period_id' => (int)$period['id'],
                    ':employee_id' => (int)$emp['id'],
                    ':division_id' => (int)$emp['division_id'],
                    ':work_date' => $normalized['work_date'],
                    ':shift_code' => $normalized['shift_code'],
                    ':status' => $normalized['status'],
                    ':check_in_time' => $normalized['check_in_time'],
                    ':check_out_time' => $normalized['check_out_time'],
                    ':work_duration_minutes' => $normalized['work_duration_minutes'],
                    ':late_minutes' => $normalized['late_minutes'],
                    ':is_unpaid_absence' => $normalized['is_unpaid_absence'],
                    ':validation_status' => $valStatus,
                    ':notes' => $normalized['notes'],
                    ':idempotency_key' => SecurityHelper::generateIdempotencyKey('imp_att'),
                    ':created_by' => $userId,
                ]);

                $recId = (int)$this->db->lastInsertId();
                $created = $this->findById($recId);
                $this->syncDerivedOperationalRecords($created, $period, $userId);
                $this->historyModel->record(
                    'attendance_records',
                    $recId,
                    (int)$emp['division_id'],
                    'IMPORTED',
                    null,
                    $valStatus,
                    'Impor massal absensi (' . $normalized['status'] . ')',
                    null,
                    $created,
                    $userId
                );

                $touchedEmployees[(int)$emp['id']] = true;
                $insertedCount++;
            }

            foreach (array_keys($touchedEmployees) as $empId) {
                $this->syncPeriodAttendanceSummary((int)$period['id'], (int)$empId, (int)$period['division_id'], $userId);
            }

            $this->db->commit();
            return ['inserted' => $insertedCount, 'employees' => count($touchedEmployees)];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Sinkronisasi rekap periode pada tabel `attendance` dari `attendance_records` yang tidak REJECTED.
     */
    public function syncPeriodAttendanceSummary(int $periodId, int $employeeId, int $divisionId, int $userId): void
    {
        $stmtAgg = $this->db->prepare(
            "SELECT
                SUM(CASE WHEN status = 'HADIR' AND validation_status <> 'REJECTED' THEN 1 ELSE 0 END) AS present_days,
                SUM(CASE WHEN status = 'SAKIT' AND validation_status <> 'REJECTED' THEN 1 ELSE 0 END) AS sick_days,
                SUM(CASE WHEN status = 'IZIN' AND validation_status <> 'REJECTED' THEN 1 ELSE 0 END) AS permission_days,
                SUM(CASE WHEN status = 'CUTI' AND validation_status <> 'REJECTED' THEN 1 ELSE 0 END) AS leave_days,
                SUM(CASE WHEN status = 'TIDAK_HADIR' AND validation_status <> 'REJECTED' THEN 1 ELSE 0 END) AS absent_days,
                SUM(CASE WHEN validation_status = 'APPROVED' THEN 1 ELSE 0 END) AS approved_days
             FROM attendance_records
             WHERE payroll_period_id = :pid AND employee_id = :emp_id"
        );
        $stmtAgg->execute([':pid' => $periodId, ':emp_id' => $employeeId]);
        $agg = $stmtAgg->fetch() ?: [];

        $present = (int)($agg['present_days'] ?? 0);
        $sick = (int)($agg['sick_days'] ?? 0);
        $perm = (int)($agg['permission_days'] ?? 0);
        $leave = (int)($agg['leave_days'] ?? 0);
        $absent = (int)($agg['absent_days'] ?? 0);
        $approved = (int)($agg['approved_days'] ?? 0);

        $stmtCheck = $this->db->prepare('SELECT id FROM attendance WHERE payroll_period_id = :pid AND employee_id = :emp_id LIMIT 1');
        $stmtCheck->execute([':pid' => $periodId, ':emp_id' => $employeeId]);
        $existingId = $stmtCheck->fetchColumn();

        if ($existingId) {
            $stmtUpd = $this->db->prepare(
                'UPDATE attendance
                 SET present_days = :present,
                     sick_days = :sick,
                     permission_days = :perm,
                     leave_days = :leave_d,
                     absent_days = :absent,
                     approved_days = :approved,
                     updated_by = :updated_by
                 WHERE id = :id'
            );
            $stmtUpd->execute([
                ':present' => $present,
                ':sick' => $sick,
                ':perm' => $perm,
                ':leave_d' => $leave,
                ':absent' => $absent,
                ':approved' => $approved,
                ':updated_by' => $userId,
                ':id' => (int)$existingId,
            ]);
        } else {
            $stmtIns = $this->db->prepare(
                'INSERT INTO attendance (
                    payroll_period_id, employee_id, division_id,
                    present_days, sick_days, permission_days, leave_days, absent_days, approved_days,
                    created_by
                ) VALUES (
                    :pid, :emp_id, :div_id,
                    :present, :sick, :perm, :leave_d, :absent, :approved,
                    :created_by
                )'
            );
            $stmtIns->execute([
                ':pid' => $periodId,
                ':emp_id' => $employeeId,
                ':div_id' => $divisionId,
                ':present' => $present,
                ':sick' => $sick,
                ':perm' => $perm,
                ':leave_d' => $leave,
                ':absent' => $absent,
                ':approved' => $approved,
                ':created_by' => $userId,
            ]);
        }
    }

    /**
     * Sinkronkan catatan keterlambatan (jika HADIR & late_minutes > 0) dan ketidakhadiran (hanya jika is_unpaid_absence = 1).
     * SAKIT, CUTI, dan IZIN berbayar tidak pernah otomatis menghasilkan potongan ketidakhadiran.
     */
    private function syncDerivedOperationalRecords(array $attRow, array $period, int $userId): void
    {
        $attId = (int)$attRow['id'];
        $empId = (int)$attRow['employee_id'];
        $divId = (int)$attRow['division_id'];
        $periodId = (int)$attRow['payroll_period_id'];
        $workDate = (string)$attRow['work_date'];
        $shiftCode = (string)$attRow['shift_code'];
        $status = (string)$attRow['status'];
        $valStatus = (string)$attRow['validation_status'];
        $lateMinutes = (int)$attRow['late_minutes'];
        $isUnpaid = (int)$attRow['is_unpaid_absence'] === 1;

        $policyModel = new PolicyModel();
        $policy = $policyModel->getActivePolicy($divId) ?? [];
        $workingDays = max(1, (int)($period['working_days'] ?? 26));
        $workHours = max(1.0, (float)($policy['default_work_hours_per_day'] ?? 8.0));
        $totalWorkMinutesRef = !empty($policy['late_work_minutes_monthly'])
            ? max(1, (int)$policy['late_work_minutes_monthly'])
            : (int)round($workingDays * $workHours * 60);
        $absenceDivisorRef = max(1, (int)($policy['absence_divisor'] ?? 26));

        // 1. Sinkronisasi late_records tertaut
        $stmtLinkedLate = $this->db->prepare('SELECT * FROM late_records WHERE attendance_record_id = :att_id LIMIT 1');
        $stmtLinkedLate->execute([':att_id' => $attId]);
        $linkedLate = $stmtLinkedLate->fetch();

        $shouldHaveLate = ($status === 'HADIR' && $lateMinutes > 0 && $valStatus !== 'REJECTED');
        if ($shouldHaveLate) {
            // Cek bentrok manual pada (employee_id, late_date, shift_code)
            $stmtConflictLate = $this->db->prepare(
                'SELECT id, attendance_record_id FROM late_records WHERE employee_id = :emp AND late_date = :ldate AND shift_code = :shift LIMIT 1'
            );
            $stmtConflictLate->execute([':emp' => $empId, ':ldate' => $workDate, ':shift' => $shiftCode]);
            $conflictLate = $stmtConflictLate->fetch();
            if ($conflictLate && (int)($conflictLate['attendance_record_id'] ?? 0) !== $attId) {
                throw new RuntimeException('Sudah ada entri keterlambatan manual untuk karyawan, tanggal, dan shift yang sama. Sesuaikan entri manual terlebih dahulu.');
            }

            if ($linkedLate) {
                $this->db->prepare(
                    'UPDATE late_records
                     SET late_minutes = :late_minutes,
                         shift_code = :shift_code,
                         status = :status,
                         total_work_minutes_ref = :work_min_ref,
                         updated_by = :updated_by
                     WHERE id = :id'
                )->execute([
                    ':late_minutes' => $lateMinutes,
                    ':shift_code' => $shiftCode,
                    ':status' => $valStatus,
                    ':work_min_ref' => $totalWorkMinutesRef,
                    ':updated_by' => $userId,
                    ':id' => (int)$linkedLate['id'],
                ]);
            } else {
                $this->db->prepare(
                    'INSERT INTO late_records (
                        payroll_period_id, employee_id, division_id, attendance_record_id,
                        late_date, shift_code, late_minutes, total_work_minutes_ref,
                        allowance_base_ref, deduction_amount, status, notes, idempotency_key, created_by
                    ) VALUES (
                        :pid, :emp_id, :div_id, :att_id,
                        :late_date, :shift_code, :late_minutes, :work_min_ref,
                        0.00, 0.00, :status, :notes, :idem, :created_by
                    )'
                )->execute([
                    ':pid' => $periodId,
                    ':emp_id' => $empId,
                    ':div_id' => $divId,
                    ':att_id' => $attId,
                    ':late_date' => $workDate,
                    ':shift_code' => $shiftCode,
                    ':late_minutes' => $lateMinutes,
                    ':work_min_ref' => $totalWorkMinutesRef,
                    ':status' => $valStatus,
                    ':notes' => 'Sinkronisasi otomatis dari absensi harian #' . $attId,
                    ':idem' => SecurityHelper::generateIdempotencyKey('late_sync'),
                    ':created_by' => $userId,
                ]);
            }
        } elseif ($linkedLate && (string)$linkedLate['status'] !== 'REJECTED') {
            $this->db->prepare(
                "UPDATE late_records
                 SET status = 'REJECTED',
                     rejection_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':reason' => 'Dinonaktifkan otomatis mengikuti pembaruan/penolakan absensi harian #' . $attId,
                ':updated_by' => $userId,
                ':id' => (int)$linkedLate['id'],
            ]);
        }

        // 2. Sinkronisasi absence_records tertaut (TIDAK PERNAH untuk SAKIT/CUTI)
        $stmtLinkedAbs = $this->db->prepare('SELECT * FROM absence_records WHERE attendance_record_id = :att_id LIMIT 1');
        $stmtLinkedAbs->execute([':att_id' => $attId]);
        $linkedAbs = $stmtLinkedAbs->fetch();

        $shouldHaveAbsence = ($isUnpaid && in_array($status, ['TIDAK_HADIR', 'IZIN'], true) && $valStatus !== 'REJECTED');
        if ($shouldHaveAbsence) {
            $absenceType = $status === 'IZIN' ? 'UNPAID_LEAVE' : 'ALPHA';
            $summaryService = new OperationalSummaryService();
            $fixedRef = $summaryService->getFixedSalaryBaseForEmployee($empId, $divId, $workDate);

            if ($linkedAbs) {
                $this->db->prepare(
                    'UPDATE absence_records
                     SET absence_type = :atype,
                         days_count = 1.00,
                         fixed_salary_ref = :fixed_ref,
                         divisor_ref = :div_ref,
                         status = :status,
                         updated_by = :updated_by
                     WHERE id = :id'
                )->execute([
                    ':atype' => $absenceType,
                    ':fixed_ref' => $fixedRef,
                    ':div_ref' => $absenceDivisorRef,
                    ':status' => $valStatus,
                    ':updated_by' => $userId,
                    ':id' => (int)$linkedAbs['id'],
                ]);
            } else {
                $this->db->prepare(
                    'INSERT INTO absence_records (
                        payroll_period_id, employee_id, division_id, attendance_record_id,
                        absence_date, absence_type, days_count, fixed_salary_ref, divisor_ref,
                        deduction_amount, status, reason, idempotency_key, created_by
                    ) VALUES (
                        :pid, :emp_id, :div_id, :att_id,
                        :adate, :atype, 1.00, :fixed_ref, :div_ref,
                        0.00, :status, :reason, :idem, :created_by
                    )'
                )->execute([
                    ':pid' => $periodId,
                    ':emp_id' => $empId,
                    ':div_id' => $divId,
                    ':att_id' => $attId,
                    ':adate' => $workDate,
                    ':atype' => $absenceType,
                    ':fixed_ref' => $fixedRef,
                    ':div_ref' => $absenceDivisorRef,
                    ':status' => $valStatus,
                    ':reason' => 'Sinkronisasi otomatis dari absensi harian #' . $attId . ' (' . $status . ')',
                    ':idem' => SecurityHelper::generateIdempotencyKey('abs_sync'),
                    ':created_by' => $userId,
                ]);
            }
        } elseif ($linkedAbs && (string)$linkedAbs['status'] !== 'REJECTED') {
            $this->db->prepare(
                "UPDATE absence_records
                 SET status = 'REJECTED',
                     rejection_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':reason' => 'Dinonaktifkan otomatis mengikuti koreksi/penolakan absensi harian #' . $attId,
                ':updated_by' => $userId,
                ':id' => (int)$linkedAbs['id'],
            ]);
        }
    }

    private function assertNotLockedByPayrollBatch(int $attendanceRecordId, int $periodId): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            return;
        }
        $stmtLate = $this->db->prepare('SELECT locked_by_batch_id FROM late_records WHERE attendance_record_id = :id AND locked_by_batch_id IS NOT NULL LIMIT 1');
        $stmtLate->execute([':id' => $attendanceRecordId]);
        $lateBatchId = $stmtLate->fetchColumn();
        if ($lateBatchId) {
            throw new RuntimeException('Absensi terkait keterlambatan yang sudah dikunci oleh Batch Payroll #' . $lateBatchId . '.');
        }

        $stmtAbs = $this->db->prepare('SELECT locked_by_batch_id FROM absence_records WHERE attendance_record_id = :id AND locked_by_batch_id IS NOT NULL LIMIT 1');
        $stmtAbs->execute([':id' => $attendanceRecordId]);
        $absBatchId = $stmtAbs->fetchColumn();
        if ($absBatchId) {
            throw new RuntimeException('Absensi terkait ketidakhadiran yang sudah dikunci oleh Batch Payroll #' . $absBatchId . '.');
        }

        $stmtBatch = $this->db->prepare(
            "SELECT id, status FROM payroll_batches WHERE payroll_period_id = :pid AND status IN ('SUBMITTED', 'APPROVED', 'FINALIZED', 'PAID') LIMIT 1"
        );
        $stmtBatch->execute([':pid' => $periodId]);
        $batch = $stmtBatch->fetch();
        if ($batch) {
            throw new RuntimeException('Absensi periode ini terkunci oleh Batch Payroll #' . $batch['id'] . ' (' . $batch['status'] . ').');
        }
    }

    private function lockAndValidateOpenPeriod(int $periodId, int $divisionId, string $workDate): array
    {
        $stmt = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $periodId]);
        $period = $stmt->fetch();
        if (!$period) {
            throw new RuntimeException('Periode kerja tidak ditemukan.');
        }
        if ((int)$period['division_id'] !== $divisionId) {
            throw new RuntimeException('Periode kerja tidak sesuai dengan divisi data.');
        }
        if ((string)$period['status'] !== 'OPEN') {
            throw new RuntimeException('Periode kerja sudah berstatus CLOSED dan tidak dapat dimodifikasi.');
        }
        if ($workDate < (string)$period['start_date'] || $workDate > (string)$period['end_date']) {
            throw new RuntimeException("Tanggal absensi ({$workDate}) harus berada dalam rentang periode ({$period['start_date']} s.d. {$period['end_date']}).");
        }
        return $period;
    }

    private function validateEmployeeInDivision(int $employeeId, int $divisionId): array
    {
        $stmt = $this->db->prepare('SELECT id, division_id, employment_status, nik, full_name FROM employees WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $employeeId]);
        $emp = $stmt->fetch();
        if (!$emp) {
            throw new RuntimeException('Karyawan tidak ditemukan.');
        }
        if ((int)$emp['division_id'] !== $divisionId) {
            throw new RuntimeException('Karyawan tidak terdaftar pada divisi yang dipilih.');
        }
        if ((string)$emp['employment_status'] !== 'ACTIVE') {
            throw new RuntimeException('Karyawan tidak berstatus ACTIVE.');
        }
        return $emp;
    }

    private function normalizeAttendancePayload(array $input): array
    {
        $workDate = trim((string)($input['work_date'] ?? ''));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $workDate)) {
            throw new RuntimeException('Format tanggal absensi harus YYYY-MM-DD.');
        }

        $status = strtoupper(trim((string)($input['status'] ?? 'HADIR')));
        if (!in_array($status, ['HADIR', 'IZIN', 'SAKIT', 'CUTI', 'TIDAK_HADIR'], true)) {
            throw new RuntimeException('Status absensi tidak valid.');
        }

        $shiftCode = strtoupper(SecurityHelper::sanitizeString((string)($input['shift_code'] ?? 'REGULER'), 30));
        if ($shiftCode === '') {
            $shiftCode = 'REGULER';
        }

        $checkIn = trim((string)($input['check_in_time'] ?? ''));
        $checkOut = trim((string)($input['check_out_time'] ?? ''));
        $checkInNorm = $this->normalizeTimeOrNull($checkIn);
        $checkOutNorm = $this->normalizeTimeOrNull($checkOut);

        $workDurationMinutes = 0;
        if ($status === 'HADIR' && $checkInNorm !== null && $checkOutNorm !== null) {
            $inTs = strtotime('2000-01-01 ' . $checkInNorm);
            $outTs = strtotime('2000-01-01 ' . $checkOutNorm);
            if ($outTs <= $inTs) {
                $outTs += 86400; // dukung shift malam lintas tengah malam
            }
            $workDurationMinutes = (int)round(($outTs - $inTs) / 60);
        }

        $lateMinutes = $status === 'HADIR' ? max(0, (int)($input['late_minutes'] ?? 0)) : 0;

        // Status SAKIT dan CUTI tidak boleh dianggap unpaid absence otomatis
        $isUnpaidAbsence = 0;
        if ($status === 'TIDAK_HADIR') {
            $isUnpaidAbsence = 1;
        } elseif ($status === 'IZIN' && !empty($input['is_unpaid_absence'])) {
            $isUnpaidAbsence = 1;
        }

        $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 500);

        return [
            'work_date' => $workDate,
            'shift_code' => $shiftCode,
            'status' => $status,
            'check_in_time' => $status === 'HADIR' ? $checkInNorm : null,
            'check_out_time' => $status === 'HADIR' ? $checkOutNorm : null,
            'work_duration_minutes' => $workDurationMinutes,
            'late_minutes' => $lateMinutes,
            'is_unpaid_absence' => $isUnpaidAbsence,
            'notes' => $notes !== '' ? $notes : null,
        ];
    }

    private function normalizeTimeOrNull(string $time): ?string
    {
        if ($time === '') {
            return null;
        }
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $time, $m)) {
            $h = (int)$m[1];
            $i = (int)$m[2];
            $s = isset($m[3]) ? (int)$m[3] : 0;
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $i, $s);
            }
        }
        throw new RuntimeException('Format jam masuk/pulang tidak valid (gunakan HH:MM).');
    }
}
