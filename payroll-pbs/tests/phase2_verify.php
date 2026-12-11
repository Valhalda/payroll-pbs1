<?php

/**
 * Skrip Verifikasi Phase 2 (Jalankan di XAMPP Windows via: php tests/phase2_verify.php)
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
use App\Helpers\SecurityHelper;
use App\Models\UserModel;

$passed = 0;
$failed = 0;

function assertCheck(string $name, bool $condition, string $detail = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[PASS] {$name}\n";
    } else {
        $failed++;
        echo "[FAIL] {$name}" . ($detail !== '' ? " -> {$detail}" : '') . "\n";
    }
}

echo "=== VERIFIKASI PHASE 2 — PAYROLL PT. PUTRA BANGSA SEJATI ===\n";

try {
    $pdo = Database::getConnection();
    assertCheck('1. Koneksi PDO MySQL berhasil', true);

    // Cek 23 tabel
    $expectedTables = [
        'divisions', 'users', 'employees', 'bank_accounts', 'salary_component_types',
        'employee_salary_components', 'payroll_policies', 'payroll_periods', 'payroll_batches',
        'payrolls', 'payroll_items', 'payroll_status_histories', 'attendance', 'late_records',
        'absence_records', 'overtime_records', 'spd_transactions', 'spd_settlements',
        'loans', 'loan_installments', 'loan_ledger', 'payment_transactions', 'audit_logs',
    ];
    $existingTables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($expectedTables, $existingTables);
    assertCheck('2. Seluruh 23 tabel tersedia di database', count($missing) === 0, implode(', ', $missing));

    // Cek seed divisi & kebijakan awal
    $divCount = (int)$pdo->query('SELECT COUNT(*) FROM divisions')->fetchColumn();
    assertCheck('3. Seed divisi (INTERIOR & EKSTERIOR) tersedia', $divCount >= 2);

    $policy = $pdo->query('SELECT * FROM payroll_policies WHERE is_active = 1 LIMIT 1')->fetch();
    assertCheck(
        '4. Kebijakan awal sesuai (BPJS 0/nonaktif, NONE, 8 jam)',
        $policy && (int)$policy['bpjs_tk_enabled'] === 0 && (int)$policy['bpjs_kes_enabled'] === 0 && $policy['rounding_mode'] === 'NONE' && (float)$policy['default_work_hours_per_day'] === 8.0
    );

    // Cek 3 akun uji & password_verify
    $userModel = new UserModel();
    $testCreds = [
        'interior_admin' => ['Interior@2026', 'INTERIOR', 1],
        'eksterior_admin' => ['Eksterior@2026', 'EKSTERIOR', 2],
        'direktur_pbs' => ['Direktur@2026', 'DIREKTUR', null],
    ];

    foreach ($testCreds as $uname => [$plain, $role, $divId]) {
        $u = $userModel->findByUsername($uname);
        $hashOk = $u && password_verify($plain, (string)$u['password_hash']);
        $roleOk = $u && $u['role'] === $role && ($divId === null ? $u['division_id'] === null : (int)$u['division_id'] === $divId);
        assertCheck("5. Akun uji {$uname} valid & password tersimpan sebagai hash", $hashOk && $roleOk);
    }

    // Cek CSRF helper
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    $token = SecurityHelper::rotateCsrfToken();
    assertCheck('6. CSRF token valid & gagal untuk token salah', SecurityHelper::verifyCsrfToken($token) && !SecurityHelper::verifyCsrfToken('invalid_token'));

    // Cek Composite FK payroll_items -> payrolls(id, revision_no)
    $fkRow = $pdo->query(
        "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_items' AND CONSTRAINT_NAME = 'fk_payroll_items_payroll_rev'"
    )->fetch();
    assertCheck('7. Composite FK (payroll_id, revision_no) pada payroll_items aktif', (bool)$fkRow);

} catch (Throwable $e) {
    $failed++;
    echo "[ERROR] " . $e->getMessage() . "\n";
}

echo "-------------------------------------------------------------\n";
echo "Total Lulus: {$passed} | Gagal: {$failed}\n";
exit($failed > 0 ? 1 : 0);
