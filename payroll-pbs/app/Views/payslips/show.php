<?php

use App\Core\View;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$batch = $slip['batch'] ?? [];
$period = $slip['period'] ?? [];
$division = $slip['division'] ?? [];
$emp = $slip['employee'] ?? [];
$pay = $slip['payroll'] ?? [];
$bank = $slip['bank_account_snapshot'] ?? null;
$meta = $slip['calculation_meta'] ?? [];
$items = $slip['items'] ?? [];
$separateSpd = $slip['separate_spd_info'] ?? [];

$earnings = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'EARNING'));
$deductions = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'DEDUCTION'));
$employerBpjsTotal = DecimalHelper::add((string)($pay['bpjs_tk_employer'] ?? '0'), (string)($pay['bpjs_kes_employer'] ?? '0'), 2);
$pph21Meta = is_array($meta['pph21'] ?? null) ? $meta['pph21'] : [];
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <a href="<?= SecurityHelper::e(View::url('/payslips')) ?>" class="text-decoration-none small">&larr; Kembali ke Daftar Slip Gaji</a>
    <h1 class="h4 mb-0 mt-1">Slip Gaji Resmi — <?= SecurityHelper::e((string)($emp['full_name'] ?? '')) ?></h1>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= SecurityHelper::e(View::url('/payslips/' . (int)$payrollId . '/pdf')) ?>" target="_blank" class="btn btn-outline-danger btn-sm">
      <i class="bi bi-printer me-1"></i>Pratinjau PDF (A4)
    </a>
    <a href="<?= SecurityHelper::e(View::url('/payslips/' . (int)$payrollId . '/pdf?download=1')) ?>" class="btn btn-danger btn-sm">
      <i class="bi bi-download me-1"></i>Unduh PDF
    </a>
  </div>
</div>

<?php if (empty($dompdfAvailable)): ?>
  <div class="alert alert-warning small">
    <i class="bi bi-info-circle me-2"></i>
    Library <code>dompdf/dompdf</code> belum terpasang di folder <code>vendor/</code> pada environment ini. Jalankan <code>composer install</code> di direktori <code>C:\xampp\htdocs\payroll-pbs</code> agar tombol cetak/unduh PDF aktif penuh.
  </div>
<?php endif; ?>

<div class="alert alert-success py-2 small">
  <div><i class="bi bi-patch-check-fill me-2"></i><strong>Sumber Data Terverifikasi Snapshot Final (Immutable):</strong></div>
  <div>Hash Slip (<code>EMPLOYEE_SLIP_SNAPSHOT</code>): <code><?= SecurityHelper::e($verifiedHash) ?></code></div>
  <div>Hash Batch (<code>FINAL_BATCH_SNAPSHOT</code>): <code><?= SecurityHelper::e($batchVerifiedHash) ?></code></div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-body p-4">
    <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3 flex-wrap gap-2">
      <div>
        <div class="fw-bold fs-5">PT. PUTRA BANGSA SEJATI</div>
        <div class="small text-muted">SLIP GAJI RESMI KARYAWAN &mdash; <?= SecurityHelper::e((string)($division['name'] ?? '')) ?></div>
      </div>
      <div class="text-end small">
        <div><strong>Periode:</strong> <?= SecurityHelper::e((string)($period['label'] ?? '')) ?></div>
        <div><strong>Kode Batch:</strong> <?= SecurityHelper::e((string)($batch['batch_code'] ?? '')) ?> (Revisi #<?= (int)($batch['revision_no'] ?? 1) ?>)</div>
      </div>
    </div>

    <div class="row g-3 small mb-4">
      <div class="col-md-6">
        <table class="table table-sm table-borderless mb-0">
          <tr><td class="text-muted" style="width:140px;">NIK</td><td>: <strong><?= SecurityHelper::e((string)($emp['nik'] ?? '-')) ?></strong></td></tr>
          <tr><td class="text-muted">Nama Lengkap</td><td>: <strong><?= SecurityHelper::e((string)($emp['full_name'] ?? '-')) ?></strong></td></tr>
          <tr><td class="text-muted">Jabatan</td><td>: <?= SecurityHelper::e((string)($emp['position'] ?? '-')) ?></td></tr>
          <tr><td class="text-muted">Status / PTKP</td><td>: <?= SecurityHelper::e((string)($emp['employment_status'] ?? '-')) ?> / <?= SecurityHelper::e((string)($emp['ptkp_status'] ?? '-')) ?></td></tr>
        </table>
      </div>
      <div class="col-md-6">
        <table class="table table-sm table-borderless mb-0">
          <tr><td class="text-muted" style="width:155px;">Hari Aktif / Prorata</td><td>: <?= (int)($pay['active_span_days'] ?? 0) ?> / <?= (int)($pay['total_period_days'] ?? 0) ?> hari (<?= SecurityHelper::e((string)($pay['prorate_ratio'] ?? '1')) ?>)</td></tr>
          <tr><td class="text-muted">Menit Kerja Efektif</td><td>: <?= number_format((int)($pay['effective_work_minutes'] ?? 0)) ?> menit</td></tr>
          <tr><td class="text-muted">Rekening Transfer</td><td>: <?= is_array($bank) ? SecurityHelper::e($bank['bank_name'] . ' — ' . $bank['account_number'] . ' (' . $bank['account_holder_name'] . ')') : 'Belum ada rekening aktif' ?></td></tr>
        </table>
      </div>
    </div>

    <div class="row g-3 mb-4">
      <div class="col-md-6">
        <h3 class="h6 fw-bold text-success mb-2">Rincian Pendapatan (Earning)</h3>
        <table class="table table-sm table-bordered mb-0 small">
          <thead class="table-light">
            <tr><th>Komponen</th><th class="text-end">Nominal</th></tr>
          </thead>
          <tbody>
            <?php foreach ($earnings as $it): ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= SecurityHelper::e((string)$it['item_name']) ?></div>
                  <?php if (!empty($it['formula_note'])): ?><div class="text-muted"><?= SecurityHelper::e((string)$it['formula_note']) ?></div><?php endif; ?>
                </td>
                <td class="text-end"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-light">
            <tr>
              <th>Total Pendapatan Bruto</th>
              <th class="text-end"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['gross_income'] ?? '0'))) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>

      <div class="col-md-6">
        <h3 class="h6 fw-bold text-danger mb-2">Rincian Potongan (Deduction)</h3>
        <table class="table table-sm table-bordered mb-0 small">
          <thead class="table-light">
            <tr><th>Komponen</th><th class="text-end">Nominal</th></tr>
          </thead>
          <tbody>
            <?php if ($deductions === []): ?>
              <tr><td colspan="2" class="text-center text-muted">Tidak ada potongan</td></tr>
            <?php else: ?>
              <?php foreach ($deductions as $it): ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= SecurityHelper::e((string)$it['item_name']) ?></div>
                    <?php if (!empty($it['formula_note'])): ?><div class="text-muted"><?= SecurityHelper::e((string)$it['formula_note']) ?></div><?php endif; ?>
                  </td>
                  <td class="text-end text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
          <tfoot class="table-light">
            <tr>
              <th>Total Potongan</th>
              <th class="text-end text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['total_deductions'] ?? '0'))) ?></th>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>

    <div class="border rounded p-3 bg-primary-subtle d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <div>
        <div class="fw-bold">GAJI BERSIH YANG DITRANSFER (NET PAY)</div>
        <div class="small text-muted">Penyesuaian pembulatan: <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['rounding_adjustment'] ?? '0'))) ?></div>
      </div>
      <div class="fs-3 fw-bold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['net_pay'] ?? '0'))) ?></div>
    </div>

    <div class="border rounded p-3 bg-light small">
      <div class="fw-semibold mb-1">Informasi Non-Transfer (Tidak Termasuk Transfer Gaji):</div>
      <div>&bull; Tanggungan BPJS Perusahaan: TK <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['bpjs_tk_employer'] ?? '0'))) ?> + Kesehatan <?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['bpjs_kes_employer'] ?? '0'))) ?> = <strong><?= SecurityHelper::e(FormatHelper::rupiah($employerBpjsTotal)) ?></strong></div>
      <div>&bull; SPD Dibayar Terpisah (Saluran SEPARATE): <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)($pay['separate_spd_amount'] ?? '0'))) ?></strong> (<?= count($separateSpd) ?> transaksi)</div>
      <?php if (!empty($pph21Meta['enabled'])): ?>
        <div>&bull; Info Pajak PPh 21: <?= SecurityHelper::e((string)($pph21Meta['note'] ?? '')) ?></div>
      <?php endif; ?>
    </div>
  </div>
</div>
