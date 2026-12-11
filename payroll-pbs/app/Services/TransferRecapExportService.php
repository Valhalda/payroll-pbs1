<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use RuntimeException;

/**
 * TransferRecapExportService (Phase 6)
 *
 * Mengekspor rekap transfer gaji bank ke Excel (.xlsx) melalui PhpSpreadsheet.
 * Secara ketat HANYA mengekspor nominal transfer gaji karyawan (net_pay)
 * dan TIDAK mencampurkan SPD yang dibayar terpisah.
 */
final class TransferRecapExportService
{
    private PayrollPaymentService $paymentService;

    public function __construct()
    {
        $this->paymentService = new PayrollPaymentService();
    }

    public function streamTransferRecapExcel(int $batchId, ?int $scopedDivisionId): void
    {
        $recap = $this->paymentService->getTransferRecap($batchId, $scopedDivisionId);
        $batch = $recap['batch'];
        $rows = $recap['rows'];
        $summary = $recap['summary'];

        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            throw new RuntimeException(
                'Library PhpSpreadsheet belum terpasang di folder vendor/. Jalankan "composer install" pada direktori proyek sebelum mengekspor Excel.'
            );
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Rekap Transfer Gaji');

        // Header Perusahaan & Batch
        $sheet->setCellValue('A1', 'PT. PUTRA BANGSA SEJATI — REKAP TRANSFER GAJI KARYAWAN');
        $sheet->mergeCells('A1:M1');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $sheet->setCellValue('A2', 'Kode Batch: ' . (string)$batch['batch_code'] . ' | Divisi: ' . (string)$batch['division_name'] . ' | Periode: ' . (string)$batch['period_label'] . ' | Revisi: #' . (int)$batch['current_revision_no']);
        $sheet->mergeCells('A2:M2');

        $sheet->setCellValue('A3', 'Status Batch: ' . FormatHelper::batchStatusLabel((string)$batch['status']) . ' | Status Bayar: ' . FormatHelper::paymentStatusLabel((string)$batch['payment_status']) . ' | Dicetak: ' . date('d/m/Y H:i') . ' WIB');
        $sheet->mergeCells('A3:M3');

        $headers = [
            'A5' => 'No',
            'B5' => 'NIK',
            'C5' => 'Nama Karyawan',
            'D5' => 'Divisi',
            'E5' => 'Jabatan',
            'F5' => 'Bank Tujuan',
            'G5' => 'Atas Nama Rekening',
            'H5' => 'Nomor Rekening',
            'I5' => 'Bruto Payroll (Rp)',
            'J5' => 'Total Potongan (Rp)',
            'K5' => 'Transfer Bersih Gaji (Rp)',
            'L5' => 'Status Bayar',
            'M5' => 'Catatan Transfer',
        ];
        foreach ($headers as $cell => $label) {
            $sheet->setCellValue($cell, $label);
        }
        $sheet->getStyle('A5:M5')->getFont()->setBold(true);
        $sheet->getStyle('A5:M5')->getFill()
            ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
            ->getStartColor()->setARGB('FFE9ECEF');

        $rowNum = 6;
        foreach ($rows as $idx => $r) {
            $bank = $r['bank_snapshot_resolved'] ?? null;
            $bankName = is_array($bank) ? (string)$bank['bank_name'] : '-';
            $holder = is_array($bank) ? (string)$bank['account_holder_name'] : '-';
            $accNo = is_array($bank) ? (string)$bank['account_number'] : '-';

            $grossStr = DecimalHelper::normalize((string)$r['gross_income'], 2);
            $dedStr = DecimalHelper::normalize((string)$r['total_deductions'], 2);
            $netStr = DecimalHelper::normalize((string)$r['net_pay'], 2);

            $sheet->setCellValue('A' . $rowNum, $idx + 1);
            $sheet->setCellValueExplicit('B' . $rowNum, (string)$r['nik'], \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('C' . $rowNum, (string)$r['full_name']);
            $sheet->setCellValue('D' . $rowNum, (string)$r['division_name']);
            $sheet->setCellValue('E' . $rowNum, (string)$r['position']);
            $sheet->setCellValue('F' . $rowNum, $bankName);
            $sheet->setCellValue('G' . $rowNum, $holder);
            $sheet->setCellValueExplicit('H' . $rowNum, $accNo, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

            // Format nilai mata uang presisi tanpa akumulasi float (total footer diambil langsung dari DecimalHelper)
            $sheet->setCellValue('I' . $rowNum, $grossStr);
            $sheet->setCellValue('J' . $rowNum, $dedStr);
            $sheet->setCellValue('K' . $rowNum, $netStr);
            $sheet->getStyle('I' . $rowNum . ':K' . $rowNum)->getNumberFormat()->setFormatCode('#,##0.00');
            $sheet->getStyle('I' . $rowNum . ':K' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

            $sheet->setCellValue('L' . $rowNum, FormatHelper::paymentStatusLabel((string)$r['payment_status']));
            $note = !empty($r['completed_payment_ref'])
                ? ('Ref: ' . $r['completed_payment_ref'])
                : ($bank === null ? 'Belum ada rekening bank aktif' : 'Siap transfer');
            $sheet->setCellValue('M' . $rowNum, $note);
            $rowNum++;
        }

        // Baris Total (Menggunakan string hasil DecimalHelper yang presisi)
        $sheet->setCellValue('A' . $rowNum, 'TOTAL TRANSFER GAJI (' . $summary['total_employees'] . ' Karyawan)');
        $sheet->mergeCells('A' . $rowNum . ':H' . $rowNum);
        $sheet->setCellValue('I' . $rowNum, DecimalHelper::formatRupiah($summary['total_gross'], 2));
        $sheet->setCellValue('J' . $rowNum, DecimalHelper::formatRupiah($summary['total_deductions'], 2));
        $sheet->setCellValue('K' . $rowNum, DecimalHelper::formatRupiah($summary['total_transfer_due'], 2));
        $sheet->setCellValue('L' . $rowNum, 'Terbayar: ' . DecimalHelper::formatRupiah($summary['total_paid'], 2));
        $sheet->setCellValue('M' . $rowNum, 'Sisa: ' . DecimalHelper::formatRupiah($summary['total_remaining'], 2));
        $sheet->getStyle('A' . $rowNum . ':M' . $rowNum)->getFont()->setBold(true);
        $sheet->getStyle('I' . $rowNum . ':K' . $rowNum)->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_RIGHT);

        // Catatan Pemisahan SPD Terpisah
        $noteRow = $rowNum + 2;
        $sheet->setCellValue(
            'A' . $noteRow,
            'CATATAN AUDIT: SPD yang dibayar terpisah (info periode ini: ' . DecimalHelper::formatRupiah($summary['separate_spd_info_total'], 2)
            . ') TIDAK dimasukkan ke dalam rekap transfer gaji ini.'
        );
        $sheet->mergeCells('A' . $noteRow . ':M' . $noteRow);
        $sheet->getStyle('A' . $noteRow)->getFont()->setItalic(true);

        foreach (range('A', 'M') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $safeCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', (string)$batch['batch_code']) ?? ('BATCH_' . $batchId);
        $filename = 'Rekap_Transfer_Gaji_' . $safeCode . '.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
    }
}
