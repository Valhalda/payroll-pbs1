<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$empId = (int)$employee['id'];
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Komponen Gaji — <?= SecurityHelper::e($employee['full_name']) ?></h2>
    <small class="text-muted">
      NIK: <strong><?= SecurityHelper::e($employee['nik']) ?></strong> &bull;
      <?= SecurityHelper::e($employee['division_name']) ?> &bull;
      <?= SecurityHelper::e($employee['position']) ?>
    </small>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a href="<?= SecurityHelper::e(View::url('/salary-components/employees')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Daftar Komponen Karyawan
    </a>
    <a href="<?= SecurityHelper::e(View::url('/employees/' . $empId)) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-person-badge me-1"></i>Profil Karyawan
    </a>
    <a href="<?= SecurityHelper::e(View::url('/payroll-simulation?employee_id=' . $empId)) ?>" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-calculator me-1"></i>Simulasi Gaji
    </a>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsAssignEmpCompModal">
      <i class="bi bi-plus-circle me-1"></i>Tetapkan Komponen
    </button>
  </div>
</div>

<!-- Ringkasan Nominal Aktif -->
<div class="row g-3 mb-4">
  <div class="col-md-4">
    <div class="card pbs-card h-100 border-start border-4 border-primary">
      <div class="card-body">
        <div class="small text-muted">Total Pendapatan Tetap Aktif</div>
        <div class="h5 fw-bold text-primary mb-0"><?= SecurityHelper::e(FormatHelper::rupiah($activeSummary['fixed_earning'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card pbs-card h-100 border-start border-4 border-success">
      <div class="card-body">
        <div class="small text-muted">Pendapatan Variabel Terpasang</div>
        <div class="h5 fw-bold text-success mb-0"><?= SecurityHelper::e(FormatHelper::rupiah($activeSummary['variable_earning'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-md-4">
    <div class="card pbs-card h-100 border-start border-4 border-danger">
      <div class="card-body">
        <div class="small text-muted">Potongan Berulang Terpasang</div>
        <div class="h5 fw-bold text-danger mb-0"><?= SecurityHelper::e(FormatHelper::rupiah($activeSummary['deduction'])) ?></div>
      </div>
    </div>
  </div>
</div>

<!-- Daftar Komponen Karyawan -->
<div class="card pbs-card mb-4">
  <div class="card-header bg-white py-3">
    <h3 class="h6 fw-bold mb-0"><i class="bi bi-list-ul me-2 text-primary"></i>Daftar Komponen Aktif &amp; Versi Sebelumnya</h3>
    <small class="text-muted">Perubahan nominal selalu membuat versi baru dan menutup versi lama tanpa menghapus histori.</small>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table id="pbsEmpComponentsDetailTable" class="table table-hover align-middle w-100">
        <thead class="table-light">
          <tr>
            <th>Komponen</th>
            <th>Kategori &amp; Kelompok</th>
            <th>Nominal</th>
            <th>Tanggal Efektif</th>
            <th>Status</th>
            <th>Catatan</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($components as $row): ?>
            <tr>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($row['component_name']) ?></div>
                <code><?= SecurityHelper::e($row['component_code']) ?></code>
              </td>
              <td class="small">
                <span class="badge <?= $row['component_category'] === 'EARNING' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                  <?= $row['component_category'] === 'EARNING' ? 'Pendapatan' : 'Potongan' ?>
                </span>
                <div class="text-muted mt-1"><?= SecurityHelper::e($row['component_group']) ?></div>
              </td>
              <td class="fw-bold text-nowrap"><?= SecurityHelper::e(FormatHelper::rupiah($row['amount'])) ?></td>
              <td class="small text-nowrap">
                <?= SecurityHelper::e(FormatHelper::dateId($row['effective_from'])) ?> s.d.
                <?= $row['effective_to'] ? SecurityHelper::e(FormatHelper::dateId($row['effective_to'])) : '<span class="text-success fw-semibold">Aktif Terbuka</span>' ?>
              </td>
              <td>
                <span class="badge <?= !empty($row['is_active']) ? 'bg-success' : 'bg-secondary' ?>">
                  <?= !empty($row['is_active']) ? 'Aktif' : 'Versi Ditutup' ?>
                </span>
              </td>
              <td class="small"><?= SecurityHelper::e($row['notes'] ?: '-') ?></td>
              <td class="text-nowrap">
                <?php if (!empty($row['is_active'])): ?>
                  <button type="button"
                          class="btn btn-outline-primary btn-sm btn-update-emp-comp"
                          data-comp-name="<?= SecurityHelper::e($row['component_name']) ?>"
                          data-old-amount="<?= SecurityHelper::e((string)$row['amount']) ?>"
                          data-old-from="<?= SecurityHelper::e($row['effective_from']) ?>"
                          data-action-url="<?= SecurityHelper::e(View::url('/employee-salary-components/' . (int)$row['id'] . '/update-version')) ?>">
                    <i class="bi bi-arrow-repeat"></i> Ubah Nominal (Versi Baru)
                  </button>
                  <button type="button"
                          class="btn btn-outline-danger btn-sm btn-deactivate-emp-comp"
                          data-comp-name="<?= SecurityHelper::e($row['component_name']) ?>"
                          data-action-url="<?= SecurityHelper::e(View::url('/employee-salary-components/' . (int)$row['id'] . '/deactivate')) ?>">
                    <i class="bi bi-slash-circle"></i> Nonaktifkan
                  </button>
                <?php else: ?>
                  <span class="text-muted small">Histori Terkunci</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Riwayat Perubahan Nominal Append-Only -->
<div class="card pbs-card">
  <div class="card-header bg-white py-3">
    <h3 class="h6 fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Perubahan Nominal (Append-Only)</h3>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Waktu</th>
            <th>Komponen</th>
            <th>Aksi</th>
            <th>Nominal Lama</th>
            <th>Nominal Baru</th>
            <th>Efektif</th>
            <th>Alasan</th>
            <th>Pelaku</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($histories)): ?>
            <tr><td colspan="8" class="text-center text-muted py-4">Belum ada riwayat perubahan nominal tercatat.</td></tr>
          <?php else: ?>
            <?php foreach ($histories as $h): ?>
              <tr>
                <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
                <td class="small">
                  <strong><?= SecurityHelper::e($h['component_name']) ?></strong>
                  <div><code><?= SecurityHelper::e($h['component_code']) ?></code></div>
                </td>
                <td><span class="badge bg-secondary"><?= SecurityHelper::e($h['action_type']) ?></span></td>
                <td class="small text-nowrap"><?= $h['old_amount'] !== null ? SecurityHelper::e(FormatHelper::rupiah($h['old_amount'])) : '-' ?></td>
                <td class="small text-nowrap fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($h['new_amount'])) ?></td>
                <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateId($h['effective_from'])) ?> <?= $h['effective_to'] ? 's.d. ' . SecurityHelper::e(FormatHelper::dateId($h['effective_to'])) : '' ?></td>
                <td class="small"><?= SecurityHelper::e($h['reason'] ?: '-') ?></td>
                <td class="small"><?= SecurityHelper::e($h['actor_username'] ?? 'Sistem') ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tetapkan Komponen Baru -->
<div class="modal fade" id="pbsAssignEmpCompModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/salary-components')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-plus-circle me-2 text-primary"></i>Tetapkan Komponen Gaji</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Jenis Komponen <span class="text-danger">*</span></label>
          <select name="component_type_id" class="form-select" required>
            <option value="">-- Pilih Komponen --</option>
            <?php foreach ($availableTypes as $ct): ?>
              <option value="<?= (int)$ct['id'] ?>">
                [<?= $ct['category'] === 'EARNING' ? 'Pendapatan' : 'Potongan' ?>] <?= SecurityHelper::e($ct['name']) ?> (<?= SecurityHelper::e($ct['code']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nominal (Rp) <span class="text-danger">*</span></label>
          <input type="number" step="0.01" min="0" name="amount" class="form-control" required placeholder="Contoh: 4500000">
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Berlaku Mulai <span class="text-danger">*</span></label>
            <input type="date" name="effective_from" class="form-control" value="<?= date('Y-m-d') ?>" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Berakhir (Opsional)</label>
            <input type="date" name="effective_to" class="form-control">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Alasan Penetapan</label>
          <input type="text" name="reason" class="form-control" maxlength="500" value="Penetapan komponen gaji karyawan">
        </div>
        <div>
          <label class="form-label small fw-semibold">Catatan</label>
          <textarea name="notes" rows="2" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Penetapan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Ubah Nominal (Versi Baru) -->
<div class="modal fade" id="pbsUpdateVersionEmpCompModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsUpdateVersionEmpCompForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-arrow-repeat me-2 text-primary"></i>Buat Versi Baru Komponen</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-info py-2 small">
          Komponen: <strong id="upd_emp_comp_name">-</strong><br>
          Nominal saat ini: <strong id="upd_emp_comp_old_amount">-</strong> (mulai <span id="upd_emp_comp_old_from">-</span>).<br>
          Versi lama akan ditutup otomatis pada H-1 dari tanggal efektif baru.
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nominal Baru (Rp) <span class="text-danger">*</span></label>
          <input type="number" step="0.01" min="0" name="amount" id="upd_emp_comp_new_amount" class="form-control" required>
        </div>
        <div class="row g-2 mb-3">
          <div class="col-6">
            <label class="form-label small fw-semibold">Efektif Mulai Baru <span class="text-danger">*</span></label>
            <input type="date" name="effective_from" id="upd_emp_comp_new_from" class="form-control" required>
          </div>
          <div class="col-6">
            <label class="form-label small fw-semibold">Berakhir (Opsional)</label>
            <input type="date" name="effective_to" class="form-control">
          </div>
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Alasan Perubahan <span class="text-danger">*</span></label>
          <input type="text" name="reason" class="form-control" required maxlength="500" placeholder="Contoh: Penyesuaian berkala / promosi jabatan">
        </div>
        <div>
          <label class="form-label small fw-semibold">Catatan</label>
          <textarea name="notes" rows="2" class="form-control"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Versi Baru</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Nonaktifkan Komponen Karyawan -->
<div class="modal fade" id="pbsDeactivateEmpCompModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsDeactivateEmpCompForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title text-danger"><i class="bi bi-slash-circle me-2"></i>Nonaktifkan Komponen Karyawan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Anda yakin ingin menonaktifkan komponen <strong id="deact_emp_comp_name">-</strong>?</p>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Tanggal Berakhir (Opsional, default hari ini)</label>
          <input type="date" name="effective_to" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
        </div>
        <div>
          <label class="form-label small fw-semibold">Alasan Penonaktifan</label>
          <input type="text" name="reason" class="form-control form-control-sm" maxlength="500" placeholder="Alasan penonaktifan komponen">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm">Ya, Nonaktifkan</button>
      </div>
    </form>
  </div>
</div>
