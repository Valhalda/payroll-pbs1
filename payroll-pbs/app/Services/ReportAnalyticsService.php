<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Models\PolicyModel;
use App\Models\ReportModel;
use PDO;
use RuntimeException;

/**
 * ReportAnalyticsService (Phase 7 — Stage 1)
 *
 * Mesin agregasi, analitik, dan rekonsiliasi keuangan Phase 7:
 * - Seluruh akumulasi, selisih, dan perbandingan nominal memakai DecimalHelper (zero PHP float).
 * - Angka resmi hanya bersumber dari batch FINALIZED / PAID dengan payrolls.is_current = 1.
 * - Pembayaran gaji direkonsiliasi per transaksi PAYROLL_TRANSFER terhadap COMPLETED PAYROLL_REVERSAL.
 * - Piutang kasbon direkonsiliasi dari loan_ledger (khusus pinjaman DISBURSED) terhadap loans.remaining_balance.
 * - Pemeriksaan indeks Phase 7 bersifat non-blocking.
 */
final class ReportAnalyticsService
{
    private PDO $db;
    private ReportModel $reportModel;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::getConnection();
        $this->reportModel = new ReportModel($this->db);
    }

    /**
     * Memastikan tabel & kolom Phase 6 yang menjadi sumber data laporan tersedia.
     */
    public function assertPhase6Ready(): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            throw new RuntimeException(
                'Skema database Phase 6 belum tersedia. Jalankan migrasi Phase 6 terlebih dahulu sebelum membuka laporan.'
            );
        }
    }

    /**
     * Metadata status indeks Phase 7 (non-blocking).
     *
     * @return array<string, mixed>
     */
    public function getSchemaMeta(): array
    {
        $indexStatus = PolicyModel::getPhase7IndexStatus();
        return [
            'phase6_ready' => PolicyModel::hasPhase6Schema(),
            'phase7_indexes_ready' => $indexStatus['ready'],
            'phase7_indexes_found' => $indexStatus['found_count'],
            'phase7_indexes_expected' => $indexStatus['expected_count'],
            'phase7_indexes_missing' => $indexStatus['missing'],
            'optimization_notice' => $indexStatus['ready']
                ? null
                : 'Sebagian indeks performa laporan Phase 7 belum terpasang; laporan tetap berjalan normal (disarankan menjalankan migrasi 2026_12_phase7_reporting_indexes.sql).',
        ];
    }

    /**
     * 1. Laporan Rekap Payroll Resmi + Pemisahan Batch Non-Final + Rincian Komponen.
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildPayrollReport(?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $finalizedBatches = $this->reportModel->getPayrollBatches(
            $scopedDivisionId,
            $filters,
            ReportModel::FINALIZED_BATCH_STATUSES
        );
        $finalizedRows = $this->reportModel->getFinalizedPayrollRows($scopedDivisionId, $filters);
        $componentRows = $this->reportModel->getFinalizedComponentAggregates($scopedDivisionId, $filters);

        $pipelineBatches = $this->reportModel->getPayrollBatches(
            $scopedDivisionId,
            $filters,
            ReportModel::PIPELINE_BATCH_STATUSES
        );
        $pipelineRows = $this->reportModel->getPipelinePayrollRows($scopedDivisionId, $filters);

        $totalGross = '0.00';
        $totalDeductions = '0.00';
        $totalRounding = '0.00';
        $totalNetPay = '0.00';
        $totalBpjsTkEmployer = '0.00';
        $totalBpjsKesEmployer = '0.00';
        $totalSeparateSpdInfo = '0.00';
        $uniqueEmployees = [];
        $consistencyWarnings = [];
        $batchRowAccumulators = [];

        foreach ($finalizedRows as $row) {
            $batchId = (int)$row['batch_id'];
            $empId = (int)$row['employee_id'];
            $uniqueEmployees[$empId] = true;

            $gross = $this->dec($row['gross_income'] ?? '0.00');
            $ded = $this->dec($row['total_deductions'] ?? '0.00');
            $roundAdj = $this->dec($row['rounding_adjustment'] ?? '0.00');
            $net = $this->dec($row['net_pay'] ?? '0.00');
            $bpjsTkEmp = $this->dec($row['bpjs_tk_employer'] ?? '0.00');
            $bpjsKesEmp = $this->dec($row['bpjs_kes_employer'] ?? '0.00');
            $sepSpd = $this->dec($row['separate_spd_amount'] ?? '0.00');

            $expectedRowNet = DecimalHelper::add(DecimalHelper::sub($gross, $ded, 2), $roundAdj, 2);
            if (DecimalHelper::compare($expectedRowNet, $net, 2) !== 0) {
                $consistencyWarnings[] = sprintf(
                    'Selisih rumus baris payroll #%d (%s): (Gross - Deductions + Rounding) = %s vs Net Pay = %s.',
                    (int)$row['id'],
                    (string)$row['full_name'],
                    $expectedRowNet,
                    $net
                );
            }

            $totalGross = DecimalHelper::add($totalGross, $gross, 2);
            $totalDeductions = DecimalHelper::add($totalDeductions, $ded, 2);
            $totalRounding = DecimalHelper::add($totalRounding, $roundAdj, 2);
            $totalNetPay = DecimalHelper::add($totalNetPay, $net, 2);
            $totalBpjsTkEmployer = DecimalHelper::add($totalBpjsTkEmployer, $bpjsTkEmp, 2);
            $totalBpjsKesEmployer = DecimalHelper::add($totalBpjsKesEmployer, $bpjsKesEmp, 2);
            $totalSeparateSpdInfo = DecimalHelper::add($totalSeparateSpdInfo, $sepSpd, 2);

            if (!isset($batchRowAccumulators[$batchId])) {
                $batchRowAccumulators[$batchId] = [
                    'count' => 0,
                    'gross' => '0.00',
                    'ded' => '0.00',
                    'net' => '0.00',
                    'employer_bpjs' => '0.00',
                ];
            }
            $batchRowAccumulators[$batchId]['count']++;
            $batchRowAccumulators[$batchId]['gross'] = DecimalHelper::add($batchRowAccumulators[$batchId]['gross'], $gross, 2);
            $batchRowAccumulators[$batchId]['ded'] = DecimalHelper::add($batchRowAccumulators[$batchId]['ded'], $ded, 2);
            $batchRowAccumulators[$batchId]['net'] = DecimalHelper::add($batchRowAccumulators[$batchId]['net'], $net, 2);
            $batchRowAccumulators[$batchId]['employer_bpjs'] = DecimalHelper::add(
                $batchRowAccumulators[$batchId]['employer_bpjs'],
                DecimalHelper::add($bpjsTkEmp, $bpjsKesEmp, 2),
                2
            );
        }

        // Cross-check header payroll_batches terhadap agregasi baris payrolls is_current = 1
        foreach ($finalizedBatches as $batch) {
            $bId = (int)$batch['id'];
            $acc = $batchRowAccumulators[$bId] ?? null;
            if ($acc === null) {
                continue;
            }
            $bGross = $this->dec($batch['total_gross'] ?? '0.00');
            $bNet = $this->dec($batch['total_net_pay'] ?? '0.00');
            if (DecimalHelper::compare($bGross, $acc['gross'], 2) !== 0 || DecimalHelper::compare($bNet, $acc['net'], 2) !== 0) {
                $consistencyWarnings[] = sprintf(
                    'Selisih header batch %s terhadap baris payrolls aktif (Header Net=%s vs Rows Net=%s).',
                    (string)($batch['batch_code'] ?? ('#' . $bId)),
                    $bNet,
                    $acc['net']
                );
            }
        }

        $rawNetPay = DecimalHelper::sub($totalGross, $totalDeductions, 2);
        $expectedTotalNet = DecimalHelper::add($rawNetPay, $totalRounding, 2);
        $formulaVariance = DecimalHelper::sub($totalNetPay, $expectedTotalNet, 2);
        $totalEmployerBpjs = DecimalHelper::add($totalBpjsTkEmployer, $totalBpjsKesEmployer, 2);
        $totalCompanyPayrollCost = DecimalHelper::add($totalGross, $totalEmployerBpjs, 2);

        $earningsComponents = [];
        $deductionComponents = [];
        $totalItemsEarnings = '0.00';
        $totalItemsDeductions = '0.00';

        foreach ($componentRows as $comp) {
            $amt = $this->dec($comp['total_amount'] ?? '0.00');
            $compEnriched = array_merge($comp, [
                'total_amount' => $amt,
                'total_quantity' => $this->dec($comp['total_quantity'] ?? '0.00', 2),
                'employee_count' => (int)$comp['employee_count'],
                'item_rows_count' => (int)$comp['item_rows_count'],
            ]);
            if ((string)$comp['category'] === 'EARNING') {
                $earningsComponents[] = $compEnriched;
                $totalItemsEarnings = DecimalHelper::add($totalItemsEarnings, $amt, 2);
            } else {
                $deductionComponents[] = $compEnriched;
                $totalItemsDeductions = DecimalHelper::add($totalItemsDeductions, $amt, 2);
            }
        }

        $itemsEarningsVariance = DecimalHelper::sub($totalGross, $totalItemsEarnings, 2);
        $itemsDeductionsVariance = DecimalHelper::sub($totalDeductions, $totalItemsDeductions, 2);
        if (!DecimalHelper::isZero($itemsEarningsVariance, 2) || !DecimalHelper::isZero($itemsDeductionsVariance, 2)) {
            $consistencyWarnings[] = sprintf(
                'Selisih rincian payroll_items vs header payrolls (Selisih Earnings=%s, Selisih Deductions=%s).',
                $itemsEarningsVariance,
                $itemsDeductionsVariance
            );
        }

        $pipelineGross = '0.00';
        $pipelineDeductions = '0.00';
        $pipelineNet = '0.00';
        $pipelineEmployerBpjs = '0.00';
        foreach ($pipelineRows as $pRow) {
            $pipelineGross = DecimalHelper::add($pipelineGross, $this->dec($pRow['gross_income'] ?? '0.00'), 2);
            $pipelineDeductions = DecimalHelper::add($pipelineDeductions, $this->dec($pRow['total_deductions'] ?? '0.00'), 2);
            $pipelineNet = DecimalHelper::add($pipelineNet, $this->dec($pRow['net_pay'] ?? '0.00'), 2);
            $pipelineEmployerBpjs = DecimalHelper::add(
                $pipelineEmployerBpjs,
                DecimalHelper::add(
                    $this->dec($pRow['bpjs_tk_employer'] ?? '0.00'),
                    $this->dec($pRow['bpjs_kes_employer'] ?? '0.00'),
                    2
                ),
                2
            );
        }

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $this->reportModel->normalizeFilters($filters),
            'finalized_summary' => [
                'total_batches' => count($finalizedBatches),
                'total_employees' => count($finalizedRows),
                'unique_employees' => count($uniqueEmployees),
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'raw_net_pay' => $rawNetPay,
                'total_rounding_adjustment' => $totalRounding,
                'total_net_pay' => $totalNetPay,
                'formula_variance' => $formulaVariance,
                'formula_consistent' => DecimalHelper::isZero($formulaVariance, 2) && $consistencyWarnings === [],
                'total_bpjs_tk_employer' => $totalBpjsTkEmployer,
                'total_bpjs_kes_employer' => $totalBpjsKesEmployer,
                'total_employer_bpjs' => $totalEmployerBpjs,
                'total_company_payroll_cost' => $totalCompanyPayrollCost,
                'total_separate_spd_info' => $totalSeparateSpdInfo,
                'items_earnings_total' => $totalItemsEarnings,
                'items_deductions_total' => $totalItemsDeductions,
                'consistency_warnings' => $consistencyWarnings,
            ],
            'finalized_batches' => $finalizedBatches,
            'finalized_payrolls' => $finalizedRows,
            'component_breakdown' => [
                'earnings' => $earningsComponents,
                'deductions' => $deductionComponents,
                'total_earnings' => $totalItemsEarnings,
                'total_deductions' => $totalItemsDeductions,
            ],
            'pipeline' => [
                'excluded_from_official_totals' => true,
                'summary' => [
                    'total_batches' => count($pipelineBatches),
                    'total_employees' => count($pipelineRows),
                    'total_gross' => $pipelineGross,
                    'total_deductions' => $pipelineDeductions,
                    'total_net_pay' => $pipelineNet,
                    'total_employer_bpjs' => $pipelineEmployerBpjs,
                ],
                'batches' => $pipelineBatches,
                'payrolls' => $pipelineRows,
            ],
        ];
    }

    /**
     * 2. Laporan Keuangan & Rekonsiliasi Pembayaran (Effective Paid, Outstanding Payable, Cashflow Terpisah).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildFinancialReport(?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $finalizedRows = $this->reportModel->getFinalizedPayrollRows($scopedDivisionId, $filters);
        $payrollTxRows = $this->reportModel->getPayrollTransferAndReversalTransactions($scopedDivisionId, $filters);
        $separateCashflowRows = $this->reportModel->getSeparateCashflowTransactions($scopedDivisionId, $filters);

        $totalGross = '0.00';
        $totalDeductions = '0.00';
        $totalRounding = '0.00';
        $finalizedNetPayAll = '0.00';
        $finalizedNetPayPayable = '0.00';
        $totalEmployerBpjs = '0.00';
        $totalSeparateSpdInfo = '0.00';

        $rowLevelPaidTotal = '0.00';
        $rowLevelUnpaidTotal = '0.00';
        $payableCount = 0;
        $paidCount = 0;
        $unpaidCount = 0;
        $reversedRowCount = 0;
        $zeroNetCount = 0;

        foreach ($finalizedRows as $row) {
            $gross = $this->dec($row['gross_income'] ?? '0.00');
            $ded = $this->dec($row['total_deductions'] ?? '0.00');
            $roundAdj = $this->dec($row['rounding_adjustment'] ?? '0.00');
            $net = $this->dec($row['net_pay'] ?? '0.00');
            $empBpjs = DecimalHelper::add(
                $this->dec($row['bpjs_tk_employer'] ?? '0.00'),
                $this->dec($row['bpjs_kes_employer'] ?? '0.00'),
                2
            );
            $sepSpd = $this->dec($row['separate_spd_amount'] ?? '0.00');

            $totalGross = DecimalHelper::add($totalGross, $gross, 2);
            $totalDeductions = DecimalHelper::add($totalDeductions, $ded, 2);
            $totalRounding = DecimalHelper::add($totalRounding, $roundAdj, 2);
            $finalizedNetPayAll = DecimalHelper::add($finalizedNetPayAll, $net, 2);
            $totalEmployerBpjs = DecimalHelper::add($totalEmployerBpjs, $empBpjs, 2);
            $totalSeparateSpdInfo = DecimalHelper::add($totalSeparateSpdInfo, $sepSpd, 2);

            if (DecimalHelper::isPositive($net, 2)) {
                $payableCount++;
                $finalizedNetPayPayable = DecimalHelper::add($finalizedNetPayPayable, $net, 2);
                $pStatus = (string)$row['payment_status'];
                if ($pStatus === 'PAID') {
                    $paidCount++;
                    $rowLevelPaidTotal = DecimalHelper::add($rowLevelPaidTotal, $net, 2);
                } else {
                    if ($pStatus === 'REVERSED') {
                        $reversedRowCount++;
                    } else {
                        $unpaidCount++;
                    }
                    $rowLevelUnpaidTotal = DecimalHelper::add($rowLevelUnpaidTotal, $net, 2);
                }
            } else {
                $zeroNetCount++;
            }
        }

        // Kelompokkan PAYROLL_REVERSAL terlebih dahulu agar rekonsiliasi dilakukan per transaksi PAYROLL_TRANSFER
        $transfers = [];
        $reversals = [];
        $completedReversalByTransferId = [];
        $completedReversalTotal = '0.00';
        $nonCompletedReversalTotal = '0.00';
        $completedReversalCount = 0;
        $nonCompletedReversalCount = 0;

        foreach ($payrollTxRows as $tx) {
            if ((string)$tx['payment_type'] === 'PAYROLL_TRANSFER') {
                $transfers[(int)$tx['id']] = $tx;
            } elseif ((string)$tx['payment_type'] === 'PAYROLL_REVERSAL') {
                $reversals[] = $tx;
                $revAmt = $this->dec($tx['amount'] ?? '0.00');
                if ((string)$tx['status'] === 'COMPLETED') {
                    $completedReversalCount++;
                    $completedReversalTotal = DecimalHelper::add($completedReversalTotal, $revAmt, 2);
                    $refId = !empty($tx['reference_payment_id']) ? (int)$tx['reference_payment_id'] : 0;
                    if ($refId > 0) {
                        $completedReversalByTransferId[$refId] = DecimalHelper::add(
                            $completedReversalByTransferId[$refId] ?? '0.00',
                            $revAmt,
                            2
                        );
                    }
                } else {
                    $nonCompletedReversalCount++;
                    $nonCompletedReversalTotal = DecimalHelper::add($nonCompletedReversalTotal, $revAmt, 2);
                }
            }
        }

        $grossTransferAmount = '0.00';
        $completedTransferAmount = '0.00';
        $reversedTransferAmount = '0.00';
        $effectivePaid = '0.00';
        $linkedReversalAppliedTotal = '0.00';
        $anomalies = [];
        $enrichedTransfers = [];

        foreach ($transfers as $txId => $tx) {
            $amt = $this->dec($tx['amount'] ?? '0.00');
            $status = (string)$tx['status'];
            $linkedRev = $completedReversalByTransferId[$txId] ?? '0.00';

            $grossTransferAmount = DecimalHelper::add($grossTransferAmount, $amt, 2);
            if ($status === 'COMPLETED') {
                $completedTransferAmount = DecimalHelper::add($completedTransferAmount, $amt, 2);
            } else {
                $reversedTransferAmount = DecimalHelper::add($reversedTransferAmount, $amt, 2);
            }

            if (DecimalHelper::compare($linkedRev, $amt, 2) > 0) {
                $anomalies[] = sprintf(
                    'Anomali reversal pada transaksi #%d (%s): total COMPLETED PAYROLL_REVERSAL (%s) melebihi nominal transfer (%s).',
                    $txId,
                    (string)$tx['payment_ref'],
                    $linkedRev,
                    $amt
                );
            }
            if ($status === 'REVERSED' && DecimalHelper::isZero($linkedRev, 2)) {
                $anomalies[] = sprintf(
                    'Transaksi transfer #%d (%s) berstatus REVERSED tetapi belum memiliki transaksi PAYROLL_REVERSAL berstatus COMPLETED yang mereferensikannya.',
                    $txId,
                    (string)$tx['payment_ref']
                );
            }
            if ($status === 'COMPLETED' && DecimalHelper::isPositive($linkedRev, 2)) {
                $anomalies[] = sprintf(
                    'Transaksi transfer #%d (%s) masih berstatus COMPLETED padahal sudah direferensikan oleh COMPLETED PAYROLL_REVERSAL (%s).',
                    $txId,
                    (string)$tx['payment_ref'],
                    $linkedRev
                );
            }

            $appliedRev = DecimalHelper::min($amt, $linkedRev, 2);
            $effectiveContrib = DecimalHelper::max('0.00', DecimalHelper::sub($amt, $linkedRev, 2), 2);
            $linkedReversalAppliedTotal = DecimalHelper::add($linkedReversalAppliedTotal, $appliedRev, 2);
            $effectivePaid = DecimalHelper::add($effectivePaid, $effectiveContrib, 2);

            $enrichedTransfers[] = array_merge($tx, [
                'amount_normalized' => $amt,
                'linked_completed_reversal_amount' => $linkedRev,
                'effective_contribution' => $effectiveContrib,
            ]);
        }

        // Cek apakah ada COMPLETED PAYROLL_REVERSAL yatim (reference_payment_id null atau tidak menunjuk transfer di dataset)
        foreach ($reversals as $rev) {
            if ((string)$rev['status'] !== 'COMPLETED') {
                continue;
            }
            $refId = !empty($rev['reference_payment_id']) ? (int)$rev['reference_payment_id'] : 0;
            if ($refId <= 0 || !isset($transfers[$refId])) {
                $anomalies[] = sprintf(
                    'Transaksi PAYROLL_REVERSAL #%d (%s) berstatus COMPLETED tanpa reference_payment_id PAYROLL_TRANSFER yang valid di cakupan laporan.',
                    (int)$rev['id'],
                    (string)$rev['payment_ref']
                );
            }
        }

        $outstandingSigned = DecimalHelper::sub($finalizedNetPayPayable, $effectivePaid, 2);
        $outstandingPayable = DecimalHelper::max('0.00', $outstandingSigned, 2);
        $overpaidVariance = DecimalHelper::isNegative($outstandingSigned, 2)
            ? DecimalHelper::abs($outstandingSigned, 2)
            : '0.00';

        // Rekonsiliasi Effective Paid vs row-level payrolls.payment_status = 'PAID'
        $paidCrossCheckVariance = DecimalHelper::sub($effectivePaid, $rowLevelPaidTotal, 2);
        $outstandingCrossCheckVariance = DecimalHelper::sub($outstandingPayable, $rowLevelUnpaidTotal, 2);
        if (!DecimalHelper::isZero($paidCrossCheckVariance, 2) || !DecimalHelper::isZero($outstandingCrossCheckVariance, 2)) {
            $anomalies[] = sprintf(
                'Selisih rekonsiliasi level baris payrolls vs transaksi transfer (Selisih Paid=%s, Selisih Unpaid=%s).',
                $paidCrossCheckVariance,
                $outstandingCrossCheckVariance
            );
        }

        $totalCompanyPayrollCost = DecimalHelper::add($totalGross, $totalEmployerBpjs, 2);

        // Cashflow terpisah (SPD terpisah & Kasbon) — TIDAK pernah dicampur ke Effective Paid Payroll
        $spdAdvanceDisbursement = '0.00';
        $spdReimburseSeparate = '0.00';
        $spdAdvanceRefund = '0.00';
        $loanDisbursementCash = '0.00';
        $loanManualRepaymentCash = '0.00';
        $reversedSeparateCash = '0.00';

        foreach ($separateCashflowRows as $sc) {
            $amt = $this->dec($sc['amount'] ?? '0.00');
            if ((string)$sc['status'] !== 'COMPLETED') {
                $reversedSeparateCash = DecimalHelper::add($reversedSeparateCash, $amt, 2);
                continue;
            }
            switch ((string)$sc['payment_type']) {
                case 'SPD_ADVANCE_DISBURSEMENT':
                    $spdAdvanceDisbursement = DecimalHelper::add($spdAdvanceDisbursement, $amt, 2);
                    break;
                case 'SPD_REIMBURSE_SEPARATE':
                    $spdReimburseSeparate = DecimalHelper::add($spdReimburseSeparate, $amt, 2);
                    break;
                case 'SPD_ADVANCE_REFUND':
                    $spdAdvanceRefund = DecimalHelper::add($spdAdvanceRefund, $amt, 2);
                    break;
                case 'LOAN_DISBURSEMENT':
                    $loanDisbursementCash = DecimalHelper::add($loanDisbursementCash, $amt, 2);
                    break;
                case 'LOAN_MANUAL_REPAYMENT':
                    $loanManualRepaymentCash = DecimalHelper::add($loanManualRepaymentCash, $amt, 2);
                    break;
            }
        }

        $spdNetCashOutflow = DecimalHelper::sub(
            DecimalHelper::add($spdAdvanceDisbursement, $spdReimburseSeparate, 2),
            $spdAdvanceRefund,
            2
        );
        $loanNetCashOutflow = DecimalHelper::sub($loanDisbursementCash, $loanManualRepaymentCash, 2);

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $this->reportModel->normalizeFilters($filters),
            'payroll_financial' => [
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_rounding_adjustment' => $totalRounding,
                'finalized_net_pay' => $finalizedNetPayAll,
                'finalized_net_pay_payable' => $finalizedNetPayPayable,
                'employer_bpjs' => $totalEmployerBpjs,
                'total_company_payroll_cost' => $totalCompanyPayrollCost,
                'gross_transfer_amount' => $grossTransferAmount,
                'completed_transfer_amount' => $completedTransferAmount,
                'reversed_transfer_amount' => $reversedTransferAmount,
                'completed_reversal_amount' => $completedReversalTotal,
                'completed_reversal_count' => $completedReversalCount,
                'non_completed_reversal_amount' => $nonCompletedReversalTotal,
                'non_completed_reversal_count' => $nonCompletedReversalCount,
                'effective_paid' => $effectivePaid,
                'outstanding_payable' => $outstandingPayable,
                'outstanding_payable_signed' => $outstandingSigned,
                'overpaid_variance' => $overpaidVariance,
                'separate_spd_info_total' => $totalSeparateSpdInfo,
            ],
            'row_reconciliation' => [
                'total_rows' => count($finalizedRows),
                'payable_count' => $payableCount,
                'paid_count' => $paidCount,
                'unpaid_count' => $unpaidCount,
                'reversed_count' => $reversedRowCount,
                'zero_net_count' => $zeroNetCount,
                'row_level_paid_total' => $rowLevelPaidTotal,
                'row_level_unpaid_total' => $rowLevelUnpaidTotal,
                'paid_cross_check_variance' => $paidCrossCheckVariance,
                'outstanding_cross_check_variance' => $outstandingCrossCheckVariance,
                'reconciliation_ok' => DecimalHelper::isZero($paidCrossCheckVariance, 2)
                    && DecimalHelper::isZero($outstandingCrossCheckVariance, 2)
                    && $anomalies === [],
                'anomalies' => $anomalies,
            ],
            'separate_cashflow' => [
                'spd_advance_disbursement' => $spdAdvanceDisbursement,
                'spd_reimburse_separate' => $spdReimburseSeparate,
                'spd_advance_refund' => $spdAdvanceRefund,
                'spd_net_cash_outflow' => $spdNetCashOutflow,
                'loan_disbursement' => $loanDisbursementCash,
                'loan_manual_repayment' => $loanManualRepaymentCash,
                'loan_net_cash_outflow' => $loanNetCashOutflow,
                'reversed_non_payroll_cash' => $reversedSeparateCash,
                'transactions' => $separateCashflowRows,
            ],
            'transfers' => $enrichedTransfers,
            'reversals' => $reversals,
            'payroll_rows' => $finalizedRows,
        ];
    }

    /**
     * 3. Laporan Riwayat Gaji Per Karyawan (lintas periode, scope divisi ketat).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildEmployeeHistoryReport(int $employeeId, ?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $employee = $this->reportModel->findEmployeeScoped($employeeId, $scopedDivisionId);
        if (!$employee) {
            throw new RuntimeException('Data karyawan tidak ditemukan atau berada di luar wewenang divisi Anda.');
        }

        $historyRows = $this->reportModel->getEmployeePayrollHistory($employeeId, $scopedDivisionId, $filters);
        $payrollIds = array_map(static fn(array $r): int => (int)$r['id'], $historyRows);
        $itemsByPayrollId = $this->reportModel->getPayrollItemsGroupedByPayrollIds($payrollIds);

        $loanFilters = ['employee_id' => $employeeId];
        $loansReport = $this->buildLoansReport($scopedDivisionId, $loanFilters);

        $totalGross = '0.00';
        $totalDeductions = '0.00';
        $totalRounding = '0.00';
        $totalNetPay = '0.00';
        $totalEmployerBpjs = '0.00';
        $totalSeparateSpdInfo = '0.00';
        $totalPaidNetPay = '0.00';
        $totalOutstandingNetPay = '0.00';

        $periods = [];
        foreach ($historyRows as $row) {
            $pid = (int)$row['id'];
            $gross = $this->dec($row['gross_income'] ?? '0.00');
            $ded = $this->dec($row['total_deductions'] ?? '0.00');
            $roundAdj = $this->dec($row['rounding_adjustment'] ?? '0.00');
            $net = $this->dec($row['net_pay'] ?? '0.00');
            $empBpjs = DecimalHelper::add(
                $this->dec($row['bpjs_tk_employer'] ?? '0.00'),
                $this->dec($row['bpjs_kes_employer'] ?? '0.00'),
                2
            );
            $sepSpd = $this->dec($row['separate_spd_amount'] ?? '0.00');

            $totalGross = DecimalHelper::add($totalGross, $gross, 2);
            $totalDeductions = DecimalHelper::add($totalDeductions, $ded, 2);
            $totalRounding = DecimalHelper::add($totalRounding, $roundAdj, 2);
            $totalNetPay = DecimalHelper::add($totalNetPay, $net, 2);
            $totalEmployerBpjs = DecimalHelper::add($totalEmployerBpjs, $empBpjs, 2);
            $totalSeparateSpdInfo = DecimalHelper::add($totalSeparateSpdInfo, $sepSpd, 2);

            if (DecimalHelper::isPositive($net, 2)) {
                if ((string)$row['payment_status'] === 'PAID') {
                    $totalPaidNetPay = DecimalHelper::add($totalPaidNetPay, $net, 2);
                } else {
                    $totalOutstandingNetPay = DecimalHelper::add($totalOutstandingNetPay, $net, 2);
                }
            }

            $periods[] = array_merge($row, [
                'employer_bpjs' => $empBpjs,
                'items' => $itemsByPayrollId[$pid] ?? [],
            ]);
        }

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $this->reportModel->normalizeFilters($filters),
            'employee' => $employee,
            'summary' => [
                'periods_count' => count($periods),
                'total_gross' => $totalGross,
                'total_deductions' => $totalDeductions,
                'total_rounding_adjustment' => $totalRounding,
                'total_net_pay' => $totalNetPay,
                'total_employer_bpjs' => $totalEmployerBpjs,
                'total_company_payroll_cost' => DecimalHelper::add($totalGross, $totalEmployerBpjs, 2),
                'total_separate_spd_info' => $totalSeparateSpdInfo,
                'total_paid_net_pay' => $totalPaidNetPay,
                'total_outstanding_net_pay' => $totalOutstandingNetPay,
            ],
            'periods' => $periods,
            'loans_summary' => $loansReport['summary'],
            'loans' => $loansReport['disbursed_loans'],
            'pending_loans' => $loansReport['pending_disbursement_loans'],
        ];
    }

    /**
     * 4. Laporan Kasbon & Rekonsiliasi Ledger (DISBURSED vs PENDING vs DRAFT Reservations).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildLoansReport(?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $allLoans = $this->reportModel->getLoansWithLedgerSummary($scopedDivisionId, $filters);
        $ledgerEntries = $this->reportModel->getLoanLedgerEntries($scopedDivisionId, $filters);
        $activeReservations = $this->reportModel->getActiveLoanReservations($scopedDivisionId, $filters);

        $disbursedLoans = [];
        $pendingDisbursementLoans = [];
        $closedOrCancelledLoans = [];

        $totalPrincipalDisbursed = '0.00';
        $totalLedgerDisbursement = '0.00';
        $totalPayrollDeduction = '0.00';
        $totalReopenReversal = '0.00';
        $totalManualPayment = '0.00';
        $totalAdjustment = '0.00';
        $outstandingLoanLedger = '0.00';
        $masterRemainingBalance = '0.00';
        $mismatchCount = 0;

        $pendingPrincipalTotal = '0.00';

        foreach ($allLoans as $loan) {
            $disbStatus = (string)$loan['disbursement_status'];
            $loanStatus = (string)$loan['status'];
            $principal = $this->dec($loan['principal_amount'] ?? '0.00');
            $masterRem = $this->dec($loan['remaining_balance'] ?? '0.00');
            $ledgerDisb = $this->dec($loan['disbursed_ledger_amount'] ?? '0.00');
            $ledgerDed = $this->dec($loan['payroll_deduction_ledger'] ?? '0.00');
            $ledgerRev = $this->dec($loan['reopen_reversal_ledger'] ?? '0.00');
            $ledgerMan = $this->dec($loan['manual_payment_ledger'] ?? '0.00');
            $ledgerAdj = $this->dec($loan['adjustment_ledger'] ?? '0.00');
            $ledgerBal = $this->dec($loan['ledger_net_balance'] ?? '0.00');
            $reservedAmt = $this->dec($loan['reserved_amount_total'] ?? '0.00');

            if ($disbStatus === 'DISBURSED') {
                $variance = DecimalHelper::sub($masterRem, $ledgerBal, 2);
                $isMatch = DecimalHelper::isZero($variance, 2);
                if (!$isMatch) {
                    $mismatchCount++;
                }

                $netPayrollDed = DecimalHelper::sub($ledgerDed, $ledgerRev, 2);
                $totalPrincipalDisbursed = DecimalHelper::add($totalPrincipalDisbursed, $principal, 2);
                $totalLedgerDisbursement = DecimalHelper::add($totalLedgerDisbursement, $ledgerDisb, 2);
                $totalPayrollDeduction = DecimalHelper::add($totalPayrollDeduction, $ledgerDed, 2);
                $totalReopenReversal = DecimalHelper::add($totalReopenReversal, $ledgerRev, 2);
                $totalManualPayment = DecimalHelper::add($totalManualPayment, $ledgerMan, 2);
                $totalAdjustment = DecimalHelper::add($totalAdjustment, $ledgerAdj, 2);
                $outstandingLoanLedger = DecimalHelper::add($outstandingLoanLedger, $ledgerBal, 2);
                $masterRemainingBalance = DecimalHelper::add($masterRemainingBalance, $masterRem, 2);

                $disbursedLoans[] = array_merge($loan, [
                    'principal_amount_norm' => $principal,
                    'remaining_balance_norm' => $masterRem,
                    'ledger_disbursement' => $ledgerDisb,
                    'ledger_payroll_deduction' => $ledgerDed,
                    'ledger_reopen_reversal' => $ledgerRev,
                    'ledger_net_payroll_deduction' => $netPayrollDed,
                    'ledger_manual_payment' => $ledgerMan,
                    'ledger_adjustment' => $ledgerAdj,
                    'ledger_balance' => $ledgerBal,
                    'reconciliation_variance' => $variance,
                    'reconciliation_match' => $isMatch,
                    'draft_reserved_amount' => $reservedAmt,
                ]);
            } elseif ($disbStatus === 'PENDING' && in_array($loanStatus, ['DRAFT', 'SUBMITTED', 'ACTIVE'], true)) {
                $pendingPrincipalTotal = DecimalHelper::add($pendingPrincipalTotal, $principal, 2);
                $pendingDisbursementLoans[] = array_merge($loan, [
                    'principal_amount_norm' => $principal,
                    'remaining_balance_norm' => $masterRem,
                    'draft_reserved_amount' => $reservedAmt,
                ]);
            } else {
                $closedOrCancelledLoans[] = array_merge($loan, [
                    'principal_amount_norm' => $principal,
                    'remaining_balance_norm' => $masterRem,
                ]);
            }
        }

        $netPayrollDeductionTotal = DecimalHelper::sub($totalPayrollDeduction, $totalReopenReversal, 2);
        $reconciliationVariance = DecimalHelper::sub($masterRemainingBalance, $outstandingLoanLedger, 2);

        $draftReservedTotal = '0.00';
        foreach ($activeReservations as $res) {
            $draftReservedTotal = DecimalHelper::add($draftReservedTotal, $this->dec($res['reserved_amount'] ?? '0.00'), 2);
        }

        $periodMovement = [
            'entries_count' => count($ledgerEntries),
            'disbursement' => '0.00',
            'payroll_deduction' => '0.00',
            'reopen_reversal' => '0.00',
            'manual_payment' => '0.00',
            'adjustment' => '0.00',
            'net_movement' => '0.00',
        ];
        foreach ($ledgerEntries as $entry) {
            $signed = $this->dec($entry['signed_amount'] ?? '0.00');
            $periodMovement['net_movement'] = DecimalHelper::add($periodMovement['net_movement'], $signed, 2);
            switch ((string)$entry['entry_type']) {
                case 'DISBURSEMENT':
                    $periodMovement['disbursement'] = DecimalHelper::add($periodMovement['disbursement'], $signed, 2);
                    break;
                case 'PAYROLL_DEDUCTION':
                    $periodMovement['payroll_deduction'] = DecimalHelper::add(
                        $periodMovement['payroll_deduction'],
                        DecimalHelper::abs($signed, 2),
                        2
                    );
                    break;
                case 'REOPEN_REVERSAL':
                    $periodMovement['reopen_reversal'] = DecimalHelper::add($periodMovement['reopen_reversal'], $signed, 2);
                    break;
                case 'MANUAL_PAYMENT':
                    $periodMovement['manual_payment'] = DecimalHelper::add(
                        $periodMovement['manual_payment'],
                        DecimalHelper::abs($signed, 2),
                        2
                    );
                    break;
                case 'ADJUSTMENT':
                    $periodMovement['adjustment'] = DecimalHelper::add($periodMovement['adjustment'], $signed, 2);
                    break;
            }
        }

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $this->reportModel->normalizeFilters($filters),
            'summary' => [
                'disbursed_loans_count' => count($disbursedLoans),
                'pending_disbursement_count' => count($pendingDisbursementLoans),
                'closed_cancelled_count' => count($closedOrCancelledLoans),
                'total_principal_disbursed' => $totalPrincipalDisbursed,
                'total_disbursed_ledger' => $totalLedgerDisbursement,
                'total_payroll_deduction' => $totalPayrollDeduction,
                'total_reopen_reversal' => $totalReopenReversal,
                'net_payroll_deduction' => $netPayrollDeductionTotal,
                'total_manual_payment' => $totalManualPayment,
                'total_adjustment' => $totalAdjustment,
                'outstanding_loan_ledger' => $outstandingLoanLedger,
                'master_remaining_balance' => $masterRemainingBalance,
                'reconciliation_variance' => $reconciliationVariance,
                'mismatch_count' => $mismatchCount,
                'has_mismatch' => (!DecimalHelper::isZero($reconciliationVariance, 2) || $mismatchCount > 0),
                'pending_disbursement_principal' => $pendingPrincipalTotal,
                'draft_reservations_count' => count($activeReservations),
                'draft_reservations_total' => $draftReservedTotal,
            ],
            'period_movement' => $periodMovement,
            'disbursed_loans' => $disbursedLoans,
            'pending_disbursement_loans' => $pendingDisbursementLoans,
            'closed_or_cancelled_loans' => $closedOrCancelledLoans,
            'ledger_entries' => $ledgerEntries,
            'active_reservations' => $activeReservations,
        ];
    }

    /**
     * 5. Laporan Operasional (Lembur, Keterlambatan, Absensi, SPD & Pertanggungjawaban).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildOperationalReport(?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $overtimeRows = $this->reportModel->getOperationalOvertimeRows($scopedDivisionId, $filters);
        $lateRows = $this->reportModel->getOperationalLateRows($scopedDivisionId, $filters);
        $absenceRows = $this->reportModel->getOperationalAbsenceRows($scopedDivisionId, $filters);
        $attendanceSummaryRows = $this->reportModel->getOperationalAttendanceSummaryRows($scopedDivisionId, $filters);
        $spdRows = $this->reportModel->getOperationalSpdRows($scopedDivisionId, $filters);

        $otMinutes = 0;
        $otAmount = '0.00';
        foreach ($overtimeRows as $r) {
            $otMinutes += (int)$r['duration_minutes'];
            $otAmount = DecimalHelper::add($otAmount, $this->dec($r['total_amount'] ?? '0.00'), 2);
        }

        $lateMinutes = 0;
        $lateDeduction = '0.00';
        foreach ($lateRows as $r) {
            $lateMinutes += (int)$r['late_minutes'];
            $lateDeduction = DecimalHelper::add($lateDeduction, $this->dec($r['deduction_amount'] ?? '0.00'), 2);
        }

        $absDays = '0.00';
        $absDeduction = '0.00';
        $absByType = [
            'ALPHA' => ['count' => 0, 'days' => '0.00', 'deduction' => '0.00'],
            'UNPAID_LEAVE' => ['count' => 0, 'days' => '0.00', 'deduction' => '0.00'],
            'SICK_NO_NOTE' => ['count' => 0, 'days' => '0.00', 'deduction' => '0.00'],
        ];
        foreach ($absenceRows as $r) {
            $days = $this->dec($r['days_count'] ?? '0.00');
            $ded = $this->dec($r['deduction_amount'] ?? '0.00');
            $type = (string)$r['absence_type'];
            $absDays = DecimalHelper::add($absDays, $days, 2);
            $absDeduction = DecimalHelper::add($absDeduction, $ded, 2);
            if (!isset($absByType[$type])) {
                $absByType[$type] = ['count' => 0, 'days' => '0.00', 'deduction' => '0.00'];
            }
            $absByType[$type]['count']++;
            $absByType[$type]['days'] = DecimalHelper::add($absByType[$type]['days'], $days, 2);
            $absByType[$type]['deduction'] = DecimalHelper::add($absByType[$type]['deduction'], $ded, 2);
        }

        $attTotals = [
            'total_records' => 0,
            'hadir_count' => 0,
            'izin_count' => 0,
            'sakit_count' => 0,
            'cuti_count' => 0,
            'tidak_hadir_count' => 0,
            'total_work_minutes' => 0,
            'total_late_minutes' => 0,
        ];
        foreach ($attendanceSummaryRows as $r) {
            $attTotals['total_records'] += (int)$r['total_records'];
            $attTotals['hadir_count'] += (int)$r['hadir_count'];
            $attTotals['izin_count'] += (int)$r['izin_count'];
            $attTotals['sakit_count'] += (int)$r['sakit_count'];
            $attTotals['cuti_count'] += (int)$r['cuti_count'];
            $attTotals['tidak_hadir_count'] += (int)$r['tidak_hadir_count'];
            $attTotals['total_work_minutes'] += (int)$r['total_work_minutes'];
            $attTotals['total_late_minutes'] += (int)$r['total_late_minutes'];
        }

        $spdSummary = [
            'total_count' => count($spdRows),
            'reimburse_count' => 0,
            'advance_count' => 0,
            'payroll_channel_amount' => '0.00',
            'separate_channel_amount' => '0.00',
            'reimburse_total' => '0.00',
            'advance_total' => '0.00',
            'advance_realized_total' => '0.00',
            'advance_variance_total' => '0.00',
            'pending_settlement_count' => 0,
        ];
        foreach ($spdRows as $r) {
            $amt = $this->dec($r['amount'] ?? '0.00');
            if ((string)$r['spd_category'] === 'REIMBURSE') {
                $spdSummary['reimburse_count']++;
                $spdSummary['reimburse_total'] = DecimalHelper::add($spdSummary['reimburse_total'], $amt, 2);
            } else {
                $spdSummary['advance_count']++;
                $spdSummary['advance_total'] = DecimalHelper::add($spdSummary['advance_total'], $amt, 2);
                if ($r['realized_amount'] !== null) {
                    $spdSummary['advance_realized_total'] = DecimalHelper::add(
                        $spdSummary['advance_realized_total'],
                        $this->dec($r['realized_amount']),
                        2
                    );
                }
                if ($r['variance_amount'] !== null) {
                    $spdSummary['advance_variance_total'] = DecimalHelper::add(
                        $spdSummary['advance_variance_total'],
                        $this->dec($r['variance_amount']),
                        2
                    );
                }
                if (in_array((string)($r['settlement_status'] ?? 'PENDING_REPORT'), ['PENDING_REPORT', 'READY_FOR_SETTLEMENT'], true)) {
                    $spdSummary['pending_settlement_count']++;
                }
            }

            if ((string)$r['payment_channel'] === 'PAYROLL') {
                $spdSummary['payroll_channel_amount'] = DecimalHelper::add($spdSummary['payroll_channel_amount'], $amt, 2);
            } else {
                $spdSummary['separate_channel_amount'] = DecimalHelper::add($spdSummary['separate_channel_amount'], $amt, 2);
            }
        }

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $this->reportModel->normalizeFilters($filters),
            'overtime' => [
                'summary' => [
                    'count' => count($overtimeRows),
                    'total_minutes' => $otMinutes,
                    'duration_label' => FormatHelper::minutesToHoursLabel($otMinutes),
                    'total_amount' => $otAmount,
                ],
                'rows' => $overtimeRows,
            ],
            'late' => [
                'summary' => [
                    'count' => count($lateRows),
                    'total_minutes' => $lateMinutes,
                    'duration_label' => FormatHelper::minutesToHoursLabel($lateMinutes),
                    'total_deduction' => $lateDeduction,
                ],
                'rows' => $lateRows,
            ],
            'absence' => [
                'summary' => [
                    'count' => count($absenceRows),
                    'total_days' => $absDays,
                    'total_deduction' => $absDeduction,
                    'by_type' => $absByType,
                ],
                'rows' => $absenceRows,
            ],
            'attendance' => [
                'summary' => $attTotals,
                'rows' => $attendanceSummaryRows,
            ],
            'spd' => [
                'summary' => $spdSummary,
                'rows' => $spdRows,
            ],
        ];
    }

    /**
     * 6. Ringkasan Analitik Multi-Periode & Perbandingan Divisi (untuk Dashboard & Hub /reports).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function buildAnalyticsDashboardSummary(?int $scopedDivisionId, array $filters = []): array
    {
        $this->assertPhase6Ready();

        $financial = $this->buildFinancialReport($scopedDivisionId, $filters);
        $loans = $this->buildLoansReport($scopedDivisionId, $filters);
        $operational = $this->buildOperationalReport($scopedDivisionId, $filters);

        $rows = $financial['payroll_rows'];
        $monthlyBuckets = [];
        $divisionBuckets = [];

        foreach ($rows as $row) {
            $year = (int)$row['period_year'];
            $month = (int)$row['period_month'];
            $ymKey = sprintf('%04d-%02d', $year, $month);
            $divId = (int)$row['division_id'];

            $gross = $this->dec($row['gross_income'] ?? '0.00');
            $ded = $this->dec($row['total_deductions'] ?? '0.00');
            $net = $this->dec($row['net_pay'] ?? '0.00');
            $empBpjs = DecimalHelper::add(
                $this->dec($row['bpjs_tk_employer'] ?? '0.00'),
                $this->dec($row['bpjs_kes_employer'] ?? '0.00'),
                2
            );
            $compCost = DecimalHelper::add($gross, $empBpjs, 2);

            if (!isset($monthlyBuckets[$ymKey])) {
                $monthlyBuckets[$ymKey] = [
                    'ym_key' => $ymKey,
                    'period_year' => $year,
                    'period_month' => $month,
                    'period_label' => (string)($row['period_label'] ?: FormatHelper::periodLabel($year, $month)),
                    'employees_count' => 0,
                    'total_gross' => '0.00',
                    'total_deductions' => '0.00',
                    'total_net_pay' => '0.00',
                    'employer_bpjs' => '0.00',
                    'total_company_cost' => '0.00',
                ];
            }
            $monthlyBuckets[$ymKey]['employees_count']++;
            $monthlyBuckets[$ymKey]['total_gross'] = DecimalHelper::add($monthlyBuckets[$ymKey]['total_gross'], $gross, 2);
            $monthlyBuckets[$ymKey]['total_deductions'] = DecimalHelper::add($monthlyBuckets[$ymKey]['total_deductions'], $ded, 2);
            $monthlyBuckets[$ymKey]['total_net_pay'] = DecimalHelper::add($monthlyBuckets[$ymKey]['total_net_pay'], $net, 2);
            $monthlyBuckets[$ymKey]['employer_bpjs'] = DecimalHelper::add($monthlyBuckets[$ymKey]['employer_bpjs'], $empBpjs, 2);
            $monthlyBuckets[$ymKey]['total_company_cost'] = DecimalHelper::add($monthlyBuckets[$ymKey]['total_company_cost'], $compCost, 2);

            if (!isset($divisionBuckets[$divId])) {
                $divisionBuckets[$divId] = [
                    'division_id' => $divId,
                    'division_code' => (string)$row['division_code'],
                    'division_name' => (string)$row['division_name'],
                    'employees_count' => 0,
                    'total_gross' => '0.00',
                    'total_deductions' => '0.00',
                    'total_net_pay' => '0.00',
                    'employer_bpjs' => '0.00',
                    'total_company_cost' => '0.00',
                ];
            }
            $divisionBuckets[$divId]['employees_count']++;
            $divisionBuckets[$divId]['total_gross'] = DecimalHelper::add($divisionBuckets[$divId]['total_gross'], $gross, 2);
            $divisionBuckets[$divId]['total_deductions'] = DecimalHelper::add($divisionBuckets[$divId]['total_deductions'], $ded, 2);
            $divisionBuckets[$divId]['total_net_pay'] = DecimalHelper::add($divisionBuckets[$divId]['total_net_pay'], $net, 2);
            $divisionBuckets[$divId]['employer_bpjs'] = DecimalHelper::add($divisionBuckets[$divId]['employer_bpjs'], $empBpjs, 2);
            $divisionBuckets[$divId]['total_company_cost'] = DecimalHelper::add($divisionBuckets[$divId]['total_company_cost'], $compCost, 2);
        }

        ksort($monthlyBuckets);
        ksort($divisionBuckets);

        return [
            'meta' => $this->getSchemaMeta(),
            'filters' => $financial['filters'],
            'kpis' => [
                'finalized_gross' => $financial['payroll_financial']['total_gross'],
                'finalized_deductions' => $financial['payroll_financial']['total_deductions'],
                'finalized_net_pay' => $financial['payroll_financial']['finalized_net_pay'],
                'employer_bpjs' => $financial['payroll_financial']['employer_bpjs'],
                'total_company_payroll_cost' => $financial['payroll_financial']['total_company_payroll_cost'],
                'effective_paid' => $financial['payroll_financial']['effective_paid'],
                'outstanding_payable' => $financial['payroll_financial']['outstanding_payable'],
                'outstanding_loan' => $loans['summary']['outstanding_loan_ledger'],
                'loan_has_mismatch' => $loans['summary']['has_mismatch'],
                'reconciliation_ok' => $financial['row_reconciliation']['reconciliation_ok'],
                'overtime_total_amount' => $operational['overtime']['summary']['total_amount'],
                'late_total_deduction' => $operational['late']['summary']['total_deduction'],
                'absence_total_deduction' => $operational['absence']['summary']['total_deduction'],
            ],
            'monthly_trend' => array_values($monthlyBuckets),
            'division_comparison' => array_values($divisionBuckets),
        ];
    }

    private function dec(mixed $value, int $scale = 2): string
    {
        if (is_float($value)) {
            $value = sprintf('%.' . max(0, $scale) . 'F', $value);
        }
        return DecimalHelper::normalize($value === null ? '0' : (string)$value, $scale);
    }
}
