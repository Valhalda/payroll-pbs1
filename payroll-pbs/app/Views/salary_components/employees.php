<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0"><i class="bi bi-cash-stack me-2 text-primary"></i>Komponen Gaji Karyawan</h2>
    <small class="text-muted">Ringkasan penetapan komponen gaji tetap dan variabel per karyawan sesuai divisi.</small>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= SecurityHelper::e(View::url('/salary-components')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-list-check me-1"></i>Master Komponen
    </a>
    <a href="<?= SecurityHelper::e(View::url('/payroll-simulation')) ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-calculator me-1"></i>Simulasi Komponen
    </a>
  </div>
</div>

<!-- Filter Bar -->
<div class="card pbs-card mb-3">
  <div class="card-body py-3">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/salary-components/employees')) ?>" class="row g-2 align-items-end">
      <?php if ($scopedDivisionId === null): ?>
        <div class="col-12 col-md-4">
          <label class="form-label small fw-semibold mb-1">Divisi</label>
          <select name="filter_division_id" class="form-select form-select-sm">
            <option value="">Semua Divisi</option>
            <?php foreach ($divisions as $div): ?>
              <option value="<?= (int)$div['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$div['id'] ? 'selected' : '' ?>>
                <?= SecurityHelper::e($div['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="col-12 col-md-4">
        <label class="form-label small fw-semibold mb-1">Status Karyawan</label>
        <select name="status" class="form-select form-select-sm">
          <option value="ACTIVE" <?= ($filters['employment_status'] ?? 'ACTIVE') === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
          <option value="INACTIVE" <?= ($filters['employment_status'] ?? '') === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif / Arsip</option>
          <option value="RESIGNED" <?= ($filters['employment_status'] ?? '') === 'RESIGNED' ? 'selected' : '' ?>>Resign</option>
          <option value="ALL" <?= ($filters['employment_status'] ?? '') === 'ALL' ? 'selected' : '' ?>>Semua Status</option>
        </select>
      </div>

      <div class="col-12 col-md-4 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1"></i>Terapkan</button>
        <a href="<?= SecurityHelper::e(View::url('/salary-components/employees')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card pbs-card">
  <div class="card-body">
    <div class="table-responsive">
      <table id="pbsEmpSalarySummaryTable" class="table table-hover align-middle w-100">
        <thead class="table-light">
          <tr>
            <th>NIK</th>
            <th>Nama Karyawan</th>
            <th>Divisi &amp; Jabatan</th>
            <th>Komponen Aktif</th>
            <th>Gaji Pokok</th>
            <th>Total Gaji Tetap</th>
            <th>PTKP &amp; BPJS</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($employees as $emp): ?>
            <tr>
              <td><code><?= SecurityHelper::e($emp['nik']) ?></code></td>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($emp['full_name']) ?></div>
                <span class="badge <?= SecurityHelper::e(FormatHelper::employeeStatusBadgeClass($emp['employment_status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::employeeStatusLabel($emp['employment_status'])) ?>
                </span>
              </td>
              <td>
                <span class="badge <?= $emp['division_code'] === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
                  <?= SecurityHelper::e($emp['division_name']) ?>
                </span>
                <div class="small text-muted mt-1"><?= SecurityHelper::e($emp['position']) ?></div>
              </td>
              <td>
                <span class="badge bg-light text-dark border"><?= (int)$emp['active_component_count'] ?> komponen</span>
              </td>
              <td class="text-nowrap fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($emp['base_salary'])) ?></td>
              <td class="text-nowrap fw-semibold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($emp['fixed_salary_total'])) ?></td>
              <td class="small">
                <div>PTKP: <strong><?= SecurityHelper::e($emp['ptkp_status'] ?: 'Belum dikonfirmasi') ?></strong></div>
                <div class="text-muted">
                  BPJS TK: <?= !empty($emp['bpjs_tk_enabled']) ? 'Ya' : 'Tidak' ?> |
                  Kes: <?= !empty($emp['bpjs_kes_enabled']) ? 'Ya' : 'Tidak' ?>
                </div>
              </td>
              <td class="text-nowrap">
                <a href="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'] . '/salary-components')) ?>" class="btn btn-primary btn-sm">
                  <i class="bi bi-sliders me-1"></i>Kelola Komponen
                </a>
                <a href="<?= SecurityHelper::e(View::url('/payroll-simulation?employee_id=' . (int)$emp['id'])) ?>" class="btn btn-outline-secondary btn-sm">
                  <i class="bi bi-calculator"></i>
                </a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
