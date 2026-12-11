<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\BankAccountModel;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\LoanModel;
use App\Models\OperationalHistoryModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use Throwable;

final class LoanController extends Controller
{
    public function index(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'division_id' => $scopedDivisionId === null ? (int)($_GET['division_id'] ?? 0) : $scopedDivisionId,
            'employee_id' => (int)($_GET['employee_id'] ?? 0),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 20),
        ];

        $model = new LoanModel();
        $periodModel = new PayrollPeriodModel();
        $empModel = new EmployeeModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $this->render('loans/index', [
            'pageTitle' => 'Kasbon Karyawan',
            'activeMenu' => 'loans',
            'loans' => $model->listWithFilters($scopedDivisionId, $filters),
            'employeeLimits' => $model->listEmployeeLimits($scopedDivisionId),
            'openPeriods' => $periodModel->listOpenOptions($scopedDivisionId),
            'employees' => $empModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']),
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['loans', 'employee_loan_limit'], 30),
            'idempotencyToken' => SecurityHelper::generateIdempotencyKey('loan'),
            'useDataTables' => true,
        ]);
    }

    public function show(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $model = new LoanModel();
        $bankModel = new BankAccountModel();
        $historyModel = new OperationalHistoryModel();

        $activeBanks = array_values(array_filter(
            $bankModel->listByEmployee((int)$loan['employee_id']),
            static fn(array $b): bool => (int)$b['is_active'] === 1
        ));

        $this->render('loans/show', [
            'pageTitle' => 'Detail Kasbon ' . $loan['loan_number'],
            'activeMenu' => 'loans',
            'loan' => $loan,
            'installments' => $model->listInstallments((int)$loan['id']),
            'ledger' => $model->listLedger((int)$loan['id']),
            'payments' => $model->listPaymentsForLoan((int)$loan['id']),
            'activeBanks' => $activeBanks,
            'histories' => $historyModel->listByEntity('loans', (int)$loan['id'], 50),
            'actionIdemToken' => SecurityHelper::generateIdempotencyKey('loan_act'),
            'isDirektur' => $_SESSION['auth_user']['role'] === 'DIREKTUR',
        ]);
    }

    public function updateLimit(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $newLimit = (float)($_POST['loan_limit'] ?? -1);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = (new LoanModel())->updateEmployeeLoanLimit(
                $employeeId,
                $role === 'DIREKTUR' ? null : $scopedDivisionId,
                $newLimit,
                $reason,
                $userId
            );
            AuditHelper::log('EMPLOYEE_LOAN_LIMIT_UPDATED', 'employees', $employeeId, [
                'loan_limit' => $res['old']['loan_limit'],
            ], [
                'loan_limit' => $res['new']['loan_limit'],
                'reason' => $reason,
            ], $userId, (int)$res['old']['division_id']);

            $this->setFlash('success', 'Plafon kasbon karyawan ' . $res['old']['full_name'] . ' berhasil diperbarui.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/loans');
    }

    public function store(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $employeeId = (int)($_POST['employee_id'] ?? 0);
        $employee = (new EmployeeModel())->findById($employeeId);
        if (!$employee) {
            $this->setFlash('error', 'Karyawan tidak ditemukan.');
            $this->redirect('/loans');
        }
        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'loans', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        try {
            $loanId = (new LoanModel())->createLoan([
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'start_payroll_period_id' => !empty($_POST['start_payroll_period_id']) ? (int)$_POST['start_payroll_period_id'] : null,
                'loan_date' => trim((string)($_POST['loan_date'] ?? date('Y-m-d'))),
                'principal_amount' => (float)($_POST['principal_amount'] ?? 0),
                'tenor_months' => (int)($_POST['tenor_months'] ?? 1),
                'installment_scheme' => trim((string)($_POST['installment_scheme'] ?? 'FIXED_AMOUNT')),
                'installment_value' => (float)($_POST['installment_value'] ?? 0),
                'reason' => trim((string)($_POST['reason'] ?? '')),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'submit_now' => isset($_POST['submit_now']),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('LOAN_CREATED', 'loans', $loanId, null, [
                'employee_id' => $employeeId,
                'principal_amount' => $_POST['principal_amount'] ?? 0,
                'tenor_months' => $_POST['tenor_months'] ?? 1,
            ], $userId, $empDivId);

            $this->setFlash('success', 'Pengajuan kasbon berhasil dibuat. Lanjutkan persetujuan & pencatatan pencairan pada detail kasbon.');
            $this->redirect('/loans/' . $loanId);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/loans');
        }
    }

    public function approve(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        $manualInstallments = [];
        $rawManual = trim((string)($_POST['manual_installments_csv'] ?? ''));
        if ($rawManual !== '') {
            foreach (explode(',', $rawManual) as $part) {
                $val = (float)trim($part);
                if ($val > 0) {
                    $manualInstallments[] = $val;
                }
            }
        }

        try {
            $res = (new LoanModel())->approveLoan((int)$loan['id'], [
                'note' => trim((string)($_POST['note'] ?? '')),
                'manual_installments' => $manualInstallments,
            ], $userId);
            AuditHelper::log('LOAN_APPROVED', 'loans', (int)$loan['id'], $res['old'], $res['new'], $userId, (int)$loan['division_id']);
            $this->setFlash('success', 'Kasbon disetujui dan jadwal angsuran telah dibentuk.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/loans/' . (int)$loan['id']);
    }

    public function reject(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = (new LoanModel())->rejectLoan((int)$loan['id'], $reason, $userId);
            AuditHelper::log('LOAN_REJECTED', 'loans', (int)$loan['id'], $res['old'], $res['new'], $userId, (int)$loan['division_id']);
            $this->setFlash('success', 'Pengajuan kasbon telah ditolak.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/loans/' . (int)$loan['id']);
    }

    public function cancel(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = (new LoanModel())->cancelLoan((int)$loan['id'], $reason, $userId);
            AuditHelper::log('LOAN_CANCELLED', 'loans', (int)$loan['id'], $res['old'], $res['new'], $userId, (int)$loan['division_id']);
            $this->setFlash('success', 'Kasbon berhasil dibatalkan secara non-destruktif.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/loans/' . (int)$loan['id']);
    }

    public function disburse(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        try {
            $res = (new LoanModel())->disburseLoan((int)$loan['id'], [
                'manual_verified_flag' => isset($_POST['manual_verified_flag']),
                'payment_date' => trim((string)($_POST['payment_date'] ?? date('Y-m-d H:i:s'))),
                'payment_ref' => trim((string)($_POST['payment_ref'] ?? '')),
                'bank_account_id' => (int)($_POST['bank_account_id'] ?? 0),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);
            AuditHelper::log('LOAN_DISBURSED', 'loans', (int)$loan['id'], $res['old'], $res['new'], $userId, (int)$loan['division_id']);
            $this->setFlash('success', 'Pencairan kasbon berhasil dicatat ke Loan Ledger dan Payment Transactions.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/loans/' . (int)$loan['id']);
    }

    public function repayManual(array $params = []): void
    {
        $loan = $this->loadAuthorizedLoan((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        try {
            $res = (new LoanModel())->recordManualRepayment((int)$loan['id'], [
                'manual_verified_flag' => isset($_POST['manual_verified_flag']),
                'amount' => (float)($_POST['amount'] ?? 0),
                'installment_id' => !empty($_POST['installment_id']) ? (int)$_POST['installment_id'] : null,
                'payment_date' => trim((string)($_POST['payment_date'] ?? date('Y-m-d H:i:s'))),
                'payment_ref' => trim((string)($_POST['payment_ref'] ?? '')),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);
            AuditHelper::log('LOAN_MANUAL_REPAYMENT', 'loans', (int)$loan['id'], $res['old'], $res['new'], $userId, (int)$loan['division_id']);
            $this->setFlash('success', 'Pembayaran angsuran/pelunasan manual berhasil dicatat dan saldo kasbon diperbarui.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/loans/' . (int)$loan['id']);
    }

    private function loadAuthorizedLoan(int $loanId): array
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $loan = (new LoanModel())->findById($loanId);
        if (!$loan) {
            $this->abort(404, 'Data kasbon tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$loan['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'loans', $loanId);
            $this->abort(403, 'Akses lintas divisi terhadap data kasbon ditolak.');
        }
        return $loan;
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
