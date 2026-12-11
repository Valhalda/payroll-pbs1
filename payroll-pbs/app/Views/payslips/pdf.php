<?php

use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$batch = $slipData['batch'] ?? [];
$period = $slipData['period'] ?? [];
$division = $slipData['division'] ?? [];
$emp = $slipData['employee'] ?? [];
$pay = $slipData['payroll'] ?? [];
$bank = $slipData['bank_account_snapshot'] ?? null;
$items = $slipData['items'] ?? [];
$separateSpd = $slipData['separate_spd_info'] ?? [];

$earnings = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'EARNING'));
$deductions = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'DEDUCTION'));
$employerBpjsTotal = DecimalHelper::add((string)($pay['bpjs_tk_employer'] ?? '0'), (string)($pay['bpjs_kes_employer'] ?? '0'), 2);
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <title>Slip Gaji — <?= SecurityHelper::e((string)($emp['nik'] ?? '')) ?></title>
  <style>
    @page { margin: 18px 22px; }
    body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 10.5px; color: #1f2937; line-height: 1.4; }
    .header { border-bottom: 2px solid #0f172a; padding-bottom: 8px; margin-bottom: 12px; }
    .header-table { width: 100%; border-collapse: collapse; }
    .company-name { font-size: 15px; font-weight: bold; color: #0f172a; }
    .doc-title { font-size: 12px; font-weight: bold; color: #1d4ed8; }
    .meta-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .meta-table td { padding: 2px 4px; vertical-align: top; }
    .cols-table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    .cols-table > tbody > tr > td { width: 50%; vertical-align: top; }
    .box-table { width: 100%; border-collapse: collapse; }
    .box-table th { background: #f1f5f9; border: 1px solid #cbd5e1; padding: 5px 6px; text-align: left; font-size: 10px; }
    .box-table td { border: 1px solid #cbd5e1; padding: 4px 6px; vertical-align: top; }
    .text-right { text-align: right; }
    .muted { color: #64748b; font-size: 9px; }
    .net-box { border: 1.5px solid #1d4ed8; background: #eff6ff; padding: 10px 12px; margin-bottom: 10px; }
    .net-table { width: 100%; border-collapse: collapse; }
    .net-amount { font-size: 16px; font-weight: bold; color: #1d4ed8; text-align: right; }
    .info-box { border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 10px; margin-bottom: 12px; font-size: 9.5px; }
    .footer-sign { width: 100%; border-collapse: collapse; margin-top: 18px; font-size: 10px; }
    .hash-footer { border-top: 1px dashed #94a3b8; padding-top: 6px; margin-top: 16px; font-size: 8.5px; color: #475569; }
  </style>
</head>
<body>
  <div class="header">
    <table class="header-table">
      <tr>
        <td>
          <div class="company-name">PT. PUTRA BANGSA SEJATI</div>
          <div class="doc-title">SLIP GAJI RESMI KARYAWAN — <?= SecurityHelper::e(strtoupper((string)($division['name'] ?? ''))) ?></div>
        </td>
        <td class="text-right">
          <div><strong>Periode:</strong> <?= SecurityHelper::e((string)($period['label'] ?? '')) ?></div>
          <div><strong>Kode Batch:</strong> <?= SecurityHelper::e((string)($batch['batch_code'] ?? '')) ?> (Rev #<?= (int)($batch['revision_no'] ?? 1) ?>)</div>
          <div class="muted">Rentang: <?= SecurityHelper::e((string)($period['start_date'] ?? '')) ?> s.d. <?= SecurityHelper::e((string)($period['end_date'] ?? '')) ?></div>
        </td>
      </tr>
    </table>
  </div>

  <table class="meta-table">
    <tr>
      <td style="width:16%;" class="muted">NIK</td>
      <td style="width:34%;">: <strong><?= SecurityHelper::e((string)($emp['nik'] ?? '-')) ?></strong></td>
      <td style="width:18%;" class="muted">Masa Aktif / Prorata</td>
      <td style="width:32%;">: <?= (int)($pay['active_span_days'] ?? 0) ?> / <?= (int)($pay['total_period_days'] ?? 0) ?> hari (<?= SecurityHelper::e((string)($pay['prorate_ratio'] ?? '1')) ?>)</td>
    </tr>
    <tr>
      <td class="muted">Nama Karyawan</td>
      <td>: <strong><?= SecurityHelper::e((string)($emp['full_name'] ?? '-')) ?></strong></td>
      <td class="muted">Menit Kerja Efektif</td>
      <td>: <?= number_format((int)($pay['effective_work_minutes'] ?? 0)) ?> menit</td>
    </tr>
    <tr>
      <td class="muted">Jabatan / Status</td>
      <td>: <?= SecurityHelper::e((string)($emp['position'] ?? '-')) ?> (<?= SecurityHelper::e((string)($emp['employment_status'] ?? '-')) ?>)</td>
      <td class="muted">Rekening Transfer</td>
      <td>: <?= is_array($bank) ? SecurityHelper::e($bank['bank_name'] . ' — ' . $bank['account_number']) : '-' ?></td>
    </tr>
    <tr>
      <td class="muted">PTKP / NPWP</td>
      <td>: <?= SecurityHelper::e((string)($emp['ptkp_status'] ?? '-')) ?> / <?= SecurityHelper::e((string)($emp['npwp'] ?? '-')) ?></td>
      <td class="muted">Atas Nama</td>
      <td>: <?= is_array($bank) ? SecurityHelper::e((string)$bank['account_holder_name']) : '-' ?></td>
    </tr>
  </table>

  <table class="cols-table">
    <tr>
      <td style="padding-right: 6px;">
        <table class="box-table">
          <thead>
            <tr>
              <th>PENDAPATAN (EARNING)</th>
              <th class="text-right" style="width: 105px;">NOMINAL</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($earnings as $it): ?>
              <tr>
                <td>
                  <strong><?= SecurityHelper::e((string)$it['item_name']) ?></strong>
                  <?php if (!empty($it['formula_note'])): ?>
                    <div class="muted"><?= SecurityHelper::e((string)$it['formula_note']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="text-right"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot>
            <tr>
              <th>TOTAL PENDAPATAN BRUTO</th>
              <th class="text-right"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['gross_income'] ?? '0'))) ?></th>
            </tr>
          </tfoot>
        </table>
      </td>
      <td style="padding-left: 6px;">
        <table class="box-table">
          <thead>
            <tr>
              <th>POTONGAN (DEDUCTION)</th>
              <th class="text-right" style="width: 105px;">NOMINAL</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($deductions === []): ?>
              <tr><td colspan="2" class="muted">Tidak ada potongan</td></tr>
            <?php else: ?>
              <?php foreach ($deductions as $it): ?>
                <tr>
                  <td>
                    <strong><?= SecurityHelper::e((string)$it['item_name']) ?></strong>
                    <?php if (!empty($it['formula_note'])): ?>
                      <div class="muted"><?= SecurityHelper::e((string)$it['formula_note']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="text-right"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
          <tfoot>
            <tr>
              <th>TOTAL POTONGAN</th>
              <th class="text-right"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['total_deductions'] ?? '0'))) ?></th>
            </tr>
          </tfoot>
        </table>
      </td>
    </tr>
  </table>

  <div class="net-box">
    <table class="net-table">
      <tr>
        <td>
          <strong>GAJI BERSIH YANG DITRANSFER (NET PAY)</strong>
          <div class="muted">Penyesuaian pembulatan: <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['rounding_adjustment'] ?? '0'))) ?></div>
        </td>
        <td class="net-amount"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['net_pay'] ?? '0'))) ?></td>
      </tr>
    </table>
  </div>

  <div class="info-box">
    <strong>INFORMASI TAMBAHAN (TIDAK MASUK TOTAL TRANSFER GAJI):</strong><br>
    &bull; Iuran BPJS Tanggungan Perusahaan: BPJS TK <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['bpjs_tk_employer'] ?? '0'))) ?>
    + BPJS Kes <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['bpjs_kes_employer'] ?? '0'))) ?>
    = <strong><?= SecurityHelper::e(FormatHelper::rupiah($employerBpjsTotal)) ?></strong><br>
    &bull; SPD Dibayar Terpisah (Saluran SEPARATE): <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['separate_spd_amount'] ?? '0'))) ?></strong>
    (<?= count($separateSpd) ?> transaksi di luar transfer gaji)
  </div>

  <table class="footer-sign">
    <tr>
      <td style="width:50%;">
        Diterbitkan oleh,<br>
        <strong>Manajemen PT. Putra Bangsa Sejati</strong>
        <br><br><br>
        (Dokumen Resmi Tervalidasi Sistem)
      </td>
      <td style="width:50%; text-align:right;">
        Diterima oleh,<br>
        <strong><?= SecurityHelper::e((string)($emp['full_name'] ?? '')) ?></strong>
        <br><br><br>
        NIK: <?= SecurityHelper::e((string)($emp['nik'] ?? '')) ?>
      </td>
    </tr>
  </table>

  <div class="hash-footer">
    <strong>Verifikasi Integritas Snapshot Final (SHA-256):</strong><br>
    Slip Hash: <?= SecurityHelper::e((string)$slipHash) ?><br>
    Batch Hash: <?= SecurityHelper::e((string)$batchHash) ?>
  </div>
</body>
</html>
