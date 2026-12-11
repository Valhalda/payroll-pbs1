<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\PayrollBatchModel;
use App\Models\PolicyModel;
use App\Services\PayrollPaymentService;
use App\Services\TransferRecapExportService;
use Throwable;

final class PayrollPaymentController extends Controller
{
    public function index(array $params = []): void
    {
        $batchId = (int)($_GET['batch_id'] ?? 0);
        $this->renderPaymentWorkspace($batchId > 0 ? $batchId : null);
    }

    public function show(array $params = []): void
    {
        $batchId = (int)($params['batchId'] ?? 0);
        if ($batchId <= 0) {
            $this->redirect('/payroll-payments');
        }
        $this->renderPaymentWorkspace($batchId);
    }

    public function record(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['batchId'] ?? 0);
        $payrollId = (int)($_POST['payroll_id'] ?? 0);

        if ($batchId <= 0 || $payrollId <= 0) {
            $this->setFlash('error', 'Parameter batch atau baris gaji karyawan tidak valid.');
            $this->redirect('/payroll-payments');
        }

        try {
            $service = new PayrollPaymentService();
            $res = $service->recordPayrollPayment($batchId, $payrollId, $scopedDivisionId, $_POST, $userId);
            if (!empty($res['idempotent_hit'])) {
                $this->setFlash('warning', 'Permintaan duplikat terdeteksi — transaksi pembayaran sebelumnya dipertahankan.');
            } else {
                $this->setFlash(
                    'success',
                    'Transfer gaji tercatat (' . $res['payment_ref'] . '). Status batch: '
                    . ($res['batch_state']['batch_status'] ?? 'FINALIZED') . '.'
                );
            }
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-payments/' . $batchId);
    }

    public function bulkRecord(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['batchId'] ?? 0);
        if ($batchId <= 0) {
            $this->setFlash('error', 'Batch payroll tidak valid.');
            $this->redirect('/payroll-payments');
        }

        try {
            $service = new PayrollPaymentService();
            $res = $service->recordBatchBulkPayment($batchId, $scopedDivisionId, $_POST, $userId);
            $this->setFlash(
                'success',
                'Transfer massal berhasil dicatat untuk ' . $res['recorded_count']
                . ' karyawan. Status pembayaran batch: ' . ($res['batch_state']['payment_status'] ?? '') . '.'
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-payments/' . $batchId);
    }

    public function reverse(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $paymentId = (int)($params['paymentId'] ?? 0);
        $batchId = (int)($_POST['batch_id'] ?? 0);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $service = new PayrollPaymentService();
            $res = $service->reversePayrollPayment($paymentId, $scopedDivisionId, $reason, $userId);
            $this->setFlash(
                'warning',
                'Pembayaran berhasil direversal non-destruktif (Ref: ' . $res['reversal_ref']
                . '). Karyawan terkait dapat dibayarkan ulang dengan transaksi pengganti.'
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect($batchId > 0 ? ('/payroll-payments/' . $batchId) : '/payroll-payments');
    }

    public function exportExcel(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['batchId'] ?? 0);
        if ($batchId <= 0) {
            $this->setFlash('error', 'Batch payroll tidak valid untuk ekspor Excel.');
            $this->redirect('/payroll-payments');
        }

        try {
            $exportService = new TransferRecapExportService();
            $exportService->streamTransferRecapExcel($batchId, $scopedDivisionId);
            exit;
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/payroll-payments/' . $batchId);
        }
    }

    private function renderPaymentWorkspace(?int $selectedBatchId): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'division_id' => $scopedDivisionId === null ? (int)($_GET['division_id'] ?? 0) : $scopedDivisionId,
            'payment_status' => SecurityHelper::sanitizeString($_GET['payment_status'] ?? '', 20),
        ];

        $batchModel = new PayrollBatchModel();
        $divisionModel = new DivisionModel();
        $eligibleBatches = $batchModel->listEligibleBatchesForPayment($scopedDivisionId, $filters);

        if ($selectedBatchId === null && $eligibleBatches !== []) {
            $selectedBatchId = (int)$eligibleBatches[0]['id'];
        }

        $recap = null;
        $recapError = null;
        if ($selectedBatchId !== null && $selectedBatchId > 0) {
            try {
                $paymentService = new PayrollPaymentService();
                $recap = $paymentService->getTransferRecap($selectedBatchId, $scopedDivisionId);
            } catch (Throwable $e) {
                $recapError = $e->getMessage();
            }
        }

        $this->render('payroll_payments/index', [
            'pageTitle' => 'Pembayaran Gaji & Rekap Transfer Excel',
            'activeMenu' => 'payroll_payments',
            'eligibleBatches' => $eligibleBatches,
            'selectedBatchId' => $selectedBatchId,
            'recap' => $recap,
            'recapError' => $recapError,
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'useDataTables' => true,
        ]);
    }

    private function ensurePhase6Migrated(): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            $this->setFlash('error', 'Database Phase 6 belum dimigrasi.');
            $this->redirect('/dashboard');
        }
    }
}
