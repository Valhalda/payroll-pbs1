<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PolicyModel;

/**
 * Mesin Simulasi Komponen Gaji (Modul D — Phase 4)
 * Bersifat MURNI KALKULASI / PREVIEW:
 * - Tidak menyimpan transaksi payroll, batch, slip resmi, atau angsuran kasbon.
 * - Tidak mencampur SPD yang dibayar terpisah ke dalam total transfer gaji.
 */
final class SalarySimulationService
{
    public static function roundAmount(float $value, string $mode): float
    {
        return match ($mode) {
            'ROUND_1' => round($value, 0),
            'ROUND_100' => round($value / 100) * 100,
            'ROUND_1000' => round($value / 1000) * 1000,
            'FLOOR_100' => floor($value / 100) * 100,
            'CEIL_100' => ceil($value / 100) * 100,
            default => round($value, 2),
        };
    }

    /**
     * @param array<string, mixed> $employee
     * @param array<int, array<string, mixed>> $activeComponents
     * @param array<string, mixed> $policy
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function simulate(array $employee, array $activeComponents, array $policy, array $input): array
    {
        $warnings = [];
        $roundingMode = (string)($policy['rounding_mode'] ?? 'NONE');
        $roundingScope = (string)($policy['rounding_scope'] ?? 'NET_PAY_ONLY');
        $roundItem = static fn(float $val): float => $roundingScope === 'PER_ITEM'
            ? self::roundAmount($val, $roundingMode)
            : round($val, 2);

        // 1. Peta komponen aktif karyawan
        $amountByCode = [];
        $baseEarnings = [];
        $recurringDeductions = [];

        foreach ($activeComponents as $comp) {
            $code = strtoupper((string)$comp['component_code']);
            $amt = max(0.0, (float)$comp['amount']);
            $amountByCode[$code] = ($amountByCode[$code] ?? 0.0) + $amt;

            if ((string)$comp['component_category'] === 'EARNING') {
                $baseEarnings[] = [
                    'code' => $code,
                    'name' => (string)$comp['component_name'],
                    'group' => (string)($comp['component_group'] ?? 'FIXED_EARNING'),
                    'amount' => $amt,
                ];
            } else {
                // Hindari duplikasi komponen yang dihitung via kebijakan (POT_ABSEN, POT_TELAT, BPJS_TK, BPJS_KES, PPH21)
                if (!in_array($code, ['POT_ABSEN', 'POT_TELAT', 'BPJS_TK', 'BPJS_KES', 'PPH21'], true)) {
                    $recurringDeductions[] = [
                        'code' => $code,
                        'name' => (string)$comp['component_name'],
                        'amount' => $amt,
                    ];
                }
            }
        }

        // 2. Parameter Menit Kerja Bulanan (Dinamis atau Tervalidasi — TIDAK mengunci 12480)
        $workingDays = max(1, (int)($input['working_days'] ?? 26));
        $workHoursPerDay = max(0.5, (float)($input['work_hours_per_day'] ?? ($policy['default_work_hours_per_day'] ?? 8.0)));
        $dynamicMinutes = (int)round($workingDays * $workHoursPerDay * 60);

        $workMinutesSource = (string)($input['work_minutes_source'] ?? 'DYNAMIC_PERIOD');
        $policyLateMinutes = isset($policy['late_work_minutes_monthly']) && $policy['late_work_minutes_monthly'] !== null
            ? (int)$policy['late_work_minutes_monthly']
            : null;
        $policyLateValidated = !empty($policy['late_minutes_validated']);

        if ($workMinutesSource === 'POLICY_VALIDATED' && $policyLateMinutes !== null && $policyLateMinutes > 0) {
            $totalWorkMinutes = $policyLateMinutes;
            $minutesLabel = 'Konfigurasi Kebijakan (' . number_format($totalWorkMinutes, 0, ',', '.') . ' menit)';
            if (!$policyLateValidated) {
                $warnings[] = 'Nilai menit kerja bulanan pada kebijakan belum ditandai tervalidasi oleh perusahaan.';
            }
        } elseif ($workMinutesSource === 'MANUAL_MINUTES' && (int)($input['manual_total_work_minutes'] ?? 0) > 0) {
            $totalWorkMinutes = (int)$input['manual_total_work_minutes'];
            $minutesLabel = 'Input Manual Simulasi (' . number_format($totalWorkMinutes, 0, ',', '.') . ' menit)';
            $warnings[] = 'Simulasi menggunakan total menit kerja manual.';
        } else {
            $totalWorkMinutes = max(1, $dynamicMinutes);
            $minutesLabel = 'Dinamis Periode (' . $workingDays . ' hari × ' . $workHoursPerDay . ' jam × 60 = ' . number_format($totalWorkMinutes, 0, ',', '.') . ' menit)';
        }

        // 3. Keterlambatan
        $lateBaseCodes = PolicyModel::decodeJsonList($policy['late_base_components'] ?? null, ['KINERJA', 'TRANSPORT', 'MAKAN']);
        $lateBaseTotal = 0.0;
        foreach ($lateBaseCodes as $code) {
            $lateBaseTotal += ($amountByCode[$code] ?? 0.0);
        }
        $lateMinutes = max(0, (int)($input['late_minutes'] ?? 0));
        $lateRatePerMinute = $totalWorkMinutes > 0 ? ($lateBaseTotal / $totalWorkMinutes) : 0.0;
        $lateDeduction = $lateMinutes > 0 ? $roundItem($lateRatePerMinute * $lateMinutes) : 0.0;

        // 4. Ketidakhadiran (mengurangi gaji bersih tepat 1 kali, tanpa bonus kehadiran)
        $absenceFixedCodes = PolicyModel::decodeJsonList($policy['absence_fixed_components'] ?? null, ['GAJI_POKOK', 'KINERJA', 'TRANSPORT', 'MAKAN']);
        $fixedSalaryTotal = 0.0;
        foreach ($absenceFixedCodes as $code) {
            $fixedSalaryTotal += ($amountByCode[$code] ?? 0.0);
        }
        $absenceDivisor = max(1, (int)($policy['absence_divisor'] ?? 26));
        $absentDays = max(0.0, (float)($input['absent_days'] ?? 0));
        $absenceRatePerDay = $fixedSalaryTotal / $absenceDivisor;
        $absenceDeduction = $absentDays > 0 ? $roundItem($absenceRatePerDay * $absentDays) : 0.0;

        // 5. Lembur
        $overtimeBaseCode = strtoupper((string)($policy['overtime_base_code'] ?? 'GAJI_POKOK'));
        $overtimeBaseAmount = $amountByCode[$overtimeBaseCode] ?? 0.0;
        $overtimeMultiplier = max(0.1, (float)($policy['overtime_multiplier'] ?? 1.5));
        $overtimeDivisor = max(1, (int)($policy['overtime_divisor'] ?? 173));
        $overtimeHours = max(0.0, (float)($input['overtime_hours'] ?? 0));
        $overtimeHourlyRate = $overtimeMultiplier * (1.0 / $overtimeDivisor) * $overtimeBaseAmount;
        $overtimePay = $overtimeHours > 0 ? $roundItem($overtimeHourlyRate * $overtimeHours) : 0.0;

        // 6. Tambahan Variabel Simulasi & Pemisahan SPD
        $incentiveAmount = max(0.0, (float)($input['incentive_amount'] ?? 0));
        $spdPayrollReimburse = max(0.0, (float)($input['spd_payroll_reimburse'] ?? 0));
        // SPD yang dibayar terpisah TIDAK BOLEH masuk ke total pendapatan atau transfer gaji!
        $spdSeparateReimburse = max(0.0, (float)($input['spd_separate_reimburse'] ?? 0));
        $spdGantunganDeduction = max(0.0, (float)($input['spd_gantungan_deduction'] ?? 0));

        // 7. BPJS Ketenagakerjaan & BPJS Kesehatan
        $bpjsCapMax = max(0.0, (float)($policy['bpjs_salary_cap_max'] ?? 0));

        $bpjsTkEmp = 0.0;
        $bpjsTkComp = 0.0;
        $bpjsTkActive = !empty($policy['bpjs_tk_enabled']) && !empty($employee['bpjs_tk_enabled']);
        if ($bpjsTkActive) {
            $modeTk = (string)($policy['bpjs_tk_mode'] ?? 'FIXED');
            $valEmp = max(0.0, (float)($policy['bpjs_tk_emp_value'] ?? 0));
            $valComp = max(0.0, (float)($policy['bpjs_tk_comp_value'] ?? 0));
            if ($modeTk === 'PERCENTAGE') {
                $tkCodes = PolicyModel::decodeJsonList($policy['bpjs_tk_base_components'] ?? null, ['GAJI_POKOK']);
                $tkBase = 0.0;
                foreach ($tkCodes as $c) {
                    $tkBase += ($amountByCode[$c] ?? 0.0);
                }
                if ($bpjsCapMax > 0 && $tkBase > $bpjsCapMax) {
                    $tkBase = $bpjsCapMax;
                }
                $bpjsTkEmp = $roundItem($tkBase * ($valEmp / 100.0));
                $bpjsTkComp = round($tkBase * ($valComp / 100.0), 2);
            } else {
                $bpjsTkEmp = $roundItem($valEmp);
                $bpjsTkComp = round($valComp, 2);
            }
        }

        $bpjsKesEmp = 0.0;
        $bpjsKesComp = 0.0;
        $bpjsKesActive = !empty($policy['bpjs_kes_enabled']) && !empty($employee['bpjs_kes_enabled']);
        if ($bpjsKesActive) {
            $modeKes = (string)($policy['bpjs_kes_mode'] ?? 'FIXED');
            $valEmp = max(0.0, (float)($policy['bpjs_kes_emp_value'] ?? 0));
            $valComp = max(0.0, (float)($policy['bpjs_kes_comp_value'] ?? 0));
            if ($modeKes === 'PERCENTAGE') {
                $kesCodes = PolicyModel::decodeJsonList($policy['bpjs_kes_base_components'] ?? null, ['GAJI_POKOK']);
                $kesBase = 0.0;
                foreach ($kesCodes as $c) {
                    $kesBase += ($amountByCode[$c] ?? 0.0);
                }
                if ($bpjsCapMax > 0 && $kesBase > $bpjsCapMax) {
                    $kesBase = $bpjsCapMax;
                }
                $bpjsKesEmp = $roundItem($kesBase * ($valEmp / 100.0));
                $bpjsKesComp = round($kesBase * ($valComp / 100.0), 2);
            } else {
                $bpjsKesEmp = $roundItem($valEmp);
                $bpjsKesComp = round($valComp, 2);
            }
        }

        // 8. Total Pendapatan Bruto Payroll (TIDAK menyertakan $spdSeparateReimburse)
        $baseEarningsTotal = 0.0;
        foreach ($baseEarnings as $eItem) {
            $baseEarningsTotal += $eItem['amount'];
        }
        $grossIncome = round($baseEarningsTotal + $overtimePay + $incentiveAmount + $spdPayrollReimburse, 2);

        // 9. Simulasi PPh21 (Selalu diberi status validasi — tidak diklaim resmi jika belum divalidasi)
        $pph21Enabled = !empty($policy['pph21_enabled']);
        $pph21Method = (string)($policy['pph21_method'] ?? 'NONE');
        $pph21NeedsValidation = !isset($policy['pph21_needs_validation']) || !empty($policy['pph21_needs_validation']);
        $pph21Params = PolicyModel::decodeJsonAssoc($policy['pph21_params'] ?? null, [
            'flat_rate_percent' => 0,
            'ter_category_default' => 'A',
        ]);
        $pph21Amount = 0.0;
        $pph21Detail = 'Nonaktif';

        if ($pph21Enabled && $pph21Method !== 'NONE') {
            if ($pph21NeedsValidation) {
                $warnings[] = 'Konfigurasi PPh21 berstatus PERLU VALIDASI dan bukan merupakan perhitungan pajak resmi sebelum disahkan perusahaan/konsultan pajak.';
            }

            if ($pph21Method === 'MANUAL') {
                $pph21Amount = $roundItem(max(0.0, (float)($input['manual_pph21_override'] ?? 0)));
                $pph21Detail = 'Input Manual Simulasi';
            } elseif ($pph21Method === 'FLAT_PERCENTAGE') {
                $ratePct = max(0.0, (float)($pph21Params['flat_rate_percent'] ?? 0));
                $pph21Amount = $roundItem($grossIncome * ($ratePct / 100.0));
                $pph21Detail = 'Persentase Flat Simulasi (' . $ratePct . '%)';
            } elseif ($pph21Method === 'TER_PP58_2023') {
                $ptkp = $employee['ptkp_status'] ?? null;
                $terCat = $this->resolveTerCategory($ptkp, (string)($pph21Params['ter_category_default'] ?? 'A'));
                if ($ptkp === null || $ptkp === '') {
                    $warnings[] = 'Status PTKP karyawan belum dikonfirmasi (NULL); simulasi TER memakai kategori default ' . $terCat . '.';
                }
                $terRate = $this->estimateTerRate($terCat, $grossIncome);
                $pph21Amount = $roundItem($grossIncome * ($terRate / 100.0));
                $pph21Detail = 'Estimasi TER Kategori ' . $terCat . ' (' . $terRate . '%, PTKP: ' . ($ptkp ?: 'Belum dikonfirmasi') . ')';
            } elseif ($pph21Method === 'PROGRESSIVE_PASAL_17') {
                $ptkp = $employee['ptkp_status'] ?? null;
                $ptkpAnnual = $this->resolveAnnualPtkp($ptkp);
                if ($ptkp === null || $ptkp === '') {
                    $warnings[] = 'Status PTKP karyawan belum dikonfirmasi (NULL); estimasi Pasal 17 memakai PTKP dasar TK/0 (Rp 54.000.000/thn) khusus simulasi.';
                }
                $biayaJabatanMonthly = min(500000.0, $grossIncome * 0.05);
                $netAnnual = max(0.0, ($grossIncome - $biayaJabatanMonthly) * 12.0);
                $pkp = max(0.0, floor(max(0.0, $netAnnual - $ptkpAnnual) / 1000.0) * 1000.0);
                $annualTax = $this->calculateProgressivePasal17($pkp);
                $pph21Amount = $roundItem($annualTax / 12.0);
                $pph21Detail = 'Estimasi Progresif Pasal 17 (PKP tahunan: Rp ' . number_format($pkp, 0, ',', '.') . ')';
            }
        }

        // 10. Total Potongan & Gaji Bersih Transfer
        $recurringTotal = 0.0;
        foreach ($recurringDeductions as $dItem) {
            $recurringTotal += $dItem['amount'];
        }

        $totalDeductions = round(
            $recurringTotal + $lateDeduction + $absenceDeduction + $spdGantunganDeduction + $bpjsTkEmp + $bpjsKesEmp + $pph21Amount,
            2
        );

        $rawNetPay = $grossIncome - $totalDeductions;
        $finalNetPay = $roundingScope === 'NET_PAY_ONLY'
            ? self::roundAmount($rawNetPay, $roundingMode)
            : round($rawNetPay, 2);
        $roundingAdjustment = round($finalNetPay - $rawNetPay, 2);

        return [
            'is_simulation' => true,
            'persisted' => false,
            'warnings' => $warnings,
            'base_earnings' => $baseEarnings,
            'recurring_deductions' => $recurringDeductions,
            'minutes_info' => [
                'source' => $workMinutesSource,
                'label' => $minutesLabel,
                'total_work_minutes' => $totalWorkMinutes,
                'working_days' => $workingDays,
                'work_hours_per_day' => $workHoursPerDay,
                'policy_late_validated' => $policyLateValidated,
            ],
            'late' => [
                'base_codes' => $lateBaseCodes,
                'base_total' => $lateBaseTotal,
                'minutes' => $lateMinutes,
                'rate_per_minute' => $lateRatePerMinute,
                'deduction' => $lateDeduction,
            ],
            'absence' => [
                'fixed_codes' => $absenceFixedCodes,
                'fixed_total' => $fixedSalaryTotal,
                'divisor' => $absenceDivisor,
                'days' => $absentDays,
                'rate_per_day' => $absenceRatePerDay,
                'deduction' => $absenceDeduction,
                'bonus' => 0.0,
            ],
            'overtime' => [
                'base_code' => $overtimeBaseCode,
                'base_amount' => $overtimeBaseAmount,
                'multiplier' => $overtimeMultiplier,
                'divisor' => $overtimeDivisor,
                'hours' => $overtimeHours,
                'hourly_rate' => $overtimeHourlyRate,
                'pay' => $overtimePay,
            ],
            'variable_earnings' => [
                'incentive_amount' => $incentiveAmount,
                'spd_payroll_reimburse' => $spdPayrollReimburse,
            ],
            'spd_deduction' => [
                'spd_gantungan_deduction' => $spdGantunganDeduction,
            ],
            'separate_payments' => [
                'spd_separate_reimburse' => $spdSeparateReimburse,
                'included_in_payroll_transfer' => false,
                'note' => 'SPD dibayar terpisah dicatat di modul pembayaran terpisah dan TIDAK dimasukkan ke total transfer gaji.',
            ],
            'bpjs' => [
                'tk_active' => $bpjsTkActive,
                'tk_employee' => $bpjsTkEmp,
                'tk_company' => $bpjsTkComp,
                'kes_active' => $bpjsKesActive,
                'kes_employee' => $bpjsKesEmp,
                'kes_company' => $bpjsKesComp,
            ],
            'pph21' => [
                'enabled' => $pph21Enabled,
                'method' => $pph21Method,
                'needs_validation' => $pph21NeedsValidation,
                'amount' => $pph21Amount,
                'detail' => $pph21Detail,
            ],
            'summary' => [
                'gross_income' => $grossIncome,
                'total_deductions' => $totalDeductions,
                'raw_net_pay' => round($rawNetPay, 2),
                'rounding_mode' => $roundingMode,
                'rounding_scope' => $roundingScope,
                'rounding_adjustment' => $roundingAdjustment,
                'net_pay_transfer' => $finalNetPay,
            ],
        ];
    }

    private function resolveTerCategory(?string $ptkp, string $fallback): string
    {
        return match ($ptkp) {
            'TK/0', 'TK/1', 'K/0' => 'A',
            'TK/2', 'TK/3', 'K/1', 'K/2' => 'B',
            'K/3' => 'C',
            default => in_array($fallback, ['A', 'B', 'C'], true) ? $fallback : 'A',
        };
    }

    /**
     * Estimasi ringkas lapisan awal TER PP 58/2023 untuk keperluan simulasi (wajib validasi konsultan pajak).
     */
    private function estimateTerRate(string $category, float $gross): float
    {
        if ($category === 'A') {
            if ($gross <= 5400000) return 0.0;
            if ($gross <= 5650000) return 0.25;
            if ($gross <= 5950000) return 0.5;
            if ($gross <= 6300000) return 0.75;
            if ($gross <= 6750000) return 1.0;
            if ($gross <= 7500000) return 1.25;
            if ($gross <= 8550000) return 1.5;
            if ($gross <= 9650000) return 1.75;
            if ($gross <= 10050000) return 2.0;
            if ($gross <= 10700000) return 2.5;
            if ($gross <= 11600000) return 3.0;
            if ($gross <= 12500000) return 3.5;
            if ($gross <= 13750000) return 4.0;
            if ($gross <= 15100000) return 5.0;
            if ($gross <= 16950000) return 6.0;
            if ($gross <= 19750000) return 7.0;
            return 8.0;
        }
        if ($category === 'B') {
            if ($gross <= 6200000) return 0.0;
            if ($gross <= 6500000) return 0.25;
            if ($gross <= 6850000) return 0.5;
            if ($gross <= 7300000) return 0.75;
            if ($gross <= 9200000) return 1.0;
            if ($gross <= 10750000) return 1.5;
            if ($gross <= 11250000) return 2.0;
            if ($gross <= 12600000) return 3.0;
            if ($gross <= 13600000) return 4.0;
            if ($gross <= 15600000) return 5.0;
            return 6.0;
        }
        if ($gross <= 6600000) return 0.0;
        if ($gross <= 6950000) return 0.25;
        if ($gross <= 7350000) return 0.5;
        if ($gross <= 8900000) return 1.0;
        if ($gross <= 10950000) return 1.5;
        if ($gross <= 12050000) return 2.0;
        if ($gross <= 14100000) return 3.0;
        if ($gross <= 16100000) return 5.0;
        return 6.0;
    }

    private function resolveAnnualPtkp(?string $ptkp): float
    {
        return match ($ptkp) {
            'TK/1' => 58500000.0,
            'TK/2' => 63000000.0,
            'TK/3' => 67500000.0,
            'K/0' => 58500000.0,
            'K/1' => 63000000.0,
            'K/2' => 67500000.0,
            'K/3' => 72000000.0,
            default => 54000000.0,
        };
    }

    private function calculateProgressivePasal17(float $pkp): float
    {
        $tax = 0.0;
        $remaining = $pkp;
        $brackets = [
            [60000000.0, 0.05],
            [190000000.0, 0.15],
            [250000000.0, 0.25],
            [4500000000.0, 0.30],
            [PHP_FLOAT_MAX, 0.35],
        ];
        foreach ($brackets as [$limit, $rate]) {
            if ($remaining <= 0) {
                break;
            }
            $slice = min($remaining, $limit);
            $tax += $slice * $rate;
            $remaining -= $slice;
        }
        return $tax;
    }
}
