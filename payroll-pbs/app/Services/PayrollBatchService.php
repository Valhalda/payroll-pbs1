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
 * PayrollBatchService (Phase 6)
 *
 * Mengelola siklus pembuatan DRAFT batch payroll, kalkulasi ulang berbasis revisi,
 * dan penguncian / pelepasan lock data operasional (locked_by_batch_id / locked_by_payroll_id)
 * tanpa menyentuh mekanisme is_locked milik Phase 5.
 */
final class PayrollBatchService
{
    private PDO $db;
    private PayrollBatchModel $batchModel;
    private PayrollPeriodModel $periodModel;
    private PolicyModel $policyModel;
    private PayrollCalculationService $calcService;
    private LoanDeductionService $loanService;
    private PayrollSnapshotService $snapshotService;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->batchModel = new PayrollBatchModel();
        $this->periodModel = new PayrollPeriodModel();
        $this->policyModel = new PolicyModel();
        $this->loanService = new LoanDeductionService($this->db);
        $this->calcService = new PayrollCalculationService($this->db, $this->loanService);
        $this->snapshotService = new PayrollSnapshotService($this->db);
    }

    public function createDraftBatch(int $periodId, ?int $scopedDivisionId, int $userId, string $note = ''): int
    {
        if (!PolicyModel::hasPhase6Schema()) {
            throw new RuntimeException('Skema database Phase 6 belum dimigrasi. Impor file database/migrations/2026_12_phase6_payroll.sql terlebih dahulu.');
        }

        $period = $this->periodModel->findById($periodId);
        if (!$period) {
            throw new RuntimeException('Periode kerja tidak ditemukan.');
        }

        $divisionId = (int)$period['division_id'];
        if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
            throw new RuntimeException('Akses lintas divisi ditolak.');
        }

        $existing = $this->batchModel->findByPeriodAndDivision($periodId, $divisionId);
        if ($existing) {
            throw new RuntimeException(
                'Batch payroll untuk divisi ' . $period['division_name'] . ' periode ' . $period['period_label']
                . ' sudah ada (Batch #' . $existing['id'] . ', Status: ' . $existing['status'] . ').'
            );
        }

        $policy = $this->policyModel->getActivePolicy($divisionId);
        if (!$policy) {
            throw new RuntimeException('Kebijakan payroll aktif untuk divisi ini tidak ditemukan.');
        }

        $policyJson = json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($policyJson === false) {
            throw new RuntimeException('Gagal menyimpan snapshot kebijakan payroll.');
        }

        $this->db->beginTransaction();
        try {
            $divCode = strtoupper((string)($period['division_code'] ?? ('DIV' . $divisionId)));
            $ym = sprintf('%04d%02d', (int)$period['period_year'], (int)$period['period_month']);
            $tempCode = 'PAY-' . $divCode . '-' . $ym . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

            $stmtIns = $this->db->prepare(
                "INSERT INTO payroll_batches (
                    batch_code, payroll_period_id, division_id, policy_id, policy_snapshot,
                    current_revision_no, status, payment_status, revision_note, created_by
                 ) VALUES (
                    :batch_code, :pid, :div_id, :pol_id, :pol_snap,
                    1, 'DRAFT', 'UNPAID', :note, :uid
                 )"
            );
            $stmtIns->execute([
                ':batch_code' => $tempCode,
                ':pid' => $periodId,
                ':div_id' => $divisionId,
                ':pol_id' => (int)$policy['id'],
                ':pol_snap' => $policyJson,
                ':note' => $note !== '' ? $note : null,
                ':uid' => $userId,
            ]);
            $batchId = (int)$this->db->lastInsertId();

            $finalCode = 'PAY-' . $divCode . '-' . $ym . '-' . str_pad((string)$batchId, 4, '0', STR_PAD_LEFT);
            $this->db->prepare('UPDATE payroll_batches SET batch_code = :code WHERE id = :id')
                ->execute([':code' => $finalCode, ':id' => $batchId]);

            $summary = $this->populateRevisionPayrolls($batchId, 1, $period, $policy, $userId);

            $calcSnap = $this->snapshotService->createCalculationSnapshot(
                $batchId,
                1,
                $divisionId,
                [
                    'batch_code' => $finalCode,
                    'period_id' => $periodId,
                    'revision_no' => 1,
                    'summary' => $summary,
                    'policy_id' => (int)$policy['id'],
                ],
                $userId
            );

            $this->recordStatusHistory(
                $batchId,
                1,
                null,
                'DRAFT',
                $userId,
                $note !== '' ? $note : 'Pembuatan DRAFT batch payroll awal (Revisi 1)',
                $summary,
                $calcSnap['snapshot_hash']
            );

            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_BATCH_CREATED',
                'payroll_batches',
                $batchId,
                null,
                ['batch_code' => $finalCode, 'period_id' => $periodId, 'summary' => $summary],
                $userId,
                $divisionId
            );

            return $batchId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Menghitung ulang seluruh gaji karyawan pada revisi baru (current_revision_no + 1).
     * Diizinkan ketika batch berstatus DRAFT, REVISION_REQUIRED, atau REOPENED.
     *
     * @return array<string, mixed>
     */
    public function recalculateBatch(int $batchId, ?int $scopedDivisionId, int $userId, string $note = ''): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM payroll_batches WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $batchId]);
            $batch = $stmtLock->fetch();
            if (!$batch) {
                throw new RuntimeException('Batch payroll tidak ditemukan.');
            }

            $divisionId = (int)$batch['division_id'];
            if ($scopedDivisionId !== null && $scopedDivisionId !== $divisionId) {
                throw new RuntimeException('Akses lintas divisi ditolak.');
            }

            $fromStatus = (string)$batch['status'];
            if (!in_array($fromStatus, ['DRAFT', 'REVISION_REQUIRED', 'REOPENED'], true)) {
                throw new RuntimeException(
                    'Kalkulasi ulang hanya diizinkan pada batch berstatus DRAFT, REVISION_REQUIRED, atau REOPENED (status saat ini: ' . $fromStatus . ').'
                );
            }

            $period = $this->periodModel->findById((int)$batch['payroll_period_id']);
            if (!$period) {
                throw new RuntimeException('Periode kerja batch tidak ditemukan.');
            }

            $policy = $this->policyModel->getActivePolicy($divisionId);
            if (!$policy) {
                throw new RuntimeException('Kebijakan payroll aktif divisi tidak ditemukan.');
            }
            $policyJson = json_encode($policy, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($policyJson === false) {
                throw new RuntimeException('Gagal mengodekan snapshot kebijakan payroll.');
            }

            $oldRev = (int)$batch['current_revision_no'];
            $newRev = $oldRev + 1;

            // Lepaskan reservasi DRAFT revisi sebelumnya agar tidak bentrok dengan revisi baru
            $this->loanService->releaseDraftReservations(
                $batchId,
                $oldRev,
                $userId,
                'Dilepas sebelum kalkulasi ulang ke Revisi ' . $newRev
            );

            // Lepaskan lock operasional jika ada sisa dari status sebelumnya
            $this->releaseOperationalLocks($batchId, false);

            // Nonaktifkan flag is_current pada baris payroll revisi lama (riwayat tetap dipertahankan utuh)
            $this->db->prepare('UPDATE payrolls SET is_current = 0 WHERE batch_id = :batch_id')
                ->execute([':batch_id' => $batchId]);

            $this->db->prepare(
                "UPDATE payroll_batches
                 SET policy_id = :pol_id,
                     policy_snapshot = :pol_snap,
                     current_revision_no = :new_rev,
                     status = 'DRAFT',
                     revision_note = COALESCE(:rev_note, revision_note),
                     updated_by = :uid
                 WHERE id = :id"
            )->execute([
                ':pol_id' => (int)$policy['id'],
                ':pol_snap' => $policyJson,
                ':new_rev' => $newRev,
                ':rev_note' => $note !== '' ? $note : null,
                ':uid' => $userId,
                ':id' => $batchId,
            ]);

            $summary = $this->populateRevisionPayrolls($batchId, $newRev, $period, $policy, $userId);

            $calcSnap = $this->snapshotService->createCalculationSnapshot(
                $batchId,
                $newRev,
                $divisionId,
                [
                    'batch_code' => (string)$batch['batch_code'],
                    'period_id' => (int)$period['id'],
                    'revision_no' => $newRev,
                    'previous_status' => $fromStatus,
                    'summary' => $summary,
                    'policy_id' => (int)$policy['id'],
                ],
                $userId
            );

            $this->recordStatusHistory(
                $batchId,
                $newRev,
                $fromStatus,
                'DRAFT',
                $userId,
                $note !== '' ? $note : 'Kalkulasi ulang payroll (Revisi ' . $newRev . ')',
                $summary,
                $calcSnap['snapshot_hash']
            );

            $this->db->commit();

            AuditHelper::log(
                'PAYROLL_BATCH_RECALCULATED',
                'payroll_batches',
                $batchId,
                ['revision_no' => $oldRev, 'status' => $fromStatus],
                ['revision_no' => $newRev, 'status' => 'DRAFT', 'summary' => $summary],
                $userId,
                $divisionId
            );

            return [
                'batch_id' => $batchId,
                'revision_no' => $newRev,
                'summary' => $summary,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Mengunci record operasional yang terpakai pada revisi aktif batch menggunakan
     * locked_by_batch_id, locked_by_payroll_id, dan locked_revision_no (TIDAK menyentuh is_locked).
     */
    public function applyOperationalLocks(int $batchId, int $revisionNo, bool $markSpdIncludedInPayroll = false): void
    {
        $stmtPayrolls = $this->db->prepare(
            'SELECT id, calculation_meta
             FROM payrolls
             WHERE batch_id = :batch_id AND revision_no = :rev AND is_current = 1'
        );
        $stmtPayrolls->execute([':batch_id' => $batchId, ':rev' => $revisionNo]);

        foreach ($stmtPayrolls->fetchAll() as $pRow) {
            $payrollId = (int)$pRow['id'];
            $meta = json_decode((string)($pRow['calculation_meta'] ?? '{}'), true);
            $targets = is_array($meta['lock_targets'] ?? null) ? $meta['lock_targets'] : [];

            $this->lockTableIds('overtime_records', $targets['overtime_ids'] ?? [], $batchId, $payrollId, $revisionNo);
            $this->lockTableIds('late_records', $targets['late_ids'] ?? [], $batchId, $payrollId, $revisionNo);
            $this->lockTableIds('absence_records', $targets['absence_ids'] ?? [], $batchId, $payrollId, $revisionNo);
            $this->lockTableIds('spd_transactions', $targets['spd_ids'] ?? [], $batchId, $payrollId, $revisionNo);
            $this->lockTableIds('spd_settlements', $targets['spd_settlement_ids'] ?? [], $batchId, $payrollId, $revisionNo);

            if ($markSpdIncludedInPayroll) {
                $spdIds = array_values(array_filter(array_map('intval', $targets['spd_ids'] ?? [])));
                if ($spdIds !== []) {
                    $ph = implode(',', array_fill(0, count($spdIds), '?'));
                    $stmtSpd = $this->db->prepare(
                        "UPDATE spd_transactions
                         SET status = 'INCLUDED_IN_PAYROLL'
                         WHERE id IN ({$ph})
                           AND locked_by_batch_id = ?
                           AND status IN ('APPROVED', 'DISBURSED', 'SETTLED', 'INCLUDED_IN_PAYROLL')"
                    );
                    $stmtSpd->execute(array_merge($spdIds, [$batchId]));
                }

                $settleIds = array_values(array_filter(array_map('intval', $targets['spd_settlement_ids'] ?? [])));
                if ($settleIds !== []) {
                    $ph = implode(',', array_fill(0, count($settleIds), '?'));
                    $stmtSet = $this->db->prepare(
                        "UPDATE spd_settlements
                         SET settlement_status = 'INCLUDED_IN_PAYROLL'
                         WHERE id IN ({$ph})
                           AND locked_by_batch_id = ?
                           AND settlement_status IN ('PENDING_REPORT', 'READY_FOR_SETTLEMENT', 'INCLUDED_IN_PAYROLL')"
                    );
                    $stmtSet->execute(array_merge($settleIds, [$batchId]));
                }
            }
        }
    }

    /**
     * Melepaskan kunci batch payroll pada record operasional (tanpa mengubah is_locked milik Phase 5).
     */
    public function releaseOperationalLocks(int $batchId, bool $revertSpdStatusOnReopen = false): void
    {
        if ($revertSpdStatusOnReopen) {
            $this->db->prepare(
                "UPDATE spd_settlements
                 SET settlement_status = CASE
                     WHEN cutoff_action = 'DEDUCT_FULL_IN_PAYROLL' AND realized_amount = 0 THEN 'PENDING_REPORT'
                     ELSE 'READY_FOR_SETTLEMENT'
                 END
                 WHERE locked_by_batch_id = :batch_id
                   AND settlement_status = 'INCLUDED_IN_PAYROLL'"
            )->execute([':batch_id' => $batchId]);

            $this->db->prepare(
                "UPDATE spd_transactions st
                 LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
                 SET st.status = CASE
                     WHEN st.spd_category = 'REIMBURSE' THEN 'APPROVED'
                     WHEN st.spd_category = 'ADVANCE' AND ss.settlement_status = 'READY_FOR_SETTLEMENT' AND ss.settlement_direction = 'EVEN' THEN 'SETTLED'
                     ELSE 'DISBURSED'
                 END
                 WHERE st.locked_by_batch_id = :batch_id
                   AND st.status = 'INCLUDED_IN_PAYROLL'"
            )->execute([':batch_id' => $batchId]);
        }

        $tables = ['overtime_records', 'late_records', 'absence_records', 'spd_transactions', 'spd_settlements'];
        foreach ($tables as $tbl) {
            $this->db->prepare(
                "UPDATE {$tbl}
                 SET locked_by_batch_id = NULL,
                     locked_by_payroll_id = NULL,
                     locked_revision_no = NULL
                 WHERE locked_by_batch_id = :batch_id"
            )->execute([':batch_id' => $batchId]);
        }
    }

    public function recordStatusHistory(
        int $batchId,
        int $revisionNo,
        ?string $fromStatus,
        string $toStatus,
        int $actedBy,
        string $notes,
        array $summaryTotals,
        ?string $snapshotHash = null
    ): void {
        $this->db->prepare(
            'INSERT INTO payroll_status_histories (
                batch_id, revision_no, from_status, to_status, acted_by, notes,
                total_employees_snapshot, total_gross_snapshot, total_deductions_snapshot,
                total_net_pay_snapshot, snapshot_hash
             ) VALUES (
                :batch_id, :rev, :from_status, :to_status, :acted_by, :notes,
                :total_emp, :total_gross, :total_ded, :total_net, :shash
             )'
        )->execute([
            ':batch_id' => $batchId,
            ':rev' => $revisionNo,
            ':from_status' => $fromStatus,
            ':to_status' => $toStatus,
            ':acted_by' => $actedBy,
            ':notes' => $notes,
            ':total_emp' => (int)($summaryTotals['total_employees'] ?? 0),
            ':total_gross' => (string)($summaryTotals['total_gross'] ?? '0.00'),
            ':total_ded' => (string)($summaryTotals['total_deductions'] ?? '0.00'),
            ':total_net' => (string)($summaryTotals['total_net_pay'] ?? '0.00'),
            ':shash' => $snapshotHash,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function populateRevisionPayrolls(
        int $batchId,
        int $revisionNo,
        array $period,
        array $policy,
        int $userId
    ): array {
        $divisionId = (int)$period['division_id'];
        $periodId = (int)$period['id'];
        $employees = $this->calcService->getEligibleEmployeesForPeriod($divisionId, $period);

        $totalEmployees = 0;
        $totalGross = '0.00';
        $totalDeductions = '0.00';
        $totalNetPay = '0.00';
        $totalEmployerBpjs = '0.00';
        $totalSeparateSpd = '0.00';

        $stmtPayroll = $this->db->prepare(
            "INSERT INTO payrolls (
                batch_id, payroll_period_id, employee_id, division_id, revision_no,
                prorate_ratio, active_span_days, total_period_days, effective_work_minutes,
                is_current, base_salary_snapshot, fixed_salary_total,
                gross_income, total_deductions, bpjs_tk_employer, bpjs_kes_employer,
                separate_spd_amount, rounding_adjustment, net_pay, payment_status,
                bank_account_snapshot, calculation_meta, notes
             ) VALUES (
                :batch_id, :pid, :emp_id, :div_id, :rev,
                :prorate, :span_days, :period_days, :eff_mins,
                1, :base_snap, :fixed_tot,
                :gross, :ded, :bpjs_tk_emp, :bpjs_kes_emp,
                :sep_spd, :round_adj, :net_pay, 'UNPAID',
                :bank_snap, :calc_meta, :notes
             )"
        );

        $stmtItem = $this->db->prepare(
            'INSERT INTO payroll_items (
                payroll_id, revision_no, component_type_id,
                item_code, item_name, category, component_group,
                quantity, rate, amount, is_prorated,
                source_type, source_id, formula_note, sort_order
             ) VALUES (
                :payroll_id, :rev, :comp_type_id,
                :item_code, :item_name, :category, :comp_group,
                :qty, :rate, :amount, :is_prorated,
                :src_type, :src_id, :formula_note, :sort_order
             )'
        );

        foreach ($employees as $emp) {
            $calc = $this->calcService->calculateEmployeePayroll($emp, $period, $policy, $batchId, $revisionNo, $userId);
            $bankJson = $calc['bank_account_snapshot'] !== null
                ? json_encode($calc['bank_account_snapshot'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : null;
            $metaJson = json_encode($calc['calculation_meta'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $notesStr = $calc['warnings'] !== [] ? implode(' | ', $calc['warnings']) : null;

            $stmtPayroll->execute([
                ':batch_id' => $batchId,
                ':pid' => $periodId,
                ':emp_id' => (int)$emp['id'],
                ':div_id' => $divisionId,
                ':rev' => $revisionNo,
                ':prorate' => $calc['prorate_ratio'],
                ':span_days' => (int)$calc['active_span_days'],
                ':period_days' => (int)$calc['total_period_days'],
                ':eff_mins' => (int)$calc['effective_work_minutes'],
                ':base_snap' => $calc['base_salary_snapshot'],
                ':fixed_tot' => $calc['fixed_salary_total'],
                ':gross' => $calc['gross_income'],
                ':ded' => $calc['total_deductions'],
                ':bpjs_tk_emp' => $calc['bpjs_tk_employer'],
                ':bpjs_kes_emp' => $calc['bpjs_kes_employer'],
                ':sep_spd' => $calc['separate_spd_amount'],
                ':round_adj' => $calc['rounding_adjustment'],
                ':net_pay' => $calc['net_pay'],
                ':bank_snap' => $bankJson,
                ':calc_meta' => $metaJson ?: '{}',
                ':notes' => $notesStr,
            ]);
            $payrollId = (int)$this->db->lastInsertId();

            $this->loanService->attachPayrollIdToReservations($batchId, $revisionNo, (int)$emp['id'], $payrollId);

            foreach ($calc['items'] as $item) {
                $stmtItem->execute([
                    ':payroll_id' => $payrollId,
                    ':rev' => $revisionNo,
                    ':comp_type_id' => $item['component_type_id'],
                    ':item_code' => $item['item_code'],
                    ':item_name' => $item['item_name'],
                    ':category' => $item['category'],
                    ':comp_group' => $item['component_group'],
                    ':qty' => $item['quantity'],
                    ':rate' => $item['rate'],
                    ':amount' => $item['amount'],
                    ':is_prorated' => (int)$item['is_prorated'],
                    ':src_type' => $item['source_type'],
                    ':src_id' => $item['source_id'],
                    ':formula_note' => $item['formula_note'],
                    ':sort_order' => (int)$item['sort_order'],
                ]);
            }

            $totalEmployees++;
            $totalGross = DecimalHelper::add($totalGross, $calc['gross_income'], 2);
            $totalDeductions = DecimalHelper::add($totalDeductions, $calc['total_deductions'], 2);
            $totalNetPay = DecimalHelper::add($totalNetPay, $calc['net_pay'], 2);
            $totalEmployerBpjs = DecimalHelper::add(
                $totalEmployerBpjs,
                DecimalHelper::add($calc['bpjs_tk_employer'], $calc['bpjs_kes_employer'], 2),
                2
            );
            $totalSeparateSpd = DecimalHelper::add($totalSeparateSpd, $calc['separate_spd_amount'], 2);
        }

        $this->db->prepare(
            'UPDATE payroll_batches
             SET total_employees = :tot_emp,
                 total_gross = :tot_gross,
                 total_deductions = :tot_ded,
                 total_net_pay = :tot_net,
                 total_employer_bpjs = :tot_bpjs_comp,
                 total_separate_spd_info = :tot_sep_spd,
                 updated_by = :uid
             WHERE id = :id'
        )->execute([
            ':tot_emp' => $totalEmployees,
            ':tot_gross' => $totalGross,
            ':tot_ded' => $totalDeductions,
            ':tot_net' => $totalNetPay,
            ':tot_bpjs_comp' => $totalEmployerBpjs,
            ':tot_sep_spd' => $totalSeparateSpd,
            ':uid' => $userId,
            ':id' => $batchId,
        ]);

        return [
            'total_employees' => $totalEmployees,
            'total_gross' => $totalGross,
            'total_deductions' => $totalDeductions,
            'total_net_pay' => $totalNetPay,
            'total_employer_bpjs' => $totalEmployerBpjs,
            'total_separate_spd_info' => $totalSeparateSpd,
        ];
    }

    private function lockTableIds(string $table, array $ids, int $batchId, int $payrollId, int $revisionNo): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($cleanIds === []) {
            return;
        }
        $ph = implode(',', array_fill(0, count($cleanIds), '?'));
        $stmtCheck = $this->db->prepare(
            "SELECT id, locked_by_batch_id
             FROM {$table}
             WHERE id IN ({$ph}) AND locked_by_batch_id IS NOT NULL AND locked_by_batch_id <> ?"
        );
        $stmtCheck->execute(array_merge($cleanIds, [$batchId]));
        $conflict = $stmtCheck->fetch();
        if ($conflict) {
            throw new RuntimeException(
                'Data operasional pada tabel ' . $table . ' (ID #' . $conflict['id']
                . ') sudah terkunci oleh Batch Payroll #' . $conflict['locked_by_batch_id'] . '.'
            );
        }

        $stmtUpd = $this->db->prepare(
            "UPDATE {$table}
             SET locked_by_batch_id = ?,
                 locked_by_payroll_id = ?,
                 locked_revision_no = ?
             WHERE id IN ({$ph})"
        );
        $stmtUpd->execute(array_merge([$batchId, $payrollId, $revisionNo], $cleanIds));
    }
}
