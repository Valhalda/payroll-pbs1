<?php

/**
 * Skrip Verifikasi Phase 4 (Jalankan di XAMPP Windows via: php tests/phase4_verify.php)
 * Menguji struktur schema/migration Phase 4, scoped unique index komponen gaji,
 * SPD_GANTUNGAN=DEDUCTION & SPD_REIMBURSE=EARNING, anti-overlap & versioning komponen karyawan,
 * histori kebijakan append-only, PPh21 needs_validation, serta isolasi simulasi (non-persisting & SPD terpisah).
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
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryComponentModel;
use App\Models\PolicyModel;
use App\Models\SalaryComponentModel;
use App\Services\SalarySimulationService;

$passed = 0;
$failed = 0;

function p4Assert(string $name, bool $cond, string $detail = ''): void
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

echo "=== VERIFIKASI PHASE 4 — KOMPONEN GAJI, KEBIJAKAN & SIMULASI ===\n";

$pdo = Database::getConnection();
$tempCompIds = [];
$tempEmpId = null;

try {
    // 1. Cek kolom & tabel Phase 4
    $sctCols = $pdo->query('SHOW COLUMNS FROM salary_component_types')->fetchAll(PDO::FETCH_COLUMN);
    $reqSct = ['division_id', 'scope_key', 'component_group', 'calculation_method', 'description', 'is_active', 'notes', 'created_by', 'updated_by'];
    p4Assert('1. Kolom Phase 4 tersedia pada salary_component_types', count(array_diff($reqSct, $sctCols)) === 0);

    $ppCols = $pdo->query('SHOW COLUMNS FROM payroll_policies')->fetchAll(PDO::FETCH_COLUMN);
    $reqPp = ['late_work_minutes_monthly', 'late_minutes_validated', 'late_base_components', 'absence_fixed_components', 'absence_bonus_enabled', 'bpjs_tk_base_components', 'bpjs_kes_base_components', 'pph21_enabled', 'pph21_method', 'pph21_needs_validation', 'pph21_params'];
    p4Assert('2. Kolom Phase 4 tersedia pada payroll_policies', count(array_diff($reqPp, $ppCols)) === 0);

    $hasHistEmp = (bool)$pdo->query("SHOW TABLES LIKE 'employee_salary_component_histories'")->fetchColumn();
    $hasHistPol = (bool)$pdo->query("SHOW TABLES LIKE 'payroll_policy_histories'")->fetchColumn();
    p4Assert('3. Tabel append-only employee_salary_component_histories & payroll_policy_histories tersedia', $hasHistEmp && $hasHistPol);

    // 2. Cek unique index scoped (scope_key, code)
    $uqScope = $pdo->query("SHOW INDEX FROM salary_component_types WHERE Key_name = 'uq_salary_component_types_scope_code' AND Non_unique = 0")->fetchAll();
    p4Assert('4. Unique index uq_salary_component_types_scope_code aktif', count($uqScope) >= 2);

    // 3. Cek SPD_GANTUNGAN=DEDUCTION, SPD_REIMBURSE=EARNING, PPH21=DEDUCTION
    $stmtSpd = $pdo->query("SELECT code, category FROM salary_component_types WHERE scope_key='GLOBAL' AND code IN ('SPD_GANTUNGAN','SPD_REIMBURSE','PPH21')");
    $mapCat = [];
    foreach ($stmtSpd->fetchAll() as $r) {
        $mapCat[$r['code']] = $r['category'];
    }
    p4Assert(
        '5. Kategori SPD_GANTUNGAN=DEDUCTION, SPD_REIMBURSE=EARNING, PPH21=DEDUCTION',
        ($mapCat['SPD_GANTUNGAN'] ?? '') === 'DEDUCTION' && ($mapCat['SPD_REIMBURSE'] ?? '') === 'EARNING' && ($mapCat['PPH21'] ?? '') === 'DEDUCTION'
    );

    // 4. Cek late_work_minutes_monthly tidak dikunci 12480 & pph21_needs_validation = 1
    $policyModel = new PolicyModel();
    $globalPol = $policyModel->getExactPolicyForDivision(null);
    $intPol = $policyModel->getExactPolicyForDivision(1);
    $eksPol = $policyModel->getExactPolicyForDivision(2);
    p4Assert('6. Kebijakan awal Global, Interior, & Eksterior tersedia dan PPh21 berstatus perlu validasi', (bool)($globalPol && $intPol && $eksPol && (int)$globalPol['pph21_needs_validation'] === 1));
    p4Assert('7. late_work_minutes_monthly tidak dikunci ke 12480 tanpa validasi', (int)($globalPol['late_minutes_validated'] ?? 0) === 0);

    // 5. Uji scoped code: DIV_1 & DIV_2 boleh pakai kode custom yang sama tanpa konflik; tapi duplikat di DIV_1 atau menimpa GAJI_POKOK ditolak
    $compModel = new SalaryComponentModel();
    $ts = time();
    $testCode = 'UJI_DIV_' . $ts;
    $cIntId = $compModel->create([
        'division_id' => 1,
        'code' => $testCode,
        'name' => 'Tunjangan Uji Interior',
        'category' => 'EARNING',
        'component_group' => 'VARIABLE_EARNING',
        'is_fixed' => 0,
        'calculation_method' => 'VARIABLE',
        'description' => 'Uji scope Interior',
        'is_active' => 1,
        'sort_order' => 901,
        'notes' => null,
        'user_id' => 1,
    ]);
    $tempCompIds[] = $cIntId;

    $cEksId = $compModel->create([
        'division_id' => 2,
        'code' => $testCode,
        'name' => 'Tunjangan Uji Eksterior',
        'category' => 'EARNING',
        'component_group' => 'VARIABLE_EARNING',
        'is_fixed' => 0,
        'calculation_method' => 'VARIABLE',
        'description' => 'Uji scope Eksterior',
        'is_active' => 1,
        'sort_order' => 902,
        'notes' => null,
        'user_id' => 2,
    ]);
    $tempCompIds[] = $cEksId;

    $dupDiv1 = $compModel->hasCodeConflict($testCode, 1, null);
    $shadowGlobal = $compModel->hasCodeConflict('GAJI_POKOK', 1, null);
    p4Assert('8. Kode custom sama di DIV_1 & DIV_2 diizinkan, namun duplikat di scope sama & shadow GAJI_POKOK ditolak', $cIntId > 0 && $cEksId > 0 && $dupDiv1 !== null && $shadowGlobal !== null);

    // 6. Uji Employee Salary Component anti-overlap + versioned update + append-only history
    $empModel = new EmployeeModel();
    $tempEmpId = $empModel->create([
        'division_id' => 1,
        'department' => 'Produksi',
        'nik' => 'P4TEST-' . $ts,
        'full_name' => 'Karyawan Uji Phase 4',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => null,
        'position' => 'Staff',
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

    $gajiPokokId = (int)$pdo->query("SELECT id FROM salary_component_types WHERE scope_key='GLOBAL' AND code='GAJI_POKOK' LIMIT 1")->fetchColumn();
    $kinerjaId = (int)$pdo->query("SELECT id FROM salary_component_types WHERE scope_key='GLOBAL' AND code='KINERJA' LIMIT 1")->fetchColumn();

    $escModel = new EmployeeSalaryComponentModel();
    $v1Id = $escModel->assignNew([
        'employee_id' => $tempEmpId,
        'component_type_id' => $gajiPokokId,
        'division_id' => 1,
        'amount' => '4000000.00',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'notes' => 'Versi awal',
        'reason' => 'Penetapan awal',
        'user_id' => 1,
    ]);

    $overlapBlocked = false;
    try {
        $escModel->assignNew([
            'employee_id' => $tempEmpId,
            'component_type_id' => $gajiPokokId,
            'division_id' => 1,
            'amount' => '4500000.00',
            'effective_from' => '2026-06-01',
            'effective_to' => null,
            'notes' => null,
            'reason' => 'Harus gagal karena overlap',
            'user_id' => 1,
        ]);
    } catch (RuntimeException $e) {
        $overlapBlocked = true;
    }
    p4Assert('9. Penetapan komponen dengan tanggal efektif overlap ditolak backend', $overlapBlocked);

    $v2Id = $escModel->updateAmountVersioned($v1Id, [
        'amount' => '4500000.00',
        'effective_from' => '2026-10-01',
        'effective_to' => null,
        'notes' => 'Kenaikan gaji Oktober',
        'reason' => 'Penyesuaian berkala',
        'user_id' => 1,
    ]);
    $v1After = $escModel->findById($v1Id);
    $v2After = $escModel->findById($v2Id);
    $histRows = $escModel->getHistoriesForEmployee($tempEmpId, 20);
    p4Assert(
        '10. Update nominal menutup versi lama pada H-1 (2026-09-30), membuat versi baru, & mencatat 2 histori append-only',
        $v1After && (int)$v1After['is_active'] === 0 && $v1After['effective_to'] === '2026-09-30' &&
        $v2After && (int)$v2After['is_active'] === 1 && (float)$v2After['amount'] === 4500000.0 &&
        count($histRows) === 2
    );

    // Tambah Tunjangan Kinerja untuk uji simulasi
    $escModel->assignNew([
        'employee_id' => $tempEmpId,
        'component_type_id' => $kinerjaId,
        'division_id' => 1,
        'amount' => '1000000.00',
        'effective_from' => '2026-01-01',
        'effective_to' => null,
        'notes' => null,
        'reason' => 'Awal',
        'user_id' => 1,
    ]);

    // 7. Uji Simulasi Non-Persisting + SPD Dibayar Terpisah tidak masuk Net Pay Transfer
    $simService = new SalarySimulationService();
    $empRow = $empModel->findById($tempEmpId);
    $activeComps = $escModel->getActiveComponentsForEmployee($tempEmpId, '2026-10-15');
    $payrollCountBefore = (int)$pdo->query('SELECT COUNT(*) FROM payrolls')->fetchColumn();

    $sim = $simService->simulate($empRow, $activeComps, $intPol, [
        'working_days' => 26,
        'work_hours_per_day' => 8,
        'work_minutes_source' => 'DYNAMIC_PERIOD',
        'late_minutes' => 0,
        'absent_days' => 1,
        'overtime_hours' => 0,
        'incentive_amount' => 0,
        'spd_payroll_reimburse' => 200000,
        'spd_separate_reimburse' => 750000, // HARUS tidak masuk gross & net pay
        'spd_gantungan_deduction' => 0,
    ]);
    $payrollCountAfter = (int)$pdo->query('SELECT COUNT(*) FROM payrolls')->fetchColumn();

    // Bruto harus = 4.500.000 + 1.000.000 + 200.000 = 5.700.000 (750.000 tidak masuk!)
    // Potongan absen = (5.500.000 / 26) * 1 = 211.538,46
    $expectedGross = 5700000.0;
    $expectedAbs = round((5500000.0 / 26.0), 2);
    p4Assert(
        '11. Simulasi menghitung bruto & potongan absen benar serta tidak memasukkan SPD terpisah ke transfer gaji',
        abs((float)$sim['summary']['gross_income'] - $expectedGross) < 0.01 &&
        abs((float)$sim['absence']['deduction'] - $expectedAbs) < 0.01 &&
        abs((float)$sim['separate_payments']['spd_separate_reimburse'] - 750000.0) < 0.01 &&
        $sim['separate_payments']['included_in_payroll_transfer'] === false &&
        $payrollCountBefore === $payrollCountAfter
    );

    // Bersihkan record uji sementara
    $pdo->prepare('DELETE FROM employee_salary_component_histories WHERE employee_id = ?')->execute([$tempEmpId]);
    $pdo->prepare('DELETE FROM employee_salary_components WHERE employee_id = ?')->execute([$tempEmpId]);
    $pdo->prepare('DELETE FROM employees WHERE id = ?')->execute([$tempEmpId]);
    if (!empty($tempCompIds)) {
        $placeholders = implode(',', array_fill(0, count($tempCompIds), '?'));
        $pdo->prepare("DELETE FROM salary_component_types WHERE id IN ({$placeholders})")->execute($tempCompIds);
    }
    echo "[INFO] Data uji sementara Phase 4 berhasil dibersihkan kembali.\n";

} catch (Throwable $e) {
    $failed++;
    echo '[ERROR] ' . $e->getMessage() . "\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
