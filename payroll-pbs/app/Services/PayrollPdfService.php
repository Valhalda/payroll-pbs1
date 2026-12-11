<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\PayrollBatchModel;
use RuntimeException;

/**
 * PayrollPdfService (Phase 6)
 *
 * Mencetak Slip Gaji Resmi PDF (A4) dengan Dompdf.
 * WAJIB membaca dari EMPLOYEE_SLIP_SNAPSHOT & FINAL_BATCH_SNAPSHOT yang terverifikasi SHA-256
 * (tidak pernah membaca tabel kalkulasi draft yang masih dapat berubah).
 */
final class PayrollPdfService
{
    private PayrollBatchModel $batchModel;
    private PayrollSnapshotService $snapshotService;

    public function __construct()
    {
        $this->batchModel = new PayrollBatchModel();
        $this->snapshotService = new PayrollSnapshotService();
    }

    /**
     * @return array{html: string, filename: string, slip: array<string, mixed>, verified_hash: string, batch_verified_hash: string}
     */
    public function prepareVerifiedSlipData(int $payrollId, ?int $scopedDivisionId): array
    {
        $payrollRow = $this->batchModel->findPayrollById($payrollId);
        if (!$payrollRow) {
            throw new RuntimeException('Data slip gaji tidak ditemukan.');
        }
        if ($scopedDivisionId !== null && $scopedDivisionId !== (int)$payrollRow['division_id']) {
            throw new RuntimeException('Akses lintas divisi ditolak.');
        }

        $slipVerified = $this->snapshotService->getVerifiedEmployeeSlipSnapshot($payrollId);
        $batchVerified = $this->snapshotService->getVerifiedFinalBatchSnapshot(
            (int)$payrollRow['batch_id'],
            (int)$payrollRow['revision_no']
        );

        $slip = $slipVerified['payload'];
        $verifiedHash = $slipVerified['verified_hash'];
        $batchVerifiedHash = $batchVerified['verified_hash'];

        $nikSafe = preg_replace('/[^A-Za-z0-9\-_]/', '_', (string)($slip['employee']['nik'] ?? 'EMP')) ?? 'EMP';
        $ymSafe = sprintf(
            '%04d%02d',
            (int)($slip['period']['year'] ?? date('Y')),
            (int)($slip['period']['month'] ?? date('m'))
        );
        $filename = 'Slip_Gaji_' . $nikSafe . '_' . $ymSafe . '_Rev' . (int)($slip['batch']['revision_no'] ?? 1) . '.pdf';

        ob_start();
        $slipData = $slip;
        $slipHash = $verifiedHash;
        $batchHash = $batchVerifiedHash;
        require dirname(__DIR__) . '/Views/payslips/pdf.php';
        $html = (string)ob_get_clean();

        return [
            'html' => $html,
            'filename' => $filename,
            'slip' => $slip,
            'verified_hash' => $verifiedHash,
            'batch_verified_hash' => $batchVerifiedHash,
        ];
    }

    public function streamPayslipPdf(int $payrollId, ?int $scopedDivisionId, bool $download = false): void
    {
        $prepared = $this->prepareVerifiedSlipData($payrollId, $scopedDivisionId);

        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new RuntimeException(
                'Library Dompdf belum terpasang di folder vendor/. Jalankan "composer install" pada direktori proyek sebelum mencetak PDF.'
            );
        }

        $options = new \Dompdf\Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($prepared['html'], 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        $dompdf->stream($prepared['filename'], ['Attachment' => $download]);
    }
}
