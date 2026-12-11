<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\DecimalHelper;
use App\Models\PolicyModel;
use DateTimeImmutable;
use PDO;

/**
 * PayrollCalculationService (Phase 6)
 *
 * Mesin kalkulasi gaji karyawan berbasis DecimalHelper (tanpa float PHP).
 * - Menyaring karyawan eligible (ACTIVE + RESIGNED/INACTIVE yang aktif di rentang periode).
 * - Menghitung prorata tanggal masuk / resign / arsip serta multi-versi komponen tanggal efektif.
 * - Mengambil HANYA lembur, keterlambatan, ketidakhadiran APPROVED dan SPD PAYROLL siap masuk gaji.
 * - Memisahkan SPD channel SEPARATE dan BPJS tanggungan perusahaan agar tidak masuk net_pay.
 * - Menggunakan parameter PPh21 dinamis dari kebijakan dan menandai validasi pajak/menit kerja.
 * - Melakukan reservasi cicilan kasbon pada tahap DRAFT melalui LoanDeductionService.
 */
final class PayrollCalculationService
{
    private const SYSTEM_AUTO_CODES = [
        'LEMBUR',
        'SPD_REIMBURSE',
        'POT_ABSEN',
        'POT_TELAT',
        'BPJS_TK',
        'BPJS_KES',
        'PPH21',
        'KASBON',
        'SPD_GANTUNGAN',
    ];

    private PDO $db;
    private LoanDeductionService $loanService;

    public function __construct(?PDO $db = null, ?LoanDeductionService $loanService = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->loanService = $loanService ?? new LoanDeductionService($this->db);
    }

    /**
     * Mengambil daftar karyawan divisi yang berhak dihitung pada periode kerja tertentu.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getEligibleEmployeesForPeriod(int $divisionId, array $period): array
    {
        $stmt = $this->db->prepare(
            "SELECT *
             FROM employees
             WHERE division_id = :div_id
               AND join_date <= :period_end
               AND (
                   employment_status = 'ACTIVE'
                   OR (
                       employment_status IN ('RESIGNED', 'INACTIVE')
                       AND archived_at IS NOT NULL
                       AND DATE(archived_at) >= :period_start
                   )
               )
             ORDER BY full_name ASC, id ASC"
        );
        $stmt->execute([
            ':div_id' => $divisionId,
            ':period_end' => (string)$period['end_date'],
            ':period_start' => (string)$period['start_date'],
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Menghitung seluruh baris gaji & item karyawan pada satu batch & revisi.
     *
     * @return array<string, mixed>
     */
    public function calculateEmployeePayroll(
        array $employee,
        array $period,
        array $policy,
        int $batchId,
        int $revisionNo,
        int $userId,
        int $payrollId = 0
    ): array {
        $divisionId = (int)$period['division_id'];
        $periodId = (int)$period['id'];
        $employeeId = (int)$employee['id'];

        $roundingMode = strtoupper((string)($policy['rounding_mode'] ?? 'NONE'));
        $roundingScope = strtoupper((string)($policy['rounding_scope'] ?? 'NET_PAY_ONLY'));
        $roundItem = static function (string $amount) use ($roundingMode, $roundingScope): string {
            if ($roundingScope === 'PER_ITEM') {
                return DecimalHelper::applyPolicyRounding($amount, $roundingMode);
            }
            return DecimalHelper::normalize($amount, 2);
        };

        $warnings = [];
        $componentTypesMap = $this->loadComponentTypeIdMap($divisionId);

        // ------------------------------------------------------------------
        // 1. Rentang Aktif & Rasio Prorata Karyawan
        // ------------------------------------------------------------------
        $periodStart = new DateTimeImmutable((string)$period['start_date']);
        $periodEnd = new DateTimeImmutable((string)$period['end_date']);
        $totalPeriodDays = max(1, (int)$periodStart->diff($periodEnd)->days + 1);

        $joinDate = new DateTimeImmutable((string)$employee['join_date']);
        $activeStart = $joinDate > $periodStart ? $joinDate : $periodStart;

        $activeEnd = $periodEnd;
        if ((string)$employee['employment_status'] !== 'ACTIVE' && !empty($employee['archived_at'])) {
            $archivedDate = new DateTimeImmutable(substr((string)$employee['archived_at'], 0, 10));
            if ($archivedDate < $activeEnd) {
                $activeEnd = $archivedDate;
            }
        }

        if ($activeEnd < $activeStart) {
            $activeStart = $periodStart;
            $activeEnd = $periodStart;
            $activeSpanDays = 0;
        } else {
            $activeSpanDays = (int)$activeStart->diff($activeEnd)->days + 1;
        }

        $prorateRatio = DecimalHelper::div((string)$activeSpanDays, (string)$totalPeriodDays, 8);
        $isProratedEmployee = ($activeSpanDays < $totalPeriodDays);
        if ($isProratedEmployee) {
            $warnings[] = 'Gaji tetap diprorata ' . $activeSpanDays . '/' . $totalPeriodDays . ' hari kalender sesuai tanggal masuk/arsip karyawan.';
        }

        // ------------------------------------------------------------------
        // 2. Komponen Gaji Karyawan (Multi-Versi Berbobot Tanggal Efektif)
        // ------------------------------------------------------------------
        $activeStartStr = $activeStart->format('Y-m-d');
        $activeEndStr = $activeEnd->format('Y-m-d');

        $stmtComp = $this->db->prepare(
            "SELECT esc.*,
                    sct.code AS component_code,
                    sct.name AS component_name,
                    sct.category AS component_category,
                    sct.component_group,
                    sct.is_fixed,
                    sct.sort_order
             FROM employee_salary_components esc
             INNER JOIN salary_component_types sct ON sct.id = esc.component_type_id
             WHERE esc.employee_id = :emp_id
               AND esc.is_active = 1
               AND sct.is_active = 1
               AND esc.effective_from <= :span_end
               AND COALESCE(esc.effective_to, '9999-12-31') >= :span_start
             ORDER BY sct.sort_order ASC, esc.effective_from ASC, esc.id ASC"
        );
        $stmtComp->execute([
            ':emp_id' => $employeeId,
            ':span_end' => $activeEndStr,
            ':span_start' => $activeStartStr,
        ]);
        $rawComponents = $stmtComp->fetchAll();

        $groupedComponents = [];
        foreach ($rawComponents as $row) {
            $code = strtoupper((string)$row['component_code']);
            if (in_array($code, self::SYSTEM_AUTO_CODES, true)) {
                continue;
            }
            $groupedComponents[$code][] = $row;
        }

        $items = [];
        $sortCounter = 10;
        $proratedAmountByCode = [];
        $contractualBaseByCode = [];

        foreach ($groupedComponents as $code => $versions) {
            $first = $versions[0];
            $isFixed = ((int)$first['is_fixed'] === 1) || ((string)$first['component_group'] === 'FIXED_EARNING');
            $category = (string)$first['component_category'];
            $componentGroup = (string)($first['component_group'] ?: ($category === 'DEDUCTION' ? 'DEDUCTION' : ($isFixed ? 'FIXED_EARNING' : 'VARIABLE_EARNING')));

            $periodAmountTotal = '0.00';
            $contractualAmountTotal = '0.00';
            $coveredDays = 0;
            $versionNotes = [];

            foreach ($versions as $ver) {
                $verStart = new DateTimeImmutable((string)$ver['effective_from']);
                $verEnd = !empty($ver['effective_to'])
                    ? new DateTimeImmutable((string)$ver['effective_to'])
                    : $activeEnd;

                $ovStart = $verStart > $activeStart ? $verStart : $activeStart;
                $ovEnd = $verEnd < $activeEnd ? $verEnd : $activeEnd;
                if ($ovEnd < $ovStart) {
                    continue;
                }

                $overlapDays = (int)$ovStart->diff($ovEnd)->days + 1;
                $coveredDays += $overlapDays;
                $verAmt = DecimalHelper::normalize((string)$ver['amount'], 2);

                if ($isFixed && $category === 'EARNING') {
                    $weightPeriod = DecimalHelper::div((string)$overlapDays, (string)$totalPeriodDays, 8);
                    $periodShare = DecimalHelper::mul($verAmt, $weightPeriod, 2);
                    $periodAmountTotal = DecimalHelper::add($periodAmountTotal, $periodShare, 2);
                } else {
                    $denomSpan = max(1, $activeSpanDays);
                    $weightSpan = DecimalHelper::div((string)$overlapDays, (string)$denomSpan, 8);
                    $periodShare = DecimalHelper::mul($verAmt, $weightSpan, 2);
                    $periodAmountTotal = DecimalHelper::add($periodAmountTotal, $periodShare, 2);
                }

                $denomContract = max(1, $activeSpanDays);
                $contractShare = DecimalHelper::mul(
                    $verAmt,
                    DecimalHelper::div((string)$overlapDays, (string)$denomContract, 8),
                    2
                );
                $contractualAmountTotal = DecimalHelper::add($contractualAmountTotal, $contractShare, 2);

                $versionNotes[] = DecimalHelper::formatRupiah($verAmt, 0) . ' (' . $overlapDays . 'h)';
            }

            $periodAmountTotal = $roundItem($periodAmountTotal);
            $proratedAmountByCode[$code] = DecimalHelper::add($proratedAmountByCode[$code] ?? '0.00', $periodAmountTotal, 2);
            $contractualBaseByCode[$code] = DecimalHelper::add($contractualBaseByCode[$code] ?? '0.00', $contractualAmountTotal, 2);

            $isItemProrated = ($isFixed && $category === 'EARNING' && $coveredDays < $totalPeriodDays) ? 1 : 0;
            $formulaNote = count($versions) > 1
                ? 'Multi-versi efektif: ' . implode(' + ', $versionNotes)
                : ($isItemProrated === 1
                    ? 'Prorata ' . $coveredDays . '/' . $totalPeriodDays . ' hari dari ' . DecimalHelper::formatRupiah($contractualAmountTotal, 0)
                    : 'Nominal penuh aktif dalam periode');

            $items[] = [
                'component_type_id' => (int)$first['component_type_id'],
                'item_code' => $code,
                'item_name' => (string)$first['component_name'],
                'category' => $category,
                'component_group' => $componentGroup,
                'quantity' => $isItemProrated === 1 ? DecimalHelper::normalize($prorateRatio, 2) : '1.00',
                'rate' => DecimalHelper::normalize($contractualAmountTotal, 4),
                'amount' => $periodAmountTotal,
                'is_prorated' => $isItemProrated,
                'source_type' => 'employee_salary_components',
                'source_id' => (int)$versions[count($versions) - 1]['id'],
                'formula_note' => $formulaNote,
                'sort_order' => $sortCounter,
            ];
            $sortCounter += 10;
        }

        // ------------------------------------------------------------------
        // 3. Menit Kerja Efektif Bulanan (Dinamis Periode atau Tervalidasi)
        // ------------------------------------------------------------------
        $policyLateMinutes = !empty($policy['late_work_minutes_monthly'])
            ? (int)$policy['late_work_minutes_monthly']
            : null;
        $policyLateValidated = !empty($policy['late_minutes_validated']);

        if ($policyLateMinutes !== null && $policyLateMinutes > 0 && $policyLateValidated) {
            $effectiveWorkMinutes = $policyLateMinutes;
            $workMinutesSource = 'POLICY_VALIDATED';
        } else {
            $periodMinutes = (int)($period['total_work_minutes'] ?? 0);
            if ($periodMinutes <= 0) {
                $wd = (string)max(1, (int)($period['working_days'] ?? 26));
                $wh = (string)($period['work_hours_per_day'] ?? ($policy['default_work_hours_per_day'] ?? '8.00'));
                $periodMinutes = (int)DecimalHelper::normalize(
                    DecimalHelper::mul(DecimalHelper::mul($wd, $wh, 2), '60', 0),
                    0
                );
            }
            $effectiveWorkMinutes = max(1, $periodMinutes);
            $workMinutesSource = 'DYNAMIC_PERIOD';
            if ($policyLateMinutes !== null && !$policyLateValidated) {
                $warnings[] = 'Nilai menit kerja bulanan kebijakan belum divalidasi; kalkulasi memakai menit dinamis periode (' . $effectiveWorkMinutes . ' menit).';
            }
        }

        // ------------------------------------------------------------------
        // 4. Lembur APPROVED (Tanpa double lock antar batch)
        // ------------------------------------------------------------------
        $overtimeBaseCode = strtoupper((string)($policy['overtime_base_code'] ?? 'GAJI_POKOK'));
        $overtimeBaseAmount = $contractualBaseByCode[$overtimeBaseCode] ?? '0.00';
        $overtimeMultiplier = DecimalHelper::normalize((string)($policy['overtime_multiplier'] ?? '1.5000'), 4);
        $overtimeDivisor = (string)max(1, (int)($policy['overtime_divisor'] ?? 173));
        $overtimeHourlyRate = DecimalHelper::div(
            DecimalHelper::mul($overtimeMultiplier, $overtimeBaseAmount, 6),
            $overtimeDivisor,
            4
        );

        $stmtOt = $this->db->prepare(
            "SELECT *
             FROM overtime_records
             WHERE payroll_period_id = :pid
               AND employee_id = :emp_id
               AND status = 'APPROVED'
               AND (locked_by_batch_id IS NULL OR locked_by_batch_id = :batch_id)
             ORDER BY overtime_date ASC, id ASC"
        );
        $stmtOt->execute([
            ':pid' => $periodId,
            ':emp_id' => $employeeId,
            ':batch_id' => $batchId,
        ]);
        $overtimeRows = $stmtOt->fetchAll();

        $totalOtMinutes = 0;
        $lockedOvertimeIds = [];
        foreach ($overtimeRows as $ot) {
            $durMins = (int)$ot['duration_minutes'];
            if ($durMins <= 0) {
                $durMins = ((int)$ot['hours'] * 60) + (int)$ot['minutes'];
            }
            if ($durMins <= 0) {
                continue;
            }
            $totalOtMinutes += $durMins;
            $lockedOvertimeIds[] = (int)$ot['id'];

            $hoursDec = DecimalHelper::div((string)$durMins, '60', 4);
            $otAmount = $roundItem(DecimalHelper::mul($overtimeHourlyRate, $hoursDec, 4));
            if (DecimalHelper::isPositive($otAmount)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['LEMBUR'] ?? null,
                    'item_code' => 'LEMBUR',
                    'item_name' => 'Lembur (' . (string)$ot['overtime_date'] . ')',
                    'category' => 'EARNING',
                    'component_group' => 'VARIABLE_EARNING',
                    'quantity' => DecimalHelper::normalize($hoursDec, 2),
                    'rate' => $overtimeHourlyRate,
                    'amount' => $otAmount,
                    'is_prorated' => 0,
                    'source_type' => 'overtime_records',
                    'source_id' => (int)$ot['id'],
                    'formula_note' => $durMins . ' menit × (' . $overtimeMultiplier . '/' . $overtimeDivisor . ') × ' . DecimalHelper::formatRupiah($overtimeBaseAmount, 0),
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        // ------------------------------------------------------------------
        // 5. SPD Masuk Payroll vs SPD Terpisah (SEPARATE TIDAK MASUK TRANSFER GAJI)
        // ------------------------------------------------------------------
        $stmtSpd = $this->db->prepare(
            "SELECT st.*,
                    ss.id AS settlement_row_id,
                    ss.settlement_number,
                    ss.advance_amount AS settle_advance_amount,
                    ss.realized_amount AS settle_realized_amount,
                    ss.variance_amount AS settle_variance_amount,
                    ss.settlement_direction,
                    ss.settlement_channel,
                    ss.cutoff_action,
                    ss.settlement_status,
                    ss.locked_by_batch_id AS settle_locked_by_batch_id
             FROM spd_transactions st
             LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
             WHERE st.payroll_period_id = :pid
               AND st.employee_id = :emp_id
               AND st.status NOT IN ('DRAFT', 'REJECTED', 'CANCELLED')
             ORDER BY st.id ASC"
        );
        $stmtSpd->execute([':pid' => $periodId, ':emp_id' => $employeeId]);
        $spdRows = $stmtSpd->fetchAll();

        $separateSpdInfoTotal = '0.00';
        $lockedSpdIds = [];
        $lockedSpdSettlementIds = [];

        foreach ($spdRows as $spd) {
            $spdId = (int)$spd['id'];
            $category = (string)$spd['spd_category'];
            $channel = (string)$spd['payment_channel'];
            $status = (string)$spd['status'];
            $spdLockBatch = !empty($spd['locked_by_batch_id']) ? (int)$spd['locked_by_batch_id'] : null;

            if ($category === 'REIMBURSE') {
                $amt = DecimalHelper::normalize((string)($spd['actual_amount'] ?? $spd['amount']), 2);
                if ($channel === 'SEPARATE') {
                    if (in_array($status, ['APPROVED', 'PAID_SEPARATELY'], true)) {
                        $separateSpdInfoTotal = DecimalHelper::add($separateSpdInfoTotal, $amt, 2);
                    }
                    continue;
                }
                if ($channel === 'PAYROLL' && in_array($status, ['APPROVED', 'INCLUDED_IN_PAYROLL'], true)) {
                    if ($spdLockBatch !== null && $spdLockBatch !== $batchId) {
                        continue;
                    }
                    if (DecimalHelper::isPositive($amt)) {
                        $lockedSpdIds[] = $spdId;
                        $items[] = [
                            'component_type_id' => $componentTypesMap['SPD_REIMBURSE'] ?? null,
                            'item_code' => 'SPD_REIMBURSE',
                            'item_name' => 'Reimburse SPD ' . (string)$spd['spd_number'],
                            'category' => 'EARNING',
                            'component_group' => 'VARIABLE_EARNING',
                            'quantity' => '1.00',
                            'rate' => DecimalHelper::normalize($amt, 4),
                            'amount' => $roundItem($amt),
                            'is_prorated' => 0,
                            'source_type' => 'spd_transactions',
                            'source_id' => $spdId,
                            'formula_note' => 'SPD Reimburse Channel PAYROLL (' . (string)$spd['destination'] . ')',
                            'sort_order' => $sortCounter,
                        ];
                        $sortCounter += 10;
                    }
                }
                continue;
            }

            // Kategori ADVANCE
            $advAmt = DecimalHelper::normalize((string)$spd['amount'], 2);
            if (empty($spd['settlement_row_id'])) {
                if ($status === 'DISBURSED' && $channel === 'SEPARATE') {
                    $separateSpdInfoTotal = DecimalHelper::add($separateSpdInfoTotal, $advAmt, 2);
                }
                continue;
            }

            $settleId = (int)$spd['settlement_row_id'];
            $settleLockBatch = !empty($spd['settle_locked_by_batch_id']) ? (int)$spd['settle_locked_by_batch_id'] : null;
            $settleDir = (string)$spd['settlement_direction'];
            $settleChannel = (string)($spd['settlement_channel'] ?? '');
            $settleStatus = (string)$spd['settlement_status'];
            $cutoffAction = (string)$spd['cutoff_action'];
            $varianceAmt = DecimalHelper::normalize((string)$spd['settle_variance_amount'], 2);

            if ($channel === 'SEPARATE') {
                $separateSpdInfoTotal = DecimalHelper::add($separateSpdInfoTotal, $advAmt, 2);
            }

            if ($settleChannel === 'SEPARATE' && $settleStatus === 'SETTLED_SEPARATELY') {
                $separateSpdInfoTotal = DecimalHelper::add($separateSpdInfoTotal, $varianceAmt, 2);
                continue;
            }

            if ($settleLockBatch !== null && $settleLockBatch !== $batchId) {
                continue;
            }

            if ($cutoffAction === 'DEDUCT_FULL_IN_PAYROLL' && in_array($settleStatus, ['PENDING_REPORT', 'READY_FOR_SETTLEMENT', 'INCLUDED_IN_PAYROLL'], true)) {
                if (DecimalHelper::isPositive($advAmt)) {
                    $lockedSpdIds[] = $spdId;
                    $lockedSpdSettlementIds[] = $settleId;
                    $items[] = [
                        'component_type_id' => $componentTypesMap['SPD_GANTUNGAN'] ?? null,
                        'item_code' => 'SPD_GANTUNGAN',
                        'item_name' => 'Potongan Uang Muka SPD ' . (string)$spd['spd_number'],
                        'category' => 'DEDUCTION',
                        'component_group' => 'DEDUCTION',
                        'quantity' => '1.00',
                        'rate' => DecimalHelper::normalize($advAmt, 4),
                        'amount' => $roundItem($advAmt),
                        'is_prorated' => 0,
                        'source_type' => 'spd_settlements',
                        'source_id' => $settleId,
                        'formula_note' => 'Cutoff LPJ SPD belum dilaporkan -> potong penuh di payroll',
                        'sort_order' => $sortCounter,
                    ];
                    $sortCounter += 10;
                }
                continue;
            }

            if ($settleChannel === 'PAYROLL' && in_array($settleStatus, ['READY_FOR_SETTLEMENT', 'INCLUDED_IN_PAYROLL'], true)) {
                if ($settleDir === 'DEDUCT_FROM_EMPLOYEE' && DecimalHelper::isPositive($varianceAmt)) {
                    $lockedSpdIds[] = $spdId;
                    $lockedSpdSettlementIds[] = $settleId;
                    $items[] = [
                        'component_type_id' => $componentTypesMap['SPD_GANTUNGAN'] ?? null,
                        'item_code' => 'SPD_GANTUNGAN',
                        'item_name' => 'Potongan Selisih Uang Muka SPD ' . (string)$spd['spd_number'],
                        'category' => 'DEDUCTION',
                        'component_group' => 'DEDUCTION',
                        'quantity' => '1.00',
                        'rate' => DecimalHelper::normalize($varianceAmt, 4),
                        'amount' => $roundItem($varianceAmt),
                        'is_prorated' => 0,
                        'source_type' => 'spd_settlements',
                        'source_id' => $settleId,
                        'formula_note' => 'Selisih kurang realisasi LPJ SPD dipotong via payroll',
                        'sort_order' => $sortCounter,
                    ];
                    $sortCounter += 10;
                } elseif ($settleDir === 'PAY_TO_EMPLOYEE' && DecimalHelper::isPositive($varianceAmt)) {
                    $lockedSpdIds[] = $spdId;
                    $lockedSpdSettlementIds[] = $settleId;
                    $items[] = [
                        'component_type_id' => $componentTypesMap['SPD_REIMBURSE'] ?? null,
                        'item_code' => 'SPD_REIMBURSE',
                        'item_name' => 'Tambahan Kurang Bayar SPD ' . (string)$spd['spd_number'],
                        'category' => 'EARNING',
                        'component_group' => 'VARIABLE_EARNING',
                        'quantity' => '1.00',
                        'rate' => DecimalHelper::normalize($varianceAmt, 4),
                        'amount' => $roundItem($varianceAmt),
                        'is_prorated' => 0,
                        'source_type' => 'spd_settlements',
                        'source_id' => $settleId,
                        'formula_note' => 'Selisih realisasi LPJ SPD dibayarkan via payroll',
                        'sort_order' => $sortCounter,
                    ];
                    $sortCounter += 10;
                }
            }
        }

        // ------------------------------------------------------------------
        // 6. Potongan Keterlambatan APPROVED
        // ------------------------------------------------------------------
        $lateBaseCodes = PolicyModel::decodeJsonList($policy['late_base_components'] ?? null, ['KINERJA', 'TRANSPORT', 'MAKAN']);
        $lateBaseTotal = '0.00';
        foreach ($lateBaseCodes as $code) {
            $lateBaseTotal = DecimalHelper::add($lateBaseTotal, $contractualBaseByCode[$code] ?? '0.00', 2);
        }

        $stmtLate = $this->db->prepare(
            "SELECT *
             FROM late_records
             WHERE payroll_period_id = :pid
               AND employee_id = :emp_id
               AND status = 'APPROVED'
               AND (locked_by_batch_id IS NULL OR locked_by_batch_id = :batch_id)
             ORDER BY late_date ASC, id ASC"
        );
        $stmtLate->execute([
            ':pid' => $periodId,
            ':emp_id' => $employeeId,
            ':batch_id' => $batchId,
        ]);
        $lateRows = $stmtLate->fetchAll();

        $totalLateMinutes = 0;
        $lockedLateIds = [];
        foreach ($lateRows as $lr) {
            $mins = max(0, (int)$lr['late_minutes']);
            if ($mins > 0) {
                $totalLateMinutes += $mins;
                $lockedLateIds[] = (int)$lr['id'];
            }
        }

        $lateRatePerMinute = DecimalHelper::div($lateBaseTotal, (string)$effectiveWorkMinutes, 4);
        if ($totalLateMinutes > 0 && DecimalHelper::isPositive($lateBaseTotal)) {
            $lateDeduction = $roundItem(
                DecimalHelper::div(
                    DecimalHelper::mul($lateBaseTotal, (string)$totalLateMinutes, 4),
                    (string)$effectiveWorkMinutes,
                    4
                )
            );
            if (DecimalHelper::isPositive($lateDeduction)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['POT_TELAT'] ?? null,
                    'item_code' => 'POT_TELAT',
                    'item_name' => 'Potongan Keterlambatan (' . $totalLateMinutes . ' menit)',
                    'category' => 'DEDUCTION',
                    'component_group' => 'DEDUCTION',
                    'quantity' => DecimalHelper::normalize((string)$totalLateMinutes, 2),
                    'rate' => $lateRatePerMinute,
                    'amount' => $lateDeduction,
                    'is_prorated' => 0,
                    'source_type' => 'late_records',
                    'source_id' => count($lockedLateIds) === 1 ? $lockedLateIds[0] : null,
                    'formula_note' => $totalLateMinutes . ' mnt / ' . $effectiveWorkMinutes . ' mnt × ' . DecimalHelper::formatRupiah($lateBaseTotal, 0),
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        // ------------------------------------------------------------------
        // 7. Potongan Ketidakhadiran APPROVED (Mengurangi tepat 1x; bonus hadir = 0)
        // ------------------------------------------------------------------
        $absenceFixedCodes = PolicyModel::decodeJsonList($policy['absence_fixed_components'] ?? null, ['GAJI_POKOK', 'KINERJA', 'TRANSPORT', 'MAKAN']);
        $contractualFixedSalaryTotal = '0.00';
        $periodFixedSalaryTotal = '0.00';
        foreach ($absenceFixedCodes as $code) {
            $contractualFixedSalaryTotal = DecimalHelper::add($contractualFixedSalaryTotal, $contractualBaseByCode[$code] ?? '0.00', 2);
            $periodFixedSalaryTotal = DecimalHelper::add($periodFixedSalaryTotal, $proratedAmountByCode[$code] ?? '0.00', 2);
        }

        $stmtAbs = $this->db->prepare(
            "SELECT *
             FROM absence_records
             WHERE payroll_period_id = :pid
               AND employee_id = :emp_id
               AND status = 'APPROVED'
               AND (locked_by_batch_id IS NULL OR locked_by_batch_id = :batch_id)
             ORDER BY absence_date ASC, id ASC"
        );
        $stmtAbs->execute([
            ':pid' => $periodId,
            ':emp_id' => $employeeId,
            ':batch_id' => $batchId,
        ]);
        $absenceRows = $stmtAbs->fetchAll();

        $totalAbsentDays = '0.00';
        $lockedAbsenceIds = [];
        foreach ($absenceRows as $ab) {
            $days = DecimalHelper::normalize((string)$ab['days_count'], 2);
            if (DecimalHelper::isPositive($days)) {
                $totalAbsentDays = DecimalHelper::add($totalAbsentDays, $days, 2);
                $lockedAbsenceIds[] = (int)$ab['id'];
            }
        }

        $absenceDivisor = (string)max(1, (int)($policy['absence_divisor'] ?? 26));
        $absenceRatePerDay = DecimalHelper::div($contractualFixedSalaryTotal, $absenceDivisor, 4);
        if (DecimalHelper::isPositive($totalAbsentDays) && DecimalHelper::isPositive($contractualFixedSalaryTotal)) {
            $absDeduction = $roundItem(
                DecimalHelper::div(
                    DecimalHelper::mul($contractualFixedSalaryTotal, $totalAbsentDays, 4),
                    $absenceDivisor,
                    4
                )
            );
            if (DecimalHelper::isPositive($absDeduction)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['POT_ABSEN'] ?? null,
                    'item_code' => 'POT_ABSEN',
                    'item_name' => 'Potongan Ketidakhadiran (' . $totalAbsentDays . ' hari)',
                    'category' => 'DEDUCTION',
                    'component_group' => 'DEDUCTION',
                    'quantity' => $totalAbsentDays,
                    'rate' => $absenceRatePerDay,
                    'amount' => $absDeduction,
                    'is_prorated' => 0,
                    'source_type' => 'absence_records',
                    'source_id' => count($lockedAbsenceIds) === 1 ? $lockedAbsenceIds[0] : null,
                    'formula_note' => $totalAbsentDays . ' hr / ' . $absenceDivisor . ' × ' . DecimalHelper::formatRupiah($contractualFixedSalaryTotal, 0) . ' (tanpa bonus kehadiran)',
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        // ------------------------------------------------------------------
        // 8. BPJS Karyawan (Potongan) & BPJS Perusahaan (Informasi, Non-Transfer)
        // ------------------------------------------------------------------
        $bpjsCapMax = DecimalHelper::normalize((string)($policy['bpjs_salary_cap_max'] ?? '0.00'), 2);
        $bpjsTkEmployer = '0.00';
        $bpjsKesEmployer = '0.00';

        if (!empty($policy['bpjs_tk_enabled']) && !empty($employee['bpjs_tk_enabled'])) {
            $modeTk = strtoupper((string)($policy['bpjs_tk_mode'] ?? 'FIXED'));
            $empVal = DecimalHelper::normalize((string)($policy['bpjs_tk_emp_value'] ?? '0'), 4);
            $compVal = DecimalHelper::normalize((string)($policy['bpjs_tk_comp_value'] ?? '0'), 4);

            if ($modeTk === 'PERCENTAGE') {
                $tkCodes = PolicyModel::decodeJsonList($policy['bpjs_tk_base_components'] ?? null, ['GAJI_POKOK']);
                $tkBase = '0.00';
                foreach ($tkCodes as $c) {
                    $tkBase = DecimalHelper::add($tkBase, $proratedAmountByCode[$c] ?? '0.00', 2);
                }
                if (DecimalHelper::isPositive($bpjsCapMax) && DecimalHelper::compare($tkBase, $bpjsCapMax, 2) > 0) {
                    $tkBase = $bpjsCapMax;
                }
                $bpjsTkEmp = $roundItem(DecimalHelper::percentage($tkBase, $empVal, 4));
                $bpjsTkEmployer = DecimalHelper::percentage($tkBase, $compVal, 2);
                $tkNote = $empVal . '% × ' . DecimalHelper::formatRupiah($tkBase, 0) . ' (Perusahaan: ' . DecimalHelper::formatRupiah($bpjsTkEmployer, 0) . ')';
            } else {
                $bpjsTkEmp = $roundItem($empVal);
                $bpjsTkEmployer = DecimalHelper::normalize($compVal, 2);
                $tkNote = 'Nominal tetap BPJS TK (Perusahaan: ' . DecimalHelper::formatRupiah($bpjsTkEmployer, 0) . ')';
            }

            if (DecimalHelper::isPositive($bpjsTkEmp)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['BPJS_TK'] ?? null,
                    'item_code' => 'BPJS_TK',
                    'item_name' => 'Potongan BPJS Ketenagakerjaan (Karyawan)',
                    'category' => 'DEDUCTION',
                    'component_group' => 'DEDUCTION',
                    'quantity' => '1.00',
                    'rate' => $empVal,
                    'amount' => $bpjsTkEmp,
                    'is_prorated' => 0,
                    'source_type' => 'payroll_policies',
                    'source_id' => (int)$policy['id'],
                    'formula_note' => $tkNote,
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        if (!empty($policy['bpjs_kes_enabled']) && !empty($employee['bpjs_kes_enabled'])) {
            $modeKes = strtoupper((string)($policy['bpjs_kes_mode'] ?? 'FIXED'));
            $empVal = DecimalHelper::normalize((string)($policy['bpjs_kes_emp_value'] ?? '0'), 4);
            $compVal = DecimalHelper::normalize((string)($policy['bpjs_kes_comp_value'] ?? '0'), 4);

            if ($modeKes === 'PERCENTAGE') {
                $kesCodes = PolicyModel::decodeJsonList($policy['bpjs_kes_base_components'] ?? null, ['GAJI_POKOK']);
                $kesBase = '0.00';
                foreach ($kesCodes as $c) {
                    $kesBase = DecimalHelper::add($kesBase, $proratedAmountByCode[$c] ?? '0.00', 2);
                }
                if (DecimalHelper::isPositive($bpjsCapMax) && DecimalHelper::compare($kesBase, $bpjsCapMax, 2) > 0) {
                    $kesBase = $bpjsCapMax;
                }
                $bpjsKesEmp = $roundItem(DecimalHelper::percentage($kesBase, $empVal, 4));
                $bpjsKesEmployer = DecimalHelper::percentage($kesBase, $compVal, 2);
                $kesNote = $empVal . '% × ' . DecimalHelper::formatRupiah($kesBase, 0) . ' (Perusahaan: ' . DecimalHelper::formatRupiah($bpjsKesEmployer, 0) . ')';
            } else {
                $bpjsKesEmp = $roundItem($empVal);
                $bpjsKesEmployer = DecimalHelper::normalize($compVal, 2);
                $kesNote = 'Nominal tetap BPJS Kesehatan (Perusahaan: ' . DecimalHelper::formatRupiah($bpjsKesEmployer, 0) . ')';
            }

            if (DecimalHelper::isPositive($bpjsKesEmp)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['BPJS_KES'] ?? null,
                    'item_code' => 'BPJS_KES',
                    'item_name' => 'Potongan BPJS Kesehatan (Karyawan)',
                    'category' => 'DEDUCTION',
                    'component_group' => 'DEDUCTION',
                    'quantity' => '1.00',
                    'rate' => $empVal,
                    'amount' => $bpjsKesEmp,
                    'is_prorated' => 0,
                    'source_type' => 'payroll_policies',
                    'source_id' => (int)$policy['id'],
                    'formula_note' => $kesNote,
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        // ------------------------------------------------------------------
        // 9. Gross Income Sebelum Pajak & PPh21 Dinamis dari Kebijakan
        // ------------------------------------------------------------------
        $grossIncome = '0.00';
        foreach ($items as $item) {
            if ($item['category'] === 'EARNING') {
                $grossIncome = DecimalHelper::add($grossIncome, (string)$item['amount'], 2);
            }
        }

        $pph21Result = $this->calculatePph21($employee, $policy, $grossIncome, $roundItem);
        if (!empty($pph21Result['warning'])) {
            $warnings[] = $pph21Result['warning'];
        }
        if (DecimalHelper::isPositive($pph21Result['amount'])) {
            $items[] = [
                'component_type_id' => $componentTypesMap['PPH21'] ?? null,
                'item_code' => 'PPH21',
                'item_name' => 'Potongan PPh 21',
                'category' => 'DEDUCTION',
                'component_group' => 'DEDUCTION',
                'quantity' => '1.00',
                'rate' => DecimalHelper::normalize($pph21Result['rate'], 4),
                'amount' => $pph21Result['amount'],
                'is_prorated' => 0,
                'source_type' => 'payroll_policies',
                'source_id' => (int)$policy['id'],
                'formula_note' => $pph21Result['note'],
                'sort_order' => $sortCounter,
            ];
            $sortCounter += 10;
        }

        // ------------------------------------------------------------------
        // 10. Reservasi Cicilan Kasbon (TANPA Mengurangi Saldo Loans di Tahap DRAFT)
        // ------------------------------------------------------------------
        $reservedLoans = $this->loanService->calculateAndReserveForDraftRevision(
            $batchId,
            $revisionNo,
            $period,
            $employeeId,
            $divisionId,
            $userId,
            $payrollId > 0 ? $payrollId : null
        );
        foreach ($reservedLoans as $rl) {
            $resAmt = $roundItem((string)$rl['amount']);
            if (DecimalHelper::isPositive($resAmt)) {
                $items[] = [
                    'component_type_id' => $componentTypesMap['KASBON'] ?? null,
                    'item_code' => 'KASBON',
                    'item_name' => 'Cicilan Kasbon ' . $rl['loan_number'] . ' (Ke-' . $rl['installment_no'] . ')',
                    'category' => 'DEDUCTION',
                    'component_group' => 'DEDUCTION',
                    'quantity' => '1.00',
                    'rate' => DecimalHelper::normalize($resAmt, 4),
                    'amount' => $resAmt,
                    'is_prorated' => 0,
                    'source_type' => 'loan_installments',
                    'source_id' => (int)$rl['installment_id'],
                    'formula_note' => 'Reservasi cicilan batch #' . $batchId . ' rev ' . $revisionNo . ' (saldo dipotong saat FINALIZED)',
                    'sort_order' => $sortCounter,
                ];
                $sortCounter += 10;
            }
        }

        // ------------------------------------------------------------------
        // 11. Total Potongan, Net Pay & Pembulatan
        // ------------------------------------------------------------------
        $totalDeductions = '0.00';
        foreach ($items as $item) {
            if ($item['category'] === 'DEDUCTION') {
                $totalDeductions = DecimalHelper::add($totalDeductions, (string)$item['amount'], 2);
            }
        }

        $rawNetPay = DecimalHelper::sub($grossIncome, $totalDeductions, 2);
        $finalNetPay = $roundingScope === 'NET_PAY_ONLY'
            ? DecimalHelper::applyPolicyRounding($rawNetPay, $roundingMode)
            : $rawNetPay;
        $roundingAdjustment = DecimalHelper::sub($finalNetPay, $rawNetPay, 2);

        if (DecimalHelper::isNegative($finalNetPay, 2)) {
            $warnings[] = 'PERHATIAN: Gaji bersih bernilai negatif (' . DecimalHelper::formatRupiah($finalNetPay) . '). Batch tidak dapat difinalisasi sebelum dikoreksi.';
        }

        $bankSnapshot = $this->getPrimaryBankAccountSnapshot($employeeId);
        if ($bankSnapshot === null && DecimalHelper::isPositive($finalNetPay, 2)) {
            $warnings[] = 'Karyawan belum memiliki rekening bank utama aktif untuk transfer gaji.';
        }

        $baseSalarySnapshot = $proratedAmountByCode['GAJI_POKOK'] ?? '0.00';
        $calculationMeta = [
            'engine_version' => 'phase6-decimal-v1',
            'active_start_date' => $activeStartStr,
            'active_end_date' => $activeEndStr,
            'active_span_days' => $activeSpanDays,
            'total_period_days' => $totalPeriodDays,
            'prorate_ratio' => $prorateRatio,
            'effective_work_minutes' => $effectiveWorkMinutes,
            'work_minutes_source' => $workMinutesSource,
            'total_overtime_minutes' => $totalOtMinutes,
            'total_late_minutes' => $totalLateMinutes,
            'total_absent_days' => $totalAbsentDays,
            'contractual_base_by_code' => $contractualBaseByCode,
            'prorated_amount_by_code' => $proratedAmountByCode,
            'bpjs_tk_employer' => $bpjsTkEmployer,
            'bpjs_kes_employer' => $bpjsKesEmployer,
            'separate_spd_amount' => $separateSpdInfoTotal,
            'raw_net_pay' => $rawNetPay,
            'rounding_mode' => $roundingMode,
            'rounding_scope' => $roundingScope,
            'rounding_adjustment' => $roundingAdjustment,
            'pph21' => $pph21Result,
            'loan_reservations' => $reservedLoans,
            'warnings' => $warnings,
            'lock_targets' => [
                'overtime_ids' => $lockedOvertimeIds,
                'late_ids' => $lockedLateIds,
                'absence_ids' => $lockedAbsenceIds,
                'spd_ids' => array_values(array_unique($lockedSpdIds)),
                'spd_settlement_ids' => array_values(array_unique($lockedSpdSettlementIds)),
            ],
        ];

        return [
            'employee_id' => $employeeId,
            'division_id' => $divisionId,
            'prorate_ratio' => $prorateRatio,
            'active_span_days' => $activeSpanDays,
            'total_period_days' => $totalPeriodDays,
            'effective_work_minutes' => $effectiveWorkMinutes,
            'base_salary_snapshot' => $baseSalarySnapshot,
            'fixed_salary_total' => $periodFixedSalaryTotal,
            'gross_income' => $grossIncome,
            'total_deductions' => $totalDeductions,
            'bpjs_tk_employer' => $bpjsTkEmployer,
            'bpjs_kes_employer' => $bpjsKesEmployer,
            'separate_spd_amount' => $separateSpdInfoTotal,
            'rounding_adjustment' => $roundingAdjustment,
            'net_pay' => $finalNetPay,
            'bank_account_snapshot' => $bankSnapshot,
            'calculation_meta' => $calculationMeta,
            'items' => $items,
            'reserved_loans' => $reservedLoans,
            'lock_targets' => $calculationMeta['lock_targets'],
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calculatePph21(array $employee, array $policy, string $grossIncome, callable $roundItem): array
    {
        $enabled = !empty($policy['pph21_enabled']);
        $method = strtoupper((string)($policy['pph21_method'] ?? 'NONE'));
        $needsValidation = !isset($policy['pph21_needs_validation']) || !empty($policy['pph21_needs_validation']) || empty($policy['pph21_validated_by']);

        if (!$enabled || $method === 'NONE') {
            return [
                'enabled' => false,
                'method' => 'NONE',
                'needs_validation' => false,
                'rate' => '0.0000',
                'amount' => '0.00',
                'note' => 'PPh 21 nonaktif pada kebijakan',
                'warning' => null,
            ];
        }

        $params = PolicyModel::decodeJsonAssoc($policy['pph21_params'] ?? null, []);
        $warning = $needsValidation
            ? 'Konfigurasi PPh 21 masih berstatus PERLU VALIDASI (batch belum boleh difinalisasi sebelum PPh 21 divalidasi).'
            : null;

        if ($method === 'MANUAL') {
            $empIdKey = (string)$employee['id'];
            $manualMap = is_array($params['manual_overrides'] ?? null) ? $params['manual_overrides'] : [];
            $amt = isset($manualMap[$empIdKey]) ? DecimalHelper::normalize((string)$manualMap[$empIdKey], 2) : '0.00';
            return [
                'enabled' => true,
                'method' => $method,
                'needs_validation' => $needsValidation,
                'rate' => DecimalHelper::normalize($amt, 4),
                'amount' => $roundItem($amt),
                'note' => 'PPh 21 Manual dari parameter kebijakan',
                'warning' => $warning,
            ];
        }

        if ($method === 'FLAT_PERCENTAGE') {
            $pct = DecimalHelper::normalize((string)($params['flat_rate_percent'] ?? '0'), 4);
            $amt = $roundItem(DecimalHelper::percentage($grossIncome, $pct, 4));
            return [
                'enabled' => true,
                'method' => $method,
                'needs_validation' => $needsValidation,
                'rate' => $pct,
                'amount' => $amt,
                'note' => 'Flat ' . $pct . '% × bruto ' . DecimalHelper::formatRupiah($grossIncome, 0),
                'warning' => $warning,
            ];
        }

        if ($method === 'TER_PP58_2023') {
            $ptkp = $employee['ptkp_status'] ?? null;
            $terCat = $this->resolveTerCategory(is_string($ptkp) ? $ptkp : null, (string)($params['ter_category_default'] ?? 'A'));
            $customRates = is_array($params['ter_rates'][$terCat] ?? null) ? $params['ter_rates'][$terCat] : null;

            $ratePct = $this->lookupTerRate($terCat, $grossIncome, $customRates);
            $amt = $roundItem(DecimalHelper::percentage($grossIncome, $ratePct, 4));

            if (!$customRates && $warning === null) {
                $warning = 'Tabel tarif TER PP 58/2023 lengkap belum diisi pada pph21_params kebijakan; memakai tabel lapisan dasar kebijakan.';
            }

            return [
                'enabled' => true,
                'method' => $method,
                'needs_validation' => $needsValidation,
                'rate' => DecimalHelper::normalize($ratePct, 4),
                'amount' => $amt,
                'note' => 'TER Kategori ' . $terCat . ' (' . $ratePct . '%, PTKP: ' . ($ptkp ?: 'Default') . ')',
                'warning' => $warning,
            ];
        }

        // PROGRESSIVE_PASAL_17
        $ptkp = is_string($employee['ptkp_status'] ?? null) ? (string)$employee['ptkp_status'] : null;
        $ptkpMap = is_array($params['ptkp_annual'] ?? null) ? $params['ptkp_annual'] : [];
        $ptkpAnnual = $this->resolveAnnualPtkp($ptkp, $ptkpMap);

        $bjPct = DecimalHelper::normalize((string)($params['biaya_jabatan_rate_percent'] ?? '5'), 2);
        $bjCap = DecimalHelper::normalize((string)($params['biaya_jabatan_cap_monthly'] ?? '500000.00'), 2);
        $biayaJabatan = DecimalHelper::min($bjCap, DecimalHelper::percentage($grossIncome, $bjPct, 2), 2);
        $netMonthly = DecimalHelper::max('0.00', DecimalHelper::sub($grossIncome, $biayaJabatan, 2), 2);
        $netAnnual = DecimalHelper::mul($netMonthly, '12', 2);

        $usePtkp = !isset($policy['pph21_use_ptkp']) || !empty($policy['pph21_use_ptkp']);
        $pkpRaw = $usePtkp ? DecimalHelper::max('0.00', DecimalHelper::sub($netAnnual, $ptkpAnnual, 2), 2) : $netAnnual;
        $pkp = DecimalHelper::floorUnit($pkpRaw, 1000);

        $customBrackets = is_array($params['progressive_brackets'] ?? null) ? $params['progressive_brackets'] : null;
        $annualTax = $this->calculateProgressivePasal17($pkp, $customBrackets);
        $monthlyTax = $roundItem(DecimalHelper::div($annualTax, '12', 4));

        return [
            'enabled' => true,
            'method' => $method,
            'needs_validation' => $needsValidation,
            'rate' => '0.0000',
            'amount' => $monthlyTax,
            'note' => 'Pasal 17 (PKP tahunan ' . DecimalHelper::formatRupiah($pkp, 0) . ')',
            'warning' => $warning,
        ];
    }

    private function resolveTerCategory(?string $ptkp, string $fallback): string
    {
        return match ($ptkp) {
            'TK/0', 'TK/1', 'K/0' => 'A',
            'TK/2', 'TK/3', 'K/1', 'K/2' => 'B',
            'K/3' => 'C',
            default => in_array(strtoupper($fallback), ['A', 'B', 'C'], true) ? strtoupper($fallback) : 'A',
        };
    }

    private function lookupTerRate(string $category, string $grossIncome, ?array $customBrackets): string
    {
        if (is_array($customBrackets) && $customBrackets !== []) {
            foreach ($customBrackets as $br) {
                $maxGross = isset($br['max']) && $br['max'] !== null && $br['max'] !== '' ? (string)$br['max'] : null;
                $rate = DecimalHelper::normalize((string)($br['rate'] ?? '0'), 2);
                if ($maxGross === null || DecimalHelper::compare($grossIncome, $maxGross, 2) <= 0) {
                    return $rate;
                }
            }
            $last = end($customBrackets);
            return DecimalHelper::normalize((string)($last['rate'] ?? '0'), 2);
        }

        $defaults = [
            'A' => [
                ['5400000', '0.00'], ['5650000', '0.25'], ['5950000', '0.50'], ['6300000', '0.75'],
                ['6750000', '1.00'], ['7500000', '1.25'], ['8550000', '1.50'], ['9650000', '1.75'],
                ['10050000', '2.00'], ['10700000', '2.50'], ['11600000', '3.00'], ['12500000', '3.50'],
                ['13750000', '4.00'], ['15100000', '5.00'], ['16950000', '6.00'], ['19750000', '7.00'],
                [null, '8.00'],
            ],
            'B' => [
                ['6200000', '0.00'], ['6500000', '0.25'], ['6850000', '0.50'], ['7300000', '0.75'],
                ['9200000', '1.00'], ['10750000', '1.50'], ['11250000', '2.00'], ['12600000', '3.00'],
                ['13600000', '4.00'], ['15600000', '5.00'], [null, '6.00'],
            ],
            'C' => [
                ['6600000', '0.00'], ['6950000', '0.25'], ['7350000', '0.50'], ['8900000', '1.00'],
                ['10950000', '1.50'], ['12050000', '2.00'], ['14100000', '3.00'], ['16100000', '5.00'],
                [null, '6.00'],
            ],
        ];

        $rows = $defaults[$category] ?? $defaults['A'];
        foreach ($rows as [$max, $rate]) {
            if ($max === null || DecimalHelper::compare($grossIncome, $max, 2) <= 0) {
                return $rate;
            }
        }
        return '0.00';
    }

    private function resolveAnnualPtkp(?string $ptkp, array $overrideMap = []): string
    {
        if ($ptkp !== null && isset($overrideMap[$ptkp])) {
            return DecimalHelper::normalize((string)$overrideMap[$ptkp], 2);
        }

        return match ($ptkp) {
            'TK/1', 'K/0' => '58500000.00',
            'TK/2', 'K/1' => '63000000.00',
            'TK/3', 'K/2' => '67500000.00',
            'K/3' => '72000000.00',
            default => '54000000.00',
        };
    }

    private function calculateProgressivePasal17(string $pkp, ?array $customBrackets = null): string
    {
        $brackets = [];
        if (is_array($customBrackets) && $customBrackets !== []) {
            foreach ($customBrackets as $br) {
                $brackets[] = [
                    isset($br['limit']) && $br['limit'] !== null && $br['limit'] !== '' ? (string)$br['limit'] : null,
                    (string)($br['rate_percent'] ?? '0'),
                ];
            }
        } else {
            $brackets = [
                ['60000000.00', '5'],
                ['190000000.00', '15'],
                ['250000000.00', '25'],
                ['4500000000.00', '30'],
                [null, '35'],
            ];
        }

        $tax = '0.00';
        $remaining = $pkp;
        foreach ($brackets as [$limit, $ratePercent]) {
            if (!DecimalHelper::isPositive($remaining, 2)) {
                break;
            }
            $slice = $limit === null ? $remaining : DecimalHelper::min($remaining, $limit, 2);
            $tax = DecimalHelper::add($tax, DecimalHelper::percentage($slice, $ratePercent, 2), 2);
            $remaining = DecimalHelper::sub($remaining, $slice, 2);
        }

        return $tax;
    }

    /**
     * @return array<string, int>
     */
    private function loadComponentTypeIdMap(int $divisionId): array
    {
        $stmt = $this->db->prepare(
            'SELECT id, code, division_id
             FROM salary_component_types
             WHERE is_active = 1
               AND (division_id IS NULL OR division_id = :div_id)
             ORDER BY (division_id IS NULL) ASC, id ASC'
        );
        $stmt->execute([':div_id' => $divisionId]);
        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $code = strtoupper((string)$row['code']);
            if (!isset($map[$code])) {
                $map[$code] = (int)$row['id'];
            }
        }
        return $map;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getPrimaryBankAccountSnapshot(int $employeeId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, bank_name, account_holder_name, account_number, is_primary, is_active
             FROM bank_accounts
             WHERE employee_id = :emp_id AND is_active = 1
             ORDER BY is_primary DESC, id ASC
             LIMIT 1'
        );
        $stmt->execute([':emp_id' => $employeeId]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'bank_account_id' => (int)$row['id'],
            'bank_name' => (string)$row['bank_name'],
            'account_holder_name' => (string)$row['account_holder_name'],
            'account_number' => (string)$row['account_number'],
            'is_primary' => (int)$row['is_primary'] === 1,
        ];
    }
}
