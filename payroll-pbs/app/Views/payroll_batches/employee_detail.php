<?php

use App\Core\View;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$batchId = (int)$batch['id'];
$payrollId = (int)$payroll['id'];
$earnings = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'EARNING'));
$deductions = array_values(array_filter($items, static fn(array $i): bool => (string)$i['category'] === 'DEDUCTION'));
$warnings = is_array($calcMeta['warnings'] ?? null) ? $calcMeta['warnings'] : [];
$pph21Meta = is_array($calcMeta['pph21'] ?? null) ? $calcMeta['pph21'] : [];
$employerBpjsTotal = DecimalHelper::add((string)$payroll['bpjs_tk_employer'], (string)$payroll['bpjs_kes_employer'], 2);
$isFinalOrPaid = in_array((string)$batch['status'], ['FINALIZED', 'PAID'], true) && (int)$payroll['is_current'] === 1;
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '?rev=' . (int)$payroll['revision_no'])) ?>" class="text-decoration-none small">
      &larr; Kembali ke Batch <?= SecurityHelper::e((string)($batch['batch_code'] ?? ('#' . $batchId))) ?>
    </a>
    <h1 class="h4 mb-1 mt-1">
      Rincian Kalkulasi Gaji — <?= SecurityHelper::e($payroll['full_name']) ?>
    </h1>
    <div class="small text-muted">
      NIK: <strong><?= SecurityHelper::e($payroll['nik']) ?></strong> &bull;
      Divisi: <strong><?= SecurityHelper::e($payroll['division_name']) ?></strong> &bull;
      Periode: <strong><?= SecurityHelper::e($payroll['period_label']) ?></strong> &bull;
      Revisi: <strong>#<?= (int)$payroll['revision_no'] ?></strong>
    </div>
  </div>
  <div class="d-flex gap-2">
    <?php if ($isFinalOrPaid): ?>
      <a href="<?= SecurityHelper::e(View::url('/payslips/' . $payrollId)) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-file-earmark-text me-1"></i>Lihat Slip Resmi
      </a>
      <a href="<?= SecurityHelper::e(View::url('/payslips/' . $payrollId . '/pdf?download=1')) ?>" class="btn btn-danger btn-sm">
        <i class="bi bi-file-earmark-pdf me-1"></i>Unduh Slip PDF
      </a>
    <?php endif; ?>
  </div>
</div>

<?php if ($verifiedSlipHash !== null): ?>
  <div class="alert alert-success py-2 small">
    <i class="bi bi-patch-check-fill me-2"></i>
    <strong>Snapshot Slip Terverifikasi (SHA-256):</strong> <code><?= SecurityHelper::e($verifiedSlipHash) ?></code>
  </div>
<?php elseif ($slipVerifyError !== null): ?>
  <div class="alert alert-danger small">
    <i class="bi bi-exclamation-octagon-fill me-2"></i><?= SecurityHelper::e($slipVerifyError) ?>
  </div>
<?php endif; ?>

<?php if ($warnings !== []): ?>
  <div class="alert alert-warning small">
    <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill me-2"></i>Catatan &amp; Peringatan Validasi:</div>
    <ul class="mb-0 ps-3">
      <?php foreach ($warnings as $w): ?>
        <li><?= SecurityHelper::e($w) ?></li>
      <?php endforeach; ?>
    </ul>
  </div>
<?php endif; ?>

<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Parameter Karyawan, Prorata &amp; Menit Kerja</div>
      <div class="card-body">
        <dl class="row small mb-0">
          <dt class="col-sm-5 text-muted">Jabatan / Status Kerja</dt>
          <dd class="col-sm-7"><?= SecurityHelper::e($payroll['position']) ?> (<?= SecurityHelper::e(FormatHelper::employeeStatusLabel((string)$payroll['employment_status'])) ?>)</dd>
          <dt class="col-sm-5 text-muted">Rentang Aktif di Periode</dt>
          <dd class="col-sm-7">
            <?= SecurityHelper::e(FormatHelper::dateId((string)($calcMeta['active_start_date'] ?? $payroll['start_date']))) ?> s.d.
            <?= SecurityHelper::e(FormatHelper::dateId((string)($calcMeta['active_end_date'] ?? $payroll['end_date']))) ?>
            (<strong><?= (int)$payroll['active_span_days'] ?>/<?= (int)$payroll['total_period_days'] ?> hari</strong>)
          </dd>
          <dt class="col-sm-5 text-muted">Rasio Prorata</dt>
          <dd class="col-sm-7"><?= SecurityHelper::e(number_format((float)$payroll['prorate_ratio'] * 100, 2)) ?>% (<code><?= SecurityHelper::e((string)$payroll['prorate_ratio']) ?></code>)</dd>
          <dt class="col-sm-5 text-muted">Menit Kerja Pembagi</dt>
          <dd class="col-sm-7">
            <?= number_format((int)$payroll['effective_work_minutes']) ?> menit
            <span class="badge bg-light text-dark border ms-1"><?= SecurityHelper::e((string)($calcMeta['work_minutes_source'] ?? '-')) ?></span>
          </dd>
          <dt class="col-sm-5 text-muted">Rekap Operasional Approved</dt>
          <dd class="col-sm-7">
            Lembur: <strong><?= (int)($calcMeta['total_overtime_minutes'] ?? 0) ?> mnt</strong> &bull;
            Telat: <strong><?= (int)($calcMeta['total_late_minutes'] ?? 0) ?> mnt</strong> &bull;
            Absen: <strong><?= SecurityHelper::e((string)($calcMeta['total_absent_days'] ?? '0')) ?> hr</strong>
          </dd>
          <dt class="col-sm-5 text-muted">Status PPh 21</dt>
          <dd class="col-sm-7">
            <?= SecurityHelper::e((string)($pph21Meta['note'] ?? 'Nonaktif')) ?>
            <?php if (!empty($pph21Meta['enabled']) && !empty($pph21Meta['needs_validation'])): ?>
              <span class="badge bg-warning text-dark ms-1">Perlu Validasi</span>
            <?php endif; ?>
          </dd>
        </dl>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Ringkasan Nominal &amp; Rekening Bank Tujuan</div>
      <div class="card-body">
        <dl class="row small mb-0">
          <dt class="col-sm-5 text-muted">Gaji Pokok (Snapshot)</dt>
          <dd class="col-sm-7"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['base_salary_snapshot'])) ?></dd>
          <dt class="col-sm-5 text-muted">Total Gaji Tetap</dt>
          <dd class="col-sm-7"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['fixed_salary_total'])) ?></dd>
          <dt class="col-sm-5 text-muted">Total Pendapatan Bruto</dt>
          <dd class="col-sm-7 fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['gross_income'])) ?></dd>
          <dt class="col-sm-5 text-muted">Total Potongan</dt>
          <dd class="col-sm-7 fw-semibold text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['total_deductions'])) ?></dd>
          <dt class="col-sm-5 text-muted">Penyesuaian Pembulatan</dt>
          <dd class="col-sm-7"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['rounding_adjustment'])) ?></dd>
          <dt class="col-sm-5 text-muted">Gaji Bersih Ditransfer</dt>
          <dd class="col-sm-7 fs-5 fw-bold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['net_pay'])) ?></dd>
          <dt class="col-sm-5 text-muted">Rekening Bank Snapshot</dt>
          <dd class="col-sm-7">
            <?php if (is_array($bankSnapshot)): ?>
              <strong><?= SecurityHelper::e((string)$bankSnapshot['bank_name']) ?></strong> &bull;
              <?= SecurityHelper::e((string)$bankSnapshot['account_number']) ?><br>
              <span class="text-muted">a.n. <?= SecurityHelper::e((string)$bankSnapshot['account_holder_name']) ?></span>
            <?php else: ?>
              <span class="text-danger">Belum ada rekening bank aktif saat snapshot dibuat.</span>
            <?php endif; ?>
          </dd>
        </dl>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold text-success">
        <i class="bi bi-plus-circle me-2"></i>Komponen Pendapatan (EARNING)
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr><th>Komponen</th><th>Qty / Tarif</th><th>Formula</th><th class="text-end">Nominal</th></tr>
            </thead>
            <tbody>
              <?php if ($earnings === []): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">Tidak ada item pendapatan.</td></tr>
              <?php else: ?>
                <?php foreach ($earnings as $it): ?>
                  <tr>
                    <td class="small">
                      <div class="fw-semibold"><?= SecurityHelper::e($it['item_name']) ?></div>
                      <span class="badge bg-light text-dark border"><?= SecurityHelper::e($it['item_code']) ?></span>
                      <?php if (!empty($it['is_prorated'])): ?><span class="badge bg-info-subtle text-info">Prorata</span><?php endif; ?>
                    </td>
                    <td class="small"><?= SecurityHelper::e((string)$it['quantity']) ?> &times; <?= SecurityHelper::e(FormatHelper::rupiah((string)$it['rate'])) ?></td>
                    <td class="small text-muted"><?= SecurityHelper::e((string)($it['formula_note'] ?? '-')) ?></td>
                    <td class="text-end small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            <tfoot class="table-light">
              <tr>
                <th colspan="3" class="text-end small">Total Pendapatan Bruto</th>
                <th class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['gross_income'])) ?></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold text-danger">
        <i class="bi bi-dash-circle me-2"></i>Komponen Potongan (DEDUCTION)
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr><th>Komponen</th><th>Qty / Tarif</th><th>Formula</th><th class="text-end">Nominal</th></tr>
            </thead>
            <tbody>
              <?php if ($deductions === []): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">Tidak ada item potongan pada periode ini.</td></tr>
              <?php else: ?>
                <?php foreach ($deductions as $it): ?>
                  <tr>
                    <td class="small">
                      <div class="fw-semibold"><?= SecurityHelper::e($it['item_name']) ?></div>
                      <span class="badge bg-light text-dark border"><?= SecurityHelper::e($it['item_code']) ?></span>
                    </td>
                    <td class="small"><?= SecurityHelper::e((string)$it['quantity']) ?> &times; <?= SecurityHelper::e(FormatHelper::rupiah((string)$it['rate'])) ?></td>
                    <td class="small text-muted"><?= SecurityHelper::e((string)($it['formula_note'] ?? '-')) ?></td>
                    <td class="text-end small fw-semibold text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$it['amount'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            <tfoot class="table-light">
              <tr>
                <th colspan="3" class="text-end small">Total Potongan</th>
                <th class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['total_deductions'])) ?></th>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Kotak Informasi Non-Transfer -->
<div class="card border-0 shadow-sm bg-light">
  <div class="card-header bg-white fw-semibold">
    <i class="bi bi-info-circle me-2 text-secondary"></i>Informasi Non-Transfer (Tidak Masuk Total Gaji Bersih)
  </div>
  <div class="card-body small">
    <div class="row g-3">
      <div class="col-md-5">
        <div class="fw-semibold mb-1">Tanggungan BPJS Perusahaan:</div>
        <div>BPJS Ketenagakerjaan Perusahaan: <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['bpjs_tk_employer'])) ?></strong></div>
        <div>BPJS Kesehatan Perusahaan: <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['bpjs_kes_employer'])) ?></strong></div>
        <div class="mt-1">Total Iuran Perusahaan: <strong><?= SecurityHelper::e(FormatHelper::rupiah($employerBpjsTotal)) ?></strong></div>
      </div>
      <div class="col-md-7">
        <div class="fw-semibold mb-1">SPD Dibayar Terpisah (Total Info: <?= SecurityHelper::e(FormatHelper::rupiah((string)$payroll['separate_spd_amount'])) ?>):</div>
        <?php if ($separateSpds === []): ?>
          <div class="text-muted">Tidak ada SPD saluran terpisah pada periode ini.</div>
        <?php else: ?>
          <ul class="mb-0 ps-3">
            <?php foreach ($separateSpds as $sp): ?>
              <li>
                <strong><?= SecurityHelper::e($sp['spd_number']) ?></strong> (<?= SecurityHelper::e($sp['spd_category']) ?> — <?= SecurityHelper::e($sp['destination']) ?>):
                <?= SecurityHelper::e(FormatHelper::rupiah((string)$sp['amount'])) ?> [Status: <?= SecurityHelper::e($sp['status']) ?>]
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>
