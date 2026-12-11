<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Helpers\UploadHelper;
use App\Models\BankAccountModel;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\OperationalHistoryModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use App\Models\SpdModel;
use Throwable;

final class SpdController extends Controller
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
            'spd_category' => SecurityHelper::sanitizeString($_GET['spd_category'] ?? '', 20),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 30),
        ];

        $model = new SpdModel();
        $periodModel = new PayrollPeriodModel();
        $empModel = new EmployeeModel();
        $divisionModel = new DivisionModel();
        $historyModel = new OperationalHistoryModel();

        $this->render('spd/index', [
            'pageTitle' => 'SPD (Surat Perjalanan Dinas)',
            'activeMenu' => 'spd',
            'spdList' => $model->listWithFilters($scopedDivisionId, $filters),
            'openPeriods' => $periodModel->listOpenOptions($scopedDivisionId),
            'allPeriods' => $periodModel->listAllOptions($scopedDivisionId),
            'employees' => $empModel->listWithFilters($scopedDivisionId, ['employment_status' => 'ACTIVE']),
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'histories' => $historyModel->listRecent($scopedDivisionId, ['spd_transactions', 'payment_transactions'], 30),
            'idempotencyToken' => SecurityHelper::generateIdempotencyKey('spd'),
            'useDataTables' => true,
        ]);
    }

    public function show(array $params = []): void
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $spdId = (int)($params['id'] ?? 0);
        $model = new SpdModel();
        $spd = $model->findById($spdId);
        if (!$spd) {
            $this->abort(404, 'Transaksi SPD tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$spd['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'spd_transactions', $spdId);
            $this->abort(403, 'Akses lintas divisi terhadap detail SPD ditolak.');
        }

        $bankModel = new BankAccountModel();
        $activeBanks = array_values(array_filter(
            $bankModel->listByEmployee((int)$spd['employee_id']),
            static fn(array $b): bool => (int)$b['is_active'] === 1
        ));

        $historyModel = new OperationalHistoryModel();

        $this->render('spd/show', [
            'pageTitle' => 'Detail SPD ' . $spd['spd_number'],
            'activeMenu' => 'spd',
            'spd' => $spd,
            'payments' => $model->listPaymentsForSpd($spdId),
            'activeBanks' => $activeBanks,
            'histories' => $historyModel->listByEntity('spd_transactions', $spdId, 50),
            'actionIdemToken' => SecurityHelper::generateIdempotencyKey('spd_act'),
            'isDirektur' => $role === 'DIREKTUR',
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
            $this->redirect('/spd');
        }
        $empDivId = (int)$employee['division_id'];
        if ($role !== 'DIREKTUR' && $empDivId !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'spd_transactions', null, null, ['employee_id' => $employeeId]);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $uploadedReceipt = null;
        if (isset($_FILES['receipt_file'])) {
            $upload = UploadHelper::uploadSpdReceipt($_FILES['receipt_file']);
            if ($upload['error'] !== null) {
                $this->setFlash('error', $upload['error']);
                $this->redirect('/spd');
            }
            $uploadedReceipt = $upload['filename'];
        }

        $model = new SpdModel();
        try {
            $spdId = $model->createSpd([
                'payroll_period_id' => (int)($_POST['payroll_period_id'] ?? 0),
                'employee_id' => $employeeId,
                'division_id' => $empDivId,
                'spd_category' => trim((string)($_POST['spd_category'] ?? 'REIMBURSE')),
                'departure_date' => trim((string)($_POST['departure_date'] ?? '')),
                'return_date' => trim((string)($_POST['return_date'] ?? '')),
                'destination' => trim((string)($_POST['destination'] ?? '')),
                'purpose' => trim((string)($_POST['purpose'] ?? '')),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'amount' => (float)($_POST['amount'] ?? 0),
                'payment_channel' => trim((string)($_POST['payment_channel'] ?? 'SEPARATE')),
                'receipt_path' => $uploadedReceipt,
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);

            AuditHelper::log('SPD_CREATED', 'spd_transactions', $spdId, null, [
                'employee_id' => $employeeId,
                'spd_category' => $_POST['spd_category'] ?? '',
                'amount' => $_POST['amount'] ?? 0,
            ], $userId, $empDivId);

            $this->setFlash('success', 'Pengajuan SPD berhasil dibuat dengan status DRAFT.');
            $this->redirect('/spd/' . $spdId);
        } catch (Throwable $e) {
            UploadHelper::deleteSpdReceiptIfExists($uploadedReceipt);
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/spd');
        }
    }

    public function approve(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $note = SecurityHelper::sanitizeString((string)($_POST['note'] ?? ''), 500);

        try {
            $res = (new SpdModel())->approveSpd((int)$spd['id'], $note, $userId);
            AuditHelper::log('SPD_APPROVED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Pengajuan SPD berhasil disetujui (APPROVED).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function reject(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = (new SpdModel())->rejectSpd((int)$spd['id'], $reason, $userId);
            AuditHelper::log('SPD_REJECTED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Pengajuan SPD berhasil ditolak (REJECTED).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function cancel(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $res = (new SpdModel())->cancelSpd((int)$spd['id'], $reason, $userId);
            AuditHelper::log('SPD_CANCELLED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Transaksi SPD berhasil dibatalkan secara non-destruktif (CANCELLED).');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function disburseAdvance(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        try {
            $res = (new SpdModel())->disburseAdvance((int)$spd['id'], [
                'manual_verified_flag' => isset($_POST['manual_verified_flag']),
                'payment_date' => trim((string)($_POST['payment_date'] ?? date('Y-m-d H:i:s'))),
                'payment_ref' => trim((string)($_POST['payment_ref'] ?? '')),
                'bank_account_id' => (int)($_POST['bank_account_id'] ?? 0),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);
            AuditHelper::log('SPD_ADVANCE_DISBURSED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Pencairan uang muka SPD berhasil dicatat terpisah dan LPJ siap diinput.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function settle(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        $uploadedReceipt = null;
        if (isset($_FILES['receipt_file'])) {
            $upload = UploadHelper::uploadSpdReceipt($_FILES['receipt_file']);
            if ($upload['error'] !== null) {
                $this->setFlash('error', $upload['error']);
                $this->redirect('/spd/' . (int)$spd['id']);
            }
            $uploadedReceipt = $upload['filename'];
        }

        try {
            $res = (new SpdModel())->submitSettlement((int)$spd['id'], [
                'realized_amount' => (float)($_POST['realized_amount'] ?? -1),
                'settlement_channel' => trim((string)($_POST['settlement_channel'] ?? 'PAYROLL')),
                'cutoff_action' => trim((string)($_POST['cutoff_action'] ?? 'DEDUCT_FULL_IN_PAYROLL')),
                'settlement_date' => trim((string)($_POST['settlement_date'] ?? date('Y-m-d'))),
                'decision_note' => trim((string)($_POST['decision_note'] ?? '')),
                'receipt_path' => $uploadedReceipt,
            ], $userId);
            AuditHelper::log('SPD_SETTLEMENT_RECORDED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Pertanggungjawaban (LPJ) Uang Muka SPD berhasil disimpan.');
        } catch (Throwable $e) {
            UploadHelper::deleteSpdReceiptIfExists($uploadedReceipt);
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function recordSeparatePayment(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        try {
            $res = (new SpdModel())->recordSeparateSettlementOrPayment((int)$spd['id'], [
                'manual_verified_flag' => isset($_POST['manual_verified_flag']),
                'payment_date' => trim((string)($_POST['payment_date'] ?? date('Y-m-d H:i:s'))),
                'payment_ref' => trim((string)($_POST['payment_ref'] ?? '')),
                'bank_account_id' => (int)($_POST['bank_account_id'] ?? 0),
                'notes' => trim((string)($_POST['notes'] ?? '')),
                'idempotency_key' => trim((string)($_POST['idempotency_key'] ?? '')),
            ], $userId);
            AuditHelper::log('SPD_SEPARATE_PAYMENT_RECORDED', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Pembayaran / pengembalian terpisah SPD berhasil dicatat dan tidak akan digabungkan ke gaji.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function queuePayroll(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];

        try {
            $res = (new SpdModel())->queuePayrollReimburse((int)$spd['id'], $userId);
            AuditHelper::log('SPD_QUEUED_FOR_PAYROLL', 'spd_transactions', (int)$spd['id'], $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'SPD Reimburse telah ditandai siap diikutsertakan oleh modul Payroll Phase 6.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function reversePayment(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $userId = (int)$_SESSION['auth_user']['id'];
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reversal_reason'] ?? ''), 500);

        try {
            $res = (new SpdModel())->reversePayment($paymentId, (int)$spd['id'], $reason, $userId);
            AuditHelper::log('SPD_PAYMENT_REVERSED', 'payment_transactions', $paymentId, $res['old'], $res['new'], $userId, (int)$spd['division_id']);
            $this->setFlash('success', 'Catatan pembayaran SPD berhasil di-reverse secara non-destruktif.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }
        $this->redirect('/spd/' . (int)$spd['id']);
    }

    public function viewReceipt(array $params = []): void
    {
        $spd = $this->loadAuthorizedSpd((int)($params['id'] ?? 0));
        $kind = (string)($params['kind'] ?? 'spd');
        $rawPath = $kind === 'settlement' ? ($spd['settlement_receipt_path'] ?? null) : ($spd['receipt_path'] ?? null);

        $resolved = UploadHelper::resolveSafeSpdReceiptPath($rawPath);
        if (!$resolved) {
            $this->abort(404, 'Berkas bukti/nota SPD tidak ditemukan.');
        }

        header('Content-Type: ' . $resolved['mime']);
        header('Content-Disposition: inline; filename="' . $resolved['filename'] . '"');
        header('Content-Length: ' . filesize($resolved['path']));
        header('X-Content-Type-Options: nosniff');
        readfile($resolved['path']);
        exit;
    }

    private function loadAuthorizedSpd(int $spdId): array
    {
        $this->ensurePhase5Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $spd = (new SpdModel())->findById($spdId);
        if (!$spd) {
            $this->abort(404, 'Data SPD tidak ditemukan.');
        }
        if ($role !== 'DIREKTUR' && (int)$spd['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'spd_transactions', $spdId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }
        return $spd;
    }

    private function ensurePhase5Migrated(): void
    {
        if (!PolicyModel::hasPhase5Schema()) {
            $this->setFlash('error', 'Database Phase 5 belum dimigrasi. Silakan impor database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
