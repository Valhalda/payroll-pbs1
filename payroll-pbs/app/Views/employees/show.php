<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$empId = (int)$employee['id'];
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0">Detail Karyawan</h2>
    <small class="text-muted">Informasi terstruktur identitas, kepegawaian, rekening bank, dan riwayat perubahan.</small>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= SecurityHelper::e(View::url('/employees')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Daftar Karyawan
    </a>
    <a href="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/edit')) ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-pencil me-1"></i>Edit Data
    </a>
    <?php if ($employee['employment_status'] === 'ACTIVE'): ?>
      <button type="button"
              class="btn btn-outline-danger btn-sm btn-archive-employee"
              data-employee-id="<?= $empId ?>"
              data-employee-name="<?= SecurityHelper::e($employee['full_name']) ?>"
              data-action-url="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/archive')) ?>">
        <i class="bi bi-archive me-1"></i>Arsipkan
      </button>
    <?php endif; ?>
  </div>
</div>

<!-- Header Profil Karyawan -->
<div class="card pbs-card mb-4">
  <div class="card-body d-flex align-items-center flex-wrap gap-4">
    <?php if (!empty($employee['photo_path'])): ?>
      <img src="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/photo')) ?>"
           alt="Foto <?= SecurityHelper::e($employee['full_name']) ?>"
           class="rounded-circle border object-fit-cover"
           width="84" height="84">
    <?php else: ?>
      <div class="rounded-circle bg-primary-subtle text-primary d-flex align-items-center justify-content-center fw-bold fs-2"
           style="width: 84px; height: 84px;">
        <?= SecurityHelper::e(mb_strtoupper(mb_substr($employee['full_name'], 0, 1, 'UTF-8'), 'UTF-8')) ?>
      </div>
    <?php endif; ?>

    <div class="flex-grow-1">
      <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
        <h3 class="h5 fw-bold mb-0"><?= SecurityHelper::e($employee['full_name']) ?></h3>
        <span class="badge <?= $employee['division_code'] === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
          <?= SecurityHelper::e($employee['division_name']) ?>
        </span>
        <span class="badge <?= SecurityHelper::e(FormatHelper::employeeStatusBadgeClass($employee['employment_status'])) ?>">
          <?= SecurityHelper::e(FormatHelper::employeeStatusLabel($employee['employment_status'])) ?>
        </span>
      </div>
      <div class="text-muted small">
        NIK: <strong><?= SecurityHelper::e($employee['nik']) ?></strong>
        &bull; Departemen: <strong><?= SecurityHelper::e($employee['department'] ?: '-') ?></strong>
        &bull; Jabatan: <strong><?= SecurityHelper::e($employee['position']) ?></strong>
      </div>
      <?php if (!empty($employee['archived_at'])): ?>
        <div class="small text-danger mt-1">
          <i class="bi bi-archive me-1"></i>Diarsipkan pada <?= SecurityHelper::e(FormatHelper::dateTimeId($employee['archived_at'])) ?>
          <?php if (!empty($employee['archived_by_name'])): ?>
            oleh <?= SecurityHelper::e($employee['archived_by_name']) ?>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<div class="row g-4 mb-4">
  <!-- Informasi Pribadi -->
  <div class="col-12 col-lg-6">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3">
        <h4 class="h6 mb-0 fw-bold"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Informasi Pribadi</h4>
      </div>
      <div class="card-body">
        <table class="table table-sm table-borderless mb-0">
          <tr><th class="text-muted" style="width: 38%;">NIK</th><td><?= SecurityHelper::e($employee['nik']) ?></td></tr>
          <tr><th class="text-muted">Nama Lengkap</th><td><?= SecurityHelper::e($employee['full_name']) ?></td></tr>
          <tr><th class="text-muted">Tempat / Tgl Lahir</th><td><?= SecurityHelper::e($employee['birth_place'] ?: '-') ?>, <?= SecurityHelper::e(FormatHelper::dateId($employee['birth_date'])) ?></td></tr>
          <tr><th class="text-muted">Jenis Kelamin</th><td><?= $employee['gender'] === 'L' ? 'Laki-laki' : ($employee['gender'] === 'P' ? 'Perempuan' : 'Belum diisi') ?></td></tr>
          <tr><th class="text-muted">Nomor Telepon</th><td><?= SecurityHelper::e($employee['phone'] ?: '-') ?></td></tr>
          <tr><th class="text-muted">Email</th><td><?= SecurityHelper::e($employee['email'] ?: '-') ?></td></tr>
          <tr><th class="text-muted">NPWP</th><td><?= SecurityHelper::e($employee['npwp'] ?: '-') ?></td></tr>
          <tr><th class="text-muted">Status PTKP</th><td><?= SecurityHelper::e($employee['ptkp_status'] ?: 'Belum dikonfirmasi') ?></td></tr>
          <tr><th class="text-muted">Alamat</th><td><?= nl2br(SecurityHelper::e($employee['address'] ?: '-')) ?></td></tr>
        </table>
      </div>
    </div>
  </div>

  <!-- Informasi Pekerjaan & Kepegawaian -->
  <div class="col-12 col-lg-6">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3">
        <h4 class="h6 mb-0 fw-bold"><i class="bi bi-building-check me-2 text-primary"></i>Informasi Pekerjaan &amp; Kepegawaian</h4>
      </div>
      <div class="card-body">
        <table class="table table-sm table-borderless mb-0">
          <tr><th class="text-muted" style="width: 42%;">Divisi</th><td><?= SecurityHelper::e($employee['division_name']) ?></td></tr>
          <tr><th class="text-muted">Departemen</th><td><?= SecurityHelper::e($employee['department'] ?: '-') ?></td></tr>
          <tr><th class="text-muted">Jabatan</th><td><?= SecurityHelper::e($employee['position']) ?></td></tr>
          <tr>
            <th class="text-muted">Status Kepegawaian</th>
            <td>
              <?php if (!empty($employee['contract_type'])): ?>
                <span class="badge bg-light text-dark border"><?= SecurityHelper::e($employee['contract_type']) ?></span>
              <?php else: ?>
                <span class="badge bg-warning-subtle text-warning-emphasis border">Belum dikonfirmasi</span>
              <?php endif; ?>
            </td>
          </tr>
          <tr><th class="text-muted">Tanggal Masuk</th><td><?= SecurityHelper::e(FormatHelper::dateId($employee['join_date'])) ?></td></tr>
          <tr><th class="text-muted">Akhir Kontrak (PKWT)</th><td><?= $employee['contract_type'] === 'PKWT' ? SecurityHelper::e(FormatHelper::dateId($employee['contract_end_date'])) : '-' ?></td></tr>
          <tr><th class="text-muted">Status Karyawan</th><td><span class="badge <?= SecurityHelper::e(FormatHelper::employeeStatusBadgeClass($employee['employment_status'])) ?>"><?= SecurityHelper::e(FormatHelper::employeeStatusLabel($employee['employment_status'])) ?></span></td></tr>
          <tr><th class="text-muted">Dibuat Pada</th><td><?= SecurityHelper::e(FormatHelper::dateTimeId($employee['created_at'])) ?></td></tr>
          <tr><th class="text-muted">Diperbarui Pada</th><td><?= SecurityHelper::e(FormatHelper::dateTimeId($employee['updated_at'])) ?></td></tr>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Ringkasan Komponen Gaji Aktif (Phase 4) -->
<div class="card pbs-card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h4 class="h6 mb-0 fw-bold"><i class="bi bi-cash-stack me-2 text-primary"></i>Komponen Gaji Aktif Karyawan</h4>
      <small class="text-muted">Penetapan komponen gaji individual aktif dan versi historis dikelola pada modul Komponen Gaji Karyawan.</small>
    </div>
    <div class="d-flex gap-2">
      <a href="<?= SecurityHelper::e(View::url('/payroll-simulation?employee_id=' . $empId)) ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-calculator me-1"></i>Simulasi
      </a>
      <a href="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/salary-components')) ?>" class="btn btn-primary btn-sm">
        <i class="bi bi-sliders me-1"></i>Kelola Komponen Gaji
      </a>
    </div>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Komponen</th>
            <th>Kategori</th>
            <th>Nominal Aktif</th>
            <th>Mulai Berlaku</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($salaryComponents)): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">Belum ada komponen gaji aktif ditetapkan untuk karyawan ini.</td></tr>
          <?php else: ?>
            <?php foreach ($salaryComponents as $sc): ?>
              <tr>
                <td>
                  <strong><?= SecurityHelper::e($sc['component_name']) ?></strong>
                  <code class="ms-1"><?= SecurityHelper::e($sc['component_code']) ?></code>
                </td>
                <td>
                  <span class="badge <?= $sc['component_category'] === 'EARNING' ? 'bg-success-subtle text-success border border-success' : 'bg-danger-subtle text-danger border border-danger' ?>">
                    <?= $sc['component_category'] === 'EARNING' ? 'Pendapatan' : 'Potongan' ?>
                  </span>
                </td>
                <td class="fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($sc['amount'])) ?></td>
                <td class="small"><?= SecurityHelper::e(FormatHelper::dateId($sc['effective_from'])) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modul Rekening Bank Karyawan -->
<div class="card pbs-card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h4 class="h6 mb-0 fw-bold"><i class="bi bi-bank me-2 text-primary"></i>Rekening Bank Karyawan</h4>
      <small class="text-muted">Maksimal satu rekening utama aktif per karyawan. Rekening yang sudah tercatat tidak dihapus secara fisik.</small>
    </div>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsAddBankModal">
      <i class="bi bi-plus-circle me-1"></i>Tambah Rekening Bank
    </button>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Nama Bank</th>
            <th>Pemilik Rekening</th>
            <th>Nomor Rekening</th>
            <th>Status</th>
            <th>Utama</th>
            <th>Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($bankAccounts)): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada rekening bank terdaftar untuk karyawan ini.</td></tr>
          <?php else: ?>
            <?php foreach ($bankAccounts as $ba): ?>
              <tr>
                <td class="fw-semibold"><?= SecurityHelper::e($ba['bank_name']) ?></td>
                <td><?= SecurityHelper::e($ba['account_holder_name']) ?></td>
                <td><code><?= SecurityHelper::e($ba['account_number']) ?></code></td>
                <td>
                  <span class="badge <?= !empty($ba['is_active']) ? 'bg-success' : 'bg-secondary' ?>">
                    <?= !empty($ba['is_active']) ? 'Aktif' : 'Nonaktif' ?>
                  </span>
                </td>
                <td>
                  <?php if (!empty($ba['is_primary']) && !empty($ba['is_active'])): ?>
                    <span class="badge bg-primary"><i class="bi bi-star-fill me-1"></i>Rekening Utama</span>
                  <?php else: ?>
                    <span class="text-muted small">-</span>
                  <?php endif; ?>
                </td>
                <td class="text-nowrap">
                  <button type="button"
                          class="btn btn-outline-secondary btn-sm btn-edit-bank"
                          data-account-id="<?= (int)$ba['id'] ?>"
                          data-bank-name="<?= SecurityHelper::e($ba['bank_name']) ?>"
                          data-holder-name="<?= SecurityHelper::e($ba['account_holder_name']) ?>"
                          data-account-number="<?= SecurityHelper::e($ba['account_number']) ?>"
                          data-is-primary="<?= (int)$ba['is_primary'] ?>"
                          data-is-active="<?= (int)$ba['is_active'] ?>"
                          data-action-url="<?= SecurityHelper::e(View::url('/bank-accounts/' . (int)$ba['id'] . '/update')) ?>">
                    <i class="bi bi-pencil"></i> Edit
                  </button>

                  <?php if (!empty($ba['is_active']) && empty($ba['is_primary'])): ?>
                    <form method="POST" action="<?= SecurityHelper::e(View::url('/bank-accounts/' . (int)$ba['id'] . '/set-primary')) ?>" class="d-inline">
                      <?= SecurityHelper::csrfField() ?>
                      <button type="submit" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-star"></i> Jadikan Utama
                      </button>
                    </form>
                  <?php endif; ?>

                  <?php if (!empty($ba['is_active'])): ?>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm btn-deactivate-bank"
                            data-bank-label="<?= SecurityHelper::e($ba['bank_name'] . ' — ' . $ba['account_number']) ?>"
                            data-action-url="<?= SecurityHelper::e(View::url('/bank-accounts/' . (int)$ba['id'] . '/deactivate')) ?>">
                      <i class="bi bi-slash-circle"></i> Nonaktifkan
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Riwayat Perubahan Data Karyawan & Rekening -->
<div class="card pbs-card">
  <div class="card-header bg-white py-3">
    <h4 class="h6 mb-0 fw-bold"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Perubahan Data</h4>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Waktu</th>
            <th>Pelaku</th>
            <th>Aksi</th>
            <th>Objek</th>
            <th>Ringkasan Perubahan</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($auditHistory)): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">Belum ada riwayat perubahan tercatat.</td></tr>
          <?php else: ?>
            <?php foreach ($auditHistory as $hist): ?>
              <tr>
                <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateTimeId($hist['created_at'])) ?></td>
                <td class="small"><?= SecurityHelper::e($hist['username'] ?? 'Sistem') ?> (<?= SecurityHelper::e($hist['role'] ?? '-') ?>)</td>
                <td><span class="badge bg-secondary"><?= SecurityHelper::e($hist['action']) ?></span></td>
                <td class="small"><?= SecurityHelper::e($hist['entity_type']) ?> #<?= (int)$hist['entity_id'] ?></td>
                <td class="small"><code><?= SecurityHelper::e((string)($hist['new_values'] ?? '-')) ?></code></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tambah Rekening Bank -->
<div class="modal fade" id="pbsAddBankModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/employees/' . $empId . '/bank-accounts')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-bank me-2 text-primary"></i>Tambah Rekening Bank</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="bank_name" required maxlength="80" placeholder="Contoh: BCA / MANDIRI / BRI / BNI">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Pemilik Rekening <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="account_holder_name" required maxlength="120" value="<?= SecurityHelper::e($employee['full_name']) ?>">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nomor Rekening (5–30 digit angka) <span class="text-danger">*</span></label>
          <input type="text" class="form-control" name="account_number" required maxlength="30" pattern="[0-9\s\-]{5,30}" placeholder="Contoh: 1234567890">
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="add_is_primary" name="is_primary" value="1" checked>
          <label class="form-check-label small" for="add_is_primary">Tandai sebagai Rekening Utama aktif</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Rekening</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Edit Rekening Bank -->
<div class="modal fade" id="pbsEditBankModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsEditBankForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Rekening Bank</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Bank <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="edit_bank_name" name="bank_name" required maxlength="80">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nama Pemilik Rekening <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="edit_holder_name" name="account_holder_name" required maxlength="120">
        </div>
        <div class="mb-3">
          <label class="form-label small fw-semibold">Nomor Rekening (5–30 digit angka) <span class="text-danger">*</span></label>
          <input type="text" class="form-control" id="edit_account_number" name="account_number" required maxlength="30" pattern="[0-9\s\-]{5,30}">
        </div>
        <div class="form-check mb-2">
          <input class="form-check-input" type="checkbox" id="edit_is_active" name="is_active" value="1">
          <label class="form-check-label small" for="edit_is_active">Rekening Aktif</label>
        </div>
        <div class="form-check">
          <input class="form-check-input" type="checkbox" id="edit_is_primary" name="is_primary" value="1">
          <label class="form-check-label small" for="edit_is_primary">Tandai sebagai Rekening Utama</label>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Konfirmasi Nonaktifkan Rekening -->
<div class="modal fade" id="pbsDeactivateBankModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <form method="POST" id="pbsDeactivateBankForm" action="" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title text-danger"><i class="bi bi-slash-circle me-2"></i>Nonaktifkan Rekening Bank</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Anda yakin ingin menonaktifkan rekening <strong id="pbsDeactivateBankLabel">-</strong>?</p>
        <p class="small text-muted mb-0">Rekening tetap disimpan di database untuk menjaga keutuhan riwayat transaksi pembayaran.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger btn-sm">Ya, Nonaktifkan</button>
      </div>
    </form>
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
        <p class="small text-muted mb-3">Data historis karyawan tetap tersimpan utuh.</p>
        <label for="archive_status_detail" class="form-label small fw-semibold">Status Arsip</label>
        <select name="archive_status" id="archive_status_detail" class="form-select form-select-sm">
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
