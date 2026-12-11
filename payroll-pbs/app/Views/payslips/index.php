<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Slip Gaji Resmi &amp; Unduh PDF (A4)</h1>
    <p class="text-muted small mb-0">Slip gaji resmi hanya diterbitkan dari snapshot final terverifikasi SHA-256 pada batch berstatus FINALIZED atau PAID.</p>
  </div>
  <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="btn btn-outline-primary btn-sm">
    <i class="bi bi-folder2-open me-1"></i>Lihat Batch Payroll
  </a>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/payslips')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-md-3">
          <label class="form-label small mb-1">Divisi</label>
          <select name="division_id" class="form-select form-select-sm">
            <option value="">Semua Divisi</option>
            <?php foreach ($divisions as $div): ?>
              <option value="<?= (int)$div['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$div['id'] ? 'selected' : '' ?>>
                <?= SecurityHelper::e($div['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="col-md-4">
        <label class="form-label small mb-1">Periode Kerja</label>
        <select name="payroll_period_id" class="form-select form-select-sm">
          <option value="">Semua Periode</option>
          <?php foreach ($periods as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($filters['payroll_period_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= SecurityHelper::e($p['period_label'] . ($isDirektur ? ' (' . $p['division_code'] . ')' : '')) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/payslips')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsPayslipsTable">
        <thead class="table-light">
          <tr>
            <th>NIK &amp; Karyawan</th>
            <th>Divisi &amp; Periode</th>
            <th>Batch / Revisi</th>
            <th class="text-end">Pendapatan Bruto</th>
            <th class="text-end">Potongan</th>
            <th class="text-end">Gaji Bersih</th>
            <th>Verifikasi Snapshot</th>
            <th>Status Bayar</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payslips as $ps): ?>
            <?php $pId = (int)$ps['id']; ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($ps['full_name']) ?></div>
                <div class="small text-muted"><?= SecurityHelper::e($ps['nik']) ?> &bull; <?= SecurityHelper::e($ps['position']) ?></div>
              </td>
              <td class="small">
                <span class="badge bg-light text-dark border"><?= SecurityHelper::e($ps['division_code']) ?></span>
                <div class="fw-semibold mt-1"><?= SecurityHelper::e($ps['period_label']) ?></div>
              </td>
              <td class="small">
                <div><?= SecurityHelper::e((string)($ps['batch_code'] ?? ('BATCH-' . $ps['batch_id']))) ?></div>
                <span class="badge bg-light text-dark border">Rev #<?= (int)$ps['revision_no'] ?></span>
              </td>
              <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$ps['gross_income'])) ?></td>
              <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$ps['total_deductions'])) ?></td>
              <td class="text-end fw-bold small text-primary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$ps['net_pay'])) ?></td>
              <td class="small">
                <?php if (!empty($ps['verified_slip_hash'])): ?>
                  <span class="badge bg-success-subtle text-success border border-success"><i class="bi bi-patch-check me-1"></i>SHA-256</span>
                  <div class="text-muted"><code><?= SecurityHelper::e(substr((string)$ps['verified_slip_hash'], 0, 12)) ?>...</code></div>
                <?php else: ?>
                  <span class="badge bg-warning text-dark">Belum ada snapshot</span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$ps['payment_status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::paymentStatusLabel((string)$ps['payment_status'])) ?>
                </span>
              </td>
              <td class="text-end text-nowrap">
                <a href="<?= SecurityHelper::e(View::url('/payslips/' . $pId)) ?>" class="btn btn-outline-primary btn-sm">
                  <i class="bi bi-eye me-1"></i>Lihat Slip
                </a>
                <a href="<?= SecurityHelper::e(View::url('/payslips/' . $pId . '/pdf?download=1')) ?>" class="btn btn-danger btn-sm" title="Unduh Slip PDF">
                  <i class="bi bi-file-earmark-pdf me-1"></i>PDF
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
