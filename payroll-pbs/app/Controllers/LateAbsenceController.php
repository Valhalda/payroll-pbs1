<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\LateAbsenceModel;
use App\Models\OperationalHistoryModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use Throwable;

final class LateAbsenceController extends Controller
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

        $model = new LateAbsenceModel();
        $periodModel = new PayrollPeriodModel();
        $empModel = new EmployeeModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $this->render('late_absence/index', [
            'pageTitle' => 'Keterlambatan & Ketidakhadiran',
            'activeMenu' => 'late_absence',
            'lateRecords' => $model->listLateRecords($scopedDivisionId, $filters),
            'absenceRecords' => $model->listAbsenceRecords($scopedDivisionId, $filters),
            'openPeriods' => $periodModel->listOpenOptions($scopedDivisionId),
            'allPeriods' => $periodModel->listAllOptions($scopedDivisionId),
            'employees' => $empModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']),
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['late_records', 'absence_records'], 30),
            'lateIdemToken' => SecurityHelper::generateIdempotencyKey('late'),
            'absenceIdemToken' => SecurityHelper::generateIdempotencyKey('abs'),
            'useDataTables' => true,
        ]);
    }

    public function storeLate(array $params = []): void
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
            $this->redirect('/late-absence');
        }
        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'late_records', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $model = new LateAbsenceModel();
        try {
            $id = $model->createLateRecord([
                'payroll_period_id' => (int)($_POST['payroll_period_id'] ?? 0),
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'late_date' => trim((string)($_POST['late_date'] ?? '')),
                'shift_code' => trim((string)($_POST['shift_code'] ?? 'REGULER')),
                'late_minutes' => (int)($_POST['late_minutes'] ?? 0),
                'status' => trim((string)($_POST['status'] ?? 'DRAFT')),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('LATE_RECORD_CREATED', 'late_records', $id, null, $_POST, $userId, $empDivId);
            $this->setFlash('success', 'Catatan keterlambatan berhasil disimpan (tanpa menghitung potongan final di Phase 5).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    public function correctLate(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new LateAbsenceModel();
        $existing = $model->findLateById($id);
        if (!$existing) {
            $this->abort(404, 'Data keterlambatan tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'late_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        try {
            $res = $model->correctLateRecord(
                $id,
                (int)($_POST['late_minutes'] ?? 0),
                trim((string)($_POST['notes'] ?? '')),
                SecurityHelper::sanitizeString((string)($_POST['correction_reason'] ?? ''), 500),
                $userId
            );
            AuditHelper::log('LATE_RECORD_CORRECTED', 'late_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Koreksi data keterlambatan berhasil disimpan.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    public function transitionLate(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new LateAbsenceModel();
        $existing = $model->findLateById($id);
        if (!$existing) {
            $this->abort(404, 'Data keterlambatan tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'late_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $targetStatus = strtoupper(trim((string)($_POST['target_status'] ?? '')));
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = $model->transitionLateStatus($id, $targetStatus, $reason, $userId);
            AuditHelper::log('LATE_STATUS_' . $targetStatus, 'late_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Status keterlambatan diperbarui menjadi ' . $targetStatus . '.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    public function storeAbsence(array $params = []): void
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
            $this->redirect('/late-absence');
        }
        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'absence_records', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $model = new LateAbsenceModel();
        try {
            $id = $model->createAbsenceRecord([
                'payroll_period_id' => (int)($_POST['payroll_period_id'] ?? 0),
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'absence_date' => trim((string)($_POST['absence_date'] ?? '')),
                'absence_type' => trim((string)($_POST['absence_type'] ?? 'ALPHA')),
                'days_count' => (float)($_POST['days_count'] ?? 1.0),
                'status' => trim((string)($_POST['status'] ?? 'DRAFT')),
                'reason' => trim((string)($_POST['reason'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('ABSENCE_RECORD_CREATED', 'absence_records', $id, null, $_POST, $userId, $empDivId);
            $this->setFlash('success', 'Catatan ketidakhadiran berhasil disimpan (divalidasi anti-double-counting).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    public function correctAbsence(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new LateAbsenceModel();
        $existing = $model->findAbsenceById($id);
        if (!$existing) {
            $this->abort(404, 'Data ketidakhadiran tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'absence_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        try {
            $res = $model->correctAbsenceRecord(
                $id,
                trim((string)($_POST['absence_type'] ?? 'ALPHA')),
                (float)($_POST['days_count'] ?? 1.0),
                trim((string)($_POST['reason'] ?? '')),
                SecurityHelper::sanitizeString((string)($_POST['correction_reason'] ?? ''), 500),
                $userId
            );
            AuditHelper::log('ABSENCE_RECORD_CORRECTED', 'absence_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Koreksi data ketidakhadiran berhasil disimpan.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    public function transitionAbsence(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $id = (int)($params['id'] ?? 0);
        $model = new LateAbsenceModel();
        $existing = $model->findAbsenceById($id);
        if (!$existing) {
            $this->abort(404, 'Data ketidakhadiran tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'absence_records', $id);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $targetStatus = strtoupper(trim((string)($_POST['target_status'] ?? '')));
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = $model->transitionAbsenceStatus($id, $targetStatus, $reason, $userId);
            AuditHelper::log('ABSENCE_STATUS_' . $targetStatus, 'absence_records', $id, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Status ketidakhadiran diperbarui menjadi ' . $targetStatus . '.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/late-absence');
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
