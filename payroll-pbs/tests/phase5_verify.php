<?php

/**
 * Skrip Verifikasi Phase 5 (Jalankan di XAMPP Windows via: php tests/phase5_verify.php)
 * Menguji schema & migration Phase 5, siklus Periode Kerja (OPEN/update/readiness block/CLOSED/REOPEN),
 * Absensi Harian & sinkronisasi rekap + snapshot koreksi + rollback impor atomik,
 * Anti-double-counting Keterlambatan & Ketidakhadiran (termasuk SAKIT/CUTI tidak memotong otomatis),
 * Lembur lintas tengah malam & validasi overlap rentang waktu,
 * Alur SPD (ADVANCE wajib SEPARATE, pencairan, LPJ variance, pembayaran terpisah, reversal/cancel non-destruktif),
 * Alur Kasbon (plafon, jadwal angsuran due_year/due_month nullable period, pencairan ledger, cicilan manual, idempotency),
 * serta isolasi total dari tabel kalkulasi Phase 6 (payroll_batches & payrolls).
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Hanya dapat dijalankan melalui CLI.');
}

define('BASE_PATH', dirname(__DIR__));
require_once BASE_PATH . '/app/Core/Autoloader.php';
\App\Core\Autoloader::register(BASE_PATH);

use App\Core\Database;
use App\Models\AttendanceModel;
use App\Models\EmployeeModel;
use App\Models\LateAbsenceModel;
use App\Models\LoanModel;
use App\Models\OvertimeModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use App\Models\SpdModel;

$passed = 0;
$failed = 0;

function p5Assert(string $name, bool $cond, string $detail = ''): void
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

echo "=== VERIFIKASI PHASE 5 — OPERATIONAL PAYROLL DATA MANAGEMENT ===\n";

$pdo = Database::getConnection();
$tempEmpId = null;
$tempPeriodIds = [];
$tempLoanIds = [];
$tempSpdIds = [];
$tempAttIds = [];
$tempLateIds = [];
$tempAbsIds = [];
$tempOtIds = [];

try {
    // 1. Cek tabel & kolom Phase 5
    $policyModel = new PolicyModel();
    p5Assert('1. Schema Phase 5 tersedia (PolicyModel::hasPhase5Schema)', $policyModel->hasPhase5Schema());

    $hasAttRec = (bool)$pdo->query("SHOW TABLES LIKE 'attendance_records'")->fetchColumn();
    $hasHistOp = (bool)$pdo->query("SHOW TABLES LIKE 'operational_change_histories'")->fetchColumn();
    $ppCols = $pdo->query('SHOW COLUMNS FROM payroll_periods')->fetchAll(PDO::FETCH_COLUMN);
    $hasPpCols = count(array_diff(['cutoff_date', 'closed_by', 'closed_at', 'notes', 'updated_by'], $ppCols)) === 0;
    $uqPeriod = $pdo->query("SHOW INDEX FROM payroll_periods WHERE Key_name = 'uq_payroll_periods_div_ym' AND Non_unique = 0")->fetchAll();
    $uqLate = $pdo->query("SHOW INDEX FROM late_records WHERE Key_name = 'uq_late_emp_date_shift' AND Non_unique = 0")->fetchAll();
    p5Assert(
        '2. Tabel attendance_records, operational_change_histories, kolom payroll_periods, serta unique index periode & telat tersedia',
        $hasAttRec && $hasHistOp && $hasPpCols && count($uqPeriod) >= 3 && count($uqLate) >= 3
    );

    $payrollBatchesBefore = (int)$pdo->query('SELECT COUNT(*) FROM payroll_batches')->fetchColumn();
    $payrollsBefore = (int)$pdo->query('SELECT COUNT(*) FROM payrolls')->fetchColumn();

    // Siapkan karyawan uji di Divisi 1 (Interior)
    $ts = time();
    $empModel = new EmployeeModel();
    $tempEmpId = $empModel->create([
        'division_id' => 1,
        'department' => 'Operasional',
        'nik' => 'P5TEST-' . $ts,
        'full_name' => 'Karyawan Uji Phase 5',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => null,
        'position' => 'Teknisi',
        'contract_type' => 'PKWTT',
        'join_date' => '2026-01-01',
        'contract_end_date' => null,
        'employment_status' => 'ACTIVE',
        'phone' => null,
        'email' => null,
        'npwp' => null,
        'ptkp_status' => null,
        'address' => null,
    ]);

    // 2. Uji Periode Kerja: create, duplikat diblok, update OPEN dengan reason
    $periodModel = new PayrollPeriodModel();
    $testYear = 2098;
    $periodId = $periodModel->create([
        'division_id' => 1,
        'period_year' => $testYear,
        'period_month' => 1,
        'start_date' => $testYear . '-01-01',
        'end_date' => $testYear . '-01-31',
        'working_days' => 26,
        'cutoff_date' => $testYear . '-01-28',
        'notes' => 'Periode uji Phase 5',
    ], 1);
    $tempPeriodIds[] = $periodId;

    $dupPeriodBlocked = false;
    try {
        $periodModel->create([
            'division_id' => 1,
            'period_year' => $testYear,
            'period_month' => 1,
            'start_date' => $testYear . '-01-01',
            'end_date' => $testYear . '-01-31',
            'working_days' => 26,
            'cutoff_date' => $testYear . '-01-28',
            'notes' => 'Duplikat',
        ], 1);
    } catch (Throwable $e) {
        $dupPeriodBlocked = true;
    }

    $periodModel->updateOpenPeriod($periodId, [
        'start_date' => $testYear . '-01-01',
        'end_date' => $testYear . '-01-31',
        'working_days' => 25,
        'cutoff_date' => $testYear . '-01-27',
        'notes' => 'Penyesuaian hari kerja uji',
    ], 'Koreksi kalender kerja uji', 1);
    // Uji multi-divisi: periode tahun/bulan yang sama di Divisi 2 (EKSTERIOR) tetap diizinkan, tetapi lintas divisi karyawan ditolak
    $periodEksId = $periodModel->create([
        'division_id' => 2,
        'period_year' => $testYear,
        'period_month' => 1,
        'start_date' => $testYear . '-01-01',
        'end_date' => $testYear . '-01-31',
        'working_days' => 26,
        'cutoff_date' => $testYear . '-01-28',
        'notes' => 'Periode uji Eksterior Phase 5',
    ], 2);
    $tempPeriodIds[] = $periodEksId;

    $periodRow = $periodModel->findById($periodId);
    p5Assert(
        '3. Periode kerja terbuat per divisi (Interior & Eksterior), duplikat (division, year, month) ditolak, dan update OPEN dengan alasan tercatat',
        $periodId > 0 && $periodEksId > 0 && $dupPeriodBlocked && $periodRow && (int)$periodRow['working_days'] === 25
    );

    // 3. Uji Absensi Harian, Sinkronisasi Rekap, SAKIT/CUTI non-potong, Koreksi Snapshot, & Rollback Batch Import
    $attModel = new AttendanceModel();
    $attHadirId = $attModel->createRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'work_date' => $testYear . '-01-05',
        'shift_code' => 'REGULER',
        'status' => 'HADIR',
        'check_in_time' => '08:15',
        'check_out_time' => '17:00',
        'late_minutes' => 15,
        'validation_status' => 'SUBMITTED',
        'notes' => 'Hadir terlambat 15 menit',
    ], 1);
    $tempAttIds[] = $attHadirId;

    $attSakitId = $attModel->createRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'work_date' => $testYear . '-01-06',
        'shift_code' => 'REGULER',
        'status' => 'SAKIT',
        'validation_status' => 'APPROVED',
        'notes' => 'Surat dokter tersedia',
    ], 1);
    $tempAttIds[] = $attSakitId;

    $attCutiId = $attModel->createRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'work_date' => $testYear . '-01-07',
        'shift_code' => 'REGULER',
        'status' => 'CUTI',
        'validation_status' => 'APPROVED',
        'notes' => 'Cuti tahunan',
    ], 1);
    $tempAttIds[] = $attCutiId;

    $attAlphaId = $attModel->createRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'work_date' => $testYear . '-01-08',
        'shift_code' => 'REGULER',
        'status' => 'TIDAK_HADIR',
        'validation_status' => 'APPROVED',
        'notes' => 'Tanpa keterangan',
    ], 1);
    $tempAttIds[] = $attAlphaId;

    $recaps = $attModel->listPeriodRecaps(1, ['payroll_period_id' => $periodId]);
    $recapRow = null;
    foreach ($recaps as $rc) {
        if ((int)$rc['employee_id'] === $tempEmpId) {
            $recapRow = $rc;
            break;
        }
    }

    $stmtAbsNonAlpha = $pdo->prepare('SELECT COUNT(*) FROM absence_records WHERE attendance_record_id IN (?, ?)');
    $stmtAbsNonAlpha->execute([$attSakitId, $attCutiId]);
    $sakitCutiAbsenceCount = (int)$stmtAbsNonAlpha->fetchColumn();

    $stmtAbsAlpha = $pdo->prepare("SELECT status, deduction_amount FROM absence_records WHERE attendance_record_id = ? LIMIT 1");
    $stmtAbsAlpha->execute([$attAlphaId]);
    $alphaAbsRow = $stmtAbsAlpha->fetch();

    // Koreksi absensi + cek snapshot histori
    $attModel->correctRecord($attHadirId, [
        'shift_code' => 'REGULER',
        'status' => 'HADIR',
        'check_in_time' => '08:25',
        'check_out_time' => '17:00',
        'late_minutes' => 25,
        'notes' => 'Koreksi jam datang sesuai CCTV',
    ], 'Verifikasi log pintu masuk', 1);

    $attModel->transitionStatus($attHadirId, 'APPROVED', 'Disetujui admin', 1);

    $stmtHist = $pdo->prepare("SELECT old_snapshot, new_snapshot FROM operational_change_histories WHERE entity_type = 'attendance_records' AND entity_id = ? AND action_type = 'CORRECTED' LIMIT 1");
    $stmtHist->execute([$attHadirId]);
    $corrHist = $stmtHist->fetch();
    $oldSnap = $corrHist ? json_decode((string)$corrHist['old_snapshot'], true) : [];
    $newSnap = $corrHist ? json_decode((string)$corrHist['new_snapshot'], true) : [];

    // Uji rollback impor batch jika baris ke-2 gagal
    $importRolledBack = false;
    try {
        $attModel->importBatchRows($periodId, 1, [
            ['nik' => 'P5TEST-' . $ts, 'work_date' => $testYear . '-01-10', 'status' => 'HADIR', 'check_in_time' => '08:00', 'check_out_time' => '17:00', 'late_minutes' => 0],
            ['nik' => 'NIK-TIDAK-ADA-' . $ts, 'work_date' => $testYear . '-01-11', 'status' => 'HADIR'],
        ], 1);
    } catch (Throwable $e) {
        $importRolledBack = true;
    }
    $stmtCheckImp = $pdo->prepare('SELECT COUNT(*) FROM attendance_records WHERE employee_id = ? AND work_date = ?');
    $stmtCheckImp->execute([$tempEmpId, $testYear . '-01-10']);
    $row1NotInserted = ((int)$stmtCheckImp->fetchColumn() === 0);

    p5Assert(
        '4. Absensi harian tersinkronisasi ke rekap periode, SAKIT/CUTI tidak buat absence deduction, koreksi simpan snapshot, & impor atomik rollback',
        $recapRow !== null
        && (int)$recapRow['present_days'] === 1
        && (int)$recapRow['sick_days'] === 1
        && (int)$recapRow['leave_days'] === 1
        && (int)$recapRow['absent_days'] === 1
        && $sakitCutiAbsenceCount === 0
        && $alphaAbsRow && (float)$alphaAbsRow['deduction_amount'] === 0.0
        && (int)($oldSnap['late_minutes'] ?? -1) === 15
        && (int)($newSnap['late_minutes'] ?? -1) === 25
        && $importRolledBack && $row1NotInserted
    );

    // 4. Uji Anti-Double-Counting Late & Absence
    $lateAbsModel = new LateAbsenceModel();
    $dupLateBlocked = false;
    try {
        $lateAbsModel->createLateRecord([
            'payroll_period_id' => $periodId,
            'employee_id' => $tempEmpId,
            'division_id' => 1,
            'late_date' => $testYear . '-01-05',
            'shift_code' => 'REGULER',
            'late_minutes' => 10,
            'status' => 'SUBMITTED',
        ], 1);
    } catch (Throwable $e) {
        $dupLateBlocked = true;
    }

    $manualAbsBlocked = false;
    try {
        $lateAbsModel->createAbsenceRecord([
            'payroll_period_id' => $periodId,
            'employee_id' => $tempEmpId,
            'division_id' => 1,
            'absence_date' => $testYear . '-01-06', // sudah ada absensi SAKIT
            'absence_type' => 'ALPHA',
            'days_count' => 1,
            'status' => 'SUBMITTED',
        ], 1);
    } catch (Throwable $e) {
        $manualAbsBlocked = true;
    }

    $manualLateId = $lateAbsModel->createLateRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'late_date' => $testYear . '-01-12',
        'shift_code' => 'SHIFT_MALAM',
        'late_minutes' => 20,
        'status' => 'DRAFT',
    ], 1);
    $tempLateIds[] = $manualLateId;
    $manualLateRow = $lateAbsModel->findLateById($manualLateId);

    // Biarkan berstatus DRAFT dulu untuk uji blocker penutupan periode!
    p5Assert(
        '5. Anti-double-counting Late (emp, date, shift) & Absence vs Absensi Harian aktif, serta deduction_amount = 0.00 di Phase 5',
        $dupLateBlocked && $manualAbsBlocked && $manualLateRow && (float)$manualLateRow['deduction_amount'] === 0.0
    );

    // 5. Uji Lembur Lintas Tengah Malam & Overlap Rentang Waktu
    $otModel = new OvertimeModel();
    $otNightId = $otModel->createRecord([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'overtime_date' => $testYear . '-01-15',
        'start_time' => '22:00',
        'end_time' => '02:00',
        'is_overnight' => 1,
        'status' => 'APPROVED', // bypass ke approved/transition
        'description' => 'Lembur pemasangan interior malam',
    ], 1);
    $tempOtIds[] = $otNightId;
    $otModel->transitionStatus($otNightId, 'APPROVED', 'Disetujui lembur malam', 1);
    $otNight = $otModel->findById($otNightId);

    // Overlap: 16 Jan 01:00 - 03:00 bertumpuk dengan 15 Jan 22:00 s.d. 16 Jan 02:00!
    $otOverlapBlocked = false;
    try {
        $otModel->createRecord([
            'payroll_period_id' => $periodId,
            'employee_id' => $tempEmpId,
            'division_id' => 1,
            'overtime_date' => $testYear . '-01-16',
            'start_time' => '01:00',
            'end_time' => '03:00',
            'status' => 'SUBMITTED',
        ], 1);
    } catch (Throwable $e) {
        $otOverlapBlocked = true;
    }

    p5Assert(
        '6. Lembur lintas tengah malam (22:00->02:00) terhitung 4j 0m (240 menit) & overlap waktu antar-tanggal ditolak',
        $otNight && (int)$otNight['is_overnight'] === 1 && (int)$otNight['duration_minutes'] === 240
        && (int)$otNight['hours'] === 4 && (int)$otNight['minutes'] === 0 && $otOverlapBlocked
    );

    // 6. Uji Blocker Penutupan Periode, Lalu Approve Semua Item -> Close -> Lock -> Direktur Reopen
    $readinessBlocked = $periodModel->evaluateClosureReadiness($periodId);
    $closeBlockedExc = false;
    try {
        $periodModel->closePeriod($periodId, 'Coba tutup saat masih ada DRAFT', 1);
    } catch (Throwable $e) {
        $closeBlockedExc = true;
    }

    // Approve item keterlambatan DRAFT agar periode siap ditutup
    $lateAbsModel->transitionLateStatus($manualLateId, 'APPROVED', 'Disetujui untuk penutupan uji', 1);
    $readinessReady = $periodModel->evaluateClosureReadiness($periodId);
    $periodModel->closePeriod($periodId, 'Semua data operasional sudah tervalidasi', 1);

    $closedLockedWriteBlocked = false;
    try {
        $attModel->correctRecord($attHadirId, [
            'shift_code' => 'REGULER',
            'status' => 'HADIR',
            'late_minutes' => 5,
        ], 'Mencoba ubah setelah CLOSED', 1);
    } catch (Throwable $e) {
        $closedLockedWriteBlocked = true;
    }

    $periodModel->reopenPeriod($periodId, 'Uji buka kembali oleh Direktur', 3);
    $reopenedRow = $periodModel->findById($periodId);

    p5Assert(
        '7. Validasi kesiapan penutupan menolak DRAFT, menutup mengunci record, dan Direktur dapat reopen periode tanpa batch payroll',
        $readinessBlocked['can_close'] === false
        && $closeBlockedExc
        && $readinessReady['can_close'] === true
        && $closedLockedWriteBlocked
        && $reopenedRow && (string)$reopenedRow['status'] === 'OPEN'
    );

    // 7. Uji SPD (ADVANCE forced SEPARATE, Disburse, Settlement Variance, Separate Payment, Reversal non-destruktif)
    $spdModel = new SpdModel();
    $spdAdvId = $spdModel->createSpd([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'spd_category' => 'ADVANCE',
        'payment_channel' => 'PAYROLL', // HARUS dipaksa menjadi SEPARATE
        'departure_date' => $testYear . '-01-18',
        'return_date' => $testYear . '-01-20',
        'destination' => 'Surabaya',
        'purpose' => 'Survei proyek interior',
        'amount' => 1500000,
    ], 1);
    $tempSpdIds[] = $spdAdvId;
    $spdCreated = $spdModel->findById($spdAdvId);

    $spdModel->approveSpd($spdAdvId, 'Disetujui perjalanan dinas', 1);
    $spdModel->disburseAdvance($spdAdvId, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'UJI-UM-' . $ts,
        'notes' => 'Transfer uang muka',
    ], 1);

    // LPJ Realisasi lebih kecil -> DEDUCT_FROM_EMPLOYEE (500.000) via SEPARATE
    $spdModel->submitSettlement($spdAdvId, [
        'realized_amount' => 1000000,
        'settlement_channel' => 'SEPARATE',
        'settlement_date' => $testYear . '-01-21',
        'decision_note' => 'Karyawan mengembalikan sisa Rp 500.000 tunai/transfer',
    ], 1);
    $spdAfterSettle = $spdModel->findById($spdAdvId);

    // Catat pengembalian terpisah -> PAID_SEPARATELY
    $spdModel->recordSeparateSettlementOrPayment($spdAdvId, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'UJI-RFD-' . $ts,
        'notes' => 'Pengembalian diterima bendahara',
    ], 1);
    $spdPaidSep = $spdModel->findById($spdAdvId);

    // Uji Reversal non-destruktif pada payment pengembalian terakhir, lalu catat ulang transaksi pengganti dengan reference_payment_id
    $spdPayments = $spdModel->listPaymentsForSpd($spdAdvId);
    $refundPayId = (int)$spdPayments[0]['id'];
    $spdModel->reversePayment($refundPayId, $spdAdvId, 'Koreksi nomor referensi pengembalian', 1);
    $spdPaymentsAfterRev = $spdModel->listPaymentsForSpd($spdAdvId);

    $spdModel->recordSeparateSettlementOrPayment($spdAdvId, [
        'manual_verified_flag' => 1,
        'payment_ref' => 'UJI-RFD-CORR-' . $ts,
        'notes' => 'Pengembalian ulang dengan nomor referensi yang benar',
    ], 1);
    $spdPaymentsAfterCorr = $spdModel->listPaymentsForSpd($spdAdvId);
    $spdAfterCorr = $spdModel->findById($spdAdvId);

    // Uji isolasi divisi: SPD untuk karyawan Divisi 1 pada periode Divisi 2 harus ditolak
    $crossDivSpdBlocked = false;
    try {
        $spdModel->createSpd([
            'payroll_period_id' => $periodEksId,
            'employee_id' => $tempEmpId,
            'division_id' => 2,
            'spd_category' => 'REIMBURSE',
            'payment_channel' => 'SEPARATE',
            'departure_date' => $testYear . '-01-22',
            'return_date' => $testYear . '-01-22',
            'destination' => 'Solo',
            'purpose' => 'Uji tolak lintas divisi',
            'amount' => 100000,
        ], 2);
    } catch (Throwable $e) {
        $crossDivSpdBlocked = true;
    }

    // Uji Cancel non-destruktif pada SPD baru
    $spdCancelId = $spdModel->createSpd([
        'payroll_period_id' => $periodId,
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'spd_category' => 'REIMBURSE',
        'payment_channel' => 'PAYROLL',
        'departure_date' => $testYear . '-01-22',
        'return_date' => $testYear . '-01-22',
        'destination' => 'Bandung',
        'purpose' => 'Batal berangkat',
        'amount' => 250000,
    ], 1);
    $tempSpdIds[] = $spdCancelId;
    $spdModel->cancelSpd($spdCancelId, 'Jadwal klien ditunda', 1);
    $spdCancelled = $spdModel->findById($spdCancelId);

    p5Assert(
        '8. SPD ADVANCE dipaksa SEPARATE, LPJ hitung variance akurat, reversal non-destruktif + koreksi merujuk transaksi asal, & isolasi divisi terjaga',
        $spdCreated && (string)$spdCreated['payment_channel'] === 'SEPARATE'
        && $spdAfterSettle && (string)$spdAfterSettle['settlement_direction'] === 'DEDUCT_FROM_EMPLOYEE'
        && abs((float)$spdAfterSettle['settlement_variance_amount'] - 500000.0) < 0.01
        && $spdPaidSep && (string)$spdPaidSep['status'] === 'PAID_SEPARATELY'
        && (string)$spdPaymentsAfterRev[0]['status'] === 'REVERSED'
        && $spdAfterCorr && (string)$spdAfterCorr['status'] === 'PAID_SEPARATELY'
        && (int)($spdPaymentsAfterCorr[0]['reference_payment_id'] ?? 0) === $refundPayId
        && $crossDivSpdBlocked
        && $spdCancelled && (string)$spdCancelled['status'] === 'CANCELLED'
    );

    // 8. Uji Kasbon: Limit, Jadwal Angsuran Masa Depan (nullable payroll_period_id), Pencairan Ledger, Pelunasan Manual & Idempotency
    $loanModel = new LoanModel();
    $loanModel->updateEmployeeLoanLimit($tempEmpId, 1, 3000000.00, 'Penetapan plafon uji Phase 5', 1);

    $overLimitBlocked = false;
    try {
        $loanModel->createLoan([
            'employee_id' => $tempEmpId,
            'division_id' => 1,
            'loan_date' => $testYear . '-01-10',
            'principal_amount' => 3500000,
            'tenor_months' => 3,
            'installment_scheme' => 'FIXED_AMOUNT',
            'reason' => 'Melebihi plafon',
            'submit_now' => 1,
        ], 1);
    } catch (Throwable $e) {
        $overLimitBlocked = true;
    }

    $loanId = $loanModel->createLoan([
        'employee_id' => $tempEmpId,
        'division_id' => 1,
        'start_payroll_period_id' => $periodId,
        'loan_date' => $testYear . '-01-10',
        'principal_amount' => 1200000,
        'tenor_months' => 3, // Jan, Feb, Mar 2098 -> Feb & Mar belum punya periode!
        'installment_scheme' => 'FIXED_AMOUNT',
        'reason' => 'Keperluan keluarga mendesak',
        'submit_now' => 1,
    ], 1);
    $tempLoanIds[] = $loanId;

    $loanModel->approveLoan($loanId, ['note' => 'Disetujui sesuai plafon'], 1);
    $installments = $loanModel->listInstallments($loanId);

    $disbIdem = 'p5_disb_' . $ts;
    $loanModel->disburseLoan($loanId, [
        'manual_verified_flag' => 1,
        'idempotency_key' => $disbIdem,
        'payment_ref' => 'UJI-KSB-DISB-' . $ts,
    ], 1);
    // Ulangi idempotency key yang sama -> harus aman tanpa duplikat ledger
    $loanModel->disburseLoan($loanId, [
        'manual_verified_flag' => 1,
        'idempotency_key' => $disbIdem,
        'payment_ref' => 'UJI-KSB-DISB-' . $ts,
    ], 1);

    // Overpayment harus ditolak
    $overPayBlocked = false;
    try {
        $loanModel->recordManualRepayment($loanId, [
            'manual_verified_flag' => 1,
            'amount' => 1500000,
        ], 1);
    } catch (Throwable $e) {
        $overPayBlocked = true;
    }

    // Cicil 400.000 lalu lunasi sisa 800.000
    $loanModel->recordManualRepayment($loanId, [
        'manual_verified_flag' => 1,
        'amount' => 400000,
        'payment_ref' => 'UJI-KSB-RPY1-' . $ts,
    ], 1);
    $loanMid = $loanModel->findById($loanId);

    $loanModel->recordManualRepayment($loanId, [
        'manual_verified_flag' => 1,
        'amount' => 800000,
        'payment_ref' => 'UJI-KSB-RPY2-' . $ts,
    ], 1);
    $loanPaidOff = $loanModel->findById($loanId);
    $ledgerRows = $loanModel->listLedger($loanId);

    p5Assert(
        '9. Kasbon enforces plafon, buat jadwal bulan depan tanpa payroll_period, idempoten saat cair, tolak overpayment, & PAID_OFF saat sisa 0',
        $overLimitBlocked
        && count($installments) === 3
        && (int)$installments[0]['payroll_period_id'] === $periodId
        && $installments[1]['payroll_period_id'] === null
        && (int)$installments[1]['due_month'] === 2
        && $overPayBlocked
        && $loanMid && abs((float)$loanMid['remaining_balance'] - 800000.0) < 0.01 && (string)$loanMid['status'] === 'ACTIVE'
        && $loanPaidOff && abs((float)$loanPaidOff['remaining_balance']) < 0.01 && (string)$loanPaidOff['status'] === 'PAID_OFF'
        && count($ledgerRows) === 3 // 1 DISBURSEMENT + 2 MANUAL_PAYMENT (duplikat idempotency diabaikan)
    );

    // 9. Pastikan Phase 6 (payroll_batches & payrolls) tetap tidak tersentuh
    $payrollBatchesAfter = (int)$pdo->query('SELECT COUNT(*) FROM payroll_batches')->fetchColumn();
    $payrollsAfter = (int)$pdo->query('SELECT COUNT(*) FROM payrolls')->fetchColumn();
    p5Assert(
        '10. Isolasi Phase 5 terjaga (tidak ada batch atau perhitungan payroll Phase 6 tersentuh)',
        $payrollBatchesBefore === $payrollBatchesAfter && $payrollsBefore === $payrollsAfter
    );
} catch (Throwable $e) {
    $failed++;
    echo '[ERROR] ' . $e->getMessage() . "\n";
} finally {
    // Cleanup seluruh data uji secara berurutan agar database tetap bersih
    if ($tempLoanIds !== []) {
        $inLoan = implode(',', array_fill(0, count($tempLoanIds), '?'));
        $pdo->prepare("DELETE FROM payment_transactions WHERE loan_id IN ({$inLoan})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loan_ledger WHERE loan_id IN ({$inLoan})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loan_installments WHERE loan_id IN ({$inLoan})")->execute($tempLoanIds);
        $pdo->prepare("DELETE FROM loans WHERE id IN ({$inLoan})")->execute($tempLoanIds);
    }
    if ($tempSpdIds !== []) {
        $inSpd = implode(',', array_fill(0, count($tempSpdIds), '?'));
        $stmtPayIds = $pdo->prepare("SELECT id FROM payment_transactions WHERE spd_id IN ({$inSpd})");
        $stmtPayIds->execute($tempSpdIds);
        $tempPayIds = $stmtPayIds->fetchAll(PDO::FETCH_COLUMN);
        if ($tempPayIds !== []) {
            $inPay = implode(',', array_fill(0, count($tempPayIds), '?'));
            $pdo->prepare("UPDATE payment_transactions SET reference_payment_id = NULL WHERE spd_id IN ({$inSpd})")->execute($tempSpdIds);
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'payment_transactions' AND entity_id IN ({$inPay})")->execute($tempPayIds);
        }
        $pdo->prepare("DELETE FROM payment_transactions WHERE spd_id IN ({$inSpd})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM spd_settlements WHERE spd_id IN ({$inSpd})")->execute($tempSpdIds);
        $pdo->prepare("DELETE FROM spd_transactions WHERE id IN ({$inSpd})")->execute($tempSpdIds);
    }
    if ($tempEmpId !== null) {
        $pdo->prepare('DELETE FROM overtime_records WHERE employee_id = ?')->execute([$tempEmpId]);
        $pdo->prepare('DELETE FROM late_records WHERE employee_id = ?')->execute([$tempEmpId]);
        $pdo->prepare('DELETE FROM absence_records WHERE employee_id = ?')->execute([$tempEmpId]);
        $pdo->prepare('DELETE FROM attendance_records WHERE employee_id = ?')->execute([$tempEmpId]);
        $pdo->prepare('DELETE FROM attendance WHERE employee_id = ?')->execute([$tempEmpId]);
    }
    if ($tempPeriodIds !== []) {
        $inPer = implode(',', array_fill(0, count($tempPeriodIds), '?'));
        $pdo->prepare("DELETE FROM operational_change_histories WHERE (entity_type = 'payroll_periods' AND entity_id IN ({$inPer}))")->execute($tempPeriodIds);
        $pdo->prepare("DELETE FROM payroll_periods WHERE id IN ({$inPer})")->execute($tempPeriodIds);
    }
    if ($tempEmpId !== null) {
        $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'employee_loan_limit' AND entity_id = ?")->execute([$tempEmpId]);
        if ($tempAttIds !== []) {
            $inAtt = implode(',', array_fill(0, count($tempAttIds), '?'));
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'attendance_records' AND entity_id IN ({$inAtt})")->execute($tempAttIds);
        }
        if ($tempLateIds !== []) {
            $inLate = implode(',', array_fill(0, count($tempLateIds), '?'));
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'late_records' AND entity_id IN ({$inLate})")->execute($tempLateIds);
        }
        if ($tempOtIds !== []) {
            $inOt = implode(',', array_fill(0, count($tempOtIds), '?'));
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'overtime_records' AND entity_id IN ({$inOt})")->execute($tempOtIds);
        }
        if ($tempSpdIds !== []) {
            $inSpd2 = implode(',', array_fill(0, count($tempSpdIds), '?'));
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'spd_transactions' AND entity_id IN ({$inSpd2})")->execute($tempSpd2);
        }
        if ($tempLoanIds !== []) {
            $inLoan2 = implode(',', array_fill(0, count($tempLoanIds), '?'));
            $pdo->prepare("DELETE FROM operational_change_histories WHERE entity_type = 'loans' AND entity_id IN ({$inLoan2})")->execute($tempLoanIds);
        }
        $pdo->prepare('DELETE FROM employees WHERE id = ?')->execute([$tempEmpId]);
    }
    echo "[INFO] Data uji sementara Phase 5 berhasil dibersihkan kembali.\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
