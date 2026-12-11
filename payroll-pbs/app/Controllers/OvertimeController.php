<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\OperationalHistoryModel;
use App\Models\OvertimeModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use Throwable;

final class OvertimeController extends Controller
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
            'payroll_period_id' => (int)($_GET['payroll_period_id'] ?? 0),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 20),
        ];

        $model = new OvertimeModel();
        $periodModel = new PayrollPeriodModel();
        $empModel = new EmployeeModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $this->render('overtime/index', [
            'pageTitle' => 'Lembur Karyawan',
            'activeMenu' => 'overtime',
            'overtimeRecords' => $model->listWithFilters($scopedDivisionId, $filters),
            'openPeriods' => $periodModel->listOpenOptions($scopedDivisionId),
            'allPeriods' => $periodModel->listAllOptions($scopedDivisionId),
            'employees' => $empModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']),
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['overtime_records'], 30),
            'idempotencyToken' => SecurityHelper::generateIdempotencyKey('ot'),
            'useDataTables' => true,
        ]);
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
            $this->redirect('/overtime');
        }
        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'overtime_records', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $model = new OvertimeModel();
        try {
            $id = $model->createRecord([
                'payroll_period_id' => (int)($_POST['payroll_period_id'] ?? 0),
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'overtime_date' => trim((string)($_POST['overtime_date'] ?? '')),
                'start_time' => trim((string)($_POST['start_time'] ?? '')),
                'end_time' => trim((string)($_POST['end_time'] ?? '')),
                'is_overnight' => isset($_POST['is_overnight']) ? 1 : 0,
                'status' => trim((string)($_POST['status'] ?? 'DRAFT')),
                'description' => trim((string)($_POST['description'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('OVERTIME_CREATED', 'overtime_records', $id, null, $_POST, $userId, $empDivId);
            $this->setFlash('success', 'Catatan lembur berhasil disimpan dengan validasi rentang waktu anti-overlap.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/overtime');
    }

    public function correct(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new OvertimeModel();
        $existing = $model->findById($id);
        if (!$existing) {
            $this->abort(404, 'Data lembur tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'overtime_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $reason = SecurityHelper::sanitizeString((string)($_POST['correction_reason'] ?? ''), 500);
        try {
            $res = $model->correctRecord($id, [
                'start_time' => trim((string)($_POST['start_time'] ?? '')),
                'end_time' => trim((string)($_POST['end_time'] ?? '')),
                'is_overnight' => isset($_POST['is_overnight']) ? 1 : 0,
                'description' => trim((string)($_POST['description'] ?? '')),
            ], $reason, $userId);

            AuditHelper::log('OVERTIME_CORRECTED', 'overtime_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Koreksi catatan lembur berhasil disimpan.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/overtime');
    }

    public function transition(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new OvertimeModel();
        $existing = $model->findById($id);
        if (!$existing) {
            $this->abort(404, 'Data lembur tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'overtime_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $targetStatus = strtoupper(trim((string)($_POST['target_status'] ?? '')));
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = $model->transitionStatus($id, $targetStatus, $reason, $userId);
            AuditHelper::log('OVERTIME_STATUS_' . $targetStatus, 'overtime_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Status lembur berhasil diperbarui menjadi ' . $targetStatus . '.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/overtime');
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
