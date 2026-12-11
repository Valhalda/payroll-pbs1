<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$departments = $filterOptions['departments'] ?? [];
$positions = $filterOptions['positions'] ?? [];
$isDirektur = $scopedDivisionId === null;
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Daftar Karyawan</h2>
    <small class="text-muted">
      <?= $isDirektur ? 'Seluruh Divisi Perusahaan (Interior &amp; Eksterior)' : 'Terbatas pada Divisi ' . SecurityHelper::e((string)($authUser['division_name'] ?? '')) ?>
    </small>
  </div>
  <a href="<?= SecurityHelper::e(View::url('/employees/create')) ?>" class="btn btn-primary btn-sm">
    <i class="bi bi-person-plus-fill me-1"></i>Tambah Karyawan
  </a>
</div>

<div class="card pbs-card mb-3">
  <div class="card-body py-3">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/employees')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-12 col-md-2">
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

      <div class="col-12 col-md-3">
        <label class="form-label small fw-semibold mb-1">Departemen</label>
        <select name="department" class="form-select form-select-sm">
          <option value="">Semua Departemen</option>
          <?php foreach ($departments as $dept): ?>
            <option value="<?= SecurityHelper::e($dept) ?>" <?= ($filters['department'] ?? '') === $dept ? 'selected' : '' ?>>
              <?= SecurityHelper::e($dept) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-3">
        <label class="form-label small fw-semibold mb-1">Jabatan</label>
        <select name="position" class="form-select form-select-sm">
          <option value="">Semua Jabatan</option>
          <?php foreach ($positions as $pos): ?>
            <option value="<?= SecurityHelper::e($pos) ?>" <?= ($filters['position'] ?? '') === $pos ? 'selected' : '' ?>>
              <?= SecurityHelper::e($pos) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="col-12 col-md-2">
        <label class="form-label small fw-semibold mb-1">Status Karyawan</label>
        <select name="status" class="form-select form-select-sm">
          <option value="ACTIVE" <?= ($filters['employment_status'] ?? 'ACTIVE') === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
          <option value="INACTIVE" <?= ($filters['employment_status'] ?? '') === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif (Arsip)</option>
          <option value="RESIGNED" <?= ($filters['employment_status'] ?? '') === 'RESIGNED' ? 'selected' : '' ?>>Resign (Arsip)</option>
          <option value="ALL" <?= ($filters['employment_status'] ?? '') === 'ALL' ? 'selected' : '' ?>>Semua Status</option>
        </select>
      </div>

      <div class="col-12 col-md-2 d-flex gap-1">
        <button type="submit" class="btn btn-outline-primary btn-sm flex-grow-1">
          <i class="bi bi-funnel me-1"></i>Filter
        </button>
        <a href="<?= SecurityHelper::e(View::url('/employees')) ?>" class="btn btn-outline-secondary btn-sm" title="Reset Filter">
          <i class="bi bi-arrow-counterclockwise"></i>
        </a>
      </div>
    </form>
  </div>
</div>

<div class="card pbs-card">
  <div class="card-body">
    <div class="table-responsive">
      <table id="pbsEmployeesTable" class="table table-hover align-middle w-100">
        <thead class="table-light">
          <tr>
            <th>No</th>
            <th>Foto</th>
            <th>NIK</th>
            <th>Nama Lengkap</th>
            <th>Divisi</th>
            <th>Departemen</th>
            <th>Jabatan</th>
            <th>Kepegawaian</th>
            <th>Tgl Masuk</th>
            <th>Status</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($employees as $idx => $emp): ?>
            <tr>
              <td><?= $idx + 1 ?></td>
              <td>
                <?php if (!empty($emp['photo_path'])): ?>
                  <img src="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'] . '/photo')) ?>"
                       alt="Foto <?= SecurityHelper::e($emp['full_name']) ?>"
                       class="rounded-circle object-fit-cover border"
                       width="38" height="38">
                <?php else: ?>
                  <div class="rounded-circle bg-secondary-subtle text-secondary d-inline-flex align-items-center justify-content-center fw-bold"
                       style="width: 38px; height: 38px; font-size: 0.85rem;">
                    <?= SecurityHelper::e(mb_strtoupper(mb_substr($emp['full_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
                  </div>
                <?php endif; ?>
              </td>
              <td class="fw-semibold text-nowrap"><?= SecurityHelper::e($emp['nik']) ?></td>
              <td>
                <a href="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'])) ?>" class="text-decoration-none fw-semibold">
                  <?= SecurityHelper::e($emp['full_name']) ?>
                </a>
                <?php if (!empty($emp['primary_bank_name'])): ?>
                  <div class="small text-muted"><?= SecurityHelper::e($emp['primary_bank_name']) ?> • <?= SecurityHelper::e((string)$emp['primary_account_number']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= $emp['division_code'] === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
                  <?= SecurityHelper::e($emp['division_code']) ?>
                </span>
              </td>
              <td><?= SecurityHelper::e($emp['department'] ?: '-') ?></td>
              <td><?= SecurityHelper::e($emp['position']) ?></td>
              <td>
                <?php if (!empty($emp['contract_type'])): ?>
                  <span class="badge bg-light text-dark border"><?= SecurityHelper::e($emp['contract_type']) ?></span>
                <?php else: ?>
                  <span class="badge bg-warning-subtle text-warning-emphasis border">Belum Dikonfirmasi</span>
                <?php endif; ?>
              </td>
              <td class="text-nowrap"><?= SecurityHelper::e(FormatHelper::dateId($emp['join_date'])) ?></td>
              <td>
                <span class="badge <?= SecurityHelper::e(FormatHelper::employeeStatusBadgeClass($emp['employment_status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::employeeStatusLabel($emp['employment_status'])) ?>
                </span>
              </td>
              <td class="text-nowrap">
                <a href="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'])) ?>" class="btn btn-outline-primary btn-sm" title="Detail">
                  <i class="bi bi-eye"></i>
                </a>
                <a href="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'] . '/edit')) ?>" class="btn btn-outline-secondary btn-sm" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <?php if ($emp['employment_status'] === 'ACTIVE'): ?>
                  <button type="button"
                          class="btn btn-outline-danger btn-sm btn-archive-employee"
                          title="Arsipkan"
                          data-employee-id="<?= (int)$emp['id'] ?>"
                          data-employee-name="<?= SecurityHelper::e($emp['full_name']) ?>"
                          data-action-url="<?= SecurityHelper::e(View::url('/employees/' . (int)$emp['id'] . '/archive')) ?>">
                    <i class="bi bi-archive"></i>
                  </button>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Konfirmasi Arsip Karyawan -->
<div class="modal fade" id="pbsArchiveEmployeeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsArchiveEmployeeForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title text-danger"><i class="bi bi-archive-fill me-2"></i>Konfirmasi Pengarsipan Karyawan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Anda akan mengarsipkan karyawan <strong id="pbsArchiveEmployeeName">-</strong>.</p>
        <p class="small text-muted mb-3">Data karyawan dan seluruh riwayat transaksi/payroll tidak akan dihapus secara fisik, tetapi karyawan tidak lagi tampil pada daftar karyawan aktif.</p>
        <label for="archive_status" class="form-label small fw-semibold">Status Arsip</label>
        <select name="archive_status" id="archive_status" class="form-select form-select-sm">
          <option value="INACTIVE">Nonaktif / Arsip</option>
          <option value="RESIGNED">Resign / Mengundurkan Diri</option>
        </select>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm">Ya, Arsipkan Karyawan</button>
      </div>
    </form>
  </div>
</div>
