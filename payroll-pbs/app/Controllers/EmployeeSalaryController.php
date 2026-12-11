<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryComponentModel;
use App\Models\PolicyModel;
use App\Models\SalaryComponentModel;
use Throwable;

final class EmployeeSalaryController extends Controller
{
    public function overview(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'division_id' => $scopedDivisionId === null ? (int)($_GET['filter_division_id'] ?? 0) : $scopedDivisionId,
            'employment_status' => SecurityHelper::sanitizeString($_GET['status'] ?? 'ACTIVE', 20),
        ];
        if (!in_array($filters['employment_status'], ['ACTIVE', 'INACTIVE', 'RESIGNED', 'ALL'], true)) {
            $filters['employment_status'] = 'ACTIVE';
        }

        $empSalaryModel = new EmployeeSalaryComponentModel();
        $divisionModel = new DivisionModel();

        $employees = $empSalaryModel->listEmployeesSummary($scopedDivisionId, $filters);
        $divisions = $scopedDivisionId === null ? $divisionModel->getAllActive() : [];

        $this->render('salary_components/employees', [
            'pageTitle' => 'Komponen Gaji Karyawan',
            'activeMenu' => 'employee_salary_components',
            'employees' => $employees,
            'divisions' => $divisions,
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'useDataTables' => true,
        ]);
    }

    public function show(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $employeeId = (int)($params['id'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);

        $empSalaryModel = new EmployeeSalaryComponentModel();
        $masterModel = new SalaryComponentModel();

        $components = $empSalaryModel->listByEmployee($employeeId);
        $availableTypes = $masterModel->getAvailableForDivision((int)$employee['division_id'], true);
        $histories = $empSalaryModel->getHistoriesForEmployee($employeeId, 100);

        $activeSummary = [
            'fixed_earning' => 0.0,
            'variable_earning' => 0.0,
            'deduction' => 0.0,
        ];
        foreach ($components as $row) {
            if ((int)$row['is_active'] !== 1) {
                continue;
            }
            $amt = (float)$row['amount'];
            if ($row['component_category'] === 'DEDUCTION') {
                $activeSummary['deduction'] += $amt;
            } elseif ($row['component_group'] === 'FIXED_EARNING') {
                $activeSummary['fixed_earning'] += $amt;
            } else {
                $activeSummary['variable_earning'] += $amt;
            }
        }

        $this->render('employees/salary_components', [
            'pageTitle' => 'Komponen Gaji — ' . $employee['full_name'],
            'activeMenu' => 'employee_salary_components',
            'employee' => $employee,
            'components' => $components,
            'availableTypes' => $availableTypes,
            'histories' => $histories,
            'activeSummary' => $activeSummary,
            'useDataTables' => true,
        ]);
    }

    public function store(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $employeeId = (int)($params['id'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);
        $userId = (int)$_SESSION['auth_user']['id'];

        $componentTypeId = (int)($_POST['component_type_id'] ?? 0);
        $amountRaw = str_replace([',', ' '], '', (string)($_POST['amount'] ?? ''));
        $effectiveFrom = SecurityHelper::sanitizeString($_POST['effective_from'] ?? '', 20);
        $effectiveTo = SecurityHelper::sanitizeString($_POST['effective_to'] ?? '', 20);
        $notes = trim((string)($_POST['notes'] ?? ''));
        $reason = SecurityHelper::sanitizeString($_POST['reason'] ?? '', 500);

        $masterModel = new SalaryComponentModel();
        $compType = $masterModel->findById($componentTypeId);
        if (!$compType || (int)$compType['is_active'] !== 1) {
            $this->setFlash('error', 'Jenis komponen gaji tidak ditemukan atau sudah nonaktif.');
            $this->redirect('/employees/' . $employeeId . '/salary-components');
        }

        // Pastikan komponen milik GLOBAL atau divisi karyawan
        if ($compType['division_id'] !== null && (int)$compType['division_id'] !== (int)$employee['division_id']) {
            AuditHelper::log('EMP_SAL_COMP_CROSS_DIV_TYPE', 'employee_salary_components', null, null, [
                'employee_id' => $employeeId,
                'component_type_id' => $componentTypeId,
            ]);
            $this->abort(403, 'Komponen khusus divisi lain tidak dapat ditetapkan untuk karyawan ini.');
        }

        $errors = $this->validateAmountAndDates($amountRaw, $effectiveFrom, $effectiveTo !== '' ? $effectiveTo : null);
        if (!empty($errors)) {
            $this->setFlash('error', implode(' ', $errors));
            $this->redirect('/employees/' . $employeeId . '/salary-components');
        }

        $amount = number_format((float)$amountRaw, 2, '.', '');
        $empSalaryModel = new EmployeeSalaryComponentModel();

        try {
            $newId = $empSalaryModel->assignNew([
                'employee_id' => $employeeId,
                'component_type_id' => $componentTypeId,
                'division_id' => (int)$employee['division_id'],
                'amount' => $amount,
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo !== '' ? $effectiveTo : null,
                'notes' => $notes !== '' ? $notes : null,
                'reason' => $reason,
                'user_id' => $userId,
            ]);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/employees/' . $employeeId . '/salary-components');
        }

        AuditHelper::log('EMP_SALARY_COMPONENT_ASSIGNED', 'employee_salary_components', $newId, null, [
            'employee_id' => $employeeId,
            'component_code' => $compType['code'],
            'amount' => $amount,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo !== '' ? $effectiveTo : null,
            'reason' => $reason,
        ], $userId, (int)$employee['division_id']);

        $this->setFlash('success', 'Komponen "' . $compType['name'] . '" berhasil ditetapkan untuk ' . $employee['full_name'] . '.');
        $this->redirect('/employees/' . $employeeId . '/salary-components');
    }

    public function updateAmountVersion(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $recordId = (int)($params['id'] ?? 0);
        $empSalaryModel = new EmployeeSalaryComponentModel();
        $existing = $empSalaryModel->findById($recordId);

        if (!$existing) {
            $this->abort(404, 'Catatan komponen gaji karyawan tidak ditemukan.');
        }

        $employee = $this->resolveAuthorizedEmployee((int)$existing['employee_id']);
        $userId = (int)$_SESSION['auth_user']['id'];

        $amountRaw = str_replace([',', ' '], '', (string)($_POST['amount'] ?? ''));
        $effectiveFrom = SecurityHelper::sanitizeString($_POST['effective_from'] ?? '', 20);
        $effectiveTo = SecurityHelper::sanitizeString($_POST['effective_to'] ?? '', 20);
        $notes = trim((string)($_POST['notes'] ?? ''));
        $reason = SecurityHelper::sanitizeString($_POST['reason'] ?? '', 500);

        $errors = $this->validateAmountAndDates($amountRaw, $effectiveFrom, $effectiveTo !== '' ? $effectiveTo : null);
        if ($reason === '') {
            $errors[] = 'Alasan perubahan nominal wajib diisi untuk menjaga jejak audit.';
        }
        if (!empty($errors)) {
            $this->setFlash('error', implode(' ', $errors));
            $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
        }

        $amount = number_format((float)$amountRaw, 2, '.', '');

        try {
            $newId = $empSalaryModel->updateAmountVersioned($recordId, [
                'amount' => $amount,
                'effective_from' => $effectiveFrom,
                'effective_to' => $effectiveTo !== '' ? $effectiveTo : null,
                'notes' => $notes !== '' ? $notes : null,
                'reason' => $reason,
                'user_id' => $userId,
            ]);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
        }

        AuditHelper::log('EMP_SALARY_COMPONENT_VERSION_CREATED', 'employee_salary_components', $newId, [
            'previous_record_id' => $recordId,
            'component_code' => $existing['component_code'],
            'old_amount' => $existing['amount'],
            'old_effective_from' => $existing['effective_from'],
        ], [
            'employee_id' => (int)$employee['id'],
            'component_code' => $existing['component_code'],
            'new_amount' => $amount,
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo !== '' ? $effectiveTo : null,
            'reason' => $reason,
        ], $userId, (int)$employee['division_id']);

        $this->setFlash('success', 'Versi baru komponen "' . $existing['component_name'] . '" berhasil disimpan tanpa menimpa histori lama.');
        $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
    }

    public function deactivate(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $recordId = (int)($params['id'] ?? 0);
        $empSalaryModel = new EmployeeSalaryComponentModel();
        $existing = $empSalaryModel->findById($recordId);

        if (!$existing) {
            $this->abort(404, 'Catatan komponen gaji karyawan tidak ditemukan.');
        }

        $employee = $this->resolveAuthorizedEmployee((int)$existing['employee_id']);
        $userId = (int)$_SESSION['auth_user']['id'];

        $endDate = SecurityHelper::sanitizeString($_POST['effective_to'] ?? '', 20);
        if ($endDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $this->setFlash('error', 'Format tanggal akhir penonaktifan tidak valid.');
            $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
        }

        $reason = SecurityHelper::sanitizeString($_POST['reason'] ?? '', 500);

        try {
            $empSalaryModel->deactivate($recordId, $userId, $endDate !== '' ? $endDate : null, $reason);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
        }

        AuditHelper::log('EMP_SALARY_COMPONENT_DEACTIVATED', 'employee_salary_components', $recordId, [
            'amount' => $existing['amount'],
            'is_active' => 1,
        ], [
            'employee_id' => (int)$employee['id'],
            'component_code' => $existing['component_code'],
            'effective_to' => $endDate !== '' ? $endDate : date('Y-m-d'),
            'reason' => $reason,
            'is_active' => 0,
        ], $userId, (int)$employee['division_id']);

        $this->setFlash('success', 'Komponen "' . $existing['component_name'] . '" berhasil dinonaktifkan dan tercatat ke riwayat.');
        $this->redirect('/employees/' . (int)$employee['id'] . '/salary-components');
    }

    private function validateAmountAndDates(string $amountRaw, string $effectiveFrom, ?string $effectiveTo): array
    {
        $errors = [];
        if ($amountRaw === '' || !is_numeric($amountRaw) || (float)$amountRaw < 0) {
            $errors[] = 'Nominal komponen wajib berupa angka non-negatif (>= 0).';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom)) {
            $errors[] = 'Tanggal efektif mulai wajib valid (YYYY-MM-DD).';
        }
        if ($effectiveTo !== null) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveTo)) {
                $errors[] = 'Tanggal efektif berakhir wajib valid (YYYY-MM-DD).';
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $effectiveFrom) && $effectiveTo < $effectiveFrom) {
                $errors[] = 'Tanggal efektif berakhir tidak boleh lebih awal dari tanggal mulai.';
            }
        }
        return $errors;
    }

    private function resolveAuthorizedEmployee(int $employeeId): array
    {
        $employeeModel = new EmployeeModel();
        $employee = $employeeModel->findById($employeeId);
        if (!$employee) {
            $this->abort(404, 'Data karyawan tidak ditemukan.');
        }

        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        if ($scopedDivisionId !== null && (int)$employee['division_id'] !== (int)$scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_EMPLOYEE_SALARY_DENIED', 'employees', $employeeId, null, [
                'target_division_id' => (int)$employee['division_id'],
                'allowed_division_id' => (int)$scopedDivisionId,
            ]);
            $this->abort(403, 'Akses ditolak. Karyawan ini bukan bagian dari divisi Anda.');
        }

        return $employee;
    }

    private function ensurePhase4Migrated(): void
    {
        if (!PolicyModel::hasPhase4Schema()) {
            $this->setFlash('error', 'Database Phase 4 belum dimigrasi. Silakan impor database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
