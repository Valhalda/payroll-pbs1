<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryComponentModel;
use App\Models\PolicyModel;
use App\Services\SalarySimulationService;

final class PayrollSimulationController extends Controller
{
    public function index(array $params = []): void
    {
        if (!PolicyModel::hasPhase4Schema()) {
            $this->setFlash('error', 'Database Phase 4 belum dimigrasi. Silakan impor database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $employeeModel = new EmployeeModel();
        $employees = $employeeModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']);

        $selectedEmployeeId = (int)($_POST['employee_id'] ?? $_GET['employee_id'] ?? 0);
        if ($selectedEmployeeId <= 0 && !empty($employees)) {
            $selectedEmployeeId = (int)$employees[0]['id'];
        }

        $selectedEmployee = null;
        $activeComponents = [];
        $policy = null;
        $latestPeriod = null;
        $simulationResult = null;

        $simInput = [
            'working_days' => max(1, (int)($_POST['working_days'] ?? 26)),
            'work_hours_per_day' => max(0.5, (float)($_POST['work_hours_per_day'] ?? 8.0)),
            'work_minutes_source' => (string)($_POST['work_minutes_source'] ?? 'DYNAMIC_PERIOD'),
            'manual_total_work_minutes' => max(0, (int)($_POST['manual_total_work_minutes'] ?? 0)),
            'late_minutes' => max(0, (int)($_POST['late_minutes'] ?? 0)),
            'absent_days' => max(0.0, (float)($_POST['absent_days'] ?? 0)),
            'overtime_hours' => max(0.0, (float)($_POST['overtime_hours'] ?? 0)),
            'incentive_amount' => max(0.0, (float)str_replace([',', ' '], '', (string)($_POST['incentive_amount'] ?? '0'))),
            'spd_payroll_reimburse' => max(0.0, (float)str_replace([',', ' '], '', (string)($_POST['spd_payroll_reimburse'] ?? '0'))),
            'spd_separate_reimburse' => max(0.0, (float)str_replace([',', ' '], '', (string)($_POST['spd_separate_reimburse'] ?? '0'))),
            'spd_gantungan_deduction' => max(0.0, (float)str_replace([',', ' '], '', (string)($_POST['spd_gantungan_deduction'] ?? '0'))),
            'manual_pph21_override' => max(0.0, (float)str_replace([',', ' '], '', (string)($_POST['manual_pph21_override'] ?? '0'))),
        ];

        if ($selectedEmployeeId > 0) {
            $selectedEmployee = $employeeModel->findById($selectedEmployeeId);
            if (!$selectedEmployee) {
                $this->abort(404, 'Karyawan tidak ditemukan.');
            }
            if ($scopedDivisionId !== null && (int)$selectedEmployee['division_id'] !== $scopedDivisionId) {
                AuditHelper::log('CROSS_DIVISION_SIMULATION_DENIED', 'employees', $selectedEmployeeId, null, [
                    'target_division_id' => (int)$selectedEmployee['division_id'],
                    'allowed_division_id' => $scopedDivisionId,
                ]);
                $this->abort(403, 'Akses ditolak. Anda tidak dapat mensimulasikan gaji karyawan divisi lain.');
            }

            $empSalModel = new EmployeeSalaryComponentModel();
            $policyModel = new PolicyModel();

            $activeComponents = $empSalModel->getActiveComponentsForEmployee($selectedEmployeeId, date('Y-m-d'));
            $policy = $policyModel->getActivePolicy((int)$selectedEmployee['division_id']);
            $latestPeriod = $policyModel->getLatestPeriodForDivision((int)$selectedEmployee['division_id']);

            // Isi default hari/jam kerja dari periode dinamis bila user belum mengirimkan POST
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
                if ($latestPeriod) {
                    $simInput['working_days'] = (int)$latestPeriod['working_days'];
                    $simInput['work_hours_per_day'] = (float)$latestPeriod['work_hours_per_day'];
                } elseif ($policy) {
                    $simInput['work_hours_per_day'] = (float)$policy['default_work_hours_per_day'];
                }
            }

            if ($policy) {
                $service = new SalarySimulationService();
                $simulationResult = $service->simulate($selectedEmployee, $activeComponents, $policy, $simInput);
            }
        }

        $this->render('simulation/index', [
            'pageTitle' => 'Simulasi Perhitungan Komponen Gaji',
            'activeMenu' => 'payroll_simulation',
            'employees' => $employees,
            'selectedEmployee' => $selectedEmployee,
            'activeComponents' => $activeComponents,
            'policy' => $policy,
            'latestPeriod' => $latestPeriod,
            'simInput' => $simInput,
            'simulationResult' => $simulationResult,
        ]);
    }
}
