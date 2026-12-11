<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\OperationalHistoryModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use Throwable;

final class PayrollPeriodController extends Controller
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
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 20),
            'year' => (int)($_GET['year'] ?? 0),
        ];

        $periodModel = new PayrollPeriodModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $periods = $periodModel->listWithFilters($scopedDivisionId, $filters);
        $readinessMap = [];
        foreach ($periods as $p) {
            if ((string)$p['status'] === 'OPEN') {
                $readinessMap[(int)$p['id']] = $periodModel->evaluateClosureReadiness((int)$p['id']);
            }
        }

        $this->render('periods/index', [
            'pageTitle' => 'Periode Kerja Payroll',
            'activeMenu' => 'periods',
            'periods' => $periods,
            'readinessMap' => $readinessMap,
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['payroll_periods'], 30),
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

        $divisionId = $role === 'DIREKTUR' ? (int)($_POST['division_id'] ?? 0) : (int)$scopedDivisionId;
        if ($divisionId <= 0 || ($scopedDivisionId !== null && $divisionId !== $scopedDivisionId)) {
            $this->abort(403, 'Scope divisi periode kerja tidak valid.');
        }

        $year = (int)($_POST['period_year'] ?? 0);
        $month = (int)($_POST['period_month'] ?? 0);
        $startDate = trim((string)($_POST['start_date'] ?? ''));
        $endDate = trim((string)($_POST['end_date'] ?? ''));
        $workingDays = (int)($_POST['working_days'] ?? 0);
        $cutoffDate = trim((string)($_POST['cutoff_date'] ?? ''));
        $notes = SecurityHelper::sanitizeString((string)($_POST['notes'] ?? ''), 500);

        $errors = $this->validatePeriodInput($year, $month, $startDate, $endDate, $workingDays, $cutoffDate);
        if ($errors !== []) {
            $this->setFlash('error', implode(' ', $errors));
            $this->redirect('/payroll-periods');
        }

        $model = new PayrollPeriodModel();
        try {
            $periodId = $model->create([
                'division_id' => $divisionId,
                'period_year' => $year,
                'period_month' => $month,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'working_days' => $workingDays,
                'cutoff_date' => $cutoffDate !== '' ? $cutoffDate : null,
                'notes' => $notes !== '' ? $notes : null,
            ], $userId);

            AuditHelper::log('PAYROLL_PERIOD_CREATED', 'payroll_periods', $periodId, null, [
                'division_id' => $divisionId,
                'period_year' => $year,
                'period_month' => $month,
                'working_days' => $workingDays,
            ], $userId, $divisionId);

            $this->setFlash('success', 'Periode kerja baru berhasil dibuat dengan status OPEN.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-periods');
    }

    public function update(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $periodId = (int)($params['id'] ?? 0);
        $model = new PayrollPeriodModel();
        $existing = $model->findById($periodId);
        if (!$existing) {
            $this->abort(404, 'Periode kerja tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'payroll_periods', $periodId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $startDate = trim((string)($_POST['start_date'] ?? ''));
        $endDate = trim((string)($_POST['end_date'] ?? ''));
        $workingDays = (int)($_POST['working_days'] ?? 0);
        $cutoffDate = trim((string)($_POST['cutoff_date'] ?? ''));
        $notes = SecurityHelper::sanitizeString((string)($_POST['notes'] ?? ''), 500);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        $errors = $this->validatePeriodInput((int)$existing['period_year'], (int)$existing['period_month'], $startDate, $endDate, $workingDays, $cutoffDate);
        if ($reason === '') {
            $errors[] = 'Alasan pembaruan periode kerja wajib diisi.';
        }
        if ($errors !== []) {
            $this->setFlash('error', implode(' ', $errors));
            $this->redirect('/payroll-periods');
        }

        try {
            $res = $model->updateOpenPeriod($periodId, [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'working_days' => $workingDays,
                'cutoff_date' => $cutoffDate !== '' ? $cutoffDate : null,
                'notes' => $notes !== '' ? $notes : null,
            ], $reason, $userId);

            AuditHelper::log('PAYROLL_PERIOD_UPDATED', 'payroll_periods', $periodId, $res['old'], [
                'reason' => $reason,
                'working_days' => $workingDays,
                'start_date' => $startDate,
                'end_date' => $endDate,
            ], $userId, (int)$existing['division_id']);

            $this->setFlash('success', 'Periode kerja OPEN berhasil diperbarui dan dicatat pada riwayat.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-periods');
    }

    public function close(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $periodId = (int)($params['id'] ?? 0);
        $model = new PayrollPeriodModel();
        $existing = $model->findById($periodId);
        if (!$existing) {
            $this->abort(404, 'Periode kerja tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'payroll_periods', $periodId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);
        try {
            $res = $model->closePeriod($periodId, $reason, $userId);
            AuditHelper::log('PAYROLL_PERIOD_CLOSED', 'payroll_periods', $periodId, $res['old'], [
                'status' => 'CLOSED',
                'reason' => $reason,
            ], $userId, (int)$existing['division_id']);

            $this->setFlash('success', 'Periode kerja berhasil ditutup (CLOSED) dan seluruh catatan operasional periode ini dikunci.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-periods');
    }

    public function reopen(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        if ((string)$authUser['role'] !== 'DIREKTUR') {
            $this->abort(403, 'Hanya Direktur yang berwenang membuka kembali periode kerja CLOSED.');
        }

        $periodId = (int)($params['id'] ?? 0);
        $model = new PayrollPeriodModel();
        $existing = $model->findById($periodId);
        if (!$existing) {
            $this->abort(404, 'Periode kerja tidak ditemukan.');
        }

        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);
        try {
            $res = $model->reopenPeriod($periodId, $reason, (int)$authUser['id']);
            AuditHelper::log('PAYROLL_PERIOD_REOPENED', 'payroll_periods', $periodId, $res['old'], [
                'status' => 'OPEN',
                'reason' => $reason,
            ], (int)$authUser['id'], (int)$existing['division_id']);

            $this->setFlash('success', 'Periode kerja berhasil dibuka kembali (OPEN).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-periods');
    }

    private function validatePeriodInput(int $year, int $month, string $startDate, string $endDate, int $workingDays, string $cutoffDate): array
    {
        $errors = [];
        if ($year < 2020 || $year > 2100) {
            $errors[] = 'Tahun periode harus antara 2020 hingga 2100.';
        }
        if ($month < 1 || $month > 12) {
            $errors[] = 'Bulan periode harus antara 1 hingga 12.';
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
            $errors[] = 'Tanggal mulai dan tanggal akhir harus berformat YYYY-MM-DD.';
        } elseif ($endDate < $startDate) {
            $errors[] = 'Tanggal akhir periode tidak boleh lebih awal dari tanggal mulai.';
        }
        if ($workingDays < 1 || $workingDays > 31) {
            $errors[] = 'Jumlah hari kerja periode harus antara 1 hingga 31 hari.';
        }
        if ($cutoffDate !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cutoffDate)) {
            $errors[] = 'Format tanggal cut-off harus YYYY-MM-DD.';
        }
        return $errors;
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
