<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\DecimalHelper;
use PDO;
use RuntimeException;

/**
 * LoanDeductionService (Phase 6)
 *
 * Memisahkan secara ketat:
 * 1) Perhitungan & reservasi cicilan pada fase DRAFT/REVISION_REQUIRED (tanpa mengurangi saldo kasbon aktual).
 * 2) Eksekusi potong kasbon aktual saat batch FINALIZED (atomic SELECT ... FOR UPDATE + loan_ledger PAYROLL_DEDUCTION).
 * 3) Reversal atomik saat REOPENED dengan rekomputasi status angsuran dari jurnal non-reversed.
 */
final class LoanDeductionService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    /**
     * Mengambil daftar angsuran SCHEDULED yang layak dipotong pada periode tertentu
     * untuk karyawan aktif yang kasbonnya berstatus ACTIVE & DISBURSED.
     */
    public function findEligibleInstallmentsForPeriod(
        int $employeeId,
        int $divisionId,
        array $period,
        bool $forUpdate = false
    ): array {
        $lockClause = $forUpdate ? ' FOR UPDATE' : '';
        $sql = "SELECT li.*,
                       l.loan_number,
                       l.principal_amount,
                       l.remaining_balance,
                       l.status AS loan_status,
                       l.disbursement_status,
                       l.approval_status
                FROM loan_installments li
                INNER JOIN loans l ON l.id = li.loan_id
                WHERE l.employee_id = :employee_id
                  AND l.division_id = :division_id
                  AND l.status = 'ACTIVE'
                  AND l.approval_status = 'APPROVED'
                  AND l.disbursement_status = 'DISBURSED'
                  AND l.remaining_balance > 0
                  AND li.status = 'SCHEDULED'
                  AND (
                      li.payroll_period_id = :period_id
                      OR (
                          li.payroll_period_id IS NULL
                          AND li.due_year = :period_year
                          AND li.due_month = :period_month
                      )
                  )
                ORDER BY l.loan_date ASC, l.id ASC, li.installment_no ASC" . $lockClause;

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':employee_id' => $employeeId,
            ':division_id' => $divisionId,
            ':period_id' => (int)$period['id'],
            ':period_year' => (int)$period['period_year'],
            ':period_month' => (int)$period['period_month'],
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Menghitung dan mencatat reservasi cicilan kasbon pada tahap DRAFT / RECALCULATE.
     * TIDAK memotong loans.remaining_balance dan TIDAK menulis loan_ledger.
     *
     * @return array<int, array<string, mixed>>
     */
    public function calculateAndReserveForDraftRevision(
        int $batchId,
        int $revisionNo,
        array $period,
        int $employeeId,
        int $divisionId,
        int $userId,
        ?int $payrollId = null
    ): array {
        $installments = $this->findEligibleInstallmentsForPeriod($employeeId, $divisionId, $period, true);
        if ($installments === []) {
            return [];
        }

        // Hitung sisa cadangan saldo per loan dalam periode yang sama (jika 1 kasbon punya >1 baris)
        $remainingByLoan = [];
        $reservedLines = [];

        foreach ($installments as $inst) {
            $loanId = (int)$inst['loan_id'];
            $instId = (int)$inst['id'];

            if (!isset($remainingByLoan[$loanId])) {
                $remainingByLoan[$loanId] = DecimalHelper::normalize((string)$inst['remaining_balance'], 2);
            }

            $scheduledDue = DecimalHelper::sub((string)$inst['scheduled_amount'], (string)$inst['paid_amount'], 2);
            if (!DecimalHelper::isPositive($scheduledDue)) {
                continue;
            }

            $deductAmount = DecimalHelper::min($scheduledDue, $remainingByLoan[$loanId], 2);
            if (!DecimalHelper::isPositive($deductAmount)) {
                continue;
            }

            // Cek apakah installment_id sedang dikunci oleh batch/revisi lain
            $stmtLockCheck = $this->db->prepare(
                'SELECT id, batch_id, revision_no, status
                 FROM loan_installment_reservations
                 WHERE active_lock_installment_id = :inst_id
                 FOR UPDATE'
            );
            $stmtLockCheck->execute([':inst_id' => $instId]);
            $activeLock = $stmtLockCheck->fetch();

            if ($activeLock) {
                $lockBatchId = (int)$activeLock['batch_id'];
                $lockRev = (int)$activeLock['revision_no'];
                if ($lockBatchId !== $batchId || $lockRev !== $revisionNo) {
                    throw new RuntimeException(
                        'Angsuran ke-' . $inst['installment_no'] . ' kasbon ' . $inst['loan_number']
                        . ' sedang terkunci pada Batch Payroll #' . $lockBatchId . ' (Revisi ' . $lockRev
                        . ', Status ' . $activeLock['status'] . ').'
                    );
                }

                // Jika sudah ada di batch & revisi yang sama (kasus idempoten), lepaskan dulu
                $this->db->prepare(
                    "UPDATE loan_installment_reservations
                     SET status = 'RELEASED',
                         active_lock_installment_id = NULL,
                         updated_by = :uid,
                         notes = CONCAT_WS(' | ', notes, 'Dilepas sebelum kalkulasi ulang revisi yang sama')
                     WHERE id = :id AND status = 'RESERVED'"
                )->execute([':uid' => $userId, ':id' => (int)$activeLock['id']]);
            }

            $stmtSeq = $this->db->prepare(
                'SELECT COALESCE(MAX(reservation_seq), 0) + 1
                 FROM loan_installment_reservations
                 WHERE batch_id = :batch_id
                   AND revision_no = :rev
                   AND installment_id = :inst_id'
            );
            $stmtSeq->execute([
                ':batch_id' => $batchId,
                ':rev' => $revisionNo,
                ':inst_id' => $instId,
            ]);
            $nextSeq = (int)$stmtSeq->fetchColumn();

            $note = 'Reservasi DRAFT cicilan ke-' . $inst['installment_no'] . ' kasbon ' . $inst['loan_number'];
            $stmtIns = $this->db->prepare(
                "INSERT INTO loan_installment_reservations (
                    batch_id, revision_no, payroll_id, payroll_period_id,
                    loan_id, installment_id, employee_id, division_id,
                    reservation_seq, active_lock_installment_id,
                    reserved_amount, status, notes, created_by
                ) VALUES (
                    :batch_id, :rev, :payroll_id, :period_id,
                    :loan_id, :inst_id, :emp_id, :div_id,
                    :seq, :active_lock_id,
                    :amount, 'RESERVED', :notes, :uid
                )"
            );
            $stmtIns->execute([
                ':batch_id' => $batchId,
                ':rev' => $revisionNo,
                ':payroll_id' => $payrollId,
                ':period_id' => (int)$period['id'],
                ':loan_id' => $loanId,
                ':inst_id' => $instId,
                ':emp_id' => $employeeId,
                ':div_id' => $divisionId,
                ':seq' => $nextSeq,
                ':active_lock_id' => $instId,
                ':amount' => $deductAmount,
                ':notes' => $note,
                ':uid' => $userId,
            ]);
            $resId = (int)$this->db->lastInsertId();

            $remainingByLoan[$loanId] = DecimalHelper::sub($remainingByLoan[$loanId], $deductAmount, 2);

            $reservedLines[] = [
                'reservation_id' => $resId,
                'reservation_seq' => $nextSeq,
                'loan_id' => $loanId,
                'loan_number' => (string)$inst['loan_number'],
                'installment_id' => $instId,
                'installment_no' => (int)$inst['installment_no'],
                'amount' => $deductAmount,
            ];
        }

        return $reservedLines;
    }

    public function attachPayrollIdToReservations(int $batchId, int $revisionNo, int $employeeId, int $payrollId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE loan_installment_reservations
             SET payroll_id = :payroll_id
             WHERE batch_id = :batch_id
               AND revision_no = :rev
               AND employee_id = :emp_id
               AND status = 'RESERVED'"
        );
        $stmt->execute([
            ':payroll_id' => $payrollId,
            ':batch_id' => $batchId,
            ':rev' => $revisionNo,
            ':emp_id' => $employeeId,
        ]);
    }

    /**
     * Melepaskan seluruh reservasi DRAFT yang belum FINALIZED agar dapat direvisi/dikalkulasi ulang
     * tanpa unique index conflict atau sisa lock.
     */
    public function releaseDraftReservations(int $batchId, ?int $revisionNo, int $userId, string $reason): void
    {
        $sql = "UPDATE loan_installment_reservations
                SET status = 'RELEASED',
                    active_lock_installment_id = NULL,
                    updated_by = :uid,
                    notes = CONCAT_WS(' | ', notes, :reason)
                WHERE batch_id = :batch_id
                  AND status = 'RESERVED'";
        $params = [
            ':uid' => $userId,
            ':reason' => $reason !== '' ? $reason : 'Reservasi dilepas saat revisi/kalkulasi ulang batch',
            ':batch_id' => $batchId,
        ];
        if ($revisionNo !== null) {
            $sql .= ' AND revision_no = :rev';
            $params[':rev'] = $revisionNo;
        }
        $this->db->prepare($sql)->execute($params);
    }

    /**
     * Eksekusi pemotongan kasbon aktual secara atomik saat batch FINALIZED.
     * Wajib dipanggil di dalam transaksi database aktif.
     *
     * @return array<int, array<string, mixed>>
     */
    public function applyReservationsOnFinalize(int $batchId, int $revisionNo, int $userId): array
    {
        if (!$this->db->inTransaction()) {
            throw new RuntimeException('applyReservationsOnFinalize wajib dijalankan dalam transaksi database.');
        }

        $stmtRes = $this->db->prepare(
            "SELECT lir.*, l.loan_number, li.installment_no
             FROM loan_installment_reservations lir
             INNER JOIN loans l ON l.id = lir.loan_id
             INNER JOIN loan_installments li ON li.id = lir.installment_id
             WHERE lir.batch_id = :batch_id
               AND lir.revision_no = :rev
               AND lir.status = 'RESERVED'
             ORDER BY lir.id ASC
             FOR UPDATE"
        );
        $stmtRes->execute([':batch_id' => $batchId, ':rev' => $revisionNo]);
        $reservations = $stmtRes->fetchAll();

        $applied = [];
        foreach ($reservations as $res) {
            $resId = (int)$res['id'];
            $loanId = (int)$res['loan_id'];
            $instId = (int)$res['installment_id'];
            $payrollId = !empty($res['payroll_id']) ? (int)$res['payroll_id'] : null;
            $seq = (int)$res['reservation_seq'];
            $deductAmount = DecimalHelper::normalize((string)$res['reserved_amount'], 2);

            $stmtLoan = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLoan->execute([':id' => $loanId]);
            $loan = $stmtLoan->fetch();
            if (!$loan) {
                throw new RuntimeException('Data kasbon #' . $loanId . ' tidak ditemukan saat finalisasi.');
            }
            if ((string)$loan['status'] !== 'ACTIVE' || (string)$loan['disbursement_status'] !== 'DISBURSED') {
                throw new RuntimeException(
                    'Kasbon ' . $loan['loan_number'] . ' tidak lagi berstatus ACTIVE/DISBURSED. Silakan kalkulasi ulang batch terlebih dahulu.'
                );
            }

            $currentLoanBal = DecimalHelper::normalize((string)$loan['remaining_balance'], 2);
            if (DecimalHelper::compare($currentLoanBal, $deductAmount, 2) < 0) {
                throw new RuntimeException(
                    'Sisa kasbon ' . $loan['loan_number'] . ' (' . DecimalHelper::formatRupiah($currentLoanBal)
                    . ') lebih kecil dari reservasi potongan (' . DecimalHelper::formatRupiah($deductAmount)
                    . '). Kemungkinan sudah ada pembayaran manual kasbon. Silakan kalkulasi ulang batch.'
                );
            }

            $stmtInst = $this->db->prepare('SELECT * FROM loan_installments WHERE id = :id FOR UPDATE');
            $stmtInst->execute([':id' => $instId]);
            $inst = $stmtInst->fetch();
            if (!$inst || (string)$inst['status'] !== 'SCHEDULED') {
                throw new RuntimeException(
                    'Angsuran ke-' . $res['installment_no'] . ' kasbon ' . $loan['loan_number']
                    . ' tidak lagi berstatus SCHEDULED. Silakan kalkulasi ulang batch.'
                );
            }

            $instRemaining = DecimalHelper::sub((string)$inst['scheduled_amount'], (string)$inst['paid_amount'], 2);
            if (DecimalHelper::compare($instRemaining, $deductAmount, 2) < 0) {
                throw new RuntimeException(
                    'Sisa tagihan angsuran ke-' . $inst['installment_no'] . ' kasbon ' . $loan['loan_number']
                    . ' tidak mencukupi untuk potongan reservasi. Silakan kalkulasi ulang batch.'
                );
            }

            $idemKey = 'p6_ded_b' . $batchId . '_r' . $revisionNo . '_l' . $loanId . '_i' . $instId . '_s' . $seq;
            $stmtDup = $this->db->prepare('SELECT id FROM loan_ledger WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idemKey]);
            if ($stmtDup->fetchColumn()) {
                throw new RuntimeException('Entri ledger kasbon untuk reservasi #' . $resId . ' sudah pernah dicatat.');
            }

            $newLoanBal = DecimalHelper::sub($currentLoanBal, $deductAmount, 2);
            $newLoanStatus = DecimalHelper::isZero($newLoanBal, 2) ? 'PAID_OFF' : 'ACTIVE';

            $newInstPaid = DecimalHelper::add((string)$inst['paid_amount'], $deductAmount, 2);
            $newInstStatus = DecimalHelper::compare($newInstPaid, (string)$inst['scheduled_amount'], 2) >= 0
                ? 'DEDUCTED'
                : 'SCHEDULED';

            $this->db->prepare(
                "INSERT INTO loan_ledger (
                    loan_id, installment_id, payroll_id, batch_id, revision_no,
                    entry_type, signed_amount, balance_after, idempotency_key, notes, created_by
                ) VALUES (
                    :loan_id, :inst_id, :payroll_id, :batch_id, :rev,
                    'PAYROLL_DEDUCTION', :signed_amount, :balance_after, :idem, :notes, :uid
                )"
            )->execute([
                ':loan_id' => $loanId,
                ':inst_id' => $instId,
                ':payroll_id' => $payrollId,
                ':batch_id' => $batchId,
                ':rev' => $revisionNo,
                ':signed_amount' => DecimalHelper::negate($deductAmount, 2),
                ':balance_after' => $newLoanBal,
                ':idem' => $idemKey,
                ':notes' => 'Pemotongan kasbon via finalisasi Batch #' . $batchId . ' Revisi ' . $revisionNo
                    . ' (Angsuran ke-' . $inst['installment_no'] . ')',
                ':uid' => $userId,
            ]);

            $this->db->prepare(
                'UPDATE loan_installments
                 SET paid_amount = :paid_amount,
                     status = :status,
                     last_payroll_id = :payroll_id,
                     paid_at = NOW()
                 WHERE id = :id'
            )->execute([
                ':paid_amount' => $newInstPaid,
                ':status' => $newInstStatus,
                ':payroll_id' => $payrollId,
                ':id' => $instId,
            ]);

            $this->db->prepare(
                'UPDATE loans
                 SET remaining_balance = :balance,
                     status = :status,
                     updated_by = :uid
                 WHERE id = :id'
            )->execute([
                ':balance' => $newLoanBal,
                ':status' => $newLoanStatus,
                ':uid' => $userId,
                ':id' => $loanId,
            ]);

            $this->db->prepare(
                "UPDATE loan_installment_reservations
                 SET status = 'APPLIED',
                     updated_by = :uid,
                     notes = CONCAT_WS(' | ', notes, 'Dieksekusi ke loan_ledger saat FINALIZED')
                 WHERE id = :id"
            )->execute([
                ':uid' => $userId,
                ':id' => $resId,
            ]);

            $applied[] = [
                'reservation_id' => $resId,
                'loan_id' => $loanId,
                'loan_number' => (string)$loan['loan_number'],
                'installment_id' => $instId,
                'installment_no' => (int)$inst['installment_no'],
                'deducted_amount' => $deductAmount,
                'balance_after' => $newLoanBal,
                'loan_status_after' => $newLoanStatus,
            ];
        }

        return $applied;
    }

    /**
     * Membalikkan potongan kasbon aktual saat batch FINALIZED dibuka kembali (REOPENED).
     * Mengembalikan saldo loans, mencatat REOPEN_REVERSAL ke loan_ledger, melepaskan lock reservasi,
     * dan merekomputasi status angsuran dari entri ledger yang tidak dibatalkan.
     *
     * @return array<int, array<string, mixed>>
     */
    public function reverseAppliedBatchDeductions(int $batchId, int $revisionNo, int $userId, string $reason): array
    {
        if (!$this->db->inTransaction()) {
            throw new RuntimeException('reverseAppliedBatchDeductions wajib dijalankan dalam transaksi database.');
        }

        $stmtRes = $this->db->prepare(
            "SELECT lir.*, l.loan_number, li.installment_no
             FROM loan_installment_reservations lir
             INNER JOIN loans l ON l.id = lir.loan_id
             INNER JOIN loan_installments li ON li.id = lir.installment_id
             WHERE lir.batch_id = :batch_id
               AND lir.revision_no = :rev
               AND lir.status = 'APPLIED'
             ORDER BY lir.id DESC
             FOR UPDATE"
        );
        $stmtRes->execute([':batch_id' => $batchId, ':rev' => $revisionNo]);
        $appliedReservations = $stmtRes->fetchAll();

        $reversed = [];
        foreach ($appliedReservations as $res) {
            $resId = (int)$res['id'];
            $loanId = (int)$res['loan_id'];
            $instId = (int)$res['installment_id'];
            $payrollId = !empty($res['payroll_id']) ? (int)$res['payroll_id'] : null;
            $seq = (int)$res['reservation_seq'];
            $reverseAmount = DecimalHelper::normalize((string)$res['reserved_amount'], 2);

            $stmtLoan = $this->db->prepare('SELECT * FROM loans WHERE id = :id FOR UPDATE');
            $stmtLoan->execute([':id' => $loanId]);
            $loan = $stmtLoan->fetch();
            if (!$loan) {
                throw new RuntimeException('Data kasbon #' . $loanId . ' tidak ditemukan saat reversal.');
            }

            $stmtInst = $this->db->prepare('SELECT * FROM loan_installments WHERE id = :id FOR UPDATE');
            $stmtInst->execute([':id' => $instId]);
            $inst = $stmtInst->fetch();
            if (!$inst) {
                throw new RuntimeException('Data angsuran #' . $instId . ' tidak ditemukan saat reversal.');
            }

            $idemKey = 'p6_rev_b' . $batchId . '_r' . $revisionNo . '_l' . $loanId . '_i' . $instId . '_s' . $seq;
            $stmtDup = $this->db->prepare('SELECT id FROM loan_ledger WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idemKey]);
            if ($stmtDup->fetchColumn()) {
                continue;
            }

            // Hitung posisi payroll_deduction neto di jurnal sebelum reversal saat ini
            $stmtPayrollNetBefore = $this->db->prepare(
                "SELECT entry_type, signed_amount
                 FROM loan_ledger
                 WHERE installment_id = :inst_id
                   AND entry_type IN ('PAYROLL_DEDUCTION', 'REOPEN_REVERSAL')"
            );
            $stmtPayrollNetBefore->execute([':inst_id' => $instId]);
            $netPayrollBefore = '0.00';
            foreach ($stmtPayrollNetBefore->fetchAll() as $lRow) {
                if ((string)$lRow['entry_type'] === 'PAYROLL_DEDUCTION') {
                    $netPayrollBefore = DecimalHelper::add($netPayrollBefore, DecimalHelper::abs((string)$lRow['signed_amount'], 2), 2);
                } else {
                    $netPayrollBefore = DecimalHelper::sub($netPayrollBefore, DecimalHelper::abs((string)$lRow['signed_amount'], 2), 2);
                }
            }
            if (DecimalHelper::isNegative($netPayrollBefore, 2)) {
                $netPayrollBefore = '0.00';
            }

            // Sisa pembayaran manual (jika pernah ada) dipertahankan aman saat payroll_deduction dibatalkan
            $manualPaidPortion = DecimalHelper::max(
                '0.00',
                DecimalHelper::sub((string)$inst['paid_amount'], $netPayrollBefore, 2),
                2
            );

            $currentLoanBal = DecimalHelper::normalize((string)$loan['remaining_balance'], 2);
            $newLoanBal = DecimalHelper::add($currentLoanBal, $reverseAmount, 2);
            $newLoanStatus = DecimalHelper::isPositive($newLoanBal, 2) ? 'ACTIVE' : 'PAID_OFF';

            $this->db->prepare(
                "INSERT INTO loan_ledger (
                    loan_id, installment_id, payroll_id, batch_id, revision_no,
                    entry_type, signed_amount, balance_after, idempotency_key, notes, created_by
                ) VALUES (
                    :loan_id, :inst_id, :payroll_id, :batch_id, :rev,
                    'REOPEN_REVERSAL', :signed_amount, :balance_after, :idem, :notes, :uid
                )"
            )->execute([
                ':loan_id' => $loanId,
                ':inst_id' => $instId,
                ':payroll_id' => $payrollId,
                ':batch_id' => $batchId,
                ':rev' => $revisionNo,
                ':signed_amount' => $reverseAmount,
                ':balance_after' => $newLoanBal,
                ':idem' => $idemKey,
                ':notes' => 'Reversal potongan kasbon karena Reopen Batch #' . $batchId . ' Revisi ' . $revisionNo . ': ' . $reason,
                ':uid' => $userId,
            ]);

            $this->db->prepare(
                "UPDATE loan_installment_reservations
                 SET status = 'REVERSED',
                     active_lock_installment_id = NULL,
                     updated_by = :uid,
                     notes = CONCAT_WS(' | ', notes, :reason)
                 WHERE id = :id"
            )->execute([
                ':uid' => $userId,
                ':reason' => 'Dibatalkan saat Reopen: ' . $reason,
                ':id' => $resId,
            ]);

            // Rekomputasi state angsuran dari seluruh jurnal non-reversed (setelah entri reversal dicatat)
            $stmtActivePayroll = $this->db->prepare(
                "SELECT ll.payroll_id, ll.created_at, lir.reserved_amount
                 FROM loan_installment_reservations lir
                 LEFT JOIN loan_ledger ll
                   ON ll.batch_id = lir.batch_id
                  AND ll.revision_no = lir.revision_no
                  AND ll.installment_id = lir.installment_id
                  AND ll.entry_type = 'PAYROLL_DEDUCTION'
                 WHERE lir.installment_id = :inst_id
                   AND lir.status = 'APPLIED'
                 ORDER BY ll.id DESC"
            );
            $stmtActivePayroll->execute([':inst_id' => $instId]);
            $activePayrollRows = $stmtActivePayroll->fetchAll();

            $remainingPayrollPaid = '0.00';
            $lastPayrollId = null;
            $lastPaidAt = null;
            foreach ($activePayrollRows as $apRow) {
                $remainingPayrollPaid = DecimalHelper::add($remainingPayrollPaid, (string)$apRow['reserved_amount'], 2);
                if ($lastPayrollId === null && !empty($apRow['payroll_id'])) {
                    $lastPayrollId = (int)$apRow['payroll_id'];
                    $lastPaidAt = $apRow['created_at'];
                }
            }

            $recomputedPaid = DecimalHelper::min(
                (string)$inst['scheduled_amount'],
                DecimalHelper::add($manualPaidPortion, $remainingPayrollPaid, 2),
                2
            );
            if (DecimalHelper::compare($recomputedPaid, (string)$inst['scheduled_amount'], 2) >= 0) {
                $recomputedStatus = $activePayrollRows !== [] ? 'DEDUCTED' : 'PAID_MANUAL';
            } else {
                $recomputedStatus = 'SCHEDULED';
            }

            $this->db->prepare(
                'UPDATE loan_installments
                 SET paid_amount = :paid_amount,
                     status = :status,
                     last_payroll_id = :last_payroll_id,
                     paid_at = :paid_at
                 WHERE id = :id'
            )->execute([
                ':paid_amount' => $recomputedPaid,
                ':status' => $recomputedStatus,
                ':last_payroll_id' => $lastPayrollId,
                ':paid_at' => $lastPaidAt ?? (DecimalHelper::isPositive($manualPaidPortion) ? $inst['paid_at'] : null),
                ':id' => $instId,
            ]);

            $this->db->prepare(
                'UPDATE loans
                 SET remaining_balance = :balance,
                     status = :status,
                     updated_by = :uid
                 WHERE id = :id'
            )->execute([
                ':balance' => $newLoanBal,
                ':status' => $newLoanStatus,
                ':uid' => $userId,
                ':id' => $loanId,
            ]);

            $reversed[] = [
                'reservation_id' => $resId,
                'loan_id' => $loanId,
                'loan_number' => (string)$loan['loan_number'],
                'installment_id' => $instId,
                'installment_no' => (int)$inst['installment_no'],
                'reversed_amount' => $reverseAmount,
                'balance_after' => $newLoanBal,
                'installment_status_after' => $recomputedStatus,
            ];
        }

        return $reversed;
    }
}
