<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">SPD (Surat Perjalanan Dinas)</h1>
    <p class="text-muted small mb-0">Kelola pengajuan Reimburse &amp; Uang Muka (Advance), LPJ selisih (SPD Gantungan / Reimburse), bukti nota, serta pencatatan pembayaran terpisah.</p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreateSpdModal">
    <i class="bi bi-plus-lg me-1"></i>Ajukan SPD Baru
  </button>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/spd')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-md-2">
          <label class="form-label small mb-1">Divisi</label>
          <select name="division_id" class="form-select form-select-sm">
            <option value="">Semua Divisi</option>
            <?php foreach ($divisions as $div): ?>
              <option value="<?= (int)$div['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$div['id'] ? 'selected' : '' ?>><?= SecurityHelper::e($div['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="col-md-3">
        <label class="form-label small mb-1">Periode Kerja</label>
        <select name="payroll_period_id" class="form-select form-select-sm">
          <option value="">Semua Periode</option>
          <?php foreach ($allPeriods as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($filters['payroll_period_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' (' . $p['division_code'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Kategori</label>
        <select name="spd_category" class="form-select form-select-sm">
          <option value="">Semua</option>
          <option value="REIMBURSE" <?= ($filters['spd_category'] ?? '') === 'REIMBURSE' ? 'selected' : '' ?>>REIMBURSE</option>
          <option value="ADVANCE" <?= ($filters['spd_category'] ?? '') === 'ADVANCE' ? 'selected' : '' ?>>ADVANCE (Uang Muka)</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua</option>
          <?php foreach (['DRAFT', 'APPROVED', 'DISBURSED', 'SETTLED', 'INCLUDED_IN_PAYROLL', 'PAID_SEPARATELY', 'REJECTED', 'CANCELLED'] as $st): ?>
            <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/spd')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsSpdTable">
        <thead class="table-light">
          <tr>
            <th>No. SPD</th>
            <th>Karyawan</th>
            <th>Tujuan &amp; Tanggal</th>
            <th>Kategori &amp; Saluran</th>
            <th>Nominal</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($spdList as $s): ?>
            <tr>
              <td class="small fw-semibold">
                <a href="<?= SecurityHelper::e(View::url('/spd/' . (int)$s['id'])) ?>" class="text-decoration-none">
                  <?= SecurityHelper::e($s['spd_number']) ?>
                </a>
                <div class="text-muted fw-normal"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$s['period_year'], (int)$s['period_month'])) ?></div>
              </td>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($s['full_name']) ?></div>
                <div class="small text-muted"><?= SecurityHelper::e($s['nik']) ?> &bull; <?= SecurityHelper::e($s['division_name']) ?></div>
              </td>
              <td class="small">
                <div class="fw-semibold"><?= SecurityHelper::e($s['destination']) ?></div>
                <div class="text-muted"><?= SecurityHelper::e(FormatHelper::dateId($s['departure_date'])) ?> - <?= SecurityHelper::e(FormatHelper::dateId($s['return_date'])) ?></div>
              </td>
              <td class="small">
                <span class="badge bg-light text-dark border"><?= SecurityHelper::e($s['spd_category']) ?></span>
                <div class="text-muted mt-1">Saluran: <strong><?= SecurityHelper::e($s['payment_channel']) ?></strong></div>
                <?php if (!empty($s['settlement_direction']) && $s['settlement_direction'] !== 'EVEN'): ?>
                  <div class="text-primary">LPJ: <?= SecurityHelper::e($s['settlement_direction']) ?></div>
                <?php endif; ?>
              </td>
              <td class="small">
                <div class="fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($s['amount'])) ?></div>
                <?php if ($s['settled_realized_amount'] !== null && (string)$s['settlement_status'] !== 'PENDING_REPORT'): ?>
                  <div class="text-muted">Realisasi: <?= SecurityHelper::e(FormatHelper::rupiah($s['settled_realized_amount'])) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$s['status']) ?>">
                  <?= SecurityHelper::e(FormatHelper::operationalStatusLabel((string)$s['status'])) ?>
                </span>
              </td>
              <td class="text-end">
                <a href="<?= SecurityHelper::e(View::url('/spd/' . (int)$s['id'])) ?>" class="btn btn-outline-primary btn-sm">
                  Kelola / Detail
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Ajukan SPD -->
<div class="modal fade" id="pbsCreateSpdModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/spd')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($idempotencyToken) ?>">
      <div class="modal-header">
        <h5 class="modal-title">Ajukan SPD Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Periode Kerja (OPEN) <span class="text-danger">*</span></label>
          <select name="payroll_period_id" class="form-select" required>
            <option value="">-- Pilih Periode OPEN --</option>
            <?php foreach ($openPeriods as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' — ' . $p['division_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Karyawan <span class="text-danger">*</span></label>
          <select name="employee_id" class="form-select" required>
            <option value="">-- Pilih Karyawan --</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>"><?= SecurityHelper::e($emp['nik'] . ' — ' . $emp['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Kategori SPD <span class="text-danger">*</span></label>
          <select name="spd_category" id="spd_create_category" class="form-select" required>
            <option value="REIMBURSE">REIMBURSE (Penggantian)</option>
            <option value="ADVANCE">ADVANCE (Uang Muka)</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Saluran Pembayaran <span class="text-danger">*</span></label>
          <select name="payment_channel" id="spd_create_channel" class="form-select" required>
            <option value="SEPARATE">SEPARATE (Terpisah dari Gaji)</option>
            <option value="PAYROLL">PAYROLL (Ikut Batch Gaji Phase 6)</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Nominal (Rp) <span class="text-danger">*</span></label>
          <input type="number" name="amount" class="form-control" min="1000" step="100" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tanggal Berangkat <span class="text-danger">*</span></label>
          <input type="date" name="departure_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tanggal Kembali <span class="text-danger">*</span></label>
          <input type="date" name="return_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Kota / Tujuan <span class="text-danger">*</span></label>
          <input type="text" name="destination" class="form-control" maxlength="150" required placeholder="Contoh: Surabaya">
        </div>
        <div class="col-12">
          <label class="form-label">Keperluan Dinas <span class="text-danger">*</span></label>
          <textarea name="purpose" class="form-control" rows="2" required placeholder="Jelaskan keperluan perjalanan dinas"></textarea>
        </div>
        <div class="col-md-6">
          <label class="form-label">Bukti / Surat Tugas (JPG/PNG/WEBP/PDF max 3MB)</label>
          <input type="file" name="receipt_file" class="form-control" accept=".jpg,.jpeg,.png,.webp,.pdf">
        </div>
        <div class="col-md-6">
          <label class="form-label">Catatan Tambahan</label>
          <input type="text" name="notes" class="form-control" maxlength="500">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Pengajuan SPD</button>
      </div>
    </form>
  </div>
</div>
