<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\AuditHelper;
use App\Helpers\DecimalHelper;
use App\Helpers\SecurityHelper;
use App\Models\PayrollBatchModel;
use PDO;
use RuntimeException;
use Throwable;

/**
 * PayrollPaymentService (Phase 6)
 *
 * Mengelola pencatatan transfer gaji manual terverifikasi dan reversal non-destruktif:
 * - Pembayaran per karyawan harus sesuai penuh payrolls.net_pay (tidak pernah mencampur SPD terpisah).
 * - Mengaitkan pembayaran pengganti setelah reversal ke transaksi lama via reference_payment_id.
 * - Mengubah status batch FINALIZED -> PAID saat seluruh karyawan payable terbayar penuh,
 *   dan memulihkan PAID -> FINALIZED saat terjadi reversal pembayaran.
 */
final class PayrollPaymentService
{
    private PDO $db;
    private PayrollBatchModel $batchModel;
    private PayrollBatchService $batchService;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->batchModel = new PayrollBatchModel();
        $this->batchService = new PayrollBatchService($this->db);
    }

    /**
     * @return array<string, mixed>
     */
    public function getTransferRecap(int $batchId, ?int $scopedDivisionId): array
    {
        $batch = $this->batchModel->findById($batchId);
        if (!$batch) {
            throw new RuntimeException('Batch payroll tidak ditemukan.');
        }
        if ($scopedDivisionId !== null && $scopedDivisionId !== (int)$batch['division_id']) {
            throw new RuntimeException('Akses lintas divisi ditolak.');
        }
        if (!in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true)) {
            throw new RuntimeException('Rekap transfer gaji hanya tersedia untuk batch berstatus FINALIZED atau PAID.');
        }

        $payrolls = $this->batchModel->listPayrollsForBatch($batchId, (int)$batch['current_revision_no']);
        $payments = $this->batchModel->listPaymentsForBatch($batchId);

        $activeBanksByEmp = $this->loadActiveBankAccountsByEmployee(array_map(
            static fn(array $r): int => (int)$r['employee_id'],
            $payrolls
        ));

        $totalTransferDue = '0.00';
        $totalGross = '0.00';
        $totalDeductions = '0.00';
        $totalPaid = '0.00';
        $totalRemaining = '0.00';
        $payableCount = 0;
        $paidCount = 0;
        $unpaidCount = 0;
        $zeroNetCount = 0;

        $rows = [];
        foreach ($payrolls as $pRow) {
            $empId = (int)$pRow['employee_id'];
            $netPay = DecimalHelper::normalize((string)$pRow['net_pay'], 2);
            $gross = DecimalHelper::normalize((string)$pRow['gross_income'], 2);
            $ded = DecimalHelper::normalize((string)$pRow['total_deductions'], 2);
            $bankSnap = json_decode((string)($pRow['bank_account_snapshot'] ?? 'null'), true);
            if (!is_array($bankSnap)) {
                $bankSnap = null;
            }

            $empBanks = $activeBanksByEmp[$empId] ?? [];
            $selectedBank = $bankSnap;
            if ($selectedBank === null && $empBanks !== []) {
                $b0 = $empBanks[0];
                $selectedBank = [
                    'bank_account_id' => (int)$b0['id'],
                    'bank_name' => (string)$b0['bank_name'],
                    'account_holder_name' => (string)$b0['account_holder_name'],
                    'account_number' => (string)$b0['account_number'],
                ];
            }

            $isPayable = DecimalHelper::isPositive($netPay, 2);
            $isPaid = ((string)$pRow['payment_status'] === 'PAID') && !empty($pRow['completed_payment_id']);

            $totalGross = DecimalHelper::add($totalGross, $gross, 2);
            $totalDeductions = DecimalHelper::add($totalDeductions, $ded, 2);

            if ($isPayable) {
                $payableCount++;
                $totalTransferDue = DecimalHelper::add($totalTransferDue, $netPay, 2);
                if ($isPaid) {
                    $paidCount++;
                    $totalPaid = DecimalHelper::add($totalPaid, $netPay, 2);
                } else {
                    $unpaidCount++;
                    $totalRemaining = DecimalHelper::add($totalRemaining, $netPay, 2);
                }
            } else {
                $zeroNetCount++;
            }

            $rows[] = array_merge($pRow, [
                'bank_snapshot_resolved' => $selectedBank,
                'active_banks' => $empBanks,
                'is_payable' => $isPayable,
                'is_paid_completed' => $isPaid,
            ]);
        }

        return [
            'batch' => $batch,
            'rows' => $rows,
            'payments' => $payments,
            'summary' => [
                'total_employees' => count($rows),
                'payable_count' => $payableCount,
                'paid_count' => $paidCount,
                'unpaid_count' => $unpaidCount,
                'zero_net_count' => $zeroNetCount,
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_transfer_due' => $totalTransferDue,
                'total_paid' => $totalPaid,
                'total_remaining' => $totalRemaining,
                'separate_spd_info_total' => DecimalHelper::normalize((string)$batch['total_separate_spd_info'], 2),
                'separate_spd_excluded_from_transfer' => true,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function recordPayrollPayment(
        int $batchId,
        int $payrollId,
        ?int $scopedDivisionId,
        array $input,
        int $userId
    ): array {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Centang konfirmasi transfer manual terverifikasi sebelum mencatat pembayaran gaji.');
        }

        $idem = trim((string)($input['idempotency_key'] ?? '')) ?: SecurityHelper::generateIdempotencyKey('pay_sal');

        $this->db->beginTransaction();
        try {
            $stmtDup = $this->db->prepare('SELECT id FROM payment_transactions WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $dupId = $stmtDup->fetchColumn();
            if ($dupId) {
                $this->db->commit();
                return ['payment_id' => (int)$dupId, 'idempotent_hit' => true];
            }

            $stmtBatch = $this->db->prepare('SELECT * FROM payroll_batches WHERE id = :id FOR UPDATE');
            $stmtBatch->execute([':id' => $batchId]);
            $batch = $stmtBatch->fetch();
            if (!$batch) {
                throw new RuntimeException('Batch payroll tidak ditemukan.');
            }
            $divisionId = (int)$batch['division_id'];
            if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }
            if (!in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true)) {
                throw new RuntimeException('Pembayaran gaji hanya dapat dicatat pada batch berstatus FINALIZED atau PAID.');
            }

            $stmtPayroll = $this->db->prepare('SELECT * FROM payrolls WHERE id = :id FOR UPDATE');
            $stmtPayroll->execute([':id' => $payrollId]);
            $payroll = $stmtPayroll->fetch();
            if (!$payroll || (int)$payroll['batch_id'] !== $batchId || (int)$payroll['is_current'] !== 1) {
                throw new RuntimeException('Baris gaji karyawan aktif pada batch ini tidak ditemukan.');
            }

            $netPay = DecimalHelper::normalize((string)$payroll['net_pay'], 2);
            if (!DecimalHelper::isPositive($netPay, 2)) {
                throw new RuntimeException('Nominal gaji bersih Rp 0 tidak memerlukan pencatatan transfer kas keluar.');
            }

            $stmtActivePay = $this->db->prepare(
                "SELECT id, payment_ref
                 FROM payment_transactions
                 WHERE payroll_id = :payroll_id
                   AND payment_type = 'PAYROLL_TRANSFER'
                   AND status = 'COMPLETED'
                 LIMIT 1
                 FOR UPDATE"
            );
            $stmtActivePay->execute([':payroll_id' => $payrollId]);
            $activePay = $stmtActivePay->fetch();
            if ($activePay) {
                throw new RuntimeException(
                    'Karyawan ini sudah memiliki transaksi transfer gaji COMPLETED (' . $activePay['payment_ref'] . ').'
                );
            }

            $bankAccountId = $this->resolveActiveBankAccountId(
                (int)$payroll['employee_id'],
                !empty($input['bank_account_id']) ? (int)$input['bank_account_id'] : null,
                (string)($payroll['bank_account_snapshot'] ?? '')
            );

            // Jika sebelumnya ada transfer yang direversal, tautkan via reference_payment_id
            $stmtPrevRev = $this->db->prepare(
                "SELECT id
                 FROM payment_transactions
                 WHERE payroll_id = :payroll_id
                   AND payment_type = 'PAYROLL_TRANSFER'
                   AND status = 'REVERSED'
                 ORDER BY id DESC
                 LIMIT 1"
            );
            $stmtPrevRev->execute([':payroll_id' => $payrollId]);
            $prevReversedId = $stmtPrevRev->fetchColumn();
            $referencePaymentId = $prevReversedId ? (int)$prevReversedId : null;

            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $paymentRef = SecurityHelper::sanitizeString((string)($input['payment_ref'] ?? ''), 80);
            if ($paymentRef === '') {
                $paymentRef = 'PAY-SAL-' . date('YmdHis') . '-' . $batchId . '-' . $payrollId;
            }
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 500);

            $stmtIns = $this->db->prepare(
                "INSERT INTO payment_transactions (
                    division_id, batch_id, batch_revision_no, payroll_id, bank_account_id,
                    payment_ref, idempotency_key, direction, is_reversal, payment_type,
                    amount, status, payment_date, manual_verified_flag, paid_by,
                    reference_payment_id, notes
                 ) VALUES (
                    :div_id, :batch_id, :rev, :payroll_id, :bank_id,
                    :pay_ref, :idem, 'OUTFLOW', 0, 'PAYROLL_TRANSFER',
                    :amount, 'COMPLETED', :pay_date, 1, :paid_by,
                    :ref_pay_id, :notes
                 )"
            );
            $stmtIns->execute([
                ':div_id' => $divisionId,
                ':batch_id' => $batchId,
                ':rev' => (int)$batch['current_revision_no'],
                ':payroll_id' => $payrollId,
                ':bank_id' => $bankAccountId,
                ':pay_ref' => $paymentRef,
                ':idem' => $idem,
                ':amount' => $netPay,
                ':pay_date' => $paymentDate,
                ':paid_by' => $userId,
                ':ref_pay_id' => $referencePaymentId,
                ':notes' => $notes !== '' ? $notes : ('Transfer gaji Batch #' . $batchId . ' (' . $batch['batch_code'] . ')'),
            ]);
            $paymentId = (int)$this->db->lastInsertId();

            $this->db->prepare("UPDATE payrolls SET payment_status = 'PAID' WHERE id = :id")
                ->execute([':id' => $payrollId]);

            $batchState = $this->syncBatchPaymentState(
                $batchId,
                $userId,
                'Pembayaran transfer gaji tercatat (' . $paymentRef . ')'
            );

            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_PAYMENT_RECORDED',
                'payment_transactions',
                $paymentId,
                null,
                [
                    'batch_id' => $batchId,
                    'payroll_id' => $payrollId,
                    'payment_ref' => $paymentRef,
                    'amount' => $netPay,
                    'reference_payment_id' => $referencePaymentId,
                    'batch_state' => $batchState,
                ],
                $userId,
                $divisionId
            );

            return [
                'payment_id' => $paymentId,
                'payment_ref' => $paymentRef,
                'amount' => $netPay,
                'reference_payment_id' => $referencePaymentId,
                'batch_state' => $batchState,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mencatat pembayaran sekaligus untuk seluruh karyawan payable yang belum PAID pada batch FINALIZED.
     *
     * @return array<string, mixed>
     */
    public function recordBatchBulkPayment(int $batchId, ?int $scopedDivisionId, array $input, int $userId): array
    {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Centang konfirmasi transfer massal terverifikasi terlebih dahulu.');
        }

        $this->db->beginTransaction();
        try {
            $stmtBatch = $this->db->prepare('SELECT * FROM payroll_batches WHERE id = :id FOR UPDATE');
            $stmtBatch->execute([':id' => $batchId]);
            $batch = $stmtBatch->fetch();
            if (!$batch) {
                throw new RuntimeException('Batch payroll tidak ditemukan.');
            }
            $divisionId = (int)$batch['division_id'];
            if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }
            if (!in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true)) {
                throw new RuntimeException('Pembayaran hanya tersedia untuk batch berstatus FINALIZED.');
            }

            $stmtTargets = $this->db->prepare(
                "SELECT p.*
                 FROM payrolls p
                 WHERE p.batch_id = :batch_id
                   AND p.is_current = 1
                   AND p.net_pay > 0
                   AND p.payment_status <> 'PAID'
                 ORDER BY p.id ASC
                 FOR UPDATE"
            );
            $stmtTargets->execute([':batch_id' => $batchId]);
            $targets = $stmtTargets->fetchAll();

            if ($targets === []) {
                throw new RuntimeException('Tidak ada baris gaji belum dibayar pada batch ini.');
            }

            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $baseRef = SecurityHelper::sanitizeString((string)($input['payment_ref_prefix'] ?? ''), 50);
            if ($baseRef === '') {
                $baseRef = 'PAY-BLK-' . date('YmdHis') . '-B' . $batchId;
            }
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 400);

            $recordedCount = 0;
            $recordedTotal = '0.00';

            foreach ($targets as $idx => $payroll) {
                $payrollId = (int)$payroll['id'];
                $netPay = DecimalHelper::normalize((string)$payroll['net_pay'], 2);

                $stmtActive = $this->db->prepare(
                    "SELECT id FROM payment_transactions WHERE payroll_id = :pid AND payment_type = 'PAYROLL_TRANSFER' AND status = 'COMPLETED' LIMIT 1"
                );
                $stmtActive->execute([':pid' => $payrollId]);
                if ($stmtActive->fetchColumn()) {
                    continue;
                }

                $bankAccountId = $this->resolveActiveBankAccountId(
                    (int)$payroll['employee_id'],
                    null,
                    (string)($payroll['bank_account_snapshot'] ?? '')
                );

                $stmtPrevRev = $this->db->prepare(
                    "SELECT id FROM payment_transactions WHERE payroll_id = :pid AND payment_type = 'PAYROLL_TRANSFER' AND status = 'REVERSED' ORDER BY id DESC LIMIT 1"
                );
                $stmtPrevRev->execute([':pid' => $payrollId]);
                $prevRevId = $stmtPrevRev->fetchColumn();

                $payRef = $baseRef . '-' . str_pad((string)($idx + 1), 3, '0', STR_PAD_LEFT);
                $idem = SecurityHelper::generateIdempotencyKey('blk_' . $payrollId);

                $this->db->prepare(
                    "INSERT INTO payment_transactions (
                        division_id, batch_id, batch_revision_no, payroll_id, bank_account_id,
                        payment_ref, idempotency_key, direction, is_reversal, payment_type,
                        amount, status, payment_date, manual_verified_flag, paid_by,
                        reference_payment_id, notes
                     ) VALUES (
                        :div_id, :batch_id, :rev, :payroll_id, :bank_id,
                        :pay_ref, :idem, 'OUTFLOW', 0, 'PAYROLL_TRANSFER',
                        :amount, 'COMPLETED', :pay_date, 1, :paid_by,
                        :ref_pay_id, :notes
                     )"
                )->execute([
                    ':div_id' => $divisionId,
                    ':batch_id' => $batchId,
                    ':rev' => (int)$batch['current_revision_no'],
                    ':payroll_id' => $payrollId,
                    ':bank_id' => $bankAccountId,
                    ':pay_ref' => $payRef,
                    ':idem' => $idem,
                    ':amount' => $netPay,
                    ':pay_date' => $paymentDate,
                    ':paid_by' => $userId,
                    ':ref_pay_id' => $prevRevId ? (int)$prevRevId : null,
                    ':notes' => $notes !== '' ? $notes : ('Pembayaran massal Batch ' . $batch['batch_code']),
                ]);

                $this->db->prepare("UPDATE payrolls SET payment_status = 'PAID' WHERE id = :id")
                    ->execute([':id' => $payrollId]);

                $recordedCount++;
                $recordedTotal = DecimalHelper::add($recordedTotal, $netPay, 2);
            }

            $batchState = $this->syncBatchPaymentState(
                $batchId,
                $userId,
                'Pembayaran transfer massal (' . $recordedCount . ' karyawan)'
            );

            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_BULK_PAYMENT_RECORDED',
                'payroll_batches',
                $batchId,
                null,
                ['recorded_count' => $recordedCount, 'recorded_total' => $recordedTotal, 'batch_state' => $batchState],
                $userId,
                $divisionId
            );

            return [
                'recorded_count' => $recordedCount,
                'recorded_total' => $recordedTotal,
                'batch_state' => $batchState,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reversal pembayaran gaji tanpa penghapusan fisik record.
     *
     * @return array<string, mixed>
     */
    public function reversePayrollPayment(int $paymentId, ?int $scopedDivisionId, string $reason, int $userId): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Alasan reversal pembayaran wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtOrig = $this->db->prepare('SELECT * FROM payment_transactions WHERE id = :id FOR UPDATE');
            $stmtOrig->execute([':id' => $paymentId]);
            $orig = $stmtOrig->fetch();
            if (!$orig) {
                throw new RuntimeException('Transaksi pembayaran tidak ditemukan.');
            }
            $divisionId = (int)$orig['division_id'];
            if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }
            if ((string)$orig['payment_type'] !== 'PAYROLL_TRANSFER') {
                throw new RuntimeException('Hanya transaksi bertipe PAYROLL_TRANSFER yang dapat direversal dari modul ini.');
            }
            if ((string)$orig['status'] !== 'COMPLETED') {
                throw new RuntimeException('Transaksi pembayaran ini sudah berstatus REVERSED.');
            }

            $batchId = (int)$orig['batch_id'];
            $payrollId = (int)$orig['payroll_id'];

            $this->db->prepare('SELECT id FROM payroll_batches WHERE id = :id FOR UPDATE')->execute([':id' => $batchId]);
            $this->db->prepare('SELECT id FROM payrolls WHERE id = :id FOR UPDATE')->execute([':id' => $payrollId]);

            $this->db->prepare(
                "UPDATE payment_transactions
                 SET status = 'REVERSED',
                     reversed_by = :uid,
                     reversed_at = NOW(),
                     reversal_reason = :reason
                 WHERE id = :id"
            )->execute([
                ':uid' => $userId,
                ':reason' => $reason,
                ':id' => $paymentId,
            ]);

            $reversalRef = 'REV-' . $orig['payment_ref'] . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $reversalIdem = 'rev_' . $orig['idempotency_key'] . '_' . $paymentId;

            $stmtInsRev = $this->db->prepare(
                "INSERT INTO payment_transactions (
                    division_id, batch_id, batch_revision_no, payroll_id, bank_account_id,
                    payment_ref, idempotency_key, direction, is_reversal, payment_type,
                    amount, status, payment_date, manual_verified_flag, paid_by,
                    reference_payment_id, notes
                 ) VALUES (
                    :div_id, :batch_id, :rev, :payroll_id, :bank_id,
                    :pay_ref, :idem, 'INFLOW', 1, 'PAYROLL_REVERSAL',
                    :amount, 'COMPLETED', NOW(), 1, :paid_by,
                    :ref_id, :notes
                 )"
            );
            $stmtInsRev->execute([
                ':div_id' => $divisionId,
                ':batch_id' => $batchId,
                ':rev' => $orig['batch_revision_no'],
                ':payroll_id' => $payrollId,
                ':bank_id' => $orig['bank_account_id'],
                ':pay_ref' => $reversalRef,
                ':idem' => $reversalIdem,
                ':amount' => (string)$orig['amount'],
                ':paid_by' => $userId,
                ':ref_id' => $paymentId,
                ':notes' => 'Reversal atas ' . $orig['payment_ref'] . ': ' . $reason,
            ]);
            $reversalId = (int)$this->db->lastInsertId();

            $this->db->prepare("UPDATE payrolls SET payment_status = 'REVERSED' WHERE id = :id")
                ->execute([':id' => $payrollId]);

            $batchState = $this->syncBatchPaymentState(
                $batchId,
                $userId,
                'Reversal transaksi ' . $orig['payment_ref'] . ': ' . $reason
            );

            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_PAYMENT_REVERSED',
                'payment_transactions',
                $paymentId,
                $orig,
                ['reversal_id' => $reversalId, 'reversal_ref' => $reversalRef, 'reason' => $reason, 'batch_state' => $batchState],
                $userId,
                $divisionId
            );

            return [
                'reversed_payment_id' => $paymentId,
                'reversal_transaction_id' => $reversalId,
                'reversal_ref' => $reversalRef,
                'batch_state' => $batchState,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return array<string, string>
     */
    private function syncBatchPaymentState(int $batchId, int $userId, string $historyNote): array
    {
        $stmtBatch = $this->db->prepare('SELECT * FROM payroll_batches WHERE id = :id LIMIT 1');
        $stmtBatch->execute([':id' => $batchId]);
        $batch = $stmtBatch->fetch();
        if (!$batch) {
            throw new RuntimeException('Batch payroll tidak ditemukan saat sinkronisasi status pembayaran.');
        }

        $stmtCounts = $this->db->prepare(
            "SELECT
                SUM(CASE WHEN net_pay > 0 THEN 1 ELSE 0 END) AS payable_count,
                SUM(CASE WHEN net_pay > 0 AND payment_status = 'PAID' THEN 1 ELSE 0 END) AS paid_count,
                SUM(CASE WHEN payment_status = 'REVERSED' THEN 1 ELSE 0 END) AS reversed_count
             FROM payrolls
             WHERE batch_id = :batch_id AND is_current = 1"
        );
        $stmtCounts->execute([':batch_id' => $batchId]);
        $counts = $stmtCounts->fetch() ?: [];

        $payableCount = (int)($counts['payable_count'] ?? 0);
        $paidCount = (int)($counts['paid_count'] ?? 0);
        $reversedCount = (int)($counts['reversed_count'] ?? 0);

        $oldBatchStatus = (string)$batch['status'];
        $revNo = (int)$batch['current_revision_no'];
        $totals = [
            'total_employees' => (int)$batch['total_employees'],
            'total_gross' => (string)$batch['total_gross'],
            'total_deductions' => (string)$batch['total_deductions'],
            'total_net_pay' => (string)$batch['total_net_pay'],
        ];

        if ($payableCount > 0 && $paidCount === $payableCount) {
            $newPayStatus = 'PAID';
            $newBatchStatus = 'PAID';
            $this->db->prepare(
                "UPDATE payroll_batches
                 SET payment_status = 'PAID',
                     status = 'PAID',
                     paid_by = COALESCE(paid_by, :uid),
                     paid_at = COALESCE(paid_at, NOW()),
                     updated_by = :uid2
                 WHERE id = :id"
            )->execute([':uid' => $userId, ':uid2' => $userId, ':id' => $batchId]);

            if ($oldBatchStatus !== 'PAID') {
                $this->batchService->recordStatusHistory($batchId, $revNo, $oldBatchStatus, 'PAID', $userId, $historyNote, $totals);
            }
        } else {
            $newPayStatus = $paidCount > 0 ? 'PARTIAL' : ($reversedCount > 0 ? 'REVERSED' : 'UNPAID');
            $newBatchStatus = $oldBatchStatus === 'PAID' ? 'FINALIZED' : $oldBatchStatus;

            $this->db->prepare(
                'UPDATE payroll_batches
                 SET payment_status = :pay_status,
                     status = :batch_status,
                     paid_by = CASE WHEN :batch_status2 = \'FINALIZED\' THEN NULL ELSE paid_by END,
                     paid_at = CASE WHEN :batch_status3 = \'FINALIZED\' THEN NULL ELSE paid_at END,
                     updated_by = :uid
                 WHERE id = :id'
            )->execute([
                ':pay_status' => $newPayStatus,
                ':batch_status' => $newBatchStatus,
                ':batch_status2' => $newBatchStatus,
                ':batch_status3' => $newBatchStatus,
                ':uid' => $userId,
                ':id' => $batchId,
            ]);

            if ($oldBatchStatus === 'PAID' && $newBatchStatus === 'FINALIZED') {
                $this->batchService->recordStatusHistory($batchId, $revNo, 'PAID', 'FINALIZED', $userId, $historyNote, $totals);
            }
        }

        return [
            'batch_status' => $newBatchStatus,
            'payment_status' => $newPayStatus,
        ];
    }

    private function resolveActiveBankAccountId(int $employeeId, ?int $requestedBankId, string $snapshotJson): int
    {
        if ($requestedBankId !== null) {
            $stmt = $this->db->prepare(
                'SELECT id FROM bank_accounts WHERE id = :id AND employee_id = :emp_id AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':id' => $requestedBankId, ':emp_id' => $employeeId]);
            $validId = $stmt->fetchColumn();
            if ($validId) {
                return (int)$validId;
            }
            throw new RuntimeException('Rekening bank tujuan yang dipilih tidak aktif atau bukan milik karyawan tersebut.');
        }

        $snap = json_decode($snapshotJson, true);
        if (is_array($snap) && !empty($snap['bank_account_id'])) {
            $stmt = $this->db->prepare(
                'SELECT id FROM bank_accounts WHERE id = :id AND employee_id = :emp_id AND is_active = 1 LIMIT 1'
            );
            $stmt->execute([':id' => (int)$snap['bank_account_id'], ':emp_id' => $employeeId]);
            $snapValid = $stmt->fetchColumn();
            if ($snapValid) {
                return (int)$snapValid;
            }
        }

        $stmtPrim = $this->db->prepare(
            'SELECT id FROM bank_accounts WHERE employee_id = :emp_id AND is_active = 1 ORDER BY is_primary DESC, id ASC LIMIT 1'
        );
        $stmtPrim->execute([':emp_id' => $employeeId]);
        $primId = $stmtPrim->fetchColumn();
        if (!$primId) {
            throw new RuntimeException('Karyawan ID #' . $employeeId . ' belum memiliki rekening bank aktif untuk menerima transfer gaji.');
        }
        return (int)$primId;
    }

    /**
     * @return array<int, array<int, array<string, mixed>>>
     */
    private function loadActiveBankAccountsByEmployee(array $employeeIds): array
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $employeeIds))));
        if ($cleanIds === []) {
            return [];
        }
        $ph = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT *
             FROM bank_accounts
             WHERE employee_id IN ({$ph}) AND is_active = 1
             ORDER BY is_primary DESC, id ASC"
        );
        $stmt->execute($cleanIds);

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int)$row['employee_id']][] = $row;
        }
        return $map;
    }

    private function normalizeDateTime(string $value): string
    {
        $ts = strtotime($value);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }
}
