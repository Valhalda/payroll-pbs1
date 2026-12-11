<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

$isDirektur = $scopedDivisionId === null;
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0"><i class="bi bi-list-check me-2 text-primary"></i>Master Komponen Gaji</h2>
    <small class="text-muted">
      Komponen Global dikelola oleh Direktur. Pengelola divisi dapat membuat dan mengelola komponen khusus divisinya.
    </small>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= SecurityHelper::e(View::url('/salary-components/employees')) ?>" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-cash-stack me-1"></i>Komponen per Karyawan
    </a>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsAddComponentModal">
      <i class="bi bi-plus-circle me-1"></i>Tambah Komponen
    </button>
  </div>
</div>

<!-- Filter Bar -->
<div class="card pbs-card mb-3">
  <div class="card-body py-3">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/salary-components')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-12 col-md-3">
          <label class="form-label small fw-semibold mb-1">Cakupan Scope</label>
          <select name="scope" class="form-select form-select-sm">
            <option value="ALL" <?= ($filters['scope'] ?? 'ALL') === 'ALL' ? 'selected' : '' ?>>Semua (Global &amp; Divisi)</option>
            <option value="GLOBAL" <?= ($filters['scope'] ?? '') === 'GLOBAL' ? 'selected' : '' ?>>Global Perusahaan</option>
            <?php foreach ($divisions as $div): ?>
              <?php $sc = 'DIV_' . (int)$div['id']; ?>
              <option value="<?= $sc ?>" <?= ($filters['scope'] ?? '') === $sc ? 'selected' : '' ?>>
                Khusus <?= SecurityHelper::e($div['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>

      <div class="col-6 col-md-2">
        <label class="form-label small fw-semibold mb-1">Kategori</label>
        <select name="category" class="form-select form-select-sm">
          <option value="">Semua Kategori</option>
          <option value="EARNING" <?= ($filters['category'] ?? '') === 'EARNING' ? 'selected' : '' ?>>Pendapatan</option>
          <option value="DEDUCTION" <?= ($filters['category'] ?? '') === 'DEDUCTION' ? 'selected' : '' ?>>Potongan</option>
        </select>
      </div>

      <div class="col-6 col-md-3">
        <label class="form-label small fw-semibold mb-1">Kelompok</label>
        <select name="component_group" class="form-select form-select-sm">
          <option value="">Semua Kelompok</option>
          <option value="FIXED_EARNING" <?= ($filters['component_group'] ?? '') === 'FIXED_EARNING' ? 'selected' : '' ?>>Pendapatan Tetap</option>
          <option value="VARIABLE_EARNING" <?= ($filters['component_group'] ?? '') === 'VARIABLE_EARNING' ? 'selected' : '' ?>>Pendapatan Variabel</option>
          <option value="DEDUCTION" <?= ($filters['component_group'] ?? '') === 'DEDUCTION' ? 'selected' : '' ?>>Potongan</option>
        </select>
      </div>

      <div class="col-6 col-md-2">
        <label class="form-label small fw-semibold mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="ACTIVE" <?= ($filters['status'] ?? 'ACTIVE') === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
          <option value="INACTIVE" <?= ($filters['status'] ?? '') === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif</option>
          <option value="ALL" <?= ($filters['status'] ?? '') === 'ALL' ? 'selected' : '' ?>>Semua</option>
        </select>
      </div>

      <div class="col-6 col-md-2 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm flex-grow-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/salary-components')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Tabel Master Komponen -->
<div class="card pbs-card">
  <div class="card-body">
    <div class="table-responsive">
      <table id="pbsComponentsTable" class="table table-hover align-middle w-100">
        <thead class="table-light">
          <tr>
            <th>Urutan</th>
            <th>Kode</th>
            <th>Nama Komponen</th>
            <th>Scope</th>
            <th>Kategori</th>
            <th>Kelompok</th>
            <th>Metode</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($components as $comp): ?>
            <?php
              $isGlobal = $comp['division_id'] === null;
              $isSystem = !empty($comp['is_system']);
              $canManage = $isDirektur || (!$isGlobal && (int)$comp['division_id'] === (int)$scopedDivisionId);
              $groupLabel = match ($comp['component_group']) {
                  'FIXED_EARNING' => 'Pendapatan Tetap',
                  'VARIABLE_EARNING' => 'Pendapatan Variabel',
                  default => 'Potongan',
              };
            ?>
            <tr>
              <td><?= (int)$comp['sort_order'] ?></td>
              <td>
                <code><?= SecurityHelper::e($comp['code']) ?></code>
                <?php if ($isSystem): ?>
                  <span class="badge bg-dark ms-1">Sistem</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($comp['name']) ?></div>
                <?php if (!empty($comp['description'])): ?>
                  <div class="small text-muted"><?= SecurityHelper::e($comp['description']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($isGlobal): ?>
                  <span class="badge bg-secondary">Global Perusahaan</span>
                <?php else: ?>
                  <span class="badge <?= ($comp['division_code'] ?? '') === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
                    <?= SecurityHelper::e($comp['division_name'] ?? 'Divisi') ?>
                  </span>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $comp['category'] === 'EARNING' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                  <?= $comp['category'] === 'EARNING' ? 'Pendapatan' : 'Potongan' ?>
                </span>
              </td>
              <td class="small"><?= SecurityHelper::e($groupLabel) ?></td>
              <td class="small"><code><?= SecurityHelper::e($comp['calculation_method']) ?></code></td>
              <td>
                <span class="badge <?= !empty($comp['is_active']) ? 'bg-success' : 'bg-secondary' ?>">
                  <?= !empty($comp['is_active']) ? 'Aktif' : 'Nonaktif' ?>
                </span>
              </td>
              <td class="text-nowrap">
                <?php if ($canManage): ?>
                  <button type="button"
                          class="btn btn-outline-primary btn-sm btn-edit-component"
                          data-id="<?= (int)$comp['id'] ?>"
                          data-code="<?= SecurityHelper::e($comp['code']) ?>"
                          data-name="<?= SecurityHelper::e($comp['name']) ?>"
                          data-category="<?= SecurityHelper::e($comp['category']) ?>"
                          data-group="<?= SecurityHelper::e($comp['component_group']) ?>"
                          data-method="<?= SecurityHelper::e($comp['calculation_method']) ?>"
                          data-sort="<?= (int)$comp['sort_order'] ?>"
                          data-description="<?= SecurityHelper::e((string)($comp['description'] ?? '')) ?>"
                          data-notes="<?= SecurityHelper::e((string)($comp['notes'] ?? '')) ?>"
                          data-is-active="<?= (int)$comp['is_active'] ?>"
                          data-is-system="<?= $isSystem ? 1 : 0 ?>"
                          data-action-url="<?= SecurityHelper::e(View::url('/salary-components/' . (int)$comp['id'] . '/update')) ?>">
                    <i class="bi bi-pencil"></i> Edit
                  </button>

                  <?php if (!$isSystem): ?>
                    <button type="button"
                            class="btn btn-outline-<?= !empty($comp['is_active']) ? 'danger' : 'success' ?> btn-sm btn-toggle-component"
                            data-name="<?= SecurityHelper::e($comp['name']) ?>"
                            data-target-active="<?= !empty($comp['is_active']) ? 0 : 1 ?>"
                            data-action-url="<?= SecurityHelper::e(View::url('/salary-components/' . (int)$comp['id'] . '/toggle-status')) ?>">
                      <i class="bi bi-<?= !empty($comp['is_active']) ? 'slash-circle' : 'check-circle' ?>"></i>
                      <?= !empty($comp['is_active']) ? 'Nonaktifkan' : 'Aktifkan' ?>
                    </button>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="badge bg-light text-muted border"><i class="bi bi-lock me-1"></i>Dikelola Direktur</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah Komponen -->
<div class="modal fade" id="pbsAddComponentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/salary-components')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-plus-circle me-2 text-primary"></i>Tambah Komponen Gaji</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Cakupan (Scope) <span class="text-danger">*</span></label>
            <?php if ($isDirektur): ?>
              <select name="target_scope" class="form-select" required>
                <option value="GLOBAL">Global Perusahaan (Berlaku Semua Divisi)</option>
                <?php foreach ($divisions as $div): ?>
                  <option value="<?= (int)$div['id'] ?>">Khusus <?= SecurityHelper::e($div['name']) ?></option>
                <?php endforeach; ?>
              </select>
            <?php else: ?>
              <input type="text" class="form-control" value="Khusus Divisi Anda (Terkunci Backend)" disabled>
            <?php endif; ?>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Kode Komponen <span class="text-danger">*</span></label>
            <input type="text" name="code" class="form-control text-uppercase" required maxlength="50" pattern="[A-Za-z0-9_]{2,50}" placeholder="Contoh: TUNJ_PROYEK">
            <div class="form-text">Huruf kapital, angka, dan underscore (_).</div>
          </div>

          <div class="col-md-6">
            <label class="form-label small fw-semibold">Nama Komponen <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control" required maxlength="100" placeholder="Contoh: Tunjangan Proyek Lapangan">
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Kategori <span class="text-danger">*</span></label>
            <select name="category" id="add_comp_category" class="form-select" required>
              <option value="EARNING">Pendapatan (EARNING)</option>
              <option value="DEDUCTION">Potongan (DEDUCTION)</option>
            </select>
          </div>

          <div class="col-md-3">
            <label class="form-label small fw-semibold">Kelompok <span class="text-danger">*</span></label>
            <select name="component_group" id="add_comp_group" class="form-select" required>
              <option value="FIXED_EARNING">Pendapatan Tetap</option>
              <option value="VARIABLE_EARNING">Pendapatan Variabel</option>
              <option value="DEDUCTION">Potongan</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Metode Perhitungan</label>
            <select name="calculation_method" class="form-select" required>
              <option value="FIXED">FIXED (Nominal Tetap)</option>
              <option value="VARIABLE">VARIABLE (Input Variabel)</option>
              <option value="FORMULA">FORMULA (Rumus Kebijakan)</option>
              <option value="PERCENTAGE">PERCENTAGE (Persentase)</option>
              <option value="ATTENDANCE_BASED">ATTENDANCE_BASED</option>
              <option value="LOAN_BASED">LOAN_BASED</option>
            </select>
          </div>

          <div class="col-md-4">
            <label class="form-label small fw-semibold">Urutan Tampil</label>
            <input type="number" name="sort_order" class="form-control" value="200" min="1" max="9999" required>
          </div>

          <div class="col-md-4 d-flex align-items-end">
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="is_active" value="1" id="add_comp_active" checked>
              <label class="form-check-label small fw-semibold" for="add_comp_active">Komponen Aktif</label>
            </div>
          </div>

          <div class="col-12">
            <label class="form-label small fw-semibold">Deskripsi</label>
            <input type="text" name="description" class="form-control" maxlength="255" placeholder="Penjelasan singkat penggunaan komponen">
          </div>

          <div class="col-12">
            <label class="form-label small fw-semibold">Catatan Internal</label>
            <textarea name="notes" rows="2" class="form-control"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Komponen</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Komponen -->
<div class="modal fade" id="pbsEditComponentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered">
    <form method="POST" id="pbsEditComponentForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Komponen Gaji</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div id="edit_comp_system_notice" class="alert alert-info py-2 small d-none">
          Komponen sistem inti: kode dan kategori dikunci demi menjaga konsistensi rumus payroll.
        </div>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Kode Komponen</label>
            <input type="text" name="code" id="edit_comp_code" class="form-control text-uppercase" required maxlength="50">
          </div>
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Nama Komponen <span class="text-danger">*</span></label>
            <input type="text" name="name" id="edit_comp_name" class="form-control" required maxlength="100">
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Kategori</label>
            <select name="category" id="edit_comp_category" class="form-select" required>
              <option value="EARNING">Pendapatan (EARNING)</option>
              <option value="DEDUCTION">Potongan (DEDUCTION)</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Kelompok</label>
            <select name="component_group" id="edit_comp_group" class="form-select" required>
              <option value="FIXED_EARNING">Pendapatan Tetap</option>
              <option value="VARIABLE_EARNING">Pendapatan Variabel</option>
              <option value="DEDUCTION">Potongan</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Metode Perhitungan</label>
            <select name="calculation_method" id="edit_comp_method" class="form-select" required>
              <option value="FIXED">FIXED</option>
              <option value="VARIABLE">VARIABLE</option>
              <option value="FORMULA">FORMULA</option>
              <option value="PERCENTAGE">PERCENTAGE</option>
              <option value="ATTENDANCE_BASED">ATTENDANCE_BASED</option>
              <option value="LOAN_BASED">LOAN_BASED</option>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Urutan Tampil</label>
            <input type="number" name="sort_order" id="edit_comp_sort" class="form-control" min="1" max="9999" required>
          </div>
          <div class="col-md-8 d-flex align-items-end">
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="is_active" value="1" id="edit_comp_active">
              <label class="form-check-label small fw-semibold" for="edit_comp_active">Komponen Aktif</label>
            </div>
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Deskripsi</label>
            <input type="text" name="description" id="edit_comp_description" class="form-control" maxlength="255">
          </div>
          <div class="col-12">
            <label class="form-label small fw-semibold">Catatan</label>
            <textarea name="notes" id="edit_comp_notes" rows="2" class="form-control"></textarea>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Konfirmasi Status Komponen -->
<div class="modal fade" id="pbsToggleComponentModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsToggleComponentForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="target_active" id="toggle_comp_target_active" value="0">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-toggle-on me-2 text-primary"></i>Konfirmasi Status Komponen</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Anda yakin ingin <strong id="toggle_comp_action_label">mengubah status</strong> komponen <strong id="toggle_comp_name">-</strong>?</p>
        <label class="form-label small fw-semibold">Catatan (Opsional)</label>
        <input type="text" name="status_notes" class="form-control form-control-sm" maxlength="500" placeholder="Alasan perubahan status">
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Ya, Lanjutkan</button>
      </div>
    </form>
  </div>
</div>
