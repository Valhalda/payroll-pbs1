<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

/**
 * PayrollSnapshotService (Phase 6)
 *
 * Mengelola snapshot JSON append-only dengan verifikasi integritas SHA-256:
 * - CALCULATION_SNAPSHOT (saat kalkulasi DRAFT / recalculate)
 * - FINAL_BATCH_SNAPSHOT (saat batch FINALIZED)
 * - EMPLOYEE_SLIP_SNAPSHOT (per karyawan saat FINALIZED, sumber tunggal slip resmi & PDF)
 */
final class PayrollSnapshotService
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
    }

    public function canonicalJson(array $payload): string
    {
        $normalized = $this->sortKeysRecursive($payload);
        $json = json_encode($normalized, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new RuntimeException('Gagal mengodekan payload snapshot payroll ke JSON.');
        }
        return $json;
    }

    private function sortKeysRecursive(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return array_map(fn($item) => $this->sortKeysRecursive($item), $value);
        }
        ksort($value);
        foreach ($value as $k => $v) {
            $value[$k] = $this->sortKeysRecursive($v);
        }
        return $value;
    }

    public function insertSnapshot(
        int $batchId,
        int $revisionNo,
        ?int $payrollId,
        int $divisionId,
        string $snapshotType,
        array $payload,
        int $userId
    ): array {
        $targetKey = $payrollId ?? 0;
        $json = $this->canonicalJson($payload);
        $hash = hash('sha256', $json);

        $stmtSeq = $this->db->prepare(
            'SELECT COALESCE(MAX(snapshot_seq), 0) + 1
             FROM payroll_snapshots
             WHERE batch_id = :batch_id
               AND revision_no = :rev
               AND snapshot_type = :stype
               AND target_payroll_key = :tkey'
        );
        $stmtSeq->execute([
            ':batch_id' => $batchId,
            ':rev' => $revisionNo,
            ':stype' => $snapshotType,
            ':tkey' => $targetKey,
        ]);
        $nextSeq = (int)$stmtSeq->fetchColumn();

        $stmtIns = $this->db->prepare(
            'INSERT INTO payroll_snapshots (
                batch_id, revision_no, payroll_id, target_payroll_key,
                division_id, snapshot_type, snapshot_seq,
                snapshot_json, snapshot_hash, created_by
             ) VALUES (
                :batch_id, :rev, :payroll_id, :tkey,
                :div_id, :stype, :seq,
                :sjson, :shash, :uid
             )'
        );
        $stmtIns->execute([
            ':batch_id' => $batchId,
            ':rev' => $revisionNo,
            ':payroll_id' => $payrollId,
            ':tkey' => $targetKey,
            ':div_id' => $divisionId,
            ':stype' => $snapshotType,
            ':seq' => $nextSeq,
            ':sjson' => $json,
            ':shash' => $hash,
            ':uid' => $userId,
        ]);

        return [
            'id' => (int)$this->db->lastInsertId(),
            'snapshot_seq' => $nextSeq,
            'snapshot_json' => $json,
            'snapshot_hash' => $hash,
        ];
    }

    public function createCalculationSnapshot(
        int $batchId,
        int $revisionNo,
        int $divisionId,
        array $batchSummaryPayload,
        int $userId
    ): array {
        return $this->insertSnapshot(
            $batchId,
            $revisionNo,
            null,
            $divisionId,
            'CALCULATION_SNAPSHOT',
            $batchSummaryPayload,
            $userId
        );
    }

    /**
     * Membuat snapshot final permanen untuk batch + masing-masing slip karyawan saat FINALIZED.
     *
     * @return array{batch_snapshot_hash: string, employee_hashes: array<int, string>}
     */
    public function createFinalSnapshots(
        array $batch,
        array $period,
        array $payrollsWithItems,
        array $appliedLoans,
        int $userId
    ): array {
        $batchId = (int)$batch['id'];
        $revisionNo = (int)$batch['current_revision_no'];
        $divisionId = (int)$batch['division_id'];
        $policyArr = json_decode((string)($batch['policy_snapshot'] ?? '{}'), true);
        if (!is_array($policyArr)) {
            $policyArr = [];
        }

        $employeeHashes = [];
        $batchEmployees = [];

        foreach ($payrollsWithItems as $row) {
            $payroll = $row['payroll'];
            $items = $row['items'];
            $separateSpd = $row['separate_spd'] ?? [];
            $payrollId = (int)$payroll['id'];

            $bankSnap = json_decode((string)($payroll['bank_account_snapshot'] ?? 'null'), true);
            $metaSnap = json_decode((string)($payroll['calculation_meta'] ?? 'null'), true);

            $slipPayload = [
                'snapshot_version' => 'phase6-final-v1',
                'snapshot_type' => 'EMPLOYEE_SLIP_SNAPSHOT',
                'finalized_by' => $userId,
                'batch' => [
                    'id' => $batchId,
                    'batch_code' => (string)$batch['batch_code'],
                    'revision_no' => $revisionNo,
                    'status' => 'FINALIZED',
                ],
                'period' => [
                    'id' => (int)$period['id'],
                    'year' => (int)$period['period_year'],
                    'month' => (int)$period['period_month'],
                    'label' => (string)$period['period_label'],
                    'start_date' => (string)$period['start_date'],
                    'end_date' => (string)$period['end_date'],
                    'working_days' => (int)$period['working_days'],
                    'work_hours_per_day' => (string)$period['work_hours_per_day'],
                    'total_work_minutes' => (int)$period['total_work_minutes'],
                ],
                'division' => [
                    'id' => $divisionId,
                    'code' => (string)($batch['division_code'] ?? ''),
                    'name' => (string)($batch['division_name'] ?? ''),
                ],
                'employee' => [
                    'id' => (int)$payroll['employee_id'],
                    'nik' => (string)$payroll['nik'],
                    'full_name' => (string)$payroll['full_name'],
                    'position' => (string)$payroll['position'],
                    'department' => (string)($payroll['department'] ?? ''),
                    'employment_status' => (string)$payroll['employment_status'],
                    'join_date' => (string)$payroll['join_date'],
                    'archived_at' => $payroll['archived_at'] ?? null,
                    'ptkp_status' => $payroll['ptkp_status'] ?? null,
                    'npwp' => $payroll['npwp'] ?? null,
                ],
                'payroll' => [
                    'id' => $payrollId,
                    'prorate_ratio' => (string)$payroll['prorate_ratio'],
                    'active_span_days' => (int)$payroll['active_span_days'],
                    'total_period_days' => (int)$payroll['total_period_days'],
                    'effective_work_minutes' => (int)$payroll['effective_work_minutes'],
                    'base_salary_snapshot' => (string)$payroll['base_salary_snapshot'],
                    'fixed_salary_total' => (string)$payroll['fixed_salary_total'],
                    'gross_income' => (string)$payroll['gross_income'],
                    'total_deductions' => (string)$payroll['total_deductions'],
                    'bpjs_tk_employer' => (string)$payroll['bpjs_tk_employer'],
                    'bpjs_kes_employer' => (string)$payroll['bpjs_kes_employer'],
                    'separate_spd_amount' => (string)$payroll['separate_spd_amount'],
                    'rounding_adjustment' => (string)$payroll['rounding_adjustment'],
                    'net_pay' => (string)$payroll['net_pay'],
                ],
                'bank_account_snapshot' => is_array($bankSnap) ? $bankSnap : null,
                'calculation_meta' => is_array($metaSnap) ? $metaSnap : [],
                'items' => array_map(static function (array $item): array {
                    return [
                        'item_code' => (string)$item['item_code'],
                        'item_name' => (string)$item['item_name'],
                        'category' => (string)$item['category'],
                        'component_group' => $item['component_group'] ?? null,
                        'quantity' => (string)$item['quantity'],
                        'rate' => (string)$item['rate'],
                        'amount' => (string)$item['amount'],
                        'is_prorated' => (int)($item['is_prorated'] ?? 0),
                        'source_type' => $item['source_type'] ?? null,
                        'source_id' => $item['source_id'] !== null ? (int)$item['source_id'] : null,
                        'formula_note' => $item['formula_note'] ?? null,
                    ];
                }, $items),
                'separate_spd_info' => $separateSpd,
            ];

            $snapRow = $this->insertSnapshot(
                $batchId,
                $revisionNo,
                $payrollId,
                $divisionId,
                'EMPLOYEE_SLIP_SNAPSHOT',
                $slipPayload,
                $userId
            );

            $this->db->prepare('UPDATE payrolls SET snapshot_hash = :hash WHERE id = :id')
                ->execute([':hash' => $snapRow['snapshot_hash'], ':id' => $payrollId]);

            $employeeHashes[$payrollId] = $snapRow['snapshot_hash'];
            $batchEmployees[] = [
                'payroll_id' => $payrollId,
                'employee_id' => (int)$payroll['employee_id'],
                'nik' => (string)$payroll['nik'],
                'full_name' => (string)$payroll['full_name'],
                'gross_income' => (string)$payroll['gross_income'],
                'total_deductions' => (string)$payroll['total_deductions'],
                'net_pay' => (string)$payroll['net_pay'],
                'bpjs_tk_employer' => (string)$payroll['bpjs_tk_employer'],
                'bpjs_kes_employer' => (string)$payroll['bpjs_kes_employer'],
                'separate_spd_amount' => (string)$payroll['separate_spd_amount'],
                'slip_snapshot_hash' => $snapRow['snapshot_hash'],
            ];
        }

        $batchPayload = [
            'snapshot_version' => 'phase6-final-v1',
            'snapshot_type' => 'FINAL_BATCH_SNAPSHOT',
            'finalized_by' => $userId,
            'batch' => [
                'id' => $batchId,
                'batch_code' => (string)$batch['batch_code'],
                'revision_no' => $revisionNo,
                'status' => 'FINALIZED',
                'total_employees' => (int)$batch['total_employees'],
                'total_gross' => (string)$batch['total_gross'],
                'total_deductions' => (string)$batch['total_deductions'],
                'total_net_pay' => (string)$batch['total_net_pay'],
                'total_employer_bpjs' => (string)$batch['total_employer_bpjs'],
                'total_separate_spd_info' => (string)$batch['total_separate_spd_info'],
            ],
            'period' => [
                'id' => (int)$period['id'],
                'year' => (int)$period['period_year'],
                'month' => (int)$period['period_month'],
                'label' => (string)$period['period_label'],
                'start_date' => (string)$period['start_date'],
                'end_date' => (string)$period['end_date'],
                'working_days' => (int)$period['working_days'],
                'total_work_minutes' => (int)$period['total_work_minutes'],
            ],
            'policy_snapshot' => $policyArr,
            'employees' => $batchEmployees,
            'applied_loan_deductions' => $appliedLoans,
        ];

        $batchSnap = $this->insertSnapshot(
            $batchId,
            $revisionNo,
            null,
            $divisionId,
            'FINAL_BATCH_SNAPSHOT',
            $batchPayload,
            $userId
        );

        return [
            'batch_snapshot_hash' => $batchSnap['snapshot_hash'],
            'employee_hashes' => $employeeHashes,
        ];
    }

    /**
     * Mengambil dan memverifikasi SHA-256 FINAL_BATCH_SNAPSHOT.
     *
     * @return array<string, mixed>
     */
    public function getVerifiedFinalBatchSnapshot(int $batchId, int $revisionNo): array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM payroll_snapshots
             WHERE batch_id = :batch_id
               AND revision_no = :rev
               AND snapshot_type = 'FINAL_BATCH_SNAPSHOT'
               AND target_payroll_key = 0
             ORDER BY snapshot_seq DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([':batch_id' => $batchId, ':rev' => $revisionNo]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Snapshot final batch tidak ditemukan untuk Batch #' . $batchId . ' Revisi ' . $revisionNo . '.');
        }

        $actualHash = hash('sha256', (string)$row['snapshot_json']);
        if (!hash_equals((string)$row['snapshot_hash'], $actualHash)) {
            throw new RuntimeException('Integritas snapshot final batch gagal diverifikasi (SHA-256 mismatch).');
        }

        $decoded = json_decode((string)$row['snapshot_json'], true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Format JSON snapshot final batch tidak valid.');
        }

        return [
            'record' => $row,
            'payload' => $decoded,
            'verified_hash' => $actualHash,
        ];
    }

    /**
     * Mengambil dan memverifikasi SHA-256 EMPLOYEE_SLIP_SNAPSHOT untuk slip resmi / PDF.
     *
     * @return array<string, mixed>
     */
    public function getVerifiedEmployeeSlipSnapshot(int $payrollId): array
    {
        $stmtP = $this->db->prepare(
            'SELECT p.id, p.batch_id, p.revision_no, p.snapshot_hash, pb.status AS batch_status
             FROM payrolls p
             INNER JOIN payroll_batches pb ON pb.id = p.batch_id
             WHERE p.id = :id
             LIMIT 1'
        );
        $stmtP->execute([':id' => $payrollId]);
        $payroll = $stmtP->fetch();
        if (!$payroll) {
            throw new RuntimeException('Data slip gaji tidak ditemukan.');
        }
        if (!in_array((string)$payroll['batch_status'], ['FINALIZED', 'PAID'], true)) {
            throw new RuntimeException('Slip gaji resmi dan PDF hanya tersedia untuk batch berstatus FINALIZED atau PAID.');
        }

        $stmt = $this->db->prepare(
            "SELECT *
             FROM payroll_snapshots
             WHERE batch_id = :batch_id
               AND revision_no = :rev
               AND snapshot_type = 'EMPLOYEE_SLIP_SNAPSHOT'
               AND target_payroll_key = :payroll_id
             ORDER BY snapshot_seq DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute([
            ':batch_id' => (int)$payroll['batch_id'],
            ':rev' => (int)$payroll['revision_no'],
            ':payroll_id' => $payrollId,
        ]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Snapshot resmi slip gaji karyawan tidak ditemukan.');
        }

        $actualHash = hash('sha256', (string)$row['snapshot_json']);
        if (!hash_equals((string)$row['snapshot_hash'], $actualHash)) {
            throw new RuntimeException('Integritas snapshot slip gaji karyawan gagal diverifikasi (SHA-256 mismatch).');
        }
        if (!empty($payroll['snapshot_hash']) && !hash_equals((string)$payroll['snapshot_hash'], $actualHash)) {
            throw new RuntimeException('Hash slip gaji tidak konsisten dengan snapshot final yang tersimpan.');
        }

        $decoded = json_decode((string)$row['snapshot_json'], true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Format JSON snapshot slip gaji tidak valid.');
        }

        return [
            'record' => $row,
            'payload' => $decoded,
            'verified_hash' => $actualHash,
        ];
    }
}
