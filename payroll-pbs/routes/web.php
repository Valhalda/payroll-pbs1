<?php

declare(strict_types=1);

use App\Controllers\AccountController;
use App\Controllers\AttendanceController;
use App\Controllers\AuthController;
use App\Controllers\BankAccountController;
use App\Controllers\DashboardController;
use App\Controllers\DirekturController;
use App\Controllers\EmployeeController;
use App\Controllers\EmployeeSalaryController;
use App\Controllers\LateAbsenceController;
use App\Controllers\LoanController;
use App\Controllers\OvertimeController;
use App\Controllers\PayrollApprovalController;
use App\Controllers\PayrollBatchController;
use App\Controllers\PayrollPaymentController;
use App\Controllers\PayrollPeriodController;
use App\Controllers\PayrollPolicyController;
use App\Controllers\PayrollSimulationController;
use App\Controllers\PayslipController;
use App\Controllers\SalaryComponentController;
use App\Controllers\SpdController;
use App\Core\Router;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\DivisionScopeMiddleware;
use App\Middleware\RoleMiddleware;

return static function (Router $router): void {
    // Root
    $router->get('/', [AuthController::class, 'showLogin']);

    // Autentikasi
    $router->get('/login', [AuthController::class, 'showLogin']);
    $router->post('/login', [AuthController::class, 'login'], [
        CsrfMiddleware::class,
    ]);
    $router->post('/logout', [AuthController::class, 'logout'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
    ]);

    // Dashboard (terisolasi per role & division_id)
    $router->get('/dashboard', [DashboardController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Endpoint khusus per divisi (menguji isolasi backend INTERIOR vs EKSTERIOR vs DIREKTUR)
    $router->get('/division/{divisionCode}/overview', [DashboardController::class, 'divisionOverview'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 3: Manajemen Data Karyawan (INTERIOR, EKSTERIOR, DIREKTUR dengan DivisionScopeMiddleware)
    $router->get('/employees', [EmployeeController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/employees/create', [EmployeeController::class, 'create'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employees', [EmployeeController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/employees/{id}', [EmployeeController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/employees/{id}/edit', [EmployeeController::class, 'edit'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employees/{id}/update', [EmployeeController::class, 'update'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employees/{id}/archive', [EmployeeController::class, 'archive'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/employees/{id}/photo', [EmployeeController::class, 'photo'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 3: Modul Rekening Bank Karyawan
    $router->post('/employees/{employeeId}/bank-accounts', [BankAccountController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/bank-accounts/{id}/update', [BankAccountController::class, 'update'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/bank-accounts/{id}/set-primary', [BankAccountController::class, 'setPrimary'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/bank-accounts/{id}/deactivate', [BankAccountController::class, 'deactivate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 4 — Modul A: Master Komponen Gaji
    $router->get('/salary-components', [SalaryComponentController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/salary-components', [SalaryComponentController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/salary-components/{id}/update', [SalaryComponentController::class, 'update'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/salary-components/{id}/toggle-status', [SalaryComponentController::class, 'toggleStatus'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 4 — Modul B: Komponen Gaji Individual Karyawan
    $router->get('/salary-components/employees', [EmployeeSalaryController::class, 'overview'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/employees/{id}/salary-components', [EmployeeSalaryController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employees/{id}/salary-components', [EmployeeSalaryController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employee-salary-components/{id}/update-version', [EmployeeSalaryController::class, 'updateAmountVersion'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/employee-salary-components/{id}/deactivate', [EmployeeSalaryController::class, 'deactivate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 4 — Modul C: Kebijakan Payroll (Per Divisi untuk INTERIOR/EKSTERIOR, Global+Lintas Divisi untuk DIREKTUR)
    $router->get('/payroll-policies', [PayrollPolicyController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-policies', [PayrollPolicyController::class, 'update'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 4 — Modul D: Simulasi Perhitungan Komponen (Non-Persisting)
    $router->get('/payroll-simulation', [PayrollSimulationController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-simulation', [PayrollSimulationController::class, 'index'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 5 — Periode Kerja
    $router->get('/payroll-periods', [PayrollPeriodController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-periods', [PayrollPeriodController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-periods/{id}/update', [PayrollPeriodController::class, 'update'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-periods/{id}/close', [PayrollPeriodController::class, 'close'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-periods/{id}/reopen', [PayrollPeriodController::class, 'reopen'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);

    // Phase 5 — Modul A: Absensi Karyawan
    $router->get('/attendance', [AttendanceController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/attendance', [AttendanceController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/attendance/{id}/correct', [AttendanceController::class, 'correct'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/attendance/{id}/transition', [AttendanceController::class, 'transition'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/attendance/import', [AttendanceController::class, 'import'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/attendance/template', [AttendanceController::class, 'downloadTemplate'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 5 — Modul B: Keterlambatan & Ketidakhadiran
    $router->get('/late-absence', [LateAbsenceController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/late-records', [LateAbsenceController::class, 'storeLate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/late-records/{id}/correct', [LateAbsenceController::class, 'correctLate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/late-records/{id}/transition', [LateAbsenceController::class, 'transitionLate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/absence-records', [LateAbsenceController::class, 'storeAbsence'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/absence-records/{id}/correct', [LateAbsenceController::class, 'correctAbsence'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/absence-records/{id}/transition', [LateAbsenceController::class, 'transitionAbsence'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 5 — Modul C: Lembur Karyawan
    $router->get('/overtime', [OvertimeController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/overtime', [OvertimeController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/overtime/{id}/correct', [OvertimeController::class, 'correct'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/overtime/{id}/transition', [OvertimeController::class, 'transition'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 5 — Modul D: SPD (Surat Perjalanan Dinas)
    $router->get('/spd', [SpdController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd', [SpdController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/spd/{id}', [SpdController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/approve', [SpdController::class, 'approve'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/reject', [SpdController::class, 'reject'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/cancel', [SpdController::class, 'cancel'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/disburse', [SpdController::class, 'disburseAdvance'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/settle', [SpdController::class, 'settle'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/pay-separate', [SpdController::class, 'recordSeparatePayment'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/queue-payroll', [SpdController::class, 'queuePayroll'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/spd/{id}/reverse-payment', [SpdController::class, 'reversePayment'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/spd/{id}/receipt/{kind}', [SpdController::class, 'viewReceipt'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 5 — Modul E: Kasbon Karyawan
    $router->get('/loans', [LoanController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans', [LoanController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/limits/update', [LoanController::class, 'updateLimit'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/loans/{id}', [LoanController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/{id}/approve', [LoanController::class, 'approve'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/{id}/reject', [LoanController::class, 'reject'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/{id}/cancel', [LoanController::class, 'cancel'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/{id}/disburse', [LoanController::class, 'disburse'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/loans/{id}/repay-manual', [LoanController::class, 'repayManual'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 6 — Modul A & B: Pemrosesan Batch Payroll, Kalkulasi Ulang, & Detail Karyawan
    $router->get('/payroll-batches', [PayrollBatchController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-batches/create', [PayrollBatchController::class, 'store'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payroll-batches/{id}', [PayrollBatchController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-batches/{id}/recalculate', [PayrollBatchController::class, 'recalculate'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payroll-batches/{id}/employees/{payrollId}', [PayrollBatchController::class, 'employeeDetail'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 6 — Modul C: Persetujuan Berjenjang & Finalisasi Payroll
    $router->post('/payroll-batches/{id}/submit', [PayrollApprovalController::class, 'submit'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-batches/{id}/approve', [PayrollApprovalController::class, 'approve'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->post('/payroll-batches/{id}/request-revision', [PayrollApprovalController::class, 'requestRevision'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->post('/payroll-batches/{id}/finalize', [PayrollApprovalController::class, 'finalize'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->post('/payroll-batches/{id}/reopen', [PayrollApprovalController::class, 'reopen'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);

    // Phase 6 — Modul D: Pembayaran Gaji, Reversal Non-Destruktif, & Ekspor Excel Bank
    $router->get('/payroll-payments', [PayrollPaymentController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-payments/{paymentId}/reverse', [PayrollPaymentController::class, 'reverse'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payroll-payments/{batchId}/export-excel', [PayrollPaymentController::class, 'exportExcel'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-payments/{batchId}/record', [PayrollPaymentController::class, 'record'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/payroll-payments/{batchId}/bulk-record', [PayrollPaymentController::class, 'bulkRecord'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payroll-payments/{batchId}', [PayrollPaymentController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Phase 6 — Modul E: Slip Gaji Resmi & Cetak PDF (Snapshot Verified)
    $router->get('/payslips', [PayslipController::class, 'index'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payslips/{payrollId}/pdf', [PayslipController::class, 'pdf'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->get('/payslips/{payrollId}', [PayslipController::class, 'show'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Profil & Ubah Password (semua role terautentikasi)
    $router->get('/account/profile', [AccountController::class, 'showProfile'], [
        AuthMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/account/profile', [AccountController::class, 'updateProfile'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);
    $router->post('/account/password', [AccountController::class, 'updatePassword'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        DivisionScopeMiddleware::class,
    ]);

    // Modul Khusus DIREKTUR
    $router->get('/direktur/policies', [DirekturController::class, 'policies'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->post('/direktur/policies', [DirekturController::class, 'updatePolicy'], [
        AuthMiddleware::class,
        CsrfMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->get('/direktur/audit-logs', [DirekturController::class, 'auditLogs'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
    $router->get('/direktur/users', [DirekturController::class, 'users'], [
        AuthMiddleware::class,
        [RoleMiddleware::class, ['DIREKTUR']],
    ]);
};
