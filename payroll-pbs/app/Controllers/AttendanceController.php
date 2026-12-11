<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\AttendanceModel;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\OperationalHistoryModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use RuntimeException;
use Throwable;

final class AttendanceController extends Controller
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
            'employee_id' => (int)($_GET['employee_id'] ?? 0),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 20),
            'validation_status' => SecurityHelper::sanitizeString($_GET['validation_status'] ?? '', 20),
        ];

        $attModel = new AttendanceModel();
        $periodModel = new PayrollPeriodModel();
        $empModel = new EmployeeModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $dailyRecords = $attModel->listDailyRecords($scopedDivisionId, $filters);
        $periodRecaps = $attModel->listPeriodRecaps($scopedDivisionId, $filters);
        $openPeriods = $periodModel->listOpenOptions($scopedDivisionId);
        $allPeriods = $periodModel->listAllOptions($scopedDivisionId);
        $employees = $empModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']);

        $this->render('attendance/index', [
            'pageTitle' => 'Absensi Karyawan',
            'activeMenu' => 'attendance',
            'dailyRecords' => $dailyRecords,
            'periodRecaps' => $periodRecaps,
            'openPeriods' => $openPeriods,
            'allPeriods' => $allPeriods,
            'employees' => $employees,
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['attendance_records'], 30),
            'idempotencyToken' => SecurityHelper::generateIdempotencyKey('att'),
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
        $empModel = new EmployeeModel();
        $employee = $empModel->findById($employeeId);
        if (!$employee) {
            $this->setFlash('error', 'Karyawan tidak ditemukan.');
            $this->redirect('/attendance');
        }

        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'attendance_records', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi pada pencatatan absensi ditolak.');
        }

        $attModel = new AttendanceModel();
        try {
            $recId = $attModel->createRecord([
                'payroll_period_id' => (int)($_POST['payroll_period_id'] ?? 0),
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'work_date' => trim((string)($_POST['work_date'] ?? '')),
                'shift_code' => trim((string)($_POST['shift_code'] ?? 'REGULER')),
                'status' => trim((string)($_POST['status'] ?? 'HADIR')),
                'check_in_time' => trim((string)($_POST['check_in_time'] ?? '')),
                'check_out_time' => trim((string)($_POST['check_out_time'] ?? '')),
                'late_minutes' => (int)($_POST['late_minutes'] ?? 0),
                'is_unpaid_absence' => isset($_POST['is_unpaid_absence']) ? 1 : 0,
                'validation_status' => trim((string)($_POST['validation_status'] ?? 'DRAFT')),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('ATTENDANCE_CREATED', 'attendance_records', $recId, null, [
                'employee_id' => $employeeId,
                'work_date' => $_POST['work_date'] ?? '',
                'status' => $_POST['status'] ?? '',
            ], $userId, $empDivId);

            $this->setFlash('success', 'Absensi harian berhasil dicatat dan rekap periode telah disinkronkan.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/attendance');
    }

    public function correct(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $recId = (int)($params['id'] ?? 0);
        $attModel = new AttendanceModel();
        $existing = $attModel->findById($recId);
        if (!$existing) {
            $this->abort(404, 'Catatan absensi tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'attendance_records', $recId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $reason = SecurityHelper::sanitizeString((string)($_POST['correction_reason'] ?? ''), 500);
        try {
            $res = $attModel->correctRecord($recId, [
                'shift_code' => trim((string)($_POST['shift_code'] ?? $existing['shift_code'])),
                'status' => trim((string)($_POST['status'] ?? $existing['status'])),
                'check_in_time' => trim((string)($_POST['check_in_time'] ?? '')),
                'check_out_time' => trim((string)($_POST['check_out_time'] ?? '')),
                'late_minutes' => (int)($_POST['late_minutes'] ?? 0),
                'is_unpaid_absence' => isset($_POST['is_unpaid_absence']) ? 1 : 0,
                'notes' => trim((string)($_POST['notes'] ?? '')),
            ], $reason, $userId);

            AuditHelper::log('ATTENDANCE_CORRECTED', 'attendance_records', $recId, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Koreksi absensi berhasil disimpan beserta snapshot sebelum/sesudah.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/attendance');
    }

    public function transition(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $recId = (int)($params['id'] ?? 0);
        $attModel = new AttendanceModel();
        $existing = $attModel->findById($recId);
        if (!$existing) {
            $this->abort(404, 'Catatan absensi tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$existing['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'attendance_records', $recId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $targetStatus = strtoupper(trim((string)($_POST['target_status'] ?? '')));
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = $attModel->transitionStatus($recId, $targetStatus, $reason, $userId);
            AuditHelper::log('ATTENDANCE_STATUS_' . $targetStatus, 'attendance_records', $recId, $res['old'], $res['new'], $userId, (int)$existing['division_id']);
            $this->setFlash('success', 'Status absensi berhasil diperbarui menjadi ' . $targetStatus . '.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/attendance');
    }

    public function import(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $periodId = (int)($_POST['payroll_period_id'] ?? 0);
        if ($periodId <= 0) {
            $this->setFlash('error', 'Pilih periode kerja OPEN tujuan impor.');
            $this->redirect('/attendance');
        }

        if (!isset($_FILES['attendance_file']) || (int)($_FILES['attendance_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $this->setFlash('error', 'Unggah file CSV atau Excel (.xlsx) absensi yang valid.');
            $this->redirect('/attendance');
        }

        $tmpPath = (string)$_FILES['attendance_file']['tmp_name'];
        $origName = strtolower((string)($_FILES['attendance_file']['name'] ?? ''));
        $ext = pathinfo($origName, PATHINFO_EXTENSION);

        try {
            $parsedRows = $this->parseImportFile($tmpPath, $ext);
            $attModel = new AttendanceModel();
            $summary = $attModel->importBatchRows($periodId, $role === 'DIREKTUR' ? null : $scopedDivisionId, $parsedRows, $userId);

            AuditHelper::log('ATTENDANCE_BATCH_IMPORTED', 'attendance_records', $periodId, null, $summary, $userId, $scopedDivisionId);
            $this->setFlash('success', "Impor selesai: {$summary['inserted']} catatan absensi untuk {$summary['employees']} karyawan berhasil disimpan & disinkronkan.");
        } catch (Throwable $e) {
            $this->setFlash('error', 'Impor dibatalkan (rollback): ' . $e->getMessage());
        }

        $this->redirect('/attendance');
    }

    public function downloadTemplate(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="template_absensi_pbs.csv"');

        $out = fopen('php://output', 'wb');
        if ($out !== false) {
            fputcsv($out, ['nik', 'work_date', 'shift_code', 'status', 'check_in_time', 'check_out_time', 'late_minutes', 'is_unpaid_absence', 'notes']);
            fputcsv($out, ['PBS-INT-001', date('Y-m-d'), 'REGULER', 'HADIR', '08:05', '17:00', '5', '0', 'Contoh hadir terlambat 5 menit']);
            fputcsv($out, ['PBS-INT-002', date('Y-m-d'), 'REGULER', 'SAKIT', '', '', '0', '0', 'Surat dokter terlampir (tidak otomatis dipotong)']);
            fputcsv($out, ['PBS-INT-003', date('Y-m-d'), 'REGULER', 'TIDAK_HADIR', '', '', '0', '1', 'Tanpa keterangan']);
            fclose($out);
        }
        exit;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function parseImportFile(string $tmpPath, string $ext): array
    {
        $rawTable = [];
        if ($ext === 'csv') {
            $fp = fopen($tmpPath, 'rb');
            if ($fp === false) {
                throw new RuntimeException('Gagal membaca file CSV.');
            }
            while (($row = fgetcsv($fp)) !== false) {
                $rawTable[] = $row;
            }
            fclose($fp);
        } elseif (in_array($ext, ['xlsx', 'xls'], true)) {
            if (!class_exists('\PhpOffice\PhpSpreadsheet\IOFactory')) {
                throw new RuntimeException('Library PhpSpreadsheet belum terpasang pada vendor/. Jalankan composer install atau gunakan format CSV (.csv).');
            }
            $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpPath);
            $rawTable = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        } else {
            throw new RuntimeException('Format file impor harus .csv, .xlsx, atau .xls.');
        }

        if (count($rawTable) < 2) {
            throw new RuntimeException('File impor minimal harus berisi header dan 1 baris data.');
        }

        $header = array_map(static fn($h): string => strtolower(trim((string)$h)), $rawTable[0]);
        $colIdx = array_flip($header);
        foreach (['nik', 'work_date', 'status'] as $req) {
            if (!isset($colIdx[$req])) {
                throw new RuntimeException("Kolom wajib '{$req}' tidak ditemukan pada header file impor.");
            }
        }

        $rows = [];
        for ($i = 1, $total = count($rawTable); $i < $total; $i++) {
            $line = $rawTable[$i];
            $nikVal = trim((string)($line[$colIdx['nik']] ?? ''));
            $dateVal = trim((string)($line[$colIdx['work_date']] ?? ''));
            if ($nikVal === '' && $dateVal === '') {
                continue;
            }
            $rows[] = [
                'nik' => $nikVal,
                'work_date' => $dateVal,
                'shift_code' => trim((string)($line[$colIdx['shift_code'] ?? -1] ?? 'REGULER')),
                'status' => strtoupper(trim((string)($line[$colIdx['status']] ?? 'HADIR'))),
                'check_in_time' => trim((string)($line[$colIdx['check_in_time'] ?? -1] ?? '')),
                'check_out_time' => trim((string)($line[$colIdx['check_out_time'] ?? -1] ?? '')),
                'late_minutes' => (int)($line[$colIdx['late_minutes'] ?? -1] ?? 0),
                'is_unpaid_absence' => (int)($line[$colIdx['is_unpaid_absence'] ?? -1] ?? 0),
                'notes' => trim((string)($line[$colIdx['notes'] ?? -1] ?? '')),
                'validation_status' => 'SUBMITTED',
            ];
        }

        return $rows;
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
