<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\PayrollBatchModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use App\Services\PayrollApprovalService;
use App\Services\PayrollBatchService;
use App\Services\PayrollSnapshotService;
use Throwable;

final class PayrollBatchController extends Controller
{
    public function index(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'division_id' => $scopedDivisionId === null ? (int)($_GET['division_id'] ?? 0) : $scopedDivisionId,
            'payroll_period_id' => (int)($_GET['payroll_period_id'] ?? 0),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? '', 30),
        ];

        $batchModel = new PayrollBatchModel();
        $periodModel = new PayrollPeriodModel();
        $divisionModel = new DivisionModel();

        $batches = $batchModel->listBatches($scopedDivisionId, $filters);
        $allPeriods = $periodModel->listAllOptions($scopedDivisionId);

        // Hanya periode yang belum memiliki batch pada divisinya yang ditawarkan untuk Create DRAFT
        $existingBatchPeriodKeys = [];
        foreach ($batchModel->listBatches($scopedDivisionId, []) as $existing) {
            $existingBatchPeriodKeys[(int)$existing['payroll_period_id'] . ':' . (int)$existing['division_id']] = true;
        }
        $eligibleCreatePeriods = [];
        foreach ($allPeriods as $p) {
            $key = (int)$p['id'] . ':' . (int)$p['division_id'];
            if (!isset($existingBatchPeriodKeys[$key])) {
                $eligibleCreatePeriods[] = $p;
            }
        }

        $this->render('payroll_batches/index', [
            'pageTitle' => 'Pemrosesan & Persetujuan Payroll',
            'activeMenu' => 'payroll_batches',
            'batches' => $batches,
            'periods' => $allPeriods,
            'eligibleCreatePeriods' => $eligibleCreatePeriods,
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'useDataTables' => true,
        ]);
    }

    public function store(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $periodId = (int)($_POST['payroll_period_id'] ?? 0);
        $note = SecurityHelper::sanitizeString((string)($_POST['note'] ?? ''), 500);

        if ($periodId <= 0) {
            $this->setFlash('error', 'Pilih periode kerja terlebih dahulu untuk membuat batch payroll DRAFT.');
            $this->redirect('/payroll-batches');
        }

        try {
            $service = new PayrollBatchService();
            $batchId = $service->createDraftBatch($periodId, $scopedDivisionId, $userId, $note);
            $this->setFlash('success', 'Batch payroll DRAFT berhasil dibuat dan dihitung untuk seluruh karyawan eligible.');
            $this->redirect('/payroll-batches/' . $batchId);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/payroll-batches');
        }
    }

    public function show(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['id'] ?? 0);
        $batchModel = new PayrollBatchModel();
        $batch = $batchModel->findById($batchId);

        if (!$batch) {
            $this->abort(404, 'Batch payroll tidak ditemukan.');
        }
        if ($scopedDivisionId !== null && (int)$batch['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'payroll_batches', $batchId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $currentRev = (int)$batch['current_revision_no'];
        $selectedRev = isset($_GET['rev']) && (int)$_GET['rev'] > 0 ? (int)$_GET['rev'] : $currentRev;

        $revisions = $batchModel->listRevisionsForBatch($batchId);
        $validRevs = array_map(static fn(array $r): int => (int)$r['revision_no'], $revisions);
        if ($validRevs !== [] && !in_array($selectedRev, $validRevs, true)) {
            $selectedRev = $currentRev;
        }

        $payrolls = $batchModel->listPayrollsForBatch($batchId, $selectedRev);
        $histories = $batchModel->listStatusHistories($batchId);
        $loanReservations = $batchModel->listLoanReservationsForBatch($batchId, $selectedRev);
        $payments = $batchModel->listPaymentsForBatch($batchId);

        $approvalService = new PayrollApprovalService();
        $finalizeReadiness = $approvalService->evaluateFinalizeReadiness($batch);

        $policySnapshot = json_decode((string)($batch['policy_snapshot'] ?? '{}'), true);
        if (!is_array($policySnapshot)) {
            $policySnapshot = [];
        }

        $finalSnapshotMeta = null;
        $finalSnapshotError = null;
        if (in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true)) {
            try {
                $snapService = new PayrollSnapshotService();
                $verified = $snapService->getVerifiedFinalBatchSnapshot($batchId, $currentRev);
                $finalSnapshotMeta = [
                    'snapshot_id' => $verified['record']['id'] ?? null,
                    'verified_hash' => $verified['verified_hash'],
                    'created_at' => $verified['record']['created_at'] ?? null,
                ];
            } catch (Throwable $e) {
                $finalSnapshotError = $e->getMessage();
            }
        }

        $hasCompletedTransfer = false;
        foreach ($payments as $pay) {
            if ((string)$pay['payment_type'] === 'PAYROLL_TRANSFER' && (string)$pay['status'] === 'COMPLETED') {
                $hasCompletedTransfer = true;
                break;
            }
        }

        $this->render('payroll_batches/show', [
            'pageTitle' => 'Detail Batch Payroll ' . $batch['batch_code'],
            'activeMenu' => 'payroll_batches',
            'batch' => $batch,
            'policySnapshot' => $policySnapshot,
            'payrolls' => $payrolls,
            'revisions' => $revisions,
            'selectedRev' => $selectedRev,
            'histories' => $histories,
            'loanReservations' => $loanReservations,
            'payments' => $payments,
            'finalizeReadiness' => $finalizeReadiness,
            'finalSnapshotMeta' => $finalSnapshotMeta,
            'finalSnapshotError' => $finalSnapshotError,
            'hasCompletedTransfer' => $hasCompletedTransfer,
            'isDirektur' => $role === 'DIREKTUR',
            'useDataTables' => true,
        ]);
    }

    public function recalculate(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['id'] ?? 0);
        $note = SecurityHelper::sanitizeString((string)($_POST['note'] ?? ''), 500);

        try {
            $service = new PayrollBatchService();
            $res = $service->recalculateBatch($batchId, $scopedDivisionId, $userId, $note);
            $this->setFlash(
                'success',
                'Batch payroll berhasil dikalkulasi ulang ke Revisi #' . $res['revision_no']
                . ' (' . $res['summary']['total_employees'] . ' karyawan).'
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    public function employeeDetail(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['id'] ?? 0);
        $payrollId = (int)($params['payrollId'] ?? 0);

        $batchModel = new PayrollBatchModel();
        $batch = $batchModel->findById($batchId);
        $payroll = $batchModel->findPayrollById($payrollId);

        if (!$batch || !$payroll || (int)$payroll['batch_id'] !== $batchId) {
            $this->abort(404, 'Rincian gaji karyawan pada batch ini tidak ditemukan.');
        }
        if ($scopedDivisionId !== null && (int)$batch['division_id'] !== $scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'payrolls', $payrollId);
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $items = $batchModel->listItemsForPayroll($payrollId, (int)$payroll['revision_no']);
        $separateSpds = $batchModel->listSeparateSpdForPeriodEmployee(
            (int)$payroll['payroll_period_id'],
            (int)$payroll['employee_id']
        );

        $bankSnapshot = json_decode((string)($payroll['bank_account_snapshot'] ?? 'null'), true);
        if (!is_array($bankSnapshot)) {
            $bankSnapshot = null;
        }
        $calcMeta = json_decode((string)($payroll['calculation_meta'] ?? '{}'), true);
        if (!is_array($calcMeta)) {
            $calcMeta = [];
        }

        $verifiedSlipHash = null;
        $slipVerifyError = null;
        if (in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true) && (int)$payroll['is_current'] === 1) {
            try {
                $snapService = new PayrollSnapshotService();
                $verified = $snapService->getVerifiedEmployeeSlipSnapshot($payrollId);
                $verifiedSlipHash = $verified['verified_hash'];
            } catch (Throwable $e) {
                $slipVerifyError = $e->getMessage();
            }
        }

        $this->render('payroll_batches/employee_detail', [
            'pageTitle' => 'Rincian Gaji — ' . $payroll['full_name'],
            'activeMenu' => 'payroll_batches',
            'batch' => $batch,
            'payroll' => $payroll,
            'items' => $items,
            'separateSpds' => $separateSpds,
            'bankSnapshot' => $bankSnapshot,
            'calcMeta' => $calcMeta,
            'verifiedSlipHash' => $verifiedSlipHash,
            'slipVerifyError' => $slipVerifyError,
            'isDirektur' => $role === 'DIREKTUR',
        ]);
    }

    private function ensurePhase6Migrated(): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            $this->setFlash(
                'error',
                'Database Phase 6 belum dimigrasi. Impor database/migrations/2026_12_phase6_payroll.sql terlebih dahulu melalui phpMyAdmin.'
            );
            $this->redirect('/dashboard');
        }
    }
}
