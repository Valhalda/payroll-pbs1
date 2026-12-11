<?php

/**
 * Skrip Verifikasi Phase 6 (Jalankan di XAMPP Windows via: php tests/phase6_verify.php)
 *
 * Menguji seluruh alur Phase 6 secara end-to-end tanpa merusak data nyata:
 * 1. Schema, tabel, kolom, & index Phase 6 tersedia (PolicyModel::hasPhase6Schema).
 * 2. DecimalHelper (presisi desimal tanpa float PHP & pembulatan HALF_UP / ROUND_100).
 * 3. Eligible employees, prorata tanggal masuk/arsip, multi-versi komponen efektif,
 *    serta isolasi item APPROVED vs DRAFT/REJECTED & pemisahan SPD PAYROLL vs SEPARATE.
 * 4. BPJS karyawan vs perusahaan (non-transfer) & PPh 21 gate validasi.
 * 5. Reservasi kasbon pada tahap DRAFT (tanpa memotong loans.remaining_balance / loan_ledger)
 *    serta recalculate revisi baru yang melepaskan reservasi lama tanpa bentrok.
 * 6. Workflow pengajuan, penguncian operasional (tanpa menyentuh is_locked Phase 5),
 *    permintaan revisi, otorisasi role (DIREKTUR vs admin divisi) & isolasi divisi.
 * 7. Hard gate finalisasi (wajib periode CLOSED & PPh 21 tervalidasi), pemotongan kasbon atomik
 *    saat FINALIZED, & integritas snapshot SHA-256 (FINAL_BATCH_SNAPSHOT & EMPLOYEE_SLIP_SNAPSHOT).
 * 8. Pembayaran transfer gaji terverifikasi, status batch FINALIZED -> PAID, blokir reopen saat
 *    ada transfer COMPLETED, reversal non-destruktif (PAYROLL_REVERSAL), & tautan reference_payment_id.
 * 9. Reopen batch oleh Direktur, reversal saldo kasbon & rekomputasi angsuran (REOPEN_REVERSAL),
 *    pelepasan lock batch operasional tanpa menyentuh is_locked Phase 5, & rollback transaksi aman.
 * 10. Verifikasi data slip resmi dari snapshot terverifikasi + status dependency Dompdf & PhpSpreadsheet.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya dapat dijalankan melalui CLI.');
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(BASE_PATH);

$composerAutoload = BASE_PATH . '/vendor/autoload.php';
if (is_file($composerAutoload)) {
    require_once $composerAutoload;
}

use App\Core\Database;
use App\Helpers\DecimalHelper;
use App\Models\BankAccountModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryComponentModel;
use App\Models\LateAbsenceModel;
use App\Models\LoanModel;
use App\Models\OvertimeModel;
use App\Models\PayrollBatchModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use App\Models\SalaryComponentModel;
use App\Models\SpdModel;
use App\Services\PayrollApprovalService;
use App\Services\PayrollBatchService;
use App\Services\PayrollPaymentService;
use App\Services\PayrollPdfService;
use App\Services\PayrollSnapshotService;
use App\Services\TransferRecapExportService;

$passed = 0;
$failed = 0;

function p6Assert(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== VERIFIKASI PHASE 6 — PAYROLL PROCESSING & SALARY FINALIZATION ===\n";

$pdo = Database::getConnection();
$ts = time();

$tempPolicyId = null;
$tempPeriodId = null;
$tempEmpFullId = null;
$tempEmpProrateId = null;
$tempEmpResignedId = null;
$tempBankIds = [];
$tempLoanIds = [];
$tempSpdIds = [];
$tempLateIds = [];
$tempAbsIds = [];
$tempOtIds = [];
$tempBatchIds = [];

try {
    // ------------------------------------------------------------------
    // 1. Cek Skema & Struktur Phase 6
    // ------------------------------------------------------------------
    $hasP6 = PolicyModel::hasPhase6Schema();
    $hasLoanRes = (bool)$pdo->query("SHOW TABLES LIKE 'loan_installment_reservations'")->fetchColumn();
    $hasSnapTbl = (bool)$pdo->query("SHOW TABLES LIKE 'payroll_snapshots'")->fetchColumn();
    $pbCols = $pdo->query('SHOW COLUMNS FROM payroll_batches')->fetchAll(PDO::FETCH_COLUMN);
    $payCols = $pdo->query('SHOW COLUMNS FROM payrolls')->fetchAll(PDO::FETCH_COLUMN);
    $otCols = $pdo->query('SHOW COLUMNS FROM overtime_records')->fetchAll(PDO::FETCH_COLUMN);

    p6Assert(
        '1. Skema Phase 6 (loan_installment_reservations, payroll_snapshots, payroll_batches, payrolls, lock cols) tersedia',
        $hasP6
        && $hasLoanRes
        && $hasSnapTbl
        && count(array_diff(['batch_code', 'payment_status', 'total_employer_bpjs', 'total_separate_spd_info', 'reopened_by'], $pbCols)) === 0
        && count(array_diff(['prorate_ratio', 'bpjs_tk_employer', 'separate_spd_amount', 'payment_status', 'calculation_meta', 'snapshot_hash'], $payCols)) === 0
        && in_array('locked_by_batch_id', $otCols, true)
    );

    // ------------------------------------------------------------------
    // 2. Uji DecimalHelper Presisi & Pembulatan
    // ------------------------------------------------------------------
    $decSum = DecimalHelper::add('1000000.35', '250000.65', 2);
    $decDiv = DecimalHelper::div('3000000', '26', 4);
    $decHalfUp = DecimalHelper::normalize('125.005', 2);
    $decRound100 = DecimalHelper::applyPolicyRounding('456749.00', 'ROUND_100');
    $decRound100Up = DecimalHelper::applyPolicyRounding('456750.00', 'ROUND_100');

    p6Assert(
        '2. DecimalHelper aritmetika presisi & pembulatan HALF_UP akurat tanpa float PHP',
        $decSum === '1250001.00'
        && $decDiv === '115384.6154'
        && $decHalfUp === '125.01'
        && $decRound100 === '456700.00'
        && $decRound100Up === '456800.00'
    );

    // ------------------------------------------------------------------
    // 3. Siapkan Kebijakan Uji Terisolasi (Divisi 1, effective_from 2097-01-01)
    //    & Periode Kerja Tahun 2097 Bulan 12
    // ------------------------------------------------------------------
    $testYear = 2097;
    $testMonth = 12;

    $stmtPol = $pdo->prepare(
        "INSERT INTO payroll_policies (
            division_id, policy_name, effective_from, effective_to,
            default_work_hours_per_day, late_work_minutes_monthly, late_minutes_validated,
            late_base_components, late_policy_notes,
            absence_divisor, absence_fixed_components, absence_bonus_enabled,
            overtime_multiplier, overtime_divisor, overtime_base_code,
            rounding_mode, rounding_scope,
            bpjs_tk_enabled, bpjs_tk_mode, bpjs_tk_emp_value, bpjs_tk_comp_value, bpjs_tk_base_components,
            bpjs_kes_enabled, bpjs_kes_mode, bpjs_kes_emp_value, bpjs_kes_comp_value, bpjs_kes_base_components,
            bpjs_salary_cap_max, pph21_enabled, pph21_method, pph21_use_ptkp, pph21_params,
            pph21_needs_validation, pph21_validated_by, pph21_validated_at, is_active, created_by
         ) VALUES (
            1, :pname, '2097-01-01', NULL,
            8.00, 12480, 1,
            '[\"KINERJA\",\"TRANSPORT\",\"MAKAN\"]', 'Kebijakan uji Phase 6',
            26, '[\"GAJI_POKOK\",\"KINERJA\",\"TRANSPORT\",\"MAKAN\"]', 0,
            1.5000, 173, 'GAJI_POKOK',
            'ROUND_100', 'NET_PAY_ONLY',
            1, 'PERCENTAGE', 2.0000, 3.7000, '[\"GAJI_POKOK\"]',
            1, 'PERCENTAGE', 1.0000, 4.0000, '[\"GAJI_POKOK\"]',
            10000000.00, 1, 'FLAT_PERCENTAGE', 1, '{\"flat_rate_percent\":5}',
            1, NULL, NULL, 1, 1
         )"
    );
    $stmtPol->execute([':pname' => 'Kebijakan Uji Phase 6 #' . $ts]);
    $tempPolicyId = (int)$pdo->lastInsertId();

    $periodModel = new PayrollPeriodModel();
    $tempPeriodId = $periodModel->create([
        'division_id' => 1,
        'period_year' => $testYear,
        'period_month' => $testMonth,
        'start_date' => '2097-12-01',
        'end_date' => '2097-12-31',
        'working_days' => 26,
        'cutoff_date' => '2097-12-28',
        'notes' => 'Periode uji Phase 6',
    ], 1);

    // Ambil ID komponen gaji standar
    $compRows = (new SalaryComponentModel())->getAvailableForDivision(1, true);
    $compIds = [];
    foreach ($compRows as $cRow) {
        $compIds[strtoupper((string)$cRow['code'])] = (int)$cRow['id'];
    }

    // Buat 3 karyawan uji Divisi 1 (penuh + multi-versi, prorata join mid-month, resign periode jauh lampau)
    $empModel = new EmployeeModel();
    $tempEmpFullId = $empModel->create([
        'division_id' => 1,
        'department' => 'Interior Produksi',
        'nik' => 'P6FULL-' . $ts,
        'full_name' => 'Uji Phase6 Penuh',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => 'L',
        'position' => 'Senior Interior',
        'contract_type' => 'PKWTT',
        'join_date' => '2026-01-01',
        'contract_end_date' => null,
        'employment_status' => 'ACTIVE',
        'phone' => null,
        'email' => null,
        'npwp' => '01.234.567.8-901.000',
        'ptkp_status' => 'K/1',
        'address' => null,
    ]);
    $pdo->prepare('UPDATE employees SET bpjs_tk_enabled = 1, bpjs_kes_enabled = 1 WHERE id = ?')->execute([$tempEmpFullId]);

    $tempEmpProrateId = $empModel->create([
        'division_id' => 1,
        'department' => 'Interior Produksi',
        'nik' => 'P6PROR-' . $ts,
        'full_name' => 'Uji Phase6 Prorata',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => 'P',
        'position' => 'Junior Interior',
        'contract_type' => 'PKWT',
        'join_date' => '2097-12-16', // Aktif 16 hari dari 31 hari
        'contract_end_date' => null,
        'employment_status' => 'ACTIVE',
        'phone' => null,
        'email' => null,
        'npwp' => null,
        'ptkp_status' => 'TK/0',
        'address' => null,
    ]);

    // Karyawan nonaktif jauh sebelum periode 2097-12 -> tidak boleh ikut batch 2097-12
    $tempEmpResignedId = $empModel->create([
        'division_id' => 1,
        'department' => 'Interior Produksi',
        'nik' => 'P6OLD-' . $ts,
        'full_name' => 'Uji Phase6 Resign Lampau',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => 'L',
        'position' => 'Ex Staff',
        'contract_type' => 'PKWT',
        'join_date' => '2025-01-01',
        'contract_end_date' => null,
        'employment_status' => 'ACTIVE',
        'phone' => null,
        'email' => null,
        'npwp' => null,
        'ptkp_status' => 'TK/0',
        'address' => null,
    ]);
    $pdo->prepare("UPDATE employees SET employment_status = 'RESIGNED', archived_at = '2025-06-01 00:00:00', archived_by = 1 WHERE id = ?")
        ->execute([$tempEmpResignedId]);

    // Rekening bank aktif untuk karyawan uji
    $bankModel = new BankAccountModel();
    $tempBankIds[] = $bankModel->create($tempEmpFullId, [
        'bank_name' => 'BCA',
        'account_holder_name' => 'Uji Phase6 Penuh',
        'account_number' => '88001' . substr((string)$ts, -6),
        'is_primary' => 1,
        'is_active' => 1,
    ]);
    $tempBankIds[] = $bankModel->create($tempEmpProrateId, [
        'bank_name' => 'MANDIRI',
        'account_holder_name' => 'Uji Phase6 Prorata',
        'account_number' => '88002' . substr((string)$ts, -6),
        'is_primary' => 1,
        'is_active' => 1,
    ]);

    // Komponen gaji karyawan:
    // - Karyawan penuh: GAJI_POKOK multi-versi (1-15 Des: 5.000.000, 16-31 Des: 6.000.000), KINERJA 1.000.000, TRANSPORT 500.000, MAKAN 500.000
    $escModel = new EmployeeSalaryComponentModel();
    $gpFullV1 = $escModel->assignNew([
        'employee_id' => $tempEmpFullId,
        'component_type_id' => $compIds['GAJI_POKOK'],
        'division_id' => 1,
        'amount' => '5000000.00',
        'effective_from' => '2097-12-01',
        'effective_to' => null,
        'notes' => 'Gaji Pokok Awal',
        'reason' => 'Setup uji Phase 6',
        'user_id' => 1,
    ]);
    $escModel->updateAmountVersioned($gpFullV1, [
        'amount' => '6000000.00',
        'effective_from' => '2097-12-16',
        'effective_to' => null,
        'notes' => 'Kenaikan tengah bulan',
        'reason' => 'Uji multi-versi tanggal efektif',
        'user_id' => 1,
    ]);
    // Aktifkan versi historis V1 agar rentang 1-15 Des tetap terbobot sesuai tanggal efektifnya
    $pdo->prepare('UPDATE employee_salary_components SET is_active = 1 WHERE id = ?')->execute([$gpFullV1]);

    foreach (['KINERJA' => '1000000.00', 'TRANSPORT' => '500000.00', 'MAKAN' => '500000.00'] as $cCode => $cAmt) {
        $escModel->assignNew([
            'employee_id' => $tempEmpFullId,
            'component_type_id' => $compIds[$cCode],
            'division_id' => 1,
            'amount' => $cAmt,
            'effective_from' => '2097-12-01',
            'effective_to' => null,
            'notes' => 'Setup uji',
            'reason' => 'Setup uji Phase 6',
            'user_id' => 1,
        ]);
    }

    // Karyawan prorata: GAJI_POKOK 3.100.000 (16/31 hari = 1.600.000)
    $escModel->assignNew([
        'employee_id' => $tempEmpProrateId,
        'component_type_id' => $compIds['GAJI_POKOK'],
        'division_id' => 1,
        'amount' => '3100000.00',
        'effective_from' => '2097-12-16',
        'effective_to' => null,
        'notes' => 'Gaji Pokok Prorata',
        'reason' => 'Setup uji Phase 6',
        'user_id' => 1,
    ]);

    // ------------------------------------------------------------------
    // 4. Data Operasional (Lembur APPROVED & DRAFT, Telat APPROVED, Absen APPROVED,
    //    SPD PAYROLL vs SPD ADVANCE SEPARATE, & Kasbon ACTIVE DISBURSED)
    // ------------------------------------------------------------------
    $otModel = new OvertimeModel();
    $otApprovedId = $otModel->createRecord([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'overtime_date' => '2097-12-05',
        'start_time' => '18:00',
        'end_time' => '20:00',
        'status' => 'SUBMITTED',
        'description' => 'Lembur APPROVED uji Phase 6',
    ], 1);
    $tempOtIds[] = $otApprovedId;
    $otModel->transitionStatus($otApprovedId, 'APPROVED', 'Disetujui untuk uji payroll', 1);

    // Lembur REJECTED -> tidak boleh masuk kalkulasi
    $otRejectedId = $otModel->createRecord([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'overtime_date' => '2097-12-06',
        'start_time' => '18:00',
        'end_time' => '20:00',
        'status' => 'SUBMITTED',
        'description' => 'Lembur REJECTED tidak boleh ikut hitung',
    ], 1);
    $tempOtIds[] = $otRejectedId;
    $otModel->transitionStatus($otRejectedId, 'REJECTED', 'Ditolak uji', 1);

    $laModel = new LateAbsenceModel();
    $lateApprovedId = $laModel->createLateRecord([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'late_date' => '2097-12-08',
        'shift_code' => 'REGULER',
        'late_minutes' => 60,
        'status' => 'SUBMITTED',
    ], 1);
    $tempLateIds[] = $lateApprovedId;
    $laModel->transitionLateStatus($lateApprovedId, 'APPROVED', 'Validasi telat', 1);

    $absApprovedId = $laModel->createAbsenceRecord([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'absence_date' => '2097-12-09',
        'absence_type' => 'ALPHA',
        'days_count' => 1,
        'status' => 'SUBMITTED',
    ], 1);
    $tempAbsIds[] = $absApprovedId;
    $laModel->transitionAbsenceStatus($absApprovedId, 'APPROVED', 'Validasi alpha', 1);

    $spdModel = new SpdModel();
    // SPD Reimburse Channel PAYROLL -> masuk gross_income
    $spdPayrollId = $spdModel->createSpd([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'spd_category' => 'REIMBURSE',
        'payment_channel' => 'PAYROLL',
        'departure_date' => '2097-12-10',
        'return_date' => '2097-12-10',
        'destination' => 'Semarang',
        'purpose' => 'Reimburse masuk payroll',
        'amount' => 300000,
    ], 1);
    $tempSpdIds[] = $spdPayrollId;
    $spdModel->approveSpd($spdPayrollId, 'Approved via payroll', 1);

    // SPD Advance Channel SEPARATE (2.000.000) -> TIDAK BOLEH masuk net_pay / transfer gaji
    $spdSepId = $spdModel->createSpd([
        'payroll_period_id' => $tempPeriodId,
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'spd_category' => 'ADVANCE',
        'payment_channel' => 'SEPARATE',
        'departure_date' => '2097-12-11',
        'return_date' => '2097-12-12',
        'destination' => 'Jakarta',
        'purpose' => 'Uang muka terpisah',
        'amount' => 2000000,
    ], 1);
    $tempSpdIds[] = $spdSepId;
    $spdModel->approveSpd($spdSepId, 'Approved advance', 1);
    $spdModel->disburseAdvance($spdSepId, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'P6-UM-' . $ts,
    ], 1);
    $spdModel->submitSettlement($spdSepId, [
        'realized_amount' => 2000000,
        'settlement_channel' => 'SEPARATE',
        'settlement_date' => '2097-12-13',
        'decision_note' => 'Pas tanpa selisih',
    ], 1);

    // Kasbon ACTIVE DISBURSED (Pokok 900.000, Tenor 3 bulan -> cicilan desember 2097 = 300.000)
    $loanModel = new LoanModel();
    $loanModel->updateEmployeeLoanLimit($tempEmpFullId, 1, 5000000.00, 'Plafon uji Phase 6', 1);
    $loanId = $loanModel->createLoan([
        'employee_id' => $tempEmpFullId,
        'division_id' => 1,
        'start_payroll_period_id' => $tempPeriodId,
        'loan_date' => '2097-12-01',
        'principal_amount' => 900000,
        'tenor_months' => 3,
        'installment_scheme' => 'FIXED_AMOUNT',
        'reason' => 'Kasbon uji Phase 6',
        'submit_now' => 1,
    ], 1);
    $tempLoanIds[] = $loanId;
    $loanModel->approveLoan($loanId, ['note' => 'Approved'], 1);
    $loanModel->disburseLoan($loanId, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'P6-KSB-' . $ts,
    ], 1);

    // ------------------------------------------------------------------
    // 5. Buat Batch DRAFT -> Cek Reservasi Kasbon (Tanpa Potong Saldo Aktual!),
    //    Kalkulasi Multi-Versi, Prorata, BPJS, SPD PAYROLL vs SEPARATE
    // ------------------------------------------------------------------
    $batchService = new PayrollBatchService($pdo);
    $batchModel = new PayrollBatchModel();
    $approvalService = new PayrollApprovalService($pdo);
    $paymentService = new PayrollPaymentService($pdo);
    $snapshotService = new PayrollSnapshotService($pdo);

    // Isolasi divisi: Admin Eksterior (scopedDivisionId = 2) dilarang membuat batch periode Divisi 1
    $crossDivCreateBlocked = false;
    try {
        $batchService->createDraftBatch($tempPeriodId, 2, 2, 'Harus ditolak');
    } catch (Throwable) {
        $crossDivCreateBlocked = true;
    }

    $batchId = $batchService->createDraftBatch($tempPeriodId, 1, 1, 'Pembuatan DRAFT uji Phase 6');
    $tempBatchIds[] = $batchId;
    $batchDraft = $batchModel->findById($batchId);
    $payrollsRev1 = $batchModel->listPayrollsForBatch($batchId, 1);

    $pFull = null;
    $pPror = null;
    $pOldFound = false;
    foreach ($payrollsRev1 as $pr) {
        if ((int)$pr['employee_id'] === $tempEmpFullId) {
            $pFull = $pr;
        } elseif ((int)$pr['employee_id'] === $tempEmpProrateId) {
            $pPror = $pr;
        } elseif ((int)$pr['employee_id'] === $tempEmpResignedId) {
            $pOldFound = true;
        }
    }

    $loanBeforeFinalize = $loanModel->findById($loanId);
    $ledgerCountDraft = count($loanModel->listLedger($loanId));
    $resRowsDraft = $batchModel->listLoanReservationsForBatch($batchId, 1);

    $fullItemsRev1 = $pFull ? $batchModel->listItemsForPayroll((int)$pFull['id'], 1) : [];
    $otItemCount = 0;
    $hasSpdReimbursePayroll = false;
    $hasKasbonItem = false;
    foreach ($fullItemsRev1 as $it) {
        if ($it['item_code'] === 'LEMBUR') {
            $otItemCount++;
        }
        if ($it['item_code'] === 'SPD_REIMBURSE') {
            $hasSpdReimbursePayroll = true;
        }
        if ($it['item_code'] === 'KASBON') {
            $hasKasbonItem = true;
        }
    }

    // Verifikasi: Karyawan prorata 16/31 * 3.100.000 = 1.600.000
    // Verifikasi: Kasbon remaining_balance TETAP 900.000.00 saat DRAFT, hanya 1 reservation RESERVED = 300.000.00
    p6Assert(
        '3. Batch DRAFT hitung multi-versi, prorata 16/31=Rp1.6jt, hanya lembur APPROVED, pisahkan SPD SEPARATE, & reservasi kasbon tanpa memotong saldo aktual',
        $crossDivCreateBlocked
        && $batchDraft && (string)$batchDraft['status'] === 'DRAFT'
        && !$pOldFound
        && $pFull !== null && $pPror !== null
        && DecimalHelper::compare((string)$pPror['gross_income'], '1600000.00', 2) === 0
        && $otItemCount === 1
        && $hasSpdReimbursePayroll
        && $hasKasbonItem
        && DecimalHelper::compare((string)$pFull['separate_spd_amount'], '2000000.00', 2) === 0
        && DecimalHelper::isPositive((string)$pFull['bpjs_tk_employer'])
        && DecimalHelper::isPositive((string)$pFull['bpjs_kes_employer'])
        && $loanBeforeFinalize && DecimalHelper::compare((string)$loanBeforeFinalize['remaining_balance'], '900000.00', 2) === 0
        && $ledgerCountDraft === 1 // Hanya DISBURSEMENT, belum ada PAYROLL_DEDUCTION
        && count($resRowsDraft) === 1 && (string)$resRowsDraft[0]['status'] === 'RESERVED'
    );

    // ------------------------------------------------------------------
    // 6. Submit -> Lock Operasional -> Request Revision (Otorisasi Direktur) -> Recalculate Revisi 2
    // ------------------------------------------------------------------
    $approvalService->submitBatch($batchId, 1, 1, 'Ajukan batch uji ke Direktur');

    // Pastikan data operasional terkunci oleh batch, sementara is_locked Phase 5 tetap 0 (periode masih OPEN)
    $otLockedRow = $otModel->findById($otApprovedId);
    $periodBeforeClose = $periodModel->findById($tempPeriodId);
    $editLockedOtBlocked = false;
    try {
        $otModel->correctRecord($otApprovedId, ['start_time' => '18:00', 'end_time' => '21:00'], 'Coba ubah saat batch SUBMITTED', 1);
    } catch (Throwable) {
        $editLockedOtBlocked = true;
    }

    // Admin divisi dilarang approve / requestRevision / finalize / reopen
    $nonDirectorApproveBlocked = false;
    try {
        $approvalService->approveBatch($batchId, 1, 'INTERIOR', 'Coba approve pakai role INTERIOR');
    } catch (Throwable) {
        $nonDirectorApproveBlocked = true;
    }

    $approvalService->requestRevision($batchId, 3, 'DIREKTUR', 'Uji alur revisi ke Revisi 2');
    $recalcRes = $batchService->recalculateBatch($batchId, 1, 1, 'Hitung ulang Revisi 2');

    // Reservasi Revisi 1 harus menjadi RELEASED, Revisi 2 menjadi RESERVED tanpa unique lock error
    $resRev1AfterRecalc = $batchModel->listLoanReservationsForBatch($batchId, 1);
    $resRev2AfterRecalc = $batchModel->listLoanReservationsForBatch($batchId, 2);

    p6Assert(
        '4. Submit mengunci operasional (tanpa mengubah is_locked Phase 5), role non-Direktur diblokir, & Revisi 2 melepaskan reservasi Revisi 1 cleanly',
        $otLockedRow && (int)$otLockedRow['locked_by_batch_id'] === $batchId && (int)$otLockedRow['is_locked'] === 0
        && $periodBeforeClose && (string)$periodBeforeClose['status'] === 'OPEN'
        && $editLockedOtBlocked
        && $nonDirectorApproveBlocked
        && (int)$recalcRes['revision_no'] === 2
        && count($resRev1AfterRecalc) === 1 && (string)$resRev1AfterRecalc[0]['status'] === 'RELEASED'
        && count($resRev2AfterRecalc) === 1 && (string)$resRev2AfterRecalc[0]['status'] === 'RESERVED'
    );

    // ------------------------------------------------------------------
    // 7. Submit & Approve Revisi 2 -> Uji Hard Gate Finalisasi (Periode OPEN & PPh21 Needs Validation)
    //    -> Tutup Periode & Validasi PPh21 -> Finalize -> Verifikasi Kasbon & Snapshot SHA-256
    // ------------------------------------------------------------------
    $approvalService->submitBatch($batchId, 1, 1, 'Ajukan Revisi 2');
    $approvalService->approveBatch($batchId, 3, 'DIREKTUR', 'Disetujui Direktur Revisi 2');

    $finalizeBlockedByPeriodAndPph = false;
    try {
        $approvalService->finalizeBatch($batchId, 3, 'DIREKTUR', 'Harus ditolak karena periode OPEN & PPh21 belum valid');
    } catch (Throwable) {
        $finalizeBlockedByPeriodAndPph = true;
    }

    // Tutup periode kerja & validasi PPh21 (lalu recalculate sekali agar snapshot kebijakan tervalidasi)
    $periodModel->closePeriod($tempPeriodId, 'Semua data operasional telah divalidasi', 1);
    $pdo->prepare('UPDATE payroll_policies SET pph21_needs_validation = 0, pph21_validated_by = 3, pph21_validated_at = NOW() WHERE id = ?')
        ->execute([$tempPolicyId]);

    $approvalService->requestRevision($batchId, 3, 'DIREKTUR', 'Sinkronisasi validasi kebijakan PPh21');
    $batchService->recalculateBatch($batchId, 1, 1, 'Revisi 3 dengan PPh21 tervalidasi');
    $approvalService->submitBatch($batchId, 1, 1, 'Ajukan Revisi 3');
    $approvalService->approveBatch($batchId, 3, 'DIREKTUR', 'Setujui Revisi 3');

    $finRes = $approvalService->finalizeBatch($batchId, 3, 'DIREKTUR', 'Finalisasi resmi Revisi 3');
    $batchFinal = $finRes['batch'];
    $loanAfterFinalize = $loanModel->findById($loanId);
    $instAfterFinalize = $loanModel->listInstallments($loanId);
    $ledgerAfterFinalize = $loanModel->listLedger($loanId);

    // Verifikasi Snapshot SHA-256 & Integritas Tamper Detection
    $verBatchSnap = $snapshotService->getVerifiedFinalBatchSnapshot($batchId, 3);
    $payrollsFinal = $batchModel->listPayrollsForBatch($batchId, 3);
    $pFullFinalId = 0;
    foreach ($payrollsFinal as $pf) {
        if ((int)$pf['employee_id'] === $tempEmpFullId) {
            $pFullFinalId = (int)$pf['id'];
            break;
        }
    }
    $verSlipSnap = $snapshotService->getVerifiedEmployeeSlipSnapshot($pFullFinalId);

    // Uji deteksi manipulasi (tamper detection) terhadap JSON snapshot di DB
    $origSnapJson = (string)$verSlipSnap['record']['snapshot_json'];
    $pdo->prepare('UPDATE payroll_snapshots SET snapshot_json = ? WHERE id = ?')
        ->execute([str_replace('"FINALIZED"', '"TAMPERED"', $origSnapJson), (int)$verSlipSnap['record']['id']]);
    $tamperDetected = false;
    try {
        $snapshotService->getVerifiedEmployeeSlipSnapshot($pFullFinalId);
    } catch (Throwable) {
        $tamperDetected = true;
    }
    // Pulihkan kembali JSON snapshot asli
    $pdo->prepare('UPDATE payroll_snapshots SET snapshot_json = ? WHERE id = ?')
        ->execute([$origSnapJson, (int)$verSlipSnap['record']['id']]);

    p6Assert(
        '5. Hard gate finalisasi (wajib CLOSED & PPh21 valid), eksekusi atomik PAYROLL_DEDUCTION kasbon, & snapshot SHA-256 + deteksi tamper aktif',
        $finalizeBlockedByPeriodAndPph
        && (string)$batchFinal['status'] === 'FINALIZED'
        && $loanAfterFinalize && DecimalHelper::compare((string)$loanAfterFinalize['remaining_balance'], '600000.00', 2) === 0
        && (string)$instAfterFinalize[0]['status'] === 'DEDUCTED'
        && DecimalHelper::compare((string)$instAfterFinalize[0]['paid_amount'], '300000.00', 2) === 0
        && count($ledgerAfterFinalize) === 2
        && (string)$ledgerAfterFinalize[0]['entry_type'] === 'PAYROLL_DEDUCTION'
        && strlen($verBatchSnap['verified_hash']) === 64
        && strlen($verSlipSnap['verified_hash']) === 64
        && $tamperDetected
    );

    // ------------------------------------------------------------------
    // 8. Pembayaran Transfer Gaji Manual -> Status PAID -> Blokir Reopen saat COMPLETED ->
    //    Reversal Non-Destruktif (PAYROLL_REVERSAL) -> Tautan reference_payment_id -> Reopen
    // ------------------------------------------------------------------
    $recapBeforePay = $paymentService->getTransferRecap($batchId, 1);
    $bulkRes = $paymentService->recordBatchBulkPayment($batchId, 1, [
        'manual_verified_flag' => 1,
        'payment_ref_prefix' => 'P6-TRF-' . $ts,
        'notes' => 'Transfer gaji massal uji Phase 6',
    ], 1);

    $batchPaid = $batchModel->findById($batchId);

    // Blokir Reopen ketika masih ada transfer gaji COMPLETED
    $reopenBlockedWhilePaid = false;
    try {
        $approvalService->reopenBatch($batchId, 3, 'DIREKTUR', 'Harus ditolak karena masih ada pembayaran COMPLETED');
    } catch (Throwable) {
        $reopenBlockedWhilePaid = true;
    }

    // Reversal semua pembayaran COMPLETED agar boleh di-Reopen
    $paymentsList = $batchModel->listPaymentsForBatch($batchId);
    $firstCompletedPayId = 0;
    foreach ($paymentsList as $payRow) {
        if ((string)$payRow['payment_type'] === 'PAYROLL_TRANSFER' && (string)$payRow['status'] === 'COMPLETED') {
            if ((int)$payRow['payroll_id'] === $pFullFinalId) {
                $firstCompletedPayId = (int)$payRow['id'];
            }
            $paymentService->reversePayrollPayment((int)$payRow['id'], 1, 'Koreksi rekening tujuan uji', 1);
        }
    }
    $batchAfterReversal = $batchModel->findById($batchId);

    // Uji pembayaran ulang setelah reversal menautkan reference_payment_id lalu reversal ulang sebelum reopen
    $rePayRes = $paymentService->recordPayrollPayment($batchId, $pFullFinalId, 1, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'P6-TRF-RETRY-' . $ts,
        'notes' => 'Transfer ulang setelah reversal',
    ], 1);
    $hasRefLink = ((int)($rePayRes['reference_payment_id'] ?? 0) === $firstCompletedPayId && $firstCompletedPayId > 0);
    $paymentService->reversePayrollPayment((int)$rePayRes['payment_id'], 1, 'Batalkan untuk uji reopen', 1);

    p6Assert(
        '6. Pembayaran transfer gaji PAID, pemisahan SPD SEPARATE di rekap transfer, blokir reopen saat COMPLETED, PAYROLL_REVERSAL non-destruktif, & reference_payment_id tertaut',
        $recapBeforePay['summary']['separate_spd_excluded_from_transfer'] === true
        && (int)$bulkRes['recorded_count'] === 2
        && $batchPaid && (string)$batchPaid['status'] === 'PAID' && (string)$batchPaid['payment_status'] === 'PAID'
        && $reopenBlockedWhilePaid
        && $batchAfterReversal && (string)$batchAfterReversal['status'] === 'FINALIZED'
        && $hasRefLink
    );

    // ------------------------------------------------------------------
    // 9. Verifikasi Slip Gaji & HTML PDF (Dari Snapshot SHA-256) + Status Library Ekspor
    // ------------------------------------------------------------------
    $pdfService = new PayrollPdfService();
    $slipPrepared = $pdfService->prepareVerifiedSlipData($pFullFinalId, 1);
    $dompdfAvailable = class_exists(\Dompdf\Dompdf::class);
    $spreadsheetAvailable = class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class);
    $exportServiceAvailable = class_exists(TransferRecapExportService::class);

    p6Assert(
        '7. Data slip gaji & template HTML A4 tervalidasi penuh dari EMPLOYEE_SLIP_SNAPSHOT SHA-256 + class ekspor tersedia',
        $exportServiceAvailable
        && $slipPrepared['verified_hash'] === $verSlipSnap['verified_hash']
        && str_contains($slipPrepared['html'], (string)$batchFinal['batch_code'])
        && str_contains($slipPrepared['html'], 'Uji Phase6 Penuh')
    );

    // ------------------------------------------------------------------
    // 10. Reopen Batch -> REOPEN_REVERSAL Kasbon -> Lepas Lock Operasional (is_locked Phase 5 utuh)
    //     + Uji Rollback Transaksi Database
    // ------------------------------------------------------------------
    $reopenRes = $approvalService->reopenBatch($batchId, 3, 'DIREKTUR', 'Uji reopen & reversal kasbon Phase 6');
    $batchReopened = $reopenRes['batch'];
    $loanAfterReopen = $loanModel->findById($loanId);
    $instAfterReopen = $loanModel->listInstallments($loanId);
    $ledgerAfterReopen = $loanModel->listLedger($loanId);
    $otAfterReopen = $otModel->findById($otApprovedId);
    $periodAfterReopen = $periodModel->findById($tempPeriodId);

    // Uji rollback transaksi atomik saat ada error di tengah transaksi
    $rollbackWorked = false;
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE payroll_batches SET revision_note = 'TEMP_SHOULD_ROLLBACK' WHERE id = ?")->execute([$batchId]);
        throw new RuntimeException('Simulasi kegagalan di tengah transaksi');
    } catch (Throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
    $batchAfterRollback = $batchModel->findById($batchId);
    $rollbackWorked = ($batchAfterRollback && (string)$batchAfterRollback['revision_note'] !== 'TEMP_SHOULD_ROLLBACK');

    p6Assert(
        '8. Reopen membalikkan saldo kasbon (REOPEN_REVERSAL), mereset jadwal angsuran ke SCHEDULED, melepas lock batch tanpa mengubah is_locked Phase 5, & rollback transaksi aman',
        (string)$batchReopened['status'] === 'REOPENED'
        && $loanAfterReopen && DecimalHelper::compare((string)$loanAfterReopen['remaining_balance'], '900000.00', 2) === 0
        && (string)$loanAfterReopen['status'] === 'ACTIVE'
        && (string)$instAfterReopen[0]['status'] === 'SCHEDULED'
        && DecimalHelper::compare((string)$instAfterReopen[0]['paid_amount'], '0.00', 2) === 0
        && $instAfterReopen[0]['last_payroll_id'] === null
        && count($ledgerAfterReopen) === 3 // DISBURSEMENT + PAYROLL_DEDUCTION + REOPEN_REVERSAL
        && (string)$ledgerAfterReopen[0]['entry_type'] === 'REOPEN_REVERSAL'
        && $otAfterReopen && $otAfterReopen['locked_by_batch_id'] === null && (int)$otAfterReopen['is_locked'] === 1
        && $periodAfterReopen && (string)$periodAfterReopen['status'] === 'CLOSED'
        && $rollbackWorked
    );

    echo '[INFO] Status Composer vendor/: Dompdf=' . ($dompdfAvailable ? 'TERPASANG' : 'BELUM (jalankan composer install)')
        . ' | PhpSpreadsheet=' . ($spreadsheetAvailable ? 'TERPASANG' : 'BELUM (jalankan composer install)') . "\n";
} catch (Throwable $e) {
    $failed++;
    echo '[ERROR] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Bersihkan seluruh data uji sementara secara berurutan (reverse FK order)
    if ($tempBatchIds !== []) {
        $inB = implode(',', array_fill(0, count($tempBatchIds), '?'));
        $stmtPtIds = $pdo->prepare("SELECT id FROM payment_transactions WHERE batch_id IN ({$inB})");
        $stmtPtIds->execute($tempBatchIds);
        $ptIds = $stmtPtIds->fetchAll(PDO::FETCH_COLUMN);
        if ($ptIds !== []) {
            $inPt = implode(',', array_fill(0, count($ptIds), '?'));
            $pdo->prepare("DELETE FROM audit_logs WHERE entity_type = 'payment_transactions' AND entity_id IN ({$inPt})")->execute($ptIds);
        }
        $pdo->prepare("UPDATE payment_transactions SET reference_payment_id = NULL WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM payment_transactions WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM loan_ledger WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM loan_installment_reservations WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM payroll_snapshots WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM payroll_status_histories WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("UPDATE overtime_records SET locked_by_batch_id = NULL, locked_by_payroll_id = NULL, locked_revision_no = NULL WHERE locked_by_batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("UPDATE late_records SET locked_by_batch_id = NULL, locked_by_payroll_id = NULL, locked_revision_no = NULL WHERE locked_by_batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("UPDATE absence_records SET locked_by_batch_id = NULL, locked_by_payroll_id = NULL, locked_revision_no = NULL WHERE locked_by_batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("UPDATE spd_transactions SET locked_by_batch_id = NULL, locked_by_payroll_id = NULL, locked_revision_no = NULL WHERE locked_by_batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("UPDATE spd_settlements SET locked_by_batch_id = NULL, locked_by_payroll_id = NULL, locked_revision_no = NULL WHERE locked_by_batch_id IN ({$inB})")->execute($tempBatchIds);

        $stmtPayIds = $pdo->prepare("SELECT id FROM payrolls WHERE batch_id IN ({$inB})");
        $stmtPayIds->execute($tempBatchIds);
        $payIds = $stmtPayIds->fetchAll(PDO::FETCH_COLUMN);
        if ($payIds !== []) {
            $inP = implode(',', array_fill(0, count($payIds), '?'));
            $pdo->prepare("UPDATE loan_installments SET last_payroll_id = NULL WHERE last_payroll_id IN ({$inP})")->execute($payIds);
            $pdo->prepare("DELETE FROM payroll_items WHERE payroll_id IN ({$inP})")->execute($payIds);
        }
        $pdo->prepare("DELETE FROM payrolls WHERE batch_id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM payroll_batches WHERE id IN ({$inB})")->execute($tempBatchIds);
        $pdo->prepare("DELETE FROM audit_logs WHERE entity_type = 'payroll_batches' AND entity_id IN ({$inB})")->execute($tempBatchIds);
    }

    if ($tempLoanIds !== []) {
        $inL = implode(',', array_fill(0, count($tempLoanIds), '?'));
        $pdo->prepare("DELETE FROM payment_transactions WHERE loan_id IN ({$inL})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loan_ledger WHERE loan_id IN ({$inL})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loan_installments WHERE loan_id IN ({$inL})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loans WHERE id IN ({$inL})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'loans' AND entity_id IN ({$inL})")->execute($tempLoanIds);
    }

    if ($tempSpdIds !== []) {
        $inS = implode(',', array_fill(0, count($tempSpdIds), '?'));
        $pdo->prepare("UPDATE payment_transactions SET reference_payment_id = NULL WHERE spd_id IN ({$inS})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM payment_transactions WHERE spd_id IN ({$inS})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM spd_settlements WHERE spd_id IN ({$inS})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM spd_transactions WHERE id IN ({$inS})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'spd_transactions' AND entity_id IN ({$inS})")->execute($tempSpdIds);
    }

    $empIds = array_values(array_filter([$tempEmpFullId, $tempEmpProrateId, $tempEmpResignedId]));
    if ($empIds !== []) {
        $inE = implode(',', array_fill(0, count($empIds), '?'));
        $pdo->prepare("DELETE FROM overtime_records WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM late_records WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM absence_records WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM attendance_records WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM attendance WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM employee_salary_component_histories WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM employee_salary_components WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM bank_accounts WHERE employee_id IN ({$inE})")->execute($empIds);
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'employee_loan_limit' AND entity_id IN ({$inE})")->execute($empIds);
    }

    if ($tempOtIds !== []) {
        $inO = implode(',', array_fill(0, count($tempOtIds), '?'));
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'overtime_records' AND entity_id IN ({$inO})")->execute($tempOtIds);
    }
    if ($tempLateIds !== []) {
        $inLt = implode(',', array_fill(0, count($tempLateIds), '?'));
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'late_records' AND entity_id IN ({$inLt})")->execute($tempLateIds);
    }
    if ($tempAbsIds !== []) {
        $inAb = implode(',', array_fill(0, count($tempAbsIds), '?'));
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'absence_records' AND entity_id IN ({$inAb})")->execute($tempAbsIds);
    }

    if ($tempPeriodId !== null) {
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'payroll_periods' AND entity_id = ?")->execute([$tempPeriodId]);
        $pdo->prepare('DELETE FROM payroll_periods WHERE id = ?')->execute([$tempPeriodId]);
    }

    if ($empIds !== []) {
        $inE = implode(',', array_fill(0, count($empIds), '?'));
        $pdo->prepare("DELETE FROM employees WHERE id IN ({$inE})")->execute($empIds);
    }

    if ($tempPolicyId !== null) {
        $pdo->prepare('DELETE FROM payroll_policy_histories WHERE policy_id = ?')->execute([$tempPolicyId]);
        $pdo->prepare('DELETE FROM payroll_policies WHERE id = ?')->execute([$tempPolicyId]);
    }

    echo "[INFO] Data uji sementara Phase 6 berhasil dibersihkan kembali.\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
