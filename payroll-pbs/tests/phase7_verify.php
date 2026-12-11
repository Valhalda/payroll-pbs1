<?php

/**
 * Skrip Verifikasi Phase 7 — Stage 1: Reporting Data Engine & Financial Analytics
 * (Jalankan di XAMPP Windows via: php tests/phase7_verify.php)
 *
 * Menguji 14 skenario inti backend Phase 7 dengan data uji terisolasi (tahun 2098-2099)
 * yang dibersihkan otomatis di blok finally tanpa merusak data nyata:
 *  1. Batch FINALIZED/PAID masuk laporan resmi; DRAFT/SUBMITTED/APPROVED/REOPENED terpisah ke pipeline.
 *  2. Batch multi-revisi (is_current = 0 vs is_current = 1) hanya menghitung is_current = 1.
 *  3. Gross, Deductions, Rounding Adjustment, & Net Pay konsisten dengan payrolls + payroll_items.
 *  4. Employer BPJS terpisah dari potongan karyawan & Net Pay, masuk Total Company Payroll Cost.
 *  5. SPD terpisah (separate_spd_amount & payment_transactions SPD) tidak masuk Gross/Net/Effective Paid.
 *  6. Pembayaran penuh (PAYROLL_TRANSFER COMPLETED) menghasilkan Effective Paid penuh & Outstanding = 0.
 *  7. Reversal (PAYROLL_TRANSFER REVERSED + PAYROLL_REVERSAL COMPLETED) tidak mengurangi ganda.
 *  8. Pembayaran pengganti pasca reversal menghitung Effective Paid tepat 1x.
 *  9. PAYROLL_REVERSAL berstatus non-COMPLETED (mis. REVERSED) tidak mengurangi Effective Paid.
 * 10. Batch status PAID dengan baris payrolls payment_status != PAID tetap mendeteksi Outstanding Payable di level baris.
 * 11. Kasbon reservasi tahap DRAFT (RESERVED) tidak dianggap pelunasan & tidak mengubah Outstanding Loan.
 * 12. Kasbon PENDING (belum DISBURSED) terpisah dari Outstanding Loan ledger; kasbon DISBURSED direkonsiliasi & mendeteksi mismatch.
 * 13. Isolasi divisi ketat (Admin Divisi 1 tidak dapat melihat Divisi 2 atau riwayat karyawan Divisi 2; Direktur dapat melihat semua).
 * 14. Perilaku non-blocking ketika indeks Phase 7 belum tersedia & kesesuaian daftar 8 indeks migrasi.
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
use App\Models\PolicyModel;
use App\Models\ReportModel;
use App\Services\ReportAnalyticsService;

$passed = 0;
$failed = 0;

function p7Assert(string $name, bool $cond, string $detail = ''): void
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

echo "=== VERIFIKASI PHASE 7 (STAGE 1) — REPORTING DATA ENGINE & FINANCIAL ANALYTICS ===\n";

$pdo = Database::getConnection();
$ts = time();

$tempPolicyId = null;
$tempPeriodIds = [];
$tempEmpIds = [];
$tempBatchIds = [];
$tempPayrollIds = [];
$tempPaymentIds = [];
$tempLoanIds = [];
$tempInstallmentIds = [];
$tempLedgerIds = [];
$tempReservationIds = [];
$tempSpdIds = [];
$tempOtIds = [];
$tempLateIds = [];
$tempAbsIds = [];

try {
    // ------------------------------------------------------------------
    // Prasyarat: Skema Phase 6 tersedia & user/divisi dasar ada
    // ------------------------------------------------------------------
    $hasP6 = PolicyModel::hasPhase6Schema();
    p7Assert('0. Prasyarat skema Phase 6 tersedia', $hasP6);
    if (!$hasP6) {
        throw new RuntimeException('Migrasi Phase 6 belum terpasang pada database.');
    }

    $actorUserId = (int)$pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($actorUserId <= 0) {
        throw new RuntimeException('Tidak ada user pada tabel users untuk referensi foreign key.');
    }

    $divRows = $pdo->query('SELECT id, code FROM divisions WHERE id IN (1, 2) ORDER BY id ASC')->fetchAll();
    if (count($divRows) < 2) {
        throw new RuntimeException('Dibutuhkan minimal divisi ID 1 dan 2 di tabel divisions.');
    }

    // Kebijakan uji sementara (Division 1)
    $pdo->prepare(
        "INSERT INTO payroll_policies (division_id, policy_name, effective_from, is_active, created_by)
         VALUES (1, :pname, '2098-01-01', 0, :uid)"
    )->execute([
        ':pname' => 'P7-Verify Policy ' . $ts,
        ':uid' => $actorUserId,
    ]);
    $tempPolicyId = (int)$pdo->lastInsertId();

    // Karyawan uji Divisi 1 (2 orang) dan Divisi 2 (1 orang)
    $empDefs = [
        ['div' => 1, 'nik' => 'P7-D1-A-' . $ts, 'name' => 'P7 Budi Interior'],
        ['div' => 1, 'nik' => 'P7-D1-B-' . $ts, 'name' => 'P7 Citra Interior'],
        ['div' => 2, 'nik' => 'P7-D2-A-' . $ts, 'name' => 'P7 Dani Eksterior'],
    ];
    $stmtEmp = $pdo->prepare(
        "INSERT INTO employees (
            division_id, department, nik, full_name, position, join_date,
            employment_status, loan_limit, bpjs_tk_enabled, bpjs_kes_enabled
        ) VALUES (
            :div, 'QA-P7', :nik, :fname, 'Staff Uji', '2024-01-01',
            'ACTIVE', 10000000.00, 1, 1
        )"
    );
    foreach ($empDefs as $ed) {
        $stmtEmp->execute([':div' => $ed['div'], ':nik' => $ed['nik'], ':fname' => $ed['name']]);
        $tempEmpIds[] = (int)$pdo->lastInsertId();
    }
    [$empD1A, $empD1B, $empD2A] = $tempEmpIds;

    // Periode terisolasi di tahun 2098 (Div 1: Jan & Feb, Div 2: Jan)
    $stmtPer = $pdo->prepare(
        "INSERT INTO payroll_periods (
            division_id, period_year, period_month, period_label,
            start_date, end_date, working_days, work_hours_per_day, total_work_minutes,
            status, created_by
        ) VALUES (
            :div, :py, :pm, :plabel,
            :sdate, :edate, 22, 8.00, 10560,
            :st, :uid
        )"
    );
    $stmtPer->execute([
        ':div' => 1, ':py' => 2098, ':pm' => 1, ':plabel' => 'Januari 2098 (P7)',
        ':sdate' => '2098-01-01', ':edate' => '2098-01-31', ':st' => 'CLOSED', ':uid' => $actorUserId,
    ]);
    $perD1Jan = (int)$pdo->lastInsertId();
    $tempPeriodIds[] = $perD1Jan;

    $stmtPer->execute([
        ':div' => 1, ':py' => 2098, ':pm' => 2, ':plabel' => 'Februari 2098 (P7)',
        ':sdate' => '2098-02-01', ':edate' => '2098-02-28', ':st' => 'OPEN', ':uid' => $actorUserId,
    ]);
    $perD1Feb = (int)$pdo->lastInsertId();
    $tempPeriodIds[] = $perD1Feb;

    $stmtPer->execute([
        ':div' => 2, ':py' => 2098, ':pm' => 1, ':plabel' => 'Januari 2098 Div2 (P7)',
        ':sdate' => '2098-01-01', ':edate' => '2098-01-31', ':st' => 'CLOSED', ':uid' => $actorUserId,
    ]);
    $perD2Jan = (int)$pdo->lastInsertId();
    $tempPeriodIds[] = $perD2Jan;

    // ------------------------------------------------------------------
    // Batch 1 (Div 1, 2098-01): FINALIZED/PAID, multi-revisi, rounding, employer BPJS, separate SPD
    //   Emp A (rev 1 obsolete is_current=0): gross 9,000,000 (TIDAK BOLEH MASUK)
    //   Emp A (rev 2 is_current=1): gross 5,000,000.00, ded 500,000.40 -> raw 4,499,999.60 + round 0.40 = net 4,500,000.00
    //     bpjs_tk_emp = 150,000.00, bpjs_kes_emp = 200,000.00 (Employer BPJS = 350,000.00), separate_spd = 750,000.00
    //   Emp B (rev 2 is_current=1): gross 3,000,000.00, ded 300,000.00, round 0.00 = net 2,700,000.00
    //     bpjs_tk_emp = 90,000.00, bpjs_kes_emp = 120,000.00 (Employer BPJS = 210,000.00), separate_spd = 0.00
    // Batch Totals (is_current = 1):
    //   Gross = 8,000,000.00 | Deductions = 800,000.40 | Rounding = +0.40 | Net = 7,200,000.00
    //   Employer BPJS = 560,000.00 | Total Company Cost = 8,560,000.00 | Separate SPD Info = 750,000.00
    // ------------------------------------------------------------------
    $stmtBatch = $pdo->prepare(
        "INSERT INTO payroll_batches (
            batch_code, payroll_period_id, division_id, policy_id, policy_snapshot,
            current_revision_no, status, payment_status,
            total_employees, total_gross, total_deductions, total_net_pay,
            total_employer_bpjs, total_separate_spd_info, created_by
        ) VALUES (
            :bcode, :pid, :div, :pol_id, '{}',
            :rev, :st, :pst,
            :tot_emp, :tot_g, :tot_d, :tot_n,
            :tot_eb, :tot_spd, :uid
        )"
    );
    $stmtBatch->execute([
        ':bcode' => 'P7-B1-' . $ts, ':pid' => $perD1Jan, ':div' => 1, ':pol_id' => $tempPolicyId,
        ':rev' => 2, ':st' => 'FINALIZED', ':pst' => 'UNPAID',
        ':tot_emp' => 2, ':tot_g' => '8000000.00', ':tot_d' => '800000.40', ':tot_n' => '7200000.00',
        ':tot_eb' => '560000.00', ':tot_spd' => '750000.00', ':uid' => $actorUserId,
    ]);
    $batchD1Fin = (int)$pdo->lastInsertId();
    $tempBatchIds[] = $batchD1Fin;

    // Batch 2 (Div 1, 2098-02): DRAFT (Pipeline, TIDAK BOLEH masuk official totals)
    $stmtBatch->execute([
        ':bcode' => 'P7-B2-DRAFT-' . $ts, ':pid' => $perD1Feb, ':div' => 1, ':pol_id' => $tempPolicyId,
        ':rev' => 1, ':st' => 'DRAFT', ':pst' => 'UNPAID',
        ':tot_emp' => 1, ':tot_g' => '9999999.00', ':tot_d' => '0.00', ':tot_n' => '9999999.00',
        ':tot_eb' => '0.00', ':tot_spd' => '0.00', ':uid' => $actorUserId,
    ]);
    $batchD1Draft = (int)$pdo->lastInsertId();
    $tempBatchIds[] = $batchD1Draft;

    // Batch 3 (Div 2, 2098-01): PAID (untuk uji isolasi divisi & Direktur)
    $stmtBatch->execute([
        ':bcode' => 'P7-B3-D2-' . $ts, ':pid' => $perD2Jan, ':div' => 2, ':pol_id' => $tempPolicyId,
        ':rev' => 1, ':st' => 'PAID', ':pst' => 'PAID',
        ':tot_emp' => 1, ':tot_g' => '4000000.00', ':tot_d' => '200000.00', ':tot_n' => '3800000.00',
        ':tot_eb' => '180000.00', ':tot_spd' => '0.00', ':uid' => $actorUserId,
    ]);
    $batchD2Paid = (int)$pdo->lastInsertId();
    $tempBatchIds[] = $batchD2Paid;

    $stmtPay = $pdo->prepare(
        "INSERT INTO payrolls (
            batch_id, payroll_period_id, employee_id, division_id, revision_no, is_current,
            base_salary_snapshot, fixed_salary_total, gross_income, total_deductions,
            bpjs_tk_employer, bpjs_kes_employer, separate_spd_amount, rounding_adjustment,
            net_pay, payment_status
        ) VALUES (
            :bid, :pid, :eid, :div, :rev, :curr,
            :base, :fix, :gross, :ded,
            :btk, :bkes, :spd, :rnd,
            :net, :pst
        )"
    );

    // Rev 1 obsolete (is_current = 0) pada Batch 1
    $stmtPay->execute([
        ':bid' => $batchD1Fin, ':pid' => $perD1Jan, ':eid' => $empD1A, ':div' => 1, ':rev' => 1, ':curr' => 0,
        ':base' => '9000000.00', ':fix' => '9000000.00', ':gross' => '9000000.00', ':ded' => '0.00',
        ':btk' => '0.00', ':bkes' => '0.00', ':spd' => '0.00', ':rnd' => '0.00',
        ':net' => '9000000.00', ':pst' => 'UNPAID',
    ]);
    $payD1AOldRev = (int)$pdo->lastInsertId();
    $tempPayrollIds[] = $payD1AOldRev;

    // Rev 2 current Emp A (Div 1, 2098-01)
    $stmtPay->execute([
        ':bid' => $batchD1Fin, ':pid' => $perD1Jan, ':eid' => $empD1A, ':div' => 1, ':rev' => 2, ':curr' => 1,
        ':base' => '4500000.00', ':fix' => '4500000.00', ':gross' => '5000000.00', ':ded' => '500000.40',
        ':btk' => '150000.00', ':bkes' => '200000.00', ':spd' => '750000.00', ':rnd' => '0.40',
        ':net' => '4500000.00', ':pst' => 'PAID',
    ]);
    $payD1A = (int)$pdo->lastInsertId();
    $tempPayrollIds[] = $payD1A;

    // Rev 2 current Emp B (Div 1, 2098-01)
    $stmtPay->execute([
        ':bid' => $batchD1Fin, ':pid' => $perD1Jan, ':eid' => $empD1B, ':div' => 1, ':rev' => 2, ':curr' => 1,
        ':base' => '3000000.00', ':fix' => '3000000.00', ':gross' => '3000000.00', ':ded' => '300000.00',
        ':btk' => '90000.00', ':bkes' => '120000.00', ':spd' => '0.00', ':rnd' => '0.00',
        ':net' => '2700000.00', ':pst' => 'PAID',
    ]);
    $payD1B = (int)$pdo->lastInsertId();
    $tempPayrollIds[] = $payD1B;

    // Pipeline DRAFT Emp A (Div 1, 2098-02)
    $stmtPay->execute([
        ':bid' => $batchD1Draft, ':pid' => $perD1Feb, ':eid' => $empD1A, ':div' => 1, ':rev' => 1, ':curr' => 1,
        ':base' => '9999999.00', ':fix' => '9999999.00', ':gross' => '9999999.00', ':ded' => '0.00',
        ':btk' => '0.00', ':bkes' => '0.00', ':spd' => '0.00', ':rnd' => '0.00',
        ':net' => '9999999.00', ':pst' => 'UNPAID',
    ]);
    $payD1Draft = (int)$pdo->lastInsertId();
    $tempPayrollIds[] = $payD1Draft;

    // Div 2 Paid Emp D2A
    $stmtPay->execute([
        ':bid' => $batchD2Paid, ':pid' => $perD2Jan, ':eid' => $empD2A, ':div' => 2, ':rev' => 1, ':curr' => 1,
        ':base' => '4000000.00', ':fix' => '4000000.00', ':gross' => '4000000.00', ':ded' => '200000.00',
        ':btk' => '100000.00', ':bkes' => '80000.00', ':spd' => '0.00', ':rnd' => '0.00',
        ':net' => '3800000.00', ':pst' => 'PAID',
    ]);
    $payD2A = (int)$pdo->lastInsertId();
    $tempPayrollIds[] = $payD2A;

    // Payroll items (untuk konsistensi Payroll Report Test 2 & 3)
    $stmtItem = $pdo->prepare(
        "INSERT INTO payroll_items (
            payroll_id, revision_no, item_code, item_name, category, component_group,
            quantity, rate, amount, sort_order
        ) VALUES (
            :pid, :rev, :code, :name, :cat, :grp,
            1.00, :rate, :amt, :ord
        )"
    );
    // Items untuk old rev (tidak boleh masuk aggregate!)
    $stmtItem->execute([':pid' => $payD1AOldRev, ':rev' => 1, ':code' => 'GAJI_POKOK', ':name' => 'Gaji Pokok', ':cat' => 'EARNING', ':grp' => 'FIXED_EARNING', ':rate' => '9000000.0000', ':amt' => '9000000.00', ':ord' => 10]);
    // Items untuk Emp A rev 2: 4,500,000 + 500,000 = 5,000,000 ; ded = 500,000.40
    $stmtItem->execute([':pid' => $payD1A, ':rev' => 2, ':code' => 'GAJI_POKOK', ':name' => 'Gaji Pokok', ':cat' => 'EARNING', ':grp' => 'FIXED_EARNING', ':rate' => '4500000.0000', ':amt' => '4500000.00', ':ord' => 10]);
    $stmtItem->execute([':pid' => $payD1A, ':rev' => 2, ':code' => 'LEMBUR', ':name' => 'Lembur', ':cat' => 'EARNING', ':grp' => 'VARIABLE_EARNING', ':rate' => '500000.0000', ':amt' => '500000.00', ':ord' => 20]);
    $stmtItem->execute([':pid' => $payD1A, ':rev' => 2, ':code' => 'TERLAMBAT', ':name' => 'Potongan Terlambat', ':cat' => 'DEDUCTION', ':grp' => 'DEDUCTION', ':rate' => '500000.4000', ':amt' => '500000.40', ':ord' => 30]);
    // Items untuk Emp B rev 2: 3,000,000 ; ded = 300,000
    $stmtItem->execute([':pid' => $payD1B, ':rev' => 2, ':code' => 'GAJI_POKOK', ':name' => 'Gaji Pokok', ':cat' => 'EARNING', ':grp' => 'FIXED_EARNING', ':rate' => '3000000.0000', ':amt' => '3000000.00', ':ord' => 10]);
    $stmtItem->execute([':pid' => $payD1B, ':rev' => 2, ':code' => 'KASBON', ':name' => 'Cicilan Kasbon', ':cat' => 'DEDUCTION', ':grp' => 'DEDUCTION', ':rate' => '300000.0000', ':amt' => '300000.00', ':ord' => 40]);
    // Items untuk Draft (tidak boleh masuk finalized!)
    $stmtItem->execute([':pid' => $payD1Draft, ':rev' => 1, ':code' => 'GAJI_POKOK', ':name' => 'Gaji Pokok', ':cat' => 'EARNING', ':grp' => 'FIXED_EARNING', ':rate' => '9999999.0000', ':amt' => '9999999.00', ':ord' => 10]);
    // Items untuk Div 2 Emp D2A
    $stmtItem->execute([':pid' => $payD2A, ':rev' => 1, ':code' => 'GAJI_POKOK', ':name' => 'Gaji Pokok', ':cat' => 'EARNING', ':grp' => 'FIXED_EARNING', ':rate' => '4000000.0000', ':amt' => '4000000.00', ':ord' => 10]);
    $stmtItem->execute([':pid' => $payD2A, ':rev' => 1, ':code' => 'ALPHA', ':name' => 'Potongan Absen', ':cat' => 'DEDUCTION', ':grp' => 'DEDUCTION', ':rate' => '200000.0000', ':amt' => '200000.00', ':ord' => 30]);

    // SPD & Operasional (Test 5 & 13)
    $pdo->prepare(
        "INSERT INTO spd_transactions (
            payroll_period_id, employee_id, division_id, spd_number, spd_category,
            departure_date, return_date, destination, purpose, amount, payment_channel, status, created_by
        ) VALUES (
            :pid, :eid, 1, :sno, 'REIMBURSE',
            '2098-01-10', '2098-01-12', 'Surabaya', 'Uji SPD Terpisah P7', 750000.00, 'SEPARATE', 'PAID_SEPARATELY', :uid
        )"
    )->execute([':pid' => $perD1Jan, ':eid' => $empD1A, ':sno' => 'P7-SPD-' . $ts, ':uid' => $actorUserId]);
    $spdId = (int)$pdo->lastInsertId();
    $tempSpdIds[] = $spdId;

    $stmtPayTx = $pdo->prepare(
        "INSERT INTO payment_transactions (
            division_id, batch_id, batch_revision_no, payroll_id, spd_id, loan_id,
            payment_ref, idempotency_key, direction, is_reversal, payment_type,
            amount, status, payment_date, manual_verified_flag, paid_by, reference_payment_id
        ) VALUES (
            :div, :bid, :rev, :pay_id, :spd_id, :loan_id,
            :pref, :idem, :dir, :is_rev, :ptype,
            :amt, :st, :pdate, 1, :uid, :ref_id
        )"
    );

    // Transaksi SPD terpisah (COMPLETED): TIDAK BOLEH masuk Effective Paid payroll
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => null, ':rev' => null, ':pay_id' => null, ':spd_id' => $spdId, ':loan_id' => null,
        ':pref' => 'P7-SPD-PAY-' . $ts, ':idem' => 'p7_spd_' . $ts, ':dir' => 'OUTFLOW', ':is_rev' => 0,
        ':ptype' => 'SPD_REIMBURSE_SEPARATE', ':amt' => '750000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-15 10:00:00', ':uid' => $actorUserId, ':ref_id' => null,
    ]);
    $tempPaymentIds[] = (int)$pdo->lastInsertId();

    // Transfer penuh untuk Emp A (4,500,000) dan Emp B (2,700,000) dan Div 2 Emp D2A (3,800,000)
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1A, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-TR-A1-' . $ts, ':idem' => 'p7_tr_a1_' . $ts, ':dir' => 'OUTFLOW', ':is_rev' => 0,
        ':ptype' => 'PAYROLL_TRANSFER', ':amt' => '4500000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-28 10:00:00', ':uid' => $actorUserId, ':ref_id' => null,
    ]);
    $txPayA1 = (int)$pdo->lastInsertId();
    $tempPaymentIds[] = $txPayA1;

    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1B, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-TR-B1-' . $ts, ':idem' => 'p7_tr_b1_' . $ts, ':dir' => 'OUTFLOW', ':is_rev' => 0,
        ':ptype' => 'PAYROLL_TRANSFER', ':amt' => '2700000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-28 10:05:00', ':uid' => $actorUserId, ':ref_id' => null,
    ]);
    $txPayB1 = (int)$pdo->lastInsertId();
    $tempPaymentIds[] = $txPayB1;

    $stmtPayTx->execute([
        ':div' => 2, ':bid' => $batchD2Paid, ':rev' => 1, ':pay_id' => $payD2A, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-TR-D2-' . $ts, ':idem' => 'p7_tr_d2_' . $ts, ':dir' => 'OUTFLOW', ':is_rev' => 0,
        ':ptype' => 'PAYROLL_TRANSFER', ':amt' => '3800000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-28 11:00:00', ':uid' => $actorUserId, ':ref_id' => null,
    ]);
    $tempPaymentIds[] = (int)$pdo->lastInsertId();

    // Operasional uji Div 1
    $pdo->prepare(
        "INSERT INTO overtime_records (
            payroll_period_id, employee_id, division_id, overtime_date, hours, minutes, duration_minutes,
            total_amount, status, created_by
        ) VALUES (:pid, :eid, 1, '2098-01-14', 2, 0, 120, 500000.00, 'APPROVED', :uid)"
    )->execute([':pid' => $perD1Jan, ':eid' => $empD1A, ':uid' => $actorUserId]);
    $tempOtIds[] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO late_records (
            payroll_period_id, employee_id, division_id, late_date, shift_code, late_minutes,
            total_work_minutes_ref, deduction_amount, status, created_by
        ) VALUES (:pid, :eid, 1, '2098-01-16', 'REGULER', 30, 10560, 500000.40, 'APPROVED', :uid)"
    )->execute([':pid' => $perD1Jan, ':eid' => $empD1A, ':uid' => $actorUserId]);
    $tempLateIds[] = (int)$pdo->lastInsertId();

    $pdo->prepare(
        "INSERT INTO absence_records (
            payroll_period_id, employee_id, division_id, absence_date, absence_type,
            days_count, deduction_amount, status, created_by
        ) VALUES (:pid, :eid, 2, '2098-01-17', 'ALPHA', 1.00, 200000.00, 'APPROVED', :uid)"
    )->execute([':pid' => $perD2Jan, ':eid' => $empD2A, ':uid' => $actorUserId]);
    $tempAbsIds[] = (int)$pdo->lastInsertId();

    $service = new ReportAnalyticsService($pdo);

    // ==================================================================
    // TEST 1, 2, 3, 4, 5: Payroll Report & Formula Reconciliation
    // ==================================================================
    $payrollRepD1 = $service->buildPayrollReport(1, ['period_from' => '2098-01', 'period_to' => '2098-12']);
    $finSum = $payrollRepD1['finalized_summary'];
    $pipSum = $payrollRepD1['pipeline']['summary'];

    p7Assert(
        '1. Batch FINALIZED/PAID masuk laporan resmi; DRAFT terpisah ke pipeline (tidak tercampur)',
        (int)$finSum['total_batches'] === 1
        && (int)$pipSum['total_batches'] === 1
        && DecimalHelper::compare((string)$finSum['total_gross'], '8000000.00', 2) === 0
        && DecimalHelper::compare((string)$pipSum['total_gross'], '9999999.00', 2) === 0,
        'finGross=' . $finSum['total_gross'] . ' pipGross=' . $pipSum['total_gross']
    );

    p7Assert(
        '2. Batch multi-revisi hanya menghitung payrolls.is_current = 1 (mengabaikan rev 1 is_current = 0)',
        (int)$finSum['total_employees'] === 2
        && (int)$finSum['unique_employees'] === 2
        && count($payrollRepD1['finalized_payrolls']) === 2,
        'rows=' . $finSum['total_employees']
    );

    p7Assert(
        '3. Gross, Deductions, Rounding Adjustment (+0.40), & Net Pay konsisten dengan payrolls & payroll_items',
        DecimalHelper::compare((string)$finSum['total_gross'], '8000000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_deductions'], '800000.40', 2) === 0
        && DecimalHelper::compare((string)$finSum['raw_net_pay'], '7199999.60', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_rounding_adjustment'], '0.40', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_net_pay'], '7200000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['items_earnings_total'], '8000000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['items_deductions_total'], '800000.40', 2) === 0
        && $finSum['formula_consistent'] === true,
        'net=' . $finSum['total_net_pay'] . ' var=' . $finSum['formula_variance']
    );

    p7Assert(
        '4. Employer BPJS terpisah dari potongan karyawan & Net Pay serta masuk Total Company Payroll Cost (8,560,000.00)',
        DecimalHelper::compare((string)$finSum['total_bpjs_tk_employer'], '240000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_bpjs_kes_employer'], '320000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_employer_bpjs'], '560000.00', 2) === 0
        && DecimalHelper::compare((string)$finSum['total_company_payroll_cost'], '8560000.00', 2) === 0,
        'cost=' . $finSum['total_company_payroll_cost']
    );

    // ==================================================================
    // TEST 5 & 6: Financial Report Full Paid + Separate SPD Isolation
    // ==================================================================
    $finRepFull = $service->buildFinancialReport(1, ['payroll_period_id' => $perD1Jan]);
    $pfFull = $finRepFull['payroll_financial'];
    $scFull = $finRepFull['separate_cashflow'];

    p7Assert(
        '5. SPD terpisah (750,000.00) terisolasi dari Gross/Net/Effective Paid & tampil di separate_cashflow',
        DecimalHelper::compare((string)$pfFull['total_gross'], '8000000.00', 2) === 0
        && DecimalHelper::compare((string)$pfFull['finalized_net_pay'], '7200000.00', 2) === 0
        && DecimalHelper::compare((string)$pfFull['separate_spd_info_total'], '750000.00', 2) === 0
        && DecimalHelper::compare((string)$scFull['spd_reimburse_separate'], '750000.00', 2) === 0
        && DecimalHelper::compare((string)$pfFull['effective_paid'], '7200000.00', 2) === 0
    );

    p7Assert(
        '6. Pembayaran penuh (PAYROLL_TRANSFER COMPLETED) menghasilkan Effective Paid = 7,200,000 & Outstanding = 0',
        DecimalHelper::compare((string)$pfFull['effective_paid'], '7200000.00', 2) === 0
        && DecimalHelper::compare((string)$pfFull['outstanding_payable'], '0.00', 2) === 0
        && $finRepFull['row_reconciliation']['reconciliation_ok'] === true
    );

    // ==================================================================
    // TEST 7: Reversal Pembayaran (No Double Subtraction)
    // ==================================================================
    $pdo->prepare("UPDATE payment_transactions SET status = 'REVERSED' WHERE id = :id")->execute([':id' => $txPayA1]);
    $pdo->prepare("UPDATE payrolls SET payment_status = 'REVERSED' WHERE id = :id")->execute([':id' => $payD1A]);
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1A, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-REV-A1-' . $ts, ':idem' => 'p7_rev_a1_' . $ts, ':dir' => 'INFLOW', ':is_rev' => 1,
        ':ptype' => 'PAYROLL_REVERSAL', ':amt' => '4500000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-29 09:00:00', ':uid' => $actorUserId, ':ref_id' => $txPayA1,
    ]);
    $txRevA1 = (int)$pdo->lastInsertId();
    $tempPaymentIds[] = $txRevA1;

    $finRepRev = $service->buildFinancialReport(1, ['payroll_period_id' => $perD1Jan]);
    $pfRev = $finRepRev['payroll_financial'];
    p7Assert(
        '7. Reversal pembayaran (PAYROLL_TRANSFER REVERSED + PAYROLL_REVERSAL COMPLETED) tidak dikurangi ganda (Effective Paid = 2,700,000 & Outstanding = 4,500,000)',
        DecimalHelper::compare((string)$pfRev['effective_paid'], '2700000.00', 2) === 0
        && DecimalHelper::compare((string)$pfRev['outstanding_payable'], '4500000.00', 2) === 0
        && DecimalHelper::compare((string)$pfRev['completed_reversal_amount'], '4500000.00', 2) === 0
        && $finRepRev['row_reconciliation']['reconciliation_ok'] === true,
        'effPaid=' . $pfRev['effective_paid'] . ' out=' . $pfRev['outstanding_payable']
    );

    // ==================================================================
    // TEST 8: Pembayaran Pengganti Setelah Reversal
    // ==================================================================
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1A, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-TR-A2-' . $ts, ':idem' => 'p7_tr_a2_' . $ts, ':dir' => 'OUTFLOW', ':is_rev' => 0,
        ':ptype' => 'PAYROLL_TRANSFER', ':amt' => '4500000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-30 10:00:00', ':uid' => $actorUserId, ':ref_id' => $txPayA1,
    ]);
    $txPayA2 = (int)$pdo->lastInsertId();
    $tempPaymentIds[] = $txPayA2;
    $pdo->prepare("UPDATE payrolls SET payment_status = 'PAID' WHERE id = :id")->execute([':id' => $payD1A]);
    $pdo->prepare("UPDATE payroll_batches SET status = 'PAID', payment_status = 'PAID' WHERE id = :id")->execute([':id' => $batchD1Fin]);

    $finRepRepl = $service->buildFinancialReport(1, ['payroll_period_id' => $perD1Jan]);
    $pfRepl = $finRepRepl['payroll_financial'];
    p7Assert(
        '8. Pembayaran pengganti pasca reversal menghitung Effective Paid tepat 1x (7,200,000.00 & Outstanding = 0.00)',
        DecimalHelper::compare((string)$pfRepl['gross_transfer_amount'], '11700000.00', 2) === 0
        && DecimalHelper::compare((string)$pfRepl['effective_paid'], '7200000.00', 2) === 0
        && DecimalHelper::compare((string)$pfRepl['outstanding_payable'], '0.00', 2) === 0
        && $finRepRepl['row_reconciliation']['reconciliation_ok'] === true,
        'effPaid=' . $pfRepl['effective_paid']
    );

    // ==================================================================
    // TEST 9: PAYROLL_REVERSAL bukan COMPLETED (mis. REVERSED) tidak mengurangi Effective Paid
    // ==================================================================
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1A, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-REV-NONCOMP-' . $ts, ':idem' => 'p7_rev_nc_' . $ts, ':dir' => 'INFLOW', ':is_rev' => 1,
        ':ptype' => 'PAYROLL_REVERSAL', ':amt' => '4500000.00', ':st' => 'REVERSED',
        ':pdate' => '2098-01-30 12:00:00', ':uid' => $actorUserId, ':ref_id' => $txPayA2,
    ]);
    $txRevNonComp = (int)$pdo->lastInsertId();
    $tempPaymentIds[] = $txRevNonComp;

    $finRepNonComp = $service->buildFinancialReport(1, ['payroll_period_id' => $perD1Jan]);
    $pfNonComp = $finRepNonComp['payroll_financial'];
    p7Assert(
        '9. PAYROLL_REVERSAL berstatus bukan COMPLETED (REVERSED) tidak mengurangi Effective Paid (tetap 7,200,000.00)',
        DecimalHelper::compare((string)$pfNonComp['effective_paid'], '7200000.00', 2) === 0
        && (int)$pfNonComp['non_completed_reversal_count'] === 1
        && DecimalHelper::compare((string)$pfNonComp['non_completed_reversal_amount'], '4500000.00', 2) === 0,
        'effPaid=' . $pfNonComp['effective_paid']
    );

    // Hapus tx non-completed sementara sebelum test 10 agar bersih
    $pdo->prepare('DELETE FROM payment_transactions WHERE id = :id')->execute([':id' => $txRevNonComp]);
    $tempPaymentIds = array_values(array_diff($tempPaymentIds, [$txRevNonComp]));

    // ==================================================================
    // TEST 10: Batch status PAID dengan satu baris payrolls payment_status != PAID tetap tampilkan Outstanding Payable
    // ==================================================================
    // Simulasikan Emp B belum dibayar (transfer B dibatalkan/dihapus atau direversal) sementara header batch tetap PAID
    $pdo->prepare("UPDATE payment_transactions SET status = 'REVERSED' WHERE id = :id")->execute([':id' => $txPayB1]);
    $stmtPayTx->execute([
        ':div' => 1, ':bid' => $batchD1Fin, ':rev' => 2, ':pay_id' => $payD1B, ':spd_id' => null, ':loan_id' => null,
        ':pref' => 'P7-REV-B1-' . $ts, ':idem' => 'p7_rev_b1_' . $ts, ':dir' => 'INFLOW', ':is_rev' => 1,
        ':ptype' => 'PAYROLL_REVERSAL', ':amt' => '2700000.00', ':st' => 'COMPLETED',
        ':pdate' => '2098-01-31 08:00:00', ':uid' => $actorUserId, ':ref_id' => $txPayB1,
    ]);
    $tempPaymentIds[] = (int)$pdo->lastInsertId();
    $pdo->prepare("UPDATE payrolls SET payment_status = 'UNPAID' WHERE id = :id")->execute([':id' => $payD1B]);
    // Sengaja biarkan payroll_batches.status = 'PAID' untuk menguji keharusan evaluasi level baris payrolls
    $finRepRowOut = $service->buildFinancialReport(1, ['payroll_period_id' => $perD1Jan]);
    p7Assert(
        '10. Batch status PAID dengan satu baris payrolls != PAID tetap mendeteksi Outstanding Payable di level baris (2,700,000.00)',
        DecimalHelper::compare((string)$finRepRowOut['payroll_financial']['outstanding_payable'], '2700000.00', 2) === 0
        && DecimalHelper::compare((string)$finRepRowOut['row_reconciliation']['row_level_unpaid_total'], '2700000.00', 2) === 0
        && (int)$finRepRowOut['row_reconciliation']['unpaid_count'] === 1
        && (int)$finRepRowOut['row_reconciliation']['paid_count'] === 1
        && $finRepRowOut['row_reconciliation']['reconciliation_ok'] === true
    );

    // ==================================================================
    // TEST 11 & 12: Kasbon (DRAFT Reservation vs PENDING Disbursement vs DISBURSED Ledger + Mismatch Detection)
    // ==================================================================
    $stmtLoan = $pdo->prepare(
        "INSERT INTO loans (
            employee_id, division_id, start_payroll_period_id, loan_number, loan_date,
            principal_amount, loan_limit_snapshot, tenor_months, installment_scheme, installment_value,
            remaining_balance, reason, status, approval_status, disbursement_status, created_by
        ) VALUES (
            :eid, :div, :pid, :lno, '2098-01-05',
            :prin, 10000000.00, 2, 'FIXED_AMOUNT', :inst_val,
            :rem, 'Uji Kasbon P7', :st, :app, :disb, :uid
        )"
    );

    // Loan 1: DISBURSED 1,000,000, sudah dicicil 300,000 (sisa ledger & master = 700,000) + ada reservasi DRAFT 300,000
    $stmtLoan->execute([
        ':eid' => $empD1B, ':div' => 1, ':pid' => $perD1Jan, ':lno' => 'P7-KSB-D1-' . $ts,
        ':prin' => '1000000.00', ':inst_val' => '300000.0000', ':rem' => '700000.00',
        ':st' => 'ACTIVE', ':app' => 'APPROVED', ':disb' => 'DISBURSED', ':uid' => $actorUserId,
    ]);
    $loanDisbId = (int)$pdo->lastInsertId();
    $tempLoanIds[] = $loanDisbId;

    // Loan 2: PENDING disbursement 500,000 (TIDAK BOLEH masuk Outstanding Loan ledger aktif)
    $stmtLoan->execute([
        ':eid' => $empD1A, ':div' => 1, ':pid' => $perD1Feb, ':lno' => 'P7-KSB-PEND-' . $ts,
        ':prin' => '500000.00', ':inst_val' => '250000.0000', ':rem' => '500000.00',
        ':st' => 'ACTIVE', ':app' => 'APPROVED', ':disb' => 'PENDING', ':uid' => $actorUserId,
    ]);
    $loanPendId = (int)$pdo->lastInsertId();
    $tempLoanIds[] = $loanPendId;

    $stmtInst = $pdo->prepare(
        "INSERT INTO loan_installments (
            loan_id, payroll_period_id, due_year, due_month, installment_no, scheduled_amount, paid_amount, status, last_payroll_id
        ) VALUES (
            :lid, :pid, 2098, :pm, :ino, :sch, :paid, :st, :lpid
        )"
    );
    $stmtInst->execute([':lid' => $loanDisbId, ':pid' => $perD1Jan, ':pm' => 1, ':ino' => 1, ':sch' => '300000.00', ':paid' => '300000.00', ':st' => 'DEDUCTED', ':lpid' => $payD1B]);
    $inst1Id = (int)$pdo->lastInsertId();
    $tempInstallmentIds[] = $inst1Id;

    $stmtInst->execute([':lid' => $loanDisbId, ':pid' => $perD1Feb, ':pm' => 2, ':ino' => 2, ':sch' => '300000.00', ':paid' => '0.00', ':st' => 'SCHEDULED', ':lpid' => null]);
    $inst2Id = (int)$pdo->lastInsertId();
    $tempInstallmentIds[] = $inst2Id;

    // Ledger entries untuk Loan 1: DISBURSEMENT +1,000,000 ; PAYROLL_DEDUCTION -300,000 => 700,000
    $stmtLdg = $pdo->prepare(
        "INSERT INTO loan_ledger (
            loan_id, installment_id, payroll_id, batch_id, revision_no,
            entry_type, signed_amount, balance_after, idempotency_key, notes, created_by
        ) VALUES (
            :lid, :iid, :pid, :bid, :rev,
            :etype, :samt, :baft, :idem, 'Uji P7', :uid
        )"
    );
    $stmtLdg->execute([
        ':lid' => $loanDisbId, ':iid' => null, ':pid' => null, ':bid' => null, ':rev' => null,
        ':etype' => 'DISBURSEMENT', ':samt' => '1000000.00', ':baft' => '1000000.00',
        ':idem' => 'p7_ldg_disb_' . $ts, ':uid' => $actorUserId,
    ]);
    $tempLedgerIds[] = (int)$pdo->lastInsertId();

    $stmtLdg->execute([
        ':lid' => $loanDisbId, ':iid' => $inst1Id, ':pid' => $payD1B, ':bid' => $batchD1Fin, ':rev' => 2,
        ':etype' => 'PAYROLL_DEDUCTION', ':samt' => '-300000.00', ':baft' => '700000.00',
        ':idem' => 'p7_ldg_ded_' . $ts, ':uid' => $actorUserId,
    ]);
    $tempLedgerIds[] = (int)$pdo->lastInsertId();

    // Reservasi DRAFT (RESERVED) pada Batch 2 DRAFT untuk cicilan ke-2 sebesar 300,000
    $pdo->prepare(
        "INSERT INTO loan_installment_reservations (
            batch_id, revision_no, payroll_id, payroll_period_id, loan_id, installment_id,
            employee_id, division_id, reservation_seq, active_lock_installment_id, reserved_amount, status, created_by
        ) VALUES (
            :bid, 1, :pid, :ppid, :lid, :iid,
            :eid, 1, 1, :alock, 300000.00, 'RESERVED', :uid
        )"
    )->execute([
        ':bid' => $batchD1Draft, ':pid' => $payD1Draft, ':ppid' => $perD1Feb, ':lid' => $loanDisbId, ':iid' => $inst2Id,
        ':eid' => $empD1B, ':alock' => $inst2Id, ':uid' => $actorUserId,
    ]);
    $tempReservationIds[] = (int)$pdo->lastInsertId();

    // Uji dengan filter employee_id/scoped divisi 1 agar terisolasi dari kasbon eksisting lain di DB (jika ada),
    // namun tetap uji divisi 1 secara utuh terlebih dahulu dengan filter employee_id pada empD1A/empD1B tidak mengganggu:
    // Catatan: gunakan filter employee_id = empD1B untuk verifikasi eksak angka test 11 & employee_id = empD1A untuk PENDING test 12!
    $loanRepEmpB = $service->buildLoansReport(1, ['employee_id' => $empD1B]);
    p7Assert(
        '11. Kasbon reservasi tahap DRAFT (RESERVED = 300,000) tidak dianggap pelunasan & tidak mengubah Outstanding Loan (700,000)',
        DecimalHelper::compare((string)$loanRepEmpB['summary']['outstanding_loan_ledger'], '700000.00', 2) === 0
        && DecimalHelper::compare((string)$loanRepEmpB['summary']['master_remaining_balance'], '700000.00', 2) === 0
        && DecimalHelper::compare((string)$loanRepEmpB['summary']['draft_reservations_total'], '300000.00', 2) === 0
        && $loanRepEmpB['summary']['has_mismatch'] === false
    );

    $loanRepEmpA = $service->buildLoansReport(1, ['employee_id' => $empD1A]);
    // Simulasikan mismatch sementara pada loanDisbId lalu pulihkan kembali
    $pdo->prepare('UPDATE loans SET remaining_balance = 650000.00 WHERE id = :id')->execute([':id' => $loanDisbId]);
    $loanRepMismatch = $service->buildLoansReport(1, ['employee_id' => $empD1B]);
    $pdo->prepare('UPDATE loans SET remaining_balance = 700000.00 WHERE id = :id')->execute([':id' => $loanDisbId]);

    p7Assert(
        '12. Kasbon PENDING tidak masuk Outstanding Loan ledger aktif & mismatch remaining_balance vs loan_ledger terdeteksi',
        (int)$loanRepEmpA['summary']['disbursed_loans_count'] === 0
        && (int)$loanRepEmpA['summary']['pending_disbursement_count'] === 1
        && DecimalHelper::compare((string)$loanRepEmpA['summary']['outstanding_loan_ledger'], '0.00', 2) === 0
        && DecimalHelper::compare((string)$loanRepEmpA['summary']['pending_disbursement_principal'], '500000.00', 2) === 0
        && $loanRepMismatch['summary']['has_mismatch'] === true
        && DecimalHelper::compare((string)$loanRepMismatch['summary']['reconciliation_variance'], '-50000.00', 2) === 0
    );

    // ==================================================================
    // TEST 13: Isolasi Divisi Ketat (Payroll, Financial, Operational, Employee History) + Direktur Cross-Division
    // ==================================================================
    // Pastikan scope divisi 1 tidak pernah memunculkan data Divisi 2 meski filter meminta division_id=2
    $d1ForcedPayroll = $service->buildPayrollReport(1, ['division_id' => 2, 'period_from' => '2098-01', 'period_to' => '2098-12']);
    $d1ForcedOps = $service->buildOperationalReport(1, ['division_id' => 2, 'period_from' => '2098-01', 'period_to' => '2098-12']);
    $dirAnalytics = $service->buildAnalyticsDashboardSummary(null, ['period_from' => '2098-01', 'period_to' => '2098-12']);

    $crossDivBlocked = false;
    try {
        $service->buildEmployeeHistoryReport($empD2A, 1);
    } catch (RuntimeException) {
        $crossDivBlocked = true;
    }

    $empD1AHistory = $service->buildEmployeeHistoryReport($empD1A, 1, ['period_from' => '2098-01', 'period_to' => '2098-12']);

    // Pada 2098-01..2098-12: Div 1 Gross = 8,000,000 ; Div 2 Gross = 4,000,000 -> Total Company Gross = 12,000,000
    p7Assert(
        '13. Isolasi divisi memblokir akses data/riwayat lintas divisi, sementara Direktur (null) melihat agregat seluruh divisi (12,000,000.00)',
        $crossDivBlocked === true
        && DecimalHelper::compare((string)$d1ForcedPayroll['finalized_summary']['total_gross'], '8000000.00', 2) === 0
        && (int)$d1ForcedOps['absence']['summary']['count'] === 0
        && (int)$d1ForcedOps['overtime']['summary']['count'] === 1
        && (int)$empD1AHistory['summary']['periods_count'] === 1
        && DecimalHelper::compare((string)$dirAnalytics['kpis']['finalized_gross'], '12000000.00', 2) === 0
        && count($dirAnalytics['division_comparison']) === 2,
        'dirGross=' . $dirAnalytics['kpis']['finalized_gross']
    );

    // ==================================================================
    // TEST 14: Schema Guard Phase 7 Non-Blocking & Verifikasi 8 Indeks Migrasi
    // ==================================================================
    PolicyModel::resetSchemaCaches();
    $idxStatus = PolicyModel::getPhase7IndexStatus();
    $hasP7 = PolicyModel::hasPhase7Schema();
    $migrationFile = BASE_PATH . '/database/migrations/2026_12_phase7_reporting_indexes.sql';
    $migrationSql = is_file($migrationFile) ? (string)file_get_contents($migrationFile) : '';
    $allIndexesDeclaredInMigration = true;
    foreach (array_keys(PolicyModel::PHASE7_REPORTING_INDEXES) as $idxName) {
        if (!str_contains($migrationSql, $idxName)) {
            $allIndexesDeclaredInMigration = false;
            break;
        }
    }
    $reportWorksRegardless = is_array($payrollRepD1['meta']) && array_key_exists('phase7_indexes_ready', $payrollRepD1['meta']);

    p7Assert(
        '14. PolicyModel::hasPhase7Schema() non-blocking, laporan tetap jalan tanpa error, & 8 indeks terdefinisi di migrasi',
        count(PolicyModel::PHASE7_REPORTING_INDEXES) === 8
        && $allIndexesDeclaredInMigration
        && is_bool($hasP7)
        && isset($idxStatus['expected_count']) && (int)$idxStatus['expected_count'] === 8
        && $reportWorksRegardless
    );
    echo '[INFO] Status indeks Phase 7 pada DB saat ini: ' . $idxStatus['found_count'] . '/' . $idxStatus['expected_count']
        . ($hasP7 ? ' (SIAP)' : ' (BELUM DIMIGRASI — laporan tetap berjalan non-blocking)') . "\n";
} catch (Throwable $e) {
    $failed++;
    echo '[ERROR] ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Bersihkan seluruh data uji sementara Phase 7 secara berurutan (reverse FK order)
    if ($tempReservationIds !== []) {
        $in = implode(',', array_fill(0, count($tempReservationIds), '?'));
        $pdo->prepare("DELETE FROM loan_installment_reservations WHERE id IN ({$in})")->execute($tempReservationIds);
    }
    if ($tempLedgerIds !== []) {
        $in = implode(',', array_fill(0, count($tempLedgerIds), '?'));
        $pdo->prepare("DELETE FROM loan_ledger WHERE id IN ({$in})")->execute($tempLedgerIds);
    }
    if ($tempPaymentIds !== []) {
        $in = implode(',', array_fill(0, count($tempPaymentIds), '?'));
        $pdo->prepare("UPDATE payment_transactions SET reference_payment_id = NULL WHERE id IN ({$in})")->execute($tempPaymentIds);
        $pdo->prepare("DELETE FROM payment_transactions WHERE id IN ({$in})")->execute($tempPaymentIds);
    }
    if ($tempInstallmentIds !== []) {
        $in = implode(',', array_fill(0, count($tempInstallmentIds), '?'));
        $pdo->prepare("UPDATE loan_installments SET last_payroll_id = NULL WHERE id IN ({$in})")->execute($tempInstallmentIds);
        $pdo->prepare("DELETE FROM loan_installments WHERE id IN ({$in})")->execute($tempInstallmentIds);
    }
    if ($tempLoanIds !== []) {
        $in = implode(',', array_fill(0, count($tempLoanIds), '?'));
        $pdo->prepare("DELETE FROM loans WHERE id IN ({$in})")->execute($tempLoanIds);
    }
    if ($tempSpdIds !== []) {
        $in = implode(',', array_fill(0, count($tempSpdIds), '?'));
        $pdo->prepare("DELETE FROM spd_transactions WHERE id IN ({$in})")->execute($tempSpdIds);
    }
    if ($tempOtIds !== []) {
        $in = implode(',', array_fill(0, count($tempOtIds), '?'));
        $pdo->prepare("DELETE FROM overtime_records WHERE id IN ({$in})")->execute($tempOtIds);
    }
    if ($tempLateIds !== []) {
        $in = implode(',', array_fill(0, count($tempLateIds), '?'));
        $pdo->prepare("DELETE FROM late_records WHERE id IN ({$in})")->execute($tempLateIds);
    }
    if ($tempAbsIds !== []) {
        $in = implode(',', array_fill(0, count($tempAbsIds), '?'));
        $pdo->prepare("DELETE FROM absence_records WHERE id IN ({$in})")->execute($tempAbsIds);
    }
    if ($tempPayrollIds !== []) {
        $in = implode(',', array_fill(0, count($tempPayrollIds), '?'));
        $pdo->prepare("DELETE FROM payroll_items WHERE payroll_id IN ({$in})")->execute($tempPayrollIds);
        $pdo->prepare("DELETE FROM payrolls WHERE id IN ({$in})")->execute($tempPayrollIds);
    }
    if ($tempBatchIds !== []) {
        $in = implode(',', array_fill(0, count($tempBatchIds), '?'));
        $pdo->prepare("DELETE FROM payroll_batches WHERE id IN ({$in})")->execute($tempBatchIds);
    }
    if ($tempPeriodIds !== []) {
        $in = implode(',', array_fill(0, count($tempPeriodIds), '?'));
        $pdo->prepare("DELETE FROM payroll_periods WHERE id IN ({$in})")->execute($tempPeriodIds);
    }
    if ($tempEmpIds !== []) {
        $in = implode(',', array_fill(0, count($tempEmpIds), '?'));
        $pdo->prepare("DELETE FROM employees WHERE id IN ({$in})")->execute($tempEmpIds);
    }
    if ($tempPolicyId !== null) {
        $pdo->prepare('DELETE FROM payroll_policies WHERE id = ?')->execute([$tempPolicyId]);
    }

    echo "[INFO] Data uji sementara Phase 7 berhasil dibersihkan kembali.\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
