<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\PayrollBatchModel;
use App\Models\PayrollPeriodModel;
use App\Models\PolicyModel;
use App\Services\PayrollPdfService;
use Throwable;

final class PayslipController extends Controller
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
            'batch_id' => (int)($_GET['batch_id'] ?? 0),
        ];

        $batchModel = new PayrollBatchModel();
        $periodModel = new PayrollPeriodModel();
        $divisionModel = new DivisionModel();

        $payslips = $batchModel->listPayslips($scopedDivisionId, $filters);

        $this->render('payslips/index', [
            'pageTitle' => 'Slip Gaji Resmi & Cetak PDF',
            'activeMenu' => 'payslips',
            'payslips' => $payslips,
            'periods' => $periodModel->listAllOptions($scopedDivisionId),
            'divisions' => $divisionModel->getAllActive(),
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'isDirektur' => $role === 'DIREKTUR',
            'useDataTables' => true,
        ]);
    }

    public function show(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $payrollId = (int)($params['payrollId'] ?? 0);
        if ($payrollId <= 0) {
            $this->abort(404, 'Slip gaji tidak ditemukan.');
        }

        try {
            $pdfService = new PayrollPdfService();
            $prepared = $pdfService->prepareVerifiedSlipData($payrollId, $scopedDivisionId);
            $dompdfAvailable = class_exists(\Dompdf\Dompdf::class);

            $this->render('payslips/show', [
                'pageTitle' => 'Slip Gaji Resmi — ' . ($prepared['slip']['employee']['full_name'] ?? 'Karyawan'),
                'activeMenu' => 'payslips',
                'payrollId' => $payrollId,
                'slip' => $prepared['slip'],
                'verifiedHash' => $prepared['verified_hash'],
                'batchVerifiedHash' => $prepared['batch_verified_hash'],
                'dompdfAvailable' => $dompdfAvailable,
            ]);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/payslips');
        }
    }

    public function pdf(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $payrollId = (int)($params['payrollId'] ?? 0);
        $download = !empty($_GET['download']);

        try {
            $pdfService = new PayrollPdfService();
            $pdfService->streamPayslipPdf($payrollId, $scopedDivisionId, $download);
            exit;
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect($payrollId > 0 ? ('/payslips/' . $payrollId) : '/payslips');
        }
    }

    private function ensurePhase6Migrated(): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            $this->setFlash('error', 'Database Phase 6 belum dimigrasi.');
            $this->redirect('/dashboard');
        }
    }
}
