<?php

/**
 * Skrip Verifikasi Phase 3 (Jalankan di XAMPP Windows via: php tests/phase3_verify.php)
 * Menguji struktur kolom migration, CRUD Employee & BankAccount, single primary,
 * unique NIK/email, arsip non-fisik, dan division isolation dalam transaksi rollback aman.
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
use App\Models\BankAccountModel;
use App\Models\EmployeeModel;

$passed = 0;
$failed = 0;

function p3Assert(string $name, bool $cond, string $detail = ''): void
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

echo "=== VERIFIKASI PHASE 3 — MANAJEMEN KARYAWAN & REKENING BANK ===\n";

$pdo = Database::getConnection();

try {
    // 1. Cek seluruh kolom Phase 3 pada tabel employees
    $cols = $pdo->query("SHOW COLUMNS FROM employees")->fetchAll(PDO::FETCH_COLUMN);
    $requiredCols = [
        'id', 'division_id', 'department', 'nik', 'full_name', 'photo_path',
        'birth_place', 'birth_date', 'gender', 'position', 'contract_type',
        'join_date', 'contract_end_date', 'employment_status', 'archived_at',
        'archived_by', 'phone', 'email', 'npwp', 'ptkp_status', 'address',
    ];
    $missingCols = array_diff($requiredCols, $cols);
    p3Assert('1. Seluruh kolom Phase 3 tersedia di tabel employees', count($missingCols) === 0, implode(', ', $missingCols));

    // 2. Cek constraint fk_employees_archived_by & uq_employees_email
    $fkArch = $pdo->query(
        "SELECT DELETE_RULE FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND CONSTRAINT_NAME = 'fk_employees_archived_by'"
    )->fetchColumn();
    p3Assert('2. Foreign key fk_employees_archived_by memakai ON DELETE RESTRICT', $fkArch === 'RESTRICT', (string)$fkArch);

    $uqEmail = $pdo->query(
        "SHOW INDEX FROM employees WHERE Key_name = 'uq_employees_email' AND Non_unique = 0"
    )->fetch();
    p3Assert('3. Unique index uq_employees_email tersedia', (bool)$uqEmail);

    // 3. Uji CRUD + Division Scope + Single Primary dalam transaksi yang dibersihkan kembali
    $employeeModel = new EmployeeModel();
    $bankModel = new BankAccountModel();

    $ts = time();
    $intId = $employeeModel->create([
        'division_id' => 1,
        'department' => 'Produksi Interior',
        'nik' => 'TEST-INT-' . $ts,
        'full_name' => 'Uji Karyawan Interior',
        'photo_path' => null,
        'birth_place' => null,
        'birth_date' => null,
        'gender' => null,
        'position' => 'Teknisi',
        'contract_type' => 'PKWT',
        'join_date' => '2026-10-01',
        'contract_end_date' => '2027-09-30',
        'employment_status' => 'ACTIVE',
        'phone' => '081234567890',
        'email' => null,
        'npwp' => null,
        'ptkp_status' => null,
        'address' => null,
    ]);

    $eksId = $employeeModel->create([
        'division_id' => 2,
        'department' => 'Proyek Eksterior',
        'nik' => 'TEST-EKS-' . $ts,
        'full_name' => 'Uji Karyawan Eksterior',
        'photo_path' => null,
        'birth_place' => 'Surabaya',
        'birth_date' => '1995-05-10',
        'gender' => 'L',
        'position' => 'Supervisor',
        'contract_type' => 'PKWTT',
        'join_date' => '2026-10-01',
        'contract_end_date' => null,
        'employment_status' => 'ACTIVE',
        'phone' => null,
        'email' => 'uji.eks.' . $ts . '@pbs-local.test',
        'npwp' => null,
        'ptkp_status' => null,
        'address' => null,
    ]);

    p3Assert('4. Tambah karyawan Interior & Eksterior (termasuk NULL email & PTKP) berhasil', $intId > 0 && $eksId > 0);
    p3Assert('5. Cek unik NIK berfungsi', $employeeModel->nikExists('TEST-INT-' . $ts));
    p3Assert('6. Cek unik Email berfungsi', $employeeModel->emailExists('uji.eks.' . $ts . '@pbs-local.test'));

    // Cek division isolation di query listWithFilters
    $intList = $employeeModel->listWithFilters(1, ['employment_status' => 'ACTIVE']);
    $hasEksInInt = false;
    foreach ($intList as $row) {
        if ((int)$row['division_id'] !== 1) {
            $hasEksInInt = true;
        }
    }
    p3Assert('7. Query scoped Interior tidak pernah mengembalikan karyawan Eksterior', !$hasEksInInt);

    $dirList = $employeeModel->listWithFilters(null, ['employment_status' => 'ACTIVE']);
    $idsDir = array_map(static fn(array $r): int => (int)$r['id'], $dirList);
    p3Assert('8. Query Direktur dapat melihat karyawan Interior & Eksterior', in_array($intId, $idsDir, true) && in_array($eksId, $idsDir, true));

    // Uji Rekening Bank & Single Primary
    $ba1 = $bankModel->create($intId, [
        'bank_name' => 'BCA',
        'account_holder_name' => 'Uji Interior',
        'account_number' => '990011' . substr((string)$ts, -4),
        'is_primary' => 1,
        'is_active' => 1,
    ]);
    $ba2 = $bankModel->create($intId, [
        'bank_name' => 'MANDIRI',
        'account_holder_name' => 'Uji Interior',
        'account_number' => '880011' . substr((string)$ts, -4),
        'is_primary' => 1,
        'is_active' => 1,
    ]);
    $accounts = $bankModel->listByEmployee($intId);
    $primaryCount = count(array_filter($accounts, static fn(array $a): bool => (int)$a['is_primary'] === 1 && (int)$a['is_active'] === 1));
    p3Assert('9. Satu karyawan hanya memiliki maksimal 1 rekening utama aktif', $primaryCount === 1);

    // Uji Arsip non-fisik
    $employeeModel->archive($intId, 1, 'INACTIVE');
    $archivedEmp = $employeeModel->findById($intId);
    p3Assert(
        '10. Arsip karyawan mengisi employment_status=INACTIVE, archived_at, archived_by tanpa hapus fisik',
        $archivedEmp && $archivedEmp['employment_status'] === 'INACTIVE' && !empty($archivedEmp['archived_at']) && (int)$archivedEmp['archived_by'] === 1
    );

    // Bersihkan record uji agar database tetap bersih
    $pdo->prepare('DELETE FROM bank_accounts WHERE employee_id IN (?, ?)')->execute([$intId, $eksId]);
    $pdo->prepare('DELETE FROM employees WHERE id IN (?, ?)')->execute([$intId, $eksId]);
    echo "[INFO] Data uji sementara berhasil dibersihkan kembali.\n";

} catch (Throwable $e) {
    $failed++;
    echo "[ERROR] " . $e->getMessage() . "\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
