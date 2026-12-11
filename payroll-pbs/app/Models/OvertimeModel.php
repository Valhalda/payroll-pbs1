<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\SecurityHelper;
use App\Services\OperationalSummaryService;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

final class OvertimeModel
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
        $sql = 'SELECT ot.*,
                       e.nik, e.full_name, e.position,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.status AS period_status,
                       ua.full_name AS approved_by_name
                FROM overtime_records ot
                INNER JOIN employees e ON e.id = ot.employee_id
                INNER JOIN divisions d ON d.id = ot.division_id
                INNER JOIN payroll_periods pp ON pp.id = ot.payroll_period_id
                LEFT JOIN users ua ON ua.id = ot.approved_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND ot.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND ot.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND ot.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['status']) && in_array($filters['status'], ['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            $sql .= ' AND ot.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY ot.overtime_date DESC, ot.start_at DESC, ot.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM overtime_records WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function createRecord(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM overtime_records WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $exist = $stmtDup->fetchColumn();
            if ($exist) {
                return (int)$exist;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('ot');
        }

        $this->db->beginTransaction();
        try {
            $overtimeDate = trim((string)($input['overtime_date'] ?? ''));
            $period = $this->lockOpenPeriod((int)$input['payroll_period_id'], (int)$input['division_id'], $overtimeDate);
            $employee = $this->validateActiveEmployee((int)$input['employee_id'], (int)$input['division_id']);

            $timeData = $this->parseTimeRange(
                $overtimeDate,
                (string)($input['start_time'] ?? ''),
                (string)($input['end_time'] ?? ''),
                !empty($input['is_overnight'])
            );

            $this->assertNoTimeRangeOverlap(
                (int)$employee['id'],
                $timeData['start_at'],
                $timeData['end_at'],
                null
            );

            $ref = (new OperationalSummaryService())->getOvertimeReferenceForEmployee(
                (int)$employee['id'],
                (int)$employee['division_id'],
                $overtimeDate
            );

            // Referensi estimasi Phase 5 berbasis kebijakan Phase 4 (bukan transaksi pembayaran final)
            $totalAmountRef = round(
                ($timeData['hours'] * $ref['hourly_rate']) + ($timeData['minutes'] * $ref['minute_rate']),
                2
            );

            $status = in_array($input['status'] ?? 'DRAFT', ['DRAFT', 'SUBMITTED'], true) ? (string)$input['status'] : 'DRAFT';
            $desc = SecurityHelper::sanitizeString((string)($input['description'] ?? ''), 255);

            $stmt = $this->db->prepare(
                'INSERT INTO overtime_records (
                    payroll_period_id, employee_id, division_id, overtime_date,
                    start_time, end_time, is_overnight, start_at, end_at,
                    hours, minutes, duration_minutes,
                    multiplier_ref, divisor_ref, base_salary_ref, hourly_rate, minute_rate, total_amount,
                    status, description, idempotency_key, created_by
                ) VALUES (
                    :pid, :emp_id, :div_id, :odate,
                    :start_time, :end_time, :is_overnight, :start_at, :end_at,
                    :hours, :minutes, :duration_minutes,
                    :multiplier_ref, :divisor_ref, :base_salary_ref, :hourly_rate, :minute_rate, :total_amount,
                    :status, :description, :idem, :created_by
                )'
            );
            $stmt->execute([
                ':pid' => (int)$period['id'],
                ':emp_id' => (int)$employee['id'],
                ':div_id' => (int)$employee['division_id'],
                ':odate' => $overtimeDate,
                ':start_time' => $timeData['start_time'],
                ':end_time' => $timeData['end_time'],
                ':is_overnight' => $timeData['is_overnight'],
                ':start_at' => $timeData['start_at'],
                ':end_at' => $timeData['end_at'],
                ':hours' => $timeData['hours'],
                ':minutes' => $timeData['minutes'],
                ':duration_minutes' => $timeData['duration_minutes'],
                ':multiplier_ref' => $ref['multiplier'],
                ':divisor_ref' => $ref['divisor'],
                ':base_salary_ref' => $ref['base_salary'],
                ':hourly_rate' => $ref['hourly_rate'],
                ':minute_rate' => $ref['minute_rate'],
                ':total_amount' => $totalAmountRef,
                ':status' => $status,
                ':description' => $desc !== '' ? $desc : null,
                ':idem' => $idem,
                ':created_by' => $userId,
            ]);

            $otId = (int)$this->db->lastInsertId();
            $created = $this->findById($otId);

            $this->historyModel->record(
                'overtime_records',
                $otId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                $status,
                'Pencatatan lembur (' . $timeData['hours'] . 'j ' . $timeData['minutes'] . 'm)',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $otId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function correctRecord(int $id, array $input, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan koreksi lembur wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM overtime_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data lembur tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data lembur sudah terkunci karena periode telah CLOSED.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data lembur sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . ' dan tidak dapat diubah.');
            }

            $overtimeDate = (string)$old['overtime_date'];
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], $overtimeDate);

            $timeData = $this->parseTimeRange(
                $overtimeDate,
                (string)($input['start_time'] ?? ''),
                (string)($input['end_time'] ?? ''),
                !empty($input['is_overnight'])
            );

            $this->assertNoTimeRangeOverlap(
                (int)$old['employee_id'],
                $timeData['start_at'],
                $timeData['end_at'],
                $id
            );

            $ref = (new OperationalSummaryService())->getOvertimeReferenceForEmployee(
                (int)$old['employee_id'],
                (int)$old['division_id'],
                $overtimeDate
            );
            $totalAmountRef = round(
                ($timeData['hours'] * $ref['hourly_rate']) + ($timeData['minutes'] * $ref['minute_rate']),
                2
            );
            $newStatus = in_array((string)$old['status'], ['APPROVED', 'REJECTED'], true) ? 'SUBMITTED' : (string)$old['status'];

            $this->db->prepare(
                'UPDATE overtime_records
                 SET start_time = :start_time,
                     end_time = :end_time,
                     is_overnight = :is_overnight,
                     start_at = :start_at,
                     end_at = :end_at,
                     hours = :hours,
                     minutes = :minutes,
                     duration_minutes = :duration_minutes,
                     multiplier_ref = :multiplier_ref,
                     divisor_ref = :divisor_ref,
                     base_salary_ref = :base_salary_ref,
                     hourly_rate = :hourly_rate,
                     minute_rate = :minute_rate,
                     total_amount = :total_amount,
                     status = :status,
                     description = :description,
                     correction_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':start_time' => $timeData['start_time'],
                ':end_time' => $timeData['end_time'],
                ':is_overnight' => $timeData['is_overnight'],
                ':start_at' => $timeData['start_at'],
                ':end_at' => $timeData['end_at'],
                ':hours' => $timeData['hours'],
                ':minutes' => $timeData['minutes'],
                ':duration_minutes' => $timeData['duration_minutes'],
                ':multiplier_ref' => $ref['multiplier'],
                ':divisor_ref' => $ref['divisor'],
                ':base_salary_ref' => $ref['base_salary'],
                ':hourly_rate' => $ref['hourly_rate'],
                ':minute_rate' => $ref['minute_rate'],
                ':total_amount' => $totalAmountRef,
                ':status' => $newStatus,
                ':description' => SecurityHelper::sanitizeString((string)($input['description'] ?? ''), 255) ?: null,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $new = $this->findById($id) ?? $old;
            $this->historyModel->record(
                'overtime_records',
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

    public function transitionStatus(int $id, string $targetStatus, string $reason, int $userId): array
    {
        if (!in_array($targetStatus, ['SUBMITTED', 'APPROVED', 'REJECTED'], true)) {
            throw new RuntimeException('Status tujuan tidak valid.');
        }
        if ($targetStatus === 'REJECTED' && trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan lembur wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM overtime_records WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $id]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data lembur tidak ditemukan.');
            }
            if ((int)$old['is_locked'] === 1) {
                throw new RuntimeException('Data lembur sudah terkunci.');
            }
            if (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id'])) {
                throw new RuntimeException('Data lembur sudah dikunci oleh Batch Payroll #' . $old['locked_by_batch_id'] . '.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id'], (string)$old['overtime_date']);

            if ($targetStatus !== 'REJECTED' && !empty($old['start_at']) && !empty($old['end_at'])) {
                $this->assertNoTimeRangeOverlap((int)$old['employee_id'], (string)$old['start_at'], (string)$old['end_at'], $id);
            }

            $this->db->prepare(
                'UPDATE overtime_records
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

            $new = $this->findById($id) ?? $old;
            $this->historyModel->record(
                'overtime_records',
                $id,
                (int)$old['division_id'],
                $targetStatus,
                (string)$old['status'],
                $targetStatus,
                $reason !== '' ? trim($reason) : 'Perubahan status persetujuan lembur',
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
     * Menghitung start_at, end_at, is_overnight, hours, minutes, dan duration_minutes secara konsisten.
     *
     * @return array{start_time: string, end_time: string, is_overnight: int, start_at: string, end_at: string, duration_minutes: int, hours: int, minutes: int}
     */
    public function parseTimeRange(string $overtimeDate, string $startTime, string $endTime, bool $forceOvernight = false): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $overtimeDate)) {
            throw new RuntimeException('Tanggal lembur harus format YYYY-MM-DD.');
        }

        $startNorm = $this->normalizeTime($startTime, 'jam mulai lembur');
        $endNorm = $this->normalizeTime($endTime, 'jam selesai lembur');

        $startDt = new DateTimeImmutable($overtimeDate . ' ' . $startNorm);
        $endDt = new DateTimeImmutable($overtimeDate . ' ' . $endNorm);

        $isOvernight = 0;
        if ($endDt <= $startDt || $forceOvernight) {
            $isOvernight = 1;
            if ($endDt <= $startDt) {
                $endDt = $endDt->modify('+1 day');
            }
        }

        $durationMinutes = (int)round(($endDt->getTimestamp() - $startDt->getTimestamp()) / 60);
        if ($durationMinutes <= 0 || $durationMinutes > 1440) {
            throw new RuntimeException('Durasi lembur harus lebih dari 0 menit dan maksimal 24 jam.');
        }

        return [
            'start_time' => $startNorm,
            'end_time' => $endNorm,
            'is_overnight' => $isOvernight,
            'start_at' => $startDt->format('Y-m-d H:i:s'),
            'end_at' => $endDt->format('Y-m-d H:i:s'),
            'duration_minutes' => $durationMinutes,
            'hours' => intdiv($durationMinutes, 60),
            'minutes' => $durationMinutes % 60,
        ];
    }

    private function assertNoTimeRangeOverlap(int $employeeId, string $startAt, string $endAt, ?int $excludeId): void
    {
        $sql = "SELECT id, overtime_date, start_at, end_at
                FROM overtime_records
                WHERE employee_id = :emp_id
                  AND status <> 'REJECTED'
                  AND start_at IS NOT NULL
                  AND end_at IS NOT NULL
                  AND start_at < :new_end_at
                  AND end_at > :new_start_at";
        $params = [
            ':emp_id' => $employeeId,
            ':new_end_at' => $endAt,
            ':new_start_at' => $startAt,
        ];
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
            $params[':exclude_id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        $overlap = $stmt->fetch();
        if ($overlap) {
            throw new RuntimeException(
                'Rentang waktu lembur (' . $startAt . ' s.d. ' . $endAt . ') bertumpuk (overlap) dengan catatan lembur #' . $overlap['id']
                . ' (' . $overlap['start_at'] . ' s.d. ' . $overlap['end_at'] . ').'
            );
        }
    }

    private function lockOpenPeriod(int $periodId, int $divisionId, string $targetDate): array
    {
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
            throw new RuntimeException('Periode kerja sudah berstatus CLOSED.');
        }
        if ($targetDate < (string)$period['start_date'] || $targetDate > (string)$period['end_date']) {
            throw new RuntimeException("Tanggal lembur {$targetDate} di luar rentang periode ({$period['start_date']} s.d. {$period['end_date']}).");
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
            throw new RuntimeException('Karyawan bukan anggota divisi ini.');
        }
        if ((string)$emp['employment_status'] !== 'ACTIVE') {
            throw new RuntimeException('Karyawan tidak berstatus ACTIVE.');
        }
        return $emp;
    }

    private function normalizeTime(string $time, string $label): string
    {
        $t = trim($time);
        if (preg_match('/^(\d{2}):(\d{2})(?::(\d{2}))?$/', $t, $m)) {
            $h = (int)$m[1];
            $i = (int)$m[2];
            $s = isset($m[3]) ? (int)$m[3] : 0;
            if ($h >= 0 && $h <= 23 && $i >= 0 && $i <= 59 && $s >= 0 && $s <= 59) {
                return sprintf('%02d:%02d:%02d', $h, $i, $s);
            }
        }
        throw new RuntimeException('Format ' . $label . ' tidak valid (gunakan HH:MM).');
    }
}
