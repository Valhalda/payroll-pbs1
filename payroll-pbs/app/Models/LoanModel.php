<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\SecurityHelper;
use App\Services\OperationalSummaryService;
use PDO;
use RuntimeException;
use Throwable;

final class LoanModel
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
        $sql = 'SELECT l.*,
                       e.nik, e.full_name, e.position, e.loan_limit AS current_employee_loan_limit,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year AS start_period_year, pp.period_month AS start_period_month,
                       ua.full_name AS approved_by_name,
                       ud.full_name AS disbursed_by_name
                FROM loans l
                INNER JOIN employees e ON e.id = l.employee_id
                INNER JOIN divisions d ON d.id = l.division_id
                LEFT JOIN payroll_periods pp ON pp.id = l.start_payroll_period_id
                LEFT JOIN users ua ON ua.id = l.approved_by
                LEFT JOIN users ud ON ud.id = l.disbursed_by
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND l.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND l.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['employee_id'])) {
            $sql .= ' AND l.employee_id = :employee_id';
            $params[':employee_id'] = (int)$filters['employee_id'];
        }

        if (!empty($filters['status'])) {
            $sql .= ' AND l.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY l.loan_date DESC, l.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function listEmployeeLimits(?int $scopedDivisionId): array
    {
        $sql = "SELECT e.id, e.nik, e.full_name, e.position, e.division_id, e.loan_limit,
                       d.code AS division_code, d.name AS division_name,
                       COALESCE((
                           SELECT SUM(l.remaining_balance)
                           FROM loans l
                           WHERE l.employee_id = e.id AND l.status IN ('ACTIVE', 'SUBMITTED', 'DRAFT')
                       ), 0) AS committed_balance
                FROM employees e
                INNER JOIN divisions d ON d.id = e.division_id
                WHERE e.employment_status = 'ACTIVE'";
        $params = [];
        if ($scopedDivisionId !== null) {
            $sql .= ' AND e.division_id = :div_id';
            $params[':div_id'] = $scopedDivisionId;
        }
        $sql .= ' ORDER BY d.id ASC, e.full_name ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT l.*,
                    e.nik, e.full_name, e.position, e.department, e.loan_limit AS current_employee_loan_limit,
                    d.code AS division_code, d.name AS division_name,
                    pp.period_year AS start_period_year, pp.period_month AS start_period_month,
                    uc.full_name AS created_by_name,
                    ua.full_name AS approved_by_name,
                    ur.full_name AS rejected_by_name,
                    ud.full_name AS disbursed_by_name,
                    ucan.full_name AS cancelled_by_name
             FROM loans l
             INNER JOIN employees e ON e.id = l.employee_id
             INNER JOIN divisions d ON d.id = l.division_id
             LEFT JOIN payroll_periods pp ON pp.id = l.start_payroll_period_id
             LEFT JOIN users uc ON uc.id = l.created_by
             LEFT JOIN users ua ON ua.id = l.approved_by
             LEFT JOIN users ur ON ur.id = l.rejected_by
             LEFT JOIN users ud ON ud.id = l.disbursed_by
             LEFT JOIN users ucan ON ucan.id = l.cancelled_by
             WHERE l.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listInstallments(int $loanId): array
    {
        $stmt = $this->db->prepare(
            'SELECT li.*, pp.period_year, pp.period_month, pp.status AS period_status
             FROM loan_installments li
             LEFT JOIN payroll_periods pp ON pp.id = li.payroll_period_id
             WHERE li.loan_id = :loan_id
             ORDER BY li.installment_no ASC'
        );
        $stmt->execute([':loan_id' => $loanId]);
        return $stmt->fetchAll();
    }

    public function listLedger(int $loanId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ll.*, u.full_name AS actor_name, u.username AS actor_username
             FROM loan_ledger ll
             LEFT JOIN users u ON u.id = ll.created_by
             WHERE ll.loan_id = :loan_id
             ORDER BY ll.id DESC'
        );
        $stmt->execute([':loan_id' => $loanId]);
        return $stmt->fetchAll();
    }

    public function listPaymentsForLoan(int $loanId): array
    {
        $stmt = $this->db->prepare(
            'SELECT pt.*, u.full_name AS paid_by_name, ur.full_name AS reversed_by_name
             FROM payment_transactions pt
             LEFT JOIN users u ON u.id = pt.paid_by
             LEFT JOIN users ur ON ur.id = pt.reversed_by
             WHERE pt.loan_id = :loan_id
             ORDER BY pt.id DESC'
        );
        $stmt->execute([':loan_id' => $loanId]);
        return $stmt->fetchAll();
    }

    public function updateEmployeeLoanLimit(int $employeeId, ?int $scopedDivisionId, float $newLimit, string $reason, int $userId): array
    {
        if ($newLimit < 0) {
            throw new RuntimeException('Plafon kasbon karyawan tidak boleh bernilai negatif.');
        }
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan perubahan plafon kasbon wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM employees WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $employeeId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Karyawan tidak ditemukan.');
            }
            if ($scopedDivisionId !== null && (int)$old['division_id'] !== $scopedDivisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }

            $roundedLimit = round($newLimit, 2);
            $this->db->prepare('UPDATE employees SET loan_limit = :limit WHERE id = :id')
                ->execute([':limit' => $roundedLimit, ':id' => $employeeId]);

            $stmtNew = $this->db->prepare('SELECT * FROM employees WHERE id = :id LIMIT 1');
            $stmtNew->execute([':id' => $employeeId]);
            $new = $stmtNew->fetch() ?: $old;

            $this->historyModel->record(
                'employee_loan_limit',
                $employeeId,
                (int)$old['division_id'],
                'LIMIT_UPDATED',
                (string)$old['loan_limit'],
                (string)$roundedLimit,
                trim($reason),
                ['loan_limit' => $old['loan_limit']],
                ['loan_limit' => $roundedLimit],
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

    public function generateLoanNumber(int $divisionId): string
    {
        $divCode = $divisionId === 1 ? 'INT' : 'EKS';
        return 'KSB-' . $divCode . '-' . date('Ym') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    public function createLoan(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM loans WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $exist = $stmtDup->fetchColumn();
            if ($exist) {
                return (int)$exist;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('loan');
        }

        $this->db->beginTransaction();
        try {
            $stmtEmp = $this->db->prepare('SELECT * FROM employees WHERE id = :id FOR UPDATE');
            $stmtEmp->execute([':id' => (int)$input['employee_id']]);
            $employee = $stmtEmp->fetch();
            if (!$employee) {
                throw new RuntimeException('Karyawan tidak ditemukan.');
            }
            if ((int)$employee['division_id'] !== (int)$input['division_id']) {
                throw new RuntimeException('Karyawan tidak terdaftar pada divisi yang dipilih.');
            }
            if ((string)$employee['employment_status'] !== 'ACTIVE') {
                throw new RuntimeException('Kasbon hanya dapat diajukan untuk karyawan berstatus ACTIVE.');
            }

            $principal = round((float)($input['principal_amount'] ?? 0), 2);
            if ($principal <= 0) {
                throw new RuntimeException('Nominal pokok kasbon harus lebih besar dari 0.');
            }

            $loanLimit = round((float)$employee['loan_limit'], 2);
            if ($loanLimit <= 0) {
                throw new RuntimeException('Plafon kasbon karyawan masih Rp 0. Tetapkan plafon kasbon karyawan terlebih dahulu sebelum membuat pengajuan.');
            }

            $stmtOut = $this->db->prepare(
                "SELECT COALESCE(SUM(remaining_balance), 0)
                 FROM loans
                 WHERE employee_id = :emp_id AND status IN ('DRAFT', 'SUBMITTED', 'ACTIVE')"
            );
            $stmtOut->execute([':emp_id' => (int)$employee['id']]);
            $currentCommitted = round((float)$stmtOut->fetchColumn(), 2);

            if (($currentCommitted + $principal) > $loanLimit) {
                throw new RuntimeException(
                    'Total kasbon aktif & pengajuan (Rp ' . number_format($currentCommitted + $principal, 0, ',', '.')
                    . ') melebihi plafon karyawan (Rp ' . number_format($loanLimit, 0, ',', '.') . ').'
                );
            }

            $tenor = max(1, (int)($input['tenor_months'] ?? 1));
            if ($tenor > 36) {
                throw new RuntimeException('Tenor cicilan kasbon maksimal 36 bulan.');
            }

            $scheme = strtoupper(trim((string)($input['installment_scheme'] ?? 'FIXED_AMOUNT')));
            if (!in_array($scheme, ['FIXED_AMOUNT', 'PERCENTAGE_SALARY', 'MANUAL'], true)) {
                throw new RuntimeException('Skema cicilan kasbon tidak valid.');
            }

            $installmentValue = round((float)($input['installment_value'] ?? 0), 4);
            if ($scheme === 'PERCENTAGE_SALARY' && ($installmentValue <= 0 || $installmentValue > 100)) {
                throw new RuntimeException('Persentase cicilan terhadap gaji tetap harus di antara 0.01% sampai 100%.');
            }
            if ($scheme === 'FIXED_AMOUNT' && $installmentValue <= 0) {
                $installmentValue = round($principal / $tenor, 2);
            }

            $loanDate = trim((string)($input['loan_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $loanDate)) {
                throw new RuntimeException('Format tanggal pengajuan kasbon harus YYYY-MM-DD.');
            }

            $startPeriodId = !empty($input['start_payroll_period_id']) ? (int)$input['start_payroll_period_id'] : null;
            if ($startPeriodId !== null) {
                $stmtP = $this->db->prepare('SELECT division_id, status FROM payroll_periods WHERE id = :id LIMIT 1');
                $stmtP->execute([':id' => $startPeriodId]);
                $period = $stmtP->fetch();
                if (!$period || (int)$period['division_id'] !== (int)$employee['division_id'] || (string)$period['status'] !== 'OPEN') {
                    throw new RuntimeException('Periode mulai cicilan harus berstatus OPEN pada divisi yang sama.');
                }
            }

            $submitImmediately = !empty($input['submit_now']);
            $status = $submitImmediately ? 'SUBMITTED' : 'DRAFT';
            $reason = SecurityHelper::sanitizeString((string)($input['reason'] ?? ''), 1000);
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 1000);
            if ($reason === '') {
                throw new RuntimeException('Keperluan/alasan pengajuan kasbon wajib diisi.');
            }

            $loanNumber = trim((string)($input['loan_number'] ?? '')) ?: $this->generateLoanNumber((int)$employee['division_id']);

            $stmt = $this->db->prepare(
                "INSERT INTO loans (
                    employee_id, division_id, start_payroll_period_id, loan_number, loan_date,
                    principal_amount, loan_limit_snapshot, tenor_months, installment_scheme, installment_value,
                    remaining_balance, reason, status, approval_status, disbursement_status,
                    notes, idempotency_key, created_by
                ) VALUES (
                    :emp_id, :div_id, :start_pid, :loan_no, :loan_date,
                    :principal, :limit_snap, :tenor, :scheme, :inst_val,
                    :rem_balance, :reason, :status, 'PENDING', 'PENDING',
                    :notes, :idem, :created_by
                )"
            );
            $stmt->execute([
                ':emp_id' => (int)$employee['id'],
                ':div_id' => (int)$employee['division_id'],
                ':start_pid' => $startPeriodId,
                ':loan_no' => $loanNumber,
                ':loan_date' => $loanDate,
                ':principal' => $principal,
                ':limit_snap' => $loanLimit,
                ':tenor' => $tenor,
                ':scheme' => $scheme,
                ':inst_val' => $installmentValue,
                ':rem_balance' => $principal,
                ':reason' => $reason,
                ':status' => $status,
                ':notes' => $notes !== '' ? $notes : null,
                ':idem' => $idem,
                ':created_by' => $userId,
            ]);

            $loanId = (int)$this->db->lastInsertId();
            $created = $this->findById($loanId);

            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                $status,
                'Pengajuan kasbon ' . $loanNumber . ' sebesar Rp ' . number_format($principal, 0, ',', '.'),
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $loanId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Menyetujui pengajuan kasbon (approval_status=APPROVED, disbursement_status=PENDING)
     * dan menghasilkan jadwal cicilan bulanan pada tabel loan_installments.
     */
    public function approveLoan(int $loanId, array $input, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $loanId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data kasbon tidak ditemukan.');
            }
            if (!in_array((string)$old['status'], ['DRAFT', 'SUBMITTED'], true) || (string)$old['approval_status'] !== 'PENDING') {
                throw new RuntimeException('Hanya pengajuan kasbon berstatus DRAFT/SUBMITTED (PENDING) yang dapat disetujui.');
            }

            // Re-validasi plafon sebelum approve
            $stmtEmp = $this->db->prepare('SELECT loan_limit FROM employees WHERE id = :id FOR UPDATE');
            $stmtEmp->execute([':id' => (int)$old['employee_id']]);
            $currentLimit = round((float)$stmtEmp->fetchColumn(), 2);

            $stmtOtherOut = $this->db->prepare(
                "SELECT COALESCE(SUM(remaining_balance), 0)
                 FROM loans
                 WHERE employee_id = :emp_id AND id <> :loan_id AND status IN ('DRAFT', 'SUBMITTED', 'ACTIVE')"
            );
            $stmtOtherOut->execute([':emp_id' => (int)$old['employee_id'], ':loan_id' => $loanId]);
            $otherCommitted = round((float)$stmtOtherOut->fetchColumn(), 2);
            if (($otherCommitted + (float)$old['principal_amount']) > $currentLimit) {
                throw new RuntimeException('Persetujuan ditolak karena total kasbon melebihi plafon karyawan saat ini.');
            }

            $schedule = $this->buildInstallmentSchedule($old, $input['manual_installments'] ?? []);

            $this->db->prepare(
                "UPDATE loans
                 SET status = 'ACTIVE',
                     approval_status = 'APPROVED',
                     disbursement_status = 'PENDING',
                     approved_by = :approved_by,
                     approved_at = NOW(),
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':approved_by' => $userId,
                ':updated_by' => $userId,
                ':id' => $loanId,
            ]);

            $stmtCheckInst = $this->db->prepare('SELECT COUNT(*) FROM loan_installments WHERE loan_id = :loan_id');
            $stmtCheckInst->execute([':loan_id' => $loanId]);
            if ((int)$stmtCheckInst->fetchColumn() > 0) {
                throw new RuntimeException('Jadwal angsuran untuk kasbon ini sudah ada.');
            }

            $stmtIns = $this->db->prepare(
                "INSERT INTO loan_installments (
                    loan_id, payroll_period_id, due_year, due_month, installment_no,
                    scheduled_amount, paid_amount, status, notes
                ) VALUES (
                    :loan_id, :pid, :due_year, :due_month, :inst_no,
                    :scheduled_amount, 0.00, 'SCHEDULED', :notes
                )"
            );
            foreach ($schedule as $item) {
                $stmtIns->execute([
                    ':loan_id' => $loanId,
                    ':pid' => $item['payroll_period_id'],
                    ':due_year' => $item['due_year'],
                    ':due_month' => $item['due_month'],
                    ':inst_no' => $item['installment_no'],
                    ':scheduled_amount' => $item['scheduled_amount'],
                    ':notes' => $item['notes'],
                ]);
            }

            $new = $this->findById($loanId) ?? $old;
            $note = SecurityHelper::sanitizeString((string)($input['note'] ?? ''), 500);
            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$old['division_id'],
                'APPROVED',
                (string)$old['status'],
                'ACTIVE',
                $note !== '' ? $note : 'Persetujuan kasbon & pembentukan ' . count($schedule) . ' jadwal angsuran',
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

    public function rejectLoan(int $loanId, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan kasbon wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $loanId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data kasbon tidak ditemukan.');
            }
            if (!in_array((string)$old['status'], ['DRAFT', 'SUBMITTED'], true)) {
                throw new RuntimeException('Hanya pengajuan DRAFT/SUBMITTED yang dapat ditolak.');
            }

            $this->db->prepare(
                "UPDATE loans
                 SET status = 'REJECTED',
                     approval_status = 'REJECTED',
                     disbursement_status = 'CANCELLED',
                     rejected_by = :rejected_by,
                     rejected_at = NOW(),
                     rejection_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':rejected_by' => $userId,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $loanId,
            ]);

            $new = $this->findById($loanId) ?? $old;
            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$old['division_id'],
                'REJECTED',
                (string)$old['status'],
                'REJECTED',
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

    public function cancelLoan(int $loanId, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan pembatalan kasbon wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $loanId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data kasbon tidak ditemukan.');
            }
            if ((string)$old['disbursement_status'] === 'DISBURSED') {
                throw new RuntimeException('Kasbon yang sudah dicairkan tidak dapat dibatalkan langsung tanpa pelunasan/reversal.');
            }
            if (in_array((string)$old['status'], ['PAID_OFF', 'CANCELLED', 'REJECTED'], true)) {
                throw new RuntimeException('Kasbon tidak dalam status yang dapat dibatalkan.');
            }

            $this->db->prepare(
                "UPDATE loans
                 SET status = 'CANCELLED',
                     disbursement_status = 'CANCELLED',
                     remaining_balance = 0.00,
                     cancelled_by = :cancelled_by,
                     cancelled_at = NOW(),
                     cancel_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':cancelled_by' => $userId,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $loanId,
            ]);

            $this->db->prepare(
                "UPDATE loan_installments SET status = 'SKIPPED', notes = 'Dibatalkan bersama pembatalan kasbon' WHERE loan_id = :loan_id AND status = 'SCHEDULED'"
            )->execute([':loan_id' => $loanId]);

            $new = $this->findById($loanId) ?? $old;
            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$old['division_id'],
                'CANCELLED',
                (string)$old['status'],
                'CANCELLED',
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
     * Pencairan kasbon: menggunakan SELECT ... FOR UPDATE, idempotency_key,
     * mencatat append-only loan_ledger (DISBURSEMENT) dan payment_transactions (LOAN_DISBURSEMENT).
     */
    public function disburseLoan(int $loanId, array $input, int $userId): array
    {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Centang konfirmasi pencairan manual terverifikasi sebelum mencatat pencairan kasbon.');
        }

        $idem = trim((string)($input['idempotency_key'] ?? '')) ?: SecurityHelper::generateIdempotencyKey('loan_disb');

        $this->db->beginTransaction();
        try {
            $stmtDup = $this->db->prepare('SELECT id FROM loan_ledger WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            if ($stmtDup->fetchColumn()) {
                $this->db->commit();
                $cur = $this->findById($loanId);
                return ['old' => $cur, 'new' => $cur];
            }

            $stmtLock = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $loanId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data kasbon tidak ditemukan.');
            }
            if ((string)$old['approval_status'] !== 'APPROVED' || (string)$old['status'] !== 'ACTIVE') {
                throw new RuntimeException('Kasbon harus berstatus APPROVED / ACTIVE sebelum dicairkan.');
            }
            if ((string)$old['disbursement_status'] !== 'PENDING') {
                throw new RuntimeException('Kasbon ini sudah berstatus pencairan: ' . $old['disbursement_status']);
            }

            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $paymentRef = SecurityHelper::sanitizeString((string)($input['payment_ref'] ?? ''), 80);
            if ($paymentRef === '') {
                $paymentRef = 'PAY-KSB-DISB-' . date('YmdHis') . '-' . $loanId;
            }
            $bankAccountId = !empty($input['bank_account_id']) ? (int)$input['bank_account_id'] : null;
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 255);
            $principal = round((float)$old['principal_amount'], 2);

            $this->db->prepare(
                "UPDATE loans
                 SET disbursement_status = 'DISBURSED',
                     disbursed_by = :disbursed_by,
                     disbursed_at = :disbursed_at,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':disbursed_by' => $userId,
                ':disbursed_at' => $paymentDate,
                ':updated_by' => $userId,
                ':id' => $loanId,
            ]);

            $this->db->prepare(
                "INSERT INTO loan_ledger (
                    loan_id, entry_type, signed_amount, balance_after, idempotency_key, notes, created_by
                ) VALUES (
                    :loan_id, 'DISBURSEMENT', :signed_amount, :balance_after, :idem, :notes, :created_by
                )"
            )->execute([
                ':loan_id' => $loanId,
                ':signed_amount' => $principal,
                ':balance_after' => (float)$old['remaining_balance'],
                ':idem' => $idem,
                ':notes' => $notes !== '' ? $notes : 'Pencairan kasbon ' . $old['loan_number'],
                ':created_by' => $userId,
            ]);

            $this->db->prepare(
                "INSERT INTO payment_transactions (
                    division_id, loan_id, bank_account_id, payment_ref, idempotency_key,
                    direction, payment_type, amount, status, payment_date,
                    manual_verified_flag, paid_by, notes
                ) VALUES (
                    :div_id, :loan_id, :bank_id, :pay_ref, :idem_pay,
                    'OUTFLOW', 'LOAN_DISBURSEMENT', :amount, 'COMPLETED', :pay_date,
                    1, :paid_by, :notes
                )"
            )->execute([
                ':div_id' => (int)$old['division_id'],
                ':loan_id' => $loanId,
                ':bank_id' => $bankAccountId,
                ':pay_ref' => $paymentRef,
                ':idem_pay' => $idem . '_pay',
                ':amount' => $principal,
                ':pay_date' => $paymentDate,
                ':paid_by' => $userId,
                ':notes' => $notes !== '' ? $notes : 'Pencairan kasbon ' . $old['loan_number'],
            ]);

            $new = $this->findById($loanId) ?? $old;
            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$old['division_id'],
                'DISBURSED',
                'PENDING',
                'DISBURSED',
                'Pencairan kasbon dicatat (Ref: ' . $paymentRef . ')',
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
     * Pembayaran angsuran / pelunasan manual terverifikasi (non-payroll).
     */
    public function recordManualRepayment(int $loanId, array $input, int $userId): array
    {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Centang verifikasi pencatatan pelunasan manual sebelum menyimpan.');
        }

        $idem = trim((string)($input['idempotency_key'] ?? '')) ?: SecurityHelper::generateIdempotencyKey('loan_pay');

        $this->db->beginTransaction();
        try {
            $stmtDup = $this->db->prepare('SELECT id FROM loan_ledger WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            if ($stmtDup->fetchColumn()) {
                $this->db->commit();
                $cur = $this->findById($loanId);
                return ['old' => $cur, 'new' => $cur];
            }

            $stmtLock = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $loanId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data kasbon tidak ditemukan.');
            }
            if ((string)$old['status'] !== 'ACTIVE' || (string)$old['disbursement_status'] !== 'DISBURSED') {
                throw new RuntimeException('Pembayaran manual hanya dapat dicatat untuk kasbon ACTIVE yang sudah DISBURSED.');
            }

            $payAmount = round((float)($input['amount'] ?? 0), 2);
            $currentBalance = round((float)$old['remaining_balance'], 2);
            if ($payAmount <= 0) {
                throw new RuntimeException('Nominal pembayaran harus lebih besar dari 0.');
            }
            if ($payAmount > $currentBalance) {
                throw new RuntimeException('Nominal pembayaran (Rp ' . number_format($payAmount, 0, ',', '.') . ') melebihi sisa kasbon (Rp ' . number_format($currentBalance, 0, ',', '.') . ').');
            }

            $newBalance = round($currentBalance - $payAmount, 2);
            $newStatus = $newBalance <= 0.00 ? 'PAID_OFF' : 'ACTIVE';
            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $paymentRef = SecurityHelper::sanitizeString((string)($input['payment_ref'] ?? ''), 80);
            if ($paymentRef === '') {
                $paymentRef = 'PAY-KSB-RPY-' . date('YmdHis') . '-' . $loanId;
            }
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 255);

            // Alokasikan ke angsuran SCHEDULED (opsional spesifik installment_id atau berurutan)
            $allocatedInstallmentId = null;
            $targetInstId = !empty($input['installment_id']) ? (int)$input['installment_id'] : null;

            $stmtInsts = $this->db->prepare(
                "SELECT * FROM loan_installments
                 WHERE loan_id = :loan_id AND status = 'SCHEDULED'
                 ORDER BY " . ($targetInstId !== null ? "(id = :target_id) DESC, " : '') . "installment_no ASC FOR UPDATE"
            );
            $instParams = [':loan_id' => $loanId];
            if ($targetInstId !== null) {
                $instParams[':target_id'] = $targetInstId;
            }
            $stmtInsts->execute($instParams);
            $openInstallments = $stmtInsts->fetchAll();

            $remainingToAllocate = $payAmount;
            foreach ($openInstallments as $inst) {
                if ($remainingToAllocate <= 0) {
                    break;
                }
                $dueLeft = round((float)$inst['scheduled_amount'] - (float)$inst['paid_amount'], 2);
                if ($dueLeft <= 0) {
                    continue;
                }
                $apply = min($remainingToAllocate, $dueLeft);
                $newInstPaid = round((float)$inst['paid_amount'] + $apply, 2);
                $instStatus = $newInstPaid >= (float)$inst['scheduled_amount'] ? 'PAID_MANUAL' : 'SCHEDULED';

                $this->db->prepare(
                    'UPDATE loan_installments
                     SET paid_amount = :paid_amount,
                         status = :status,
                         paid_at = :paid_at,
                         notes = COALESCE(:notes, notes)
                     WHERE id = :id'
                )->execute([
                    ':paid_amount' => $newInstPaid,
                    ':status' => $instStatus,
                    ':paid_at' => $paymentDate,
                    ':notes' => $notes !== '' ? $notes : null,
                    ':id' => (int)$inst['id'],
                ]);

                if ($allocatedInstallmentId === null) {
                    $allocatedInstallmentId = (int)$inst['id'];
                }
                $remainingToAllocate = round($remainingToAllocate - $apply, 2);
            }

            $this->db->prepare(
                'UPDATE loans
                 SET remaining_balance = :balance,
                     status = :status,
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':balance' => $newBalance,
                ':status' => $newStatus,
                ':updated_by' => $userId,
                ':id' => $loanId,
            ]);

            $this->db->prepare(
                "INSERT INTO loan_ledger (
                    loan_id, installment_id, entry_type, signed_amount, balance_after, idempotency_key, notes, created_by
                ) VALUES (
                    :loan_id, :inst_id, 'MANUAL_PAYMENT', :signed_amount, :balance_after, :idem, :notes, :created_by
                )"
            )->execute([
                ':loan_id' => $loanId,
                ':inst_id' => $allocatedInstallmentId,
                ':signed_amount' => -1 * $payAmount,
                ':balance_after' => $newBalance,
                ':idem' => $idem,
                ':notes' => $notes !== '' ? $notes : 'Pembayaran manual kasbon (Ref: ' . $paymentRef . ')',
                ':created_by' => $userId,
            ]);

            $this->db->prepare(
                "INSERT INTO payment_transactions (
                    division_id, loan_id, payment_ref, idempotency_key,
                    direction, payment_type, amount, status, payment_date,
                    manual_verified_flag, paid_by, notes
                ) VALUES (
                    :div_id, :loan_id, :pay_ref, :idem_pay,
                    'INFLOW', 'LOAN_MANUAL_REPAYMENT', :amount, 'COMPLETED', :pay_date,
                    1, :paid_by, :notes
                )"
            )->execute([
                ':div_id' => (int)$old['division_id'],
                ':loan_id' => $loanId,
                ':pay_ref' => $paymentRef,
                ':idem_pay' => $idem . '_pay',
                ':amount' => $payAmount,
                ':pay_date' => $paymentDate,
                ':paid_by' => $userId,
                ':notes' => $notes !== '' ? $notes : 'Pembayaran manual kasbon ' . $old['loan_number'],
            ]);

            $new = $this->findById($loanId) ?? $old;
            $this->historyModel->record(
                'loans',
                $loanId,
                (int)$old['division_id'],
                'MANUAL_REPAYMENT',
                (string)$old['status'],
                $newStatus,
                'Pembayaran manual Rp ' . number_format($payAmount, 0, ',', '.') . ' (sisa Rp ' . number_format($newBalance, 0, ',', '.') . ')',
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
     * Membentuk jadwal angsuran dengan due_year & due_month (tanpa memaksa pembuatan payroll_period masa depan).
     */
    private function buildInstallmentSchedule(array $loan, array $manualAmounts = []): array
    {
        $principal = round((float)$loan['principal_amount'], 2);
        $tenor = max(1, (int)$loan['tenor_months']);
        $scheme = (string)$loan['installment_scheme'];
        $divisionId = (int)$loan['division_id'];

        $startYear = (int)date('Y', strtotime((string)$loan['loan_date']));
        $startMonth = (int)date('n', strtotime((string)$loan['loan_date']));

        if (!empty($loan['start_payroll_period_id'])) {
            $stmtP = $this->db->prepare('SELECT period_year, period_month FROM payroll_periods WHERE id = :id LIMIT 1');
            $stmtP->execute([':id' => (int)$loan['start_payroll_period_id']]);
            $pRow = $stmtP->fetch();
            if ($pRow) {
                $startYear = (int)$pRow['period_year'];
                $startMonth = (int)$pRow['period_month'];
            }
        }

        $amounts = [];
        if ($scheme === 'MANUAL') {
            $cleaned = [];
            foreach ($manualAmounts as $val) {
                $num = round((float)$val, 2);
                if ($num > 0) {
                    $cleaned[] = $num;
                }
            }
            if ($cleaned === []) {
                // Fallback jika admin tidak mengisi array manual khusus: bagi rata sesuai tenor
                $base = floor(($principal / $tenor) * 100) / 100;
                $sum = 0.0;
                for ($i = 1; $i <= $tenor; $i++) {
                    if ($i === $tenor) {
                        $amounts[] = round($principal - $sum, 2);
                    } else {
                        $amounts[] = $base;
                        $sum += $base;
                    }
                }
            } else {
                $totalManual = round(array_sum($cleaned), 2);
                if (abs($totalManual - $principal) > 0.05) {
                    throw new RuntimeException('Total jadwal cicilan manual (Rp ' . number_format($totalManual, 2, ',', '.') . ') harus sama dengan pokok kasbon (Rp ' . number_format($principal, 2, ',', '.') . ').');
                }
                $amounts = $cleaned;
            }
        } elseif ($scheme === 'PERCENTAGE_SALARY') {
            $pct = max(0.01, (float)$loan['installment_value']);
            $fixedBase = (new OperationalSummaryService())->getFixedSalaryBaseForEmployee(
                (int)$loan['employee_id'],
                $divisionId,
                (string)$loan['loan_date']
            );
            $monthlyCap = $fixedBase > 0 ? round($fixedBase * ($pct / 100.0), 2) : round($principal / $tenor, 2);
            if ($monthlyCap <= 0) {
                $monthlyCap = round($principal / $tenor, 2);
            }
            $remaining = $principal;
            $idx = 0;
            while ($remaining > 0.00 && $idx < 36) {
                $pay = min($remaining, $monthlyCap);
                if ($idx === ($tenor - 1) && $remaining > $monthlyCap) {
                    // Tetap bagi sampai lunas sesuai batas persentase (atau sesuaikan jumlah bulan aktual)
                }
                $amounts[] = round($pay, 2);
                $remaining = round($remaining - $pay, 2);
                $idx++;
            }
            if ($remaining > 0.00 && $amounts !== []) {
                $lastIdx = count($amounts) - 1;
                $amounts[$lastIdx] = round($amounts[$lastIdx] + $remaining, 2);
            }
        } else {
            // FIXED_AMOUNT
            $base = floor(($principal / $tenor) * 100) / 100;
            $sum = 0.0;
            for ($i = 1; $i <= $tenor; $i++) {
                if ($i === $tenor) {
                    $amounts[] = round($principal - $sum, 2);
                } else {
                    $amounts[] = $base;
                    $sum += $base;
                }
            }
        }

        // Cocokkan ke payroll_periods jika periodenya sudah dibuat; jika belum, biarkan payroll_period_id NULL
        $stmtPeriods = $this->db->prepare(
            'SELECT id, period_year, period_month FROM payroll_periods WHERE division_id = :div_id'
        );
        $stmtPeriods->execute([':div_id' => $divisionId]);
        $periodMap = [];
        foreach ($stmtPeriods->fetchAll() as $pr) {
            $periodMap[(int)$pr['period_year'] . '-' . (int)$pr['period_month']] = (int)$pr['id'];
        }

        $schedule = [];
        $curYear = $startYear;
        $curMonth = $startMonth;
        foreach (array_values($amounts) as $i => $amt) {
            $key = $curYear . '-' . $curMonth;
            $schedule[] = [
                'installment_no' => $i + 1,
                'due_year' => $curYear,
                'due_month' => $curMonth,
                'payroll_period_id' => $periodMap[$key] ?? null,
                'scheduled_amount' => $amt,
                'notes' => 'Jadwal angsuran ke-' . ($i + 1) . ' (' . sprintf('%02d/%04d', $curMonth, $curYear) . ')',
            ];
            $curMonth++;
            if ($curMonth > 12) {
                $curMonth = 1;
                $curYear++;
            }
        }

        return $schedule;
    }

    private function normalizeDateTime(string $value): string
    {
        $ts = strtotime($value);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }
}
