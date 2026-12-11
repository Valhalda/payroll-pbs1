<?php

use App\Core\View;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);

$totalBatches = count($batches);
$awaitingApproval = 0;
$readyToFinalize = 0;
$finalizedNetSum = '0.00';
foreach ($batches as $b) {
    $st = (string)$b['status'];
    if ($st === 'SUBMITTED') {
        $awaitingApproval++;
    } elseif ($st === 'APPROVED') {
        $readyToFinalize++;
    }
    if (in_array($st, ['FINALIZED', 'PAID'], true)) {
        $finalizedNetSum = DecimalHelper::add($finalizedNetSum, (string)$b['total_net_pay'], 2);
    }
}
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Pemrosesan &amp; Persetujuan Batch Payroll</h1>
    <p class="text-muted small mb-0">Buat batch kalkulasi gaji (DRAFT), ajukan ke Direktur, setujui, finalisasi ke snapshot SHA-256 &amp; potong kasbon secara atomik.</p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreateBatchModal" <?= empty($eligibleCreatePeriods) ? 'disabled title="Seluruh periode pada scope Anda sudah memiliki batch payroll"' : '' ?>>
    <i class="bi bi-plus-circle me-1"></i>Buat Batch Payroll (DRAFT)
  </button>
</div>

<div class="row g-3 mb-3">
  <div class="col-6 col-lg-3">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small fw-semibold">Total Batch Terdaftar</div>
        <div class="fs-4 fw-bold mt-1"><?= $totalBatches ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small fw-semibold">Menunggu Approval Direktur</div>
        <div class="fs-4 fw-bold mt-1 text-primary"><?= $awaitingApproval ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small fw-semibold">Disetujui (Siap Finalisasi)</div>
        <div class="fs-4 fw-bold mt-1 text-info"><?= $readyToFinalize ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small fw-semibold">Total Net Gaji Terfinalisasi</div>
        <div class="fs-5 fw-bold mt-1 text-success"><?= SecurityHelper::e(FormatHelper::rupiah($finalizedNetSum)) ?></div>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="row g-2 align-items-end">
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
      <div class="col-md-3">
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
        <label class="form-label small mb-1">Status Batch</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <?php foreach (['DRAFT', 'SUBMITTED', 'REVISION_REQUIRED', 'APPROVED', 'FINALIZED', 'PAID', 'REOPENED'] as $st): ?>
            <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>>
              <?= SecurityHelper::e(FormatHelper::batchStatusLabel($st)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsPayrollBatchesTable">
        <thead class="table-light">
          <tr>
            <th>Kode Batch</th>
            <th>Divisi</th>
            <th>Periode</th>
            <th class="text-center">Rev</th>
            <th class="text-center">Karyawan</th>
            <th class="text-end">Total Pendapatan</th>
            <th class="text-end">Total Potongan</th>
            <th class="text-end">Total Gaji Bersih</th>
            <th>Status Batch</th>
            <th>Status Bayar</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($batches as $b): ?>
            <tr>
              <td>
                <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$b['id'])) ?>" class="fw-semibold text-decoration-none">
                  <?= SecurityHelper::e((string)($b['batch_code'] ?? ('BATCH-' . $b['id']))) ?>
                </a>
                <?php if (DecimalHelper::isPositive((string)($b['total_separate_spd_info'] ?? '0'))): ?>
                  <div class="small text-muted">Info SPD Terpisah: <?= SecurityHelper::e(FormatHelper::rupiah((string)$b['total_separate_spd_info'])) ?></div>
                <?php endif; ?>
              </td>
              <td><span class="badge bg-light text-dark border"><?= SecurityHelper::e($b['division_code']) ?></span></td>
              <td class="small">
                <div class="fw-semibold"><?= SecurityHelper::e($b['period_label']) ?></div>
                <span class="badge <?= (string)$b['period_status'] === 'CLOSED' ? 'bg-secondary' : 'bg-success-subtle text-success' ?>"><?= SecurityHelper::e($b['period_status']) ?></span>
              </td>
              <td class="text-center"><span class="badge bg-light text-dark border">#<?= (int)$b['current_revision_no'] ?></span></td>
              <td class="text-center"><?= (int)$b['total_employees'] ?></td>
              <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$b['total_gross'])) ?></td>
              <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$b['total_deductions'])) ?></td>
              <td class="text-end fw-bold text-primary small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$b['total_net_pay'])) ?></td>
              <td>
                <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass((string)$b['status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::batchStatusLabel((string)$b['status'])) ?>
                </span>
              </td>
              <td>
                <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$b['payment_status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::paymentStatusLabel((string)$b['payment_status'])) ?>
                </span>
              </td>
              <td class="text-end text-nowrap">
                <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$b['id'])) ?>" class="btn btn-outline-primary btn-sm">
                  <i class="bi bi-eye me-1"></i>Detail Batch
                </a>
                <?php if (in_array((string)$b['status'], ['FINALIZED', 'PAID'], true)): ?>
                  <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . (int)$b['id'])) ?>" class="btn btn-outline-success btn-sm" title="Pembayaran & Excel">
                    <i class="bi bi-bank"></i>
                  </a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Buat Batch Payroll DRAFT -->
<div class="modal fade" id="pbsCreateBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/create')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-calculator me-2 text-primary"></i>Buat Batch Payroll Baru (DRAFT)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <?php if (empty($eligibleCreatePeriods)): ?>
          <div class="alert alert-warning small mb-0">
            Tidak ada periode kerja yang tersedia untuk dibuatkan batch baru. Buat periode baru terlebih dahulu di menu <strong>Periode Kerja</strong>.
          </div>
        <?php else: ?>
          <div class="mb-3">
            <label class="form-label">Pilih Periode Kerja <span class="text-danger">*</span></label>
            <select name="payroll_period_id" class="form-select" required>
              <option value="">-- Pilih Periode --</option>
              <?php foreach ($eligibleCreatePeriods as $ep): ?>
                <option value="<?= (int)$ep['id'] ?>">
                  <?= SecurityHelper::e($ep['division_name'] . ' — ' . $ep['period_label'] . ' (' . $ep['status'] . ', ' . (int)$ep['working_days'] . ' hari kerja)') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">Perhitungan DRAFT dapat dibuat pada periode OPEN maupun CLOSED. Finalisasi mewajibkan periode berstatus CLOSED.</div>
          </div>
          <div class="mb-0">
            <label class="form-label">Catatan Pembuatan Batch</label>
            <textarea name="note" class="form-control" rows="2" maxlength="500" placeholder="Contoh: Perhitungan gaji awal bulan periode berjalan"></textarea>
          </div>
        <?php endif; ?>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary pbs-submit-btn" <?= empty($eligibleCreatePeriods) ? 'disabled' : '' ?>>
          <i class="bi bi-play-fill me-1"></i>Hitung &amp; Buat DRAFT
        </button>
      </div>
    </form>
  </div>
</div>
