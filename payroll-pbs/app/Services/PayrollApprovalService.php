<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\AuditHelper;
use App\Helpers\DecimalHelper;
use App\Models\PayrollBatchModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use PDO;
use RuntimeException;
use Throwable;

/**
 * PayrollApprovalService (Phase 6)
 *
 * Mengatur workflow persetujuan berjenjang batch payroll:
 * - submitBatch: Admin Divisi / Direktur (DRAFT -> SUBMITTED)
 * - requestRevision: Khusus DIREKTUR (SUBMITTED/APPROVED -> REVISION_REQUIRED)
 * - approveBatch: Khusus DIREKTUR (SUBMITTED -> APPROVED)
 * - finalizeBatch: Khusus DIREKTUR (APPROVED -> FINALIZED) + hard gates & eksekusi kasbon atomik
 * - reopenBatch: Khusus DIREKTUR (FINALIZED -> REOPENED) + reversal kasbon atomik & blokir jika ada transfer COMPLETED
 */
final class PayrollApprovalService
{
    private PDO $db;
    private PayrollBatchModel $batchModel;
    private PayrollPeriodModel $periodModel;
    private PolicyModel $policyModel;
    private PayrollBatchService $batchService;
    private LoanDeductionService $loanService;
    private PayrollSnapshotService $snapshotService;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->batchModel = new PayrollBatchModel();
        $this->periodModel = new PayrollPeriodModel();
        $this->policyModel = new PolicyModel();
        $this->batchService = new PayrollBatchService($this->db);
        $this->loanService = new LoanDeductionService($this->db);
        $this->snapshotService = new PayrollSnapshotService($this->db);
    }

    public function submitBatch(int $batchId, ?int $scopedDivisionId, int $userId, string $notes = ''): array
    {
        $this->db->beginTransaction();
        try {
            $batch = $this->lockBatch($batchId);
            $divisionId = (int)$batch['division_id'];
            if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }
            if ((string)$batch['status'] !== 'DRAFT') {
                throw new RuntimeException('Hanya batch berstatus DRAFT yang dapat diajukan ke Direktur.');
            }
            if ((int)$batch['total_employees'] <= 0) {
                throw new RuntimeException('Batch payroll kosong (0 karyawan). Kalkulasi ulang terlebih dahulu sebelum mengajukan.');
            }

            $revNo = (int)$batch['current_revision_no'];
            $this->batchService->applyOperationalLocks($batchId, $revNo, false);

            $this->db->prepare(
                "UPDATE payroll_batches
                 SET status = 'SUBMITTED',
                     submitted_by = :uid,
                     submitted_at = NOW(),
                     updated_by = :uid2
                 WHERE id = :id"
            )->execute([':uid' => $userId, ':uid2' => $userId, ':id' => $batchId]);

            $this->batchService->recordStatusHistory(
                $batchId,
                $revNo,
                'DRAFT',
                'SUBMITTED',
                $userId,
                $notes !== '' ? $notes : 'Batch payroll diajukan untuk review & persetujuan Direktur',
                $this->extractBatchTotals($batch)
            );

            $updated = $this->batchModel->findById($batchId) ?? $batch;
            $this->db->commit();

            AuditHelper::log('PAYROLL_BATCH_SUBMITTED', 'payroll_batches', $batchId, $batch, $updated, $userId, $divisionId);
            return $updated;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function requestRevision(int $batchId, int $userId, string $role, string $reason): array
    {
        if (strtoupper($role) !== 'DIREKTUR') {
            throw new RuntimeException('Hanya DIREKTUR yang berwenang meminta revisi batch payroll.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Alasan permintaan revisi wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $batch = $this->lockBatch($batchId);
            $fromStatus = (string)$batch['status'];
            if (!in_array($fromStatus, ['SUBMITTED', 'APPROVED'], true)) {
                throw new RuntimeException('Permintaan revisi hanya diizinkan pada batch berstatus SUBMITTED atau APPROVED.');
            }

            $revNo = (int)$batch['current_revision_no'];
            $this->batchService->releaseOperationalLocks($batchId, false);
            $this->loanService->releaseDraftReservations($batchId, $revNo, $userId, 'Dilepas karena diminta revisi Direktur: ' . $reason);

            $this->db->prepare(
                "UPDATE payroll_batches
                 SET status = 'REVISION_REQUIRED',
                     revision_note = :reason,
                     updated_by = :uid
                 WHERE id = :id"
            )->execute([':reason' => $reason, ':uid' => $userId, ':id' => $batchId]);

            $this->batchService->recordStatusHistory(
                $batchId,
                $revNo,
                $fromStatus,
                'REVISION_REQUIRED',
                $userId,
                $reason,
                $this->extractBatchTotals($batch)
            );

            $updated = $this->batchModel->findById($batchId) ?? $batch;
            $this->db->commit();

            AuditHelper::log('PAYROLL_BATCH_REVISION_REQUIRED', 'payroll_batches', $batchId, $batch, $updated, $userId, (int)$batch['division_id']);
            return $updated;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function approveBatch(int $batchId, int $userId, string $role, string $notes = ''): array
    {
        if (strtoupper($role) !== 'DIREKTUR') {
            throw new RuntimeException('Hanya DIREKTUR yang berwenang menyetujui batch payroll.');
        }

        $this->db->beginTransaction();
        try {
            $batch = $this->lockBatch($batchId);
            if ((string)$batch['status'] !== 'SUBMITTED') {
                throw new RuntimeException('Hanya batch berstatus SUBMITTED yang dapat disetujui.');
            }

            $revNo = (int)$batch['current_revision_no'];
            $this->db->prepare(
                "UPDATE payroll_batches
                 SET status = 'APPROVED',
                     approved_by = :uid,
                     approved_at = NOW(),
                     updated_by = :uid2
                 WHERE id = :id"
            )->execute([':uid' => $userId, ':uid2' => $userId, ':id' => $batchId]);

            $this->batchService->recordStatusHistory(
                $batchId,
                $revNo,
                'SUBMITTED',
                'APPROVED',
                $userId,
                $notes !== '' ? $notes : 'Batch payroll disetujui Direktur (siap finalisasi)',
                $this->extractBatchTotals($batch)
            );

            $updated = $this->batchModel->findById($batchId) ?? $batch;
            $this->db->commit();

            AuditHelper::log('PAYROLL_BATCH_APPROVED', 'payroll_batches', $batchId, $batch, $updated, $userId, (int)$batch['division_id']);
            return $updated;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Evaluasi kesiapan finalisasi batch tanpa memodifikasi database (untuk tampilan UI).
     *
     * @return array{can_finalize: bool, blockers: array<int, string>}
     */
    public function evaluateFinalizeReadiness(array $batch): array
    {
        $blockers = [];
        if ((string)$batch['status'] !== 'APPROVED') {
            $blockers[] = 'Batch harus berstatus APPROVED sebelum dapat difinalisasi.';
        }
        if ((int)$batch['total_employees'] <= 0) {
            $blockers[] = 'Batch tidak memiliki karyawan untuk difinalisasi.';
        }

        $period = $this->periodModel->findById((int)$batch['payroll_period_id']);
        if (!$period) {
            $blockers[] = 'Periode kerja tidak ditemukan.';
        } else {
            if ((string)$period['status'] !== 'CLOSED') {
                $blockers[] = 'Periode kerja (' . $period['period_label'] . ') harus berstatus CLOSED sebelum finalisasi gaji.';
            }
            $closure = $this->periodModel->evaluateClosureReadiness((int)$period['id']);
            if (!$closure['can_close']) {
                foreach ($closure['blockers'] as $b) {
                    $blockers[] = 'Operasional periode belum tuntas: ' . $b;
                }
            }
        }

        $policySnap = json_decode((string)($batch['policy_snapshot'] ?? '{}'), true);
        if (!is_array($policySnap)) {
            $policySnap = [];
        }
        $livePolicy = $this->policyModel->findById((int)$batch['policy_id']) ?? [];

        $pphEnabled = !empty($policySnap['pph21_enabled']) || !empty($livePolicy['pph21_enabled']);
        if ($pphEnabled) {
            $snapValid = empty($policySnap['pph21_needs_validation']) && !empty($policySnap['pph21_validated_by']);
            $liveValid = empty($livePolicy['pph21_needs_validation']) && !empty($livePolicy['pph21_validated_by']);
            $method = strtoupper((string)($policySnap['pph21_method'] ?? 'NONE'));
            if ($method === 'NONE' || !$snapValid || !$liveValid) {
                $blockers[] = 'Kebijakan PPh 21 aktif belum tervalidasi pada master kebijakan atau snapshot batch (validasikan kebijakan lalu kalkulasi ulang jika perlu).';
            }
        }

        $payrolls = $this->batchModel->listPayrollsForBatch((int)$batch['id'], (int)$batch['current_revision_no']);
        foreach ($payrolls as $pRow) {
            if (DecimalHelper::isNegative((string)$pRow['net_pay'], 2)) {
                $blockers[] = 'Gaji bersih karyawan ' . $pRow['full_name'] . ' (' . $pRow['nik'] . ') bernilai negatif (' . DecimalHelper::formatRupiah((string)$pRow['net_pay']) . ').';
            }
            $meta = json_decode((string)($pRow['calculation_meta'] ?? '{}'), true);
            if (is_array($meta) && ($meta['work_minutes_source'] ?? '') === 'POLICY_VALIDATED' && !empty($policySnap['late_work_minutes_monthly']) && empty($policySnap['late_minutes_validated'])) {
                $blockers[] = 'Menit kerja bulanan kebijakan digunakan tetapi belum ditandai tervalidasi.';
                break;
            }
        }

        return [
            'can_finalize' => $blockers === [],
            'blockers' => array_values(array_unique($blockers)),
        ];
    }

    public function finalizeBatch(int $batchId, int $userId, string $role, string $notes = ''): array
    {
        if (strtoupper($role) !== 'DIREKTUR') {
            throw new RuntimeException('Hanya DIREKTUR yang berwenang memfinalisasi batch payroll.');
        }

        $this->db->beginTransaction();
        try {
            $batch = $this->lockBatch($batchId);
            $readiness = $this->evaluateFinalizeReadiness($batch);
            if (!$readiness['can_finalize']) {
                throw new RuntimeException('Finalisasi batch ditolak: ' . implode(' ', $readiness['blockers']));
            }

            $revNo = (int)$batch['current_revision_no'];
            $period = $this->periodModel->findById((int)$batch['payroll_period_id']);
            if (!$period) {
                throw new RuntimeException('Periode kerja tidak ditemukan.');
            }

            // 1. Eksekusi potongan kasbon aktual secara atomik
            $appliedLoans = $this->loanService->applyReservationsOnFinalize($batchId, $revNo, $userId);

            // 2. Kunci permanen data operasional & tandai SPD PAYROLL masuk payroll
            $this->batchService->applyOperationalLocks($batchId, $revNo, true);

            // 3. Kumpulkan data karyawan + items + SPD terpisah untuk snapshot final immutable
            $payrolls = $this->batchModel->listPayrollsForBatch($batchId, $revNo);
            $payrollsWithItems = [];
            foreach ($payrolls as $pRow) {
                $payrollId = (int)$pRow['id'];
                $payrollsWithItems[] = [
                    'payroll' => $pRow,
                    'items' => $this->batchModel->listItemsForPayroll($payrollId, $revNo),
                    'separate_spd' => $this->batchModel->listSeparateSpdForPeriodEmployee((int)$period['id'], (int)$pRow['employee_id']),
                ];
            }

            $snapshotResult = $this->snapshotService->createFinalSnapshots(
                $batch,
                $period,
                $payrollsWithItems,
                $appliedLoans,
                $userId
            );

            // 4. Finalisasi status batch
            $this->db->prepare(
                "UPDATE payroll_batches
                 SET status = 'FINALIZED',
                     finalized_by = :uid,
                     finalized_at = NOW(),
                     locked_by = :uid2,
                     locked_at = NOW(),
                     updated_by = :uid3
                 WHERE id = :id"
            )->execute([
                ':uid' => $userId,
                ':uid2' => $userId,
                ':uid3' => $userId,
                ':id' => $batchId,
            ]);

            $this->batchService->recordStatusHistory(
                $batchId,
                $revNo,
                'APPROVED',
                'FINALIZED',
                $userId,
                $notes !== '' ? $notes : 'Finalisasi batch payroll, pencatatan saldo kasbon, dan pembuatan snapshot resmi',
                $this->extractBatchTotals($batch),
                $snapshotResult['batch_snapshot_hash']
            );

            $updated = $this->batchModel->findById($batchId) ?? $batch;
            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_BATCH_FINALIZED',
                'payroll_batches',
                $batchId,
                $batch,
                ['batch' => $updated, 'snapshot_hash' => $snapshotResult['batch_snapshot_hash'], 'applied_loans' => $appliedLoans],
                $userId,
                (int)$batch['division_id']
            );

            return [
                'batch' => $updated,
                'snapshot_hash' => $snapshotResult['batch_snapshot_hash'],
                'applied_loans' => $appliedLoans,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function reopenBatch(int $batchId, int $userId, string $role, string $reason): array
    {
        if (strtoupper($role) !== 'DIREKTUR') {
            throw new RuntimeException('Hanya DIREKTUR yang berwenang membuka kembali (Reopen) batch yang sudah difinalisasi.');
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Alasan pembukaan kembali (Reopen) batch wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $batch = $this->lockBatch($batchId);
            if ((string)$batch['status'] !== 'FINALIZED') {
                throw new RuntimeException(
                    'Hanya batch berstatus FINALIZED tanpa transfer selesai yang dapat dibuka kembali (status saat ini: ' . $batch['status'] . ').'
                );
            }

            $stmtPaid = $this->db->prepare(
                "SELECT COUNT(*)
                 FROM payment_transactions
                 WHERE batch_id = :batch_id
                   AND payment_type = 'PAYROLL_TRANSFER'
                   AND status = 'COMPLETED'"
            );
            $stmtPaid->execute([':batch_id' => $batchId]);
            if ((int)$stmtPaid->fetchColumn() > 0) {
                throw new RuntimeException('Reopen ditolak karena masih terdapat transaksi transfer gaji COMPLETED pada batch ini. Lakukan reversal pembayaran terlebih dahulu.');
            }

            $revNo = (int)$batch['current_revision_no'];

            // 1. Balikkan potongan kasbon aktual secara atomik & rekomputasi jadwal angsuran
            $reversedLoans = $this->loanService->reverseAppliedBatchDeductions($batchId, $revNo, $userId, $reason);

            // 2. Lepaskan lock batch pada data operasional & pulihkan status SPD INCLUDED_IN_PAYROLL
            $this->batchService->releaseOperationalLocks($batchId, true);

            // 3. Perbarui status batch ke REOPENED
            $this->db->prepare(
                "UPDATE payroll_batches
                 SET status = 'REOPENED',
                     reopened_by = :uid,
                     reopened_at = NOW(),
                     reopen_reason = :reason,
                     locked_at = NULL,
                     locked_by = NULL,
                     updated_by = :uid2
                 WHERE id = :id"
            )->execute([
                ':uid' => $userId,
                ':reason' => $reason,
                ':uid2' => $userId,
                ':id' => $batchId,
            ]);

            $this->batchService->recordStatusHistory(
                $batchId,
                $revNo,
                'FINALIZED',
                'REOPENED',
                $userId,
                $reason,
                $this->extractBatchTotals($batch)
            );

            $updated = $this->batchModel->findById($batchId) ?? $batch;
            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_BATCH_REOPENED',
                'payroll_batches',
                $batchId,
                $batch,
                ['batch' => $updated, 'reversed_loans' => $reversedLoans],
                $userId,
                (int)$batch['division_id']
            );

            return [
                'batch' => $updated,
                'reversed_loans' => $reversedLoans,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function lockBatch(int $batchId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM payroll_batches WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $batchId]);
        $batch = $stmt->fetch();
        if (!$batch) {
            throw new RuntimeException('Batch payroll tidak ditemukan.');
        }
        return $batch;
    }

    /**
     * @return array<string, mixed>
     */
    private function extractBatchTotals(array $batch): array
    {
        return [
            'total_employees' => (int)$batch['total_employees'],
            'total_gross' => (string)$batch['total_gross'],
            'total_deductions' => (string)$batch['total_deductions'],
            'total_net_pay' => (string)$batch['total_net_pay'],
        ];
    }
}
