<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

$isEdit = $mode === 'edit';
$actionUrl = $isEdit
    ? View::url('/employees/' . (int)$employee['id'] . '/update')
    : View::url('/employees');

$val = static function (string $key, mixed $default = '') use ($oldInput, $employee): string {
    if (array_key_exists($key, $oldInput)) {
        return (string)$oldInput[$key];
    }
    if ($employee !== null && array_key_exists($key, $employee) && $employee[$key] !== null) {
        return (string)$employee[$key];
    }
    return (string)$default;
};

$isDirektur = $scopedDivisionId === null;
$selectedDivisionId = (int)$val('division_id', $scopedDivisionId ?? '');
$selectedContract = $val('contract_type', '');
$selectedGender = $val('gender', '');
$selectedPtkp = $val('ptkp_status', '');
$selectedStatus = $val('employment_status', 'ACTIVE');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0"><?= $isEdit ? 'Edit Data Karyawan' : 'Tambah Karyawan Baru' ?></h2>
    <small class="text-muted">Lengkapi identitas pribadi dan informasi pekerjaan sesuai data resmi perusahaan.</small>
  </div>
  <a href="<?= SecurityHelper::e(View::url($isEdit ? '/employees/' . (int)$employee['id'] : '/employees')) ?>" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Kembali
  </a>
</div>

<form method="POST" action="<?= SecurityHelper::e($actionUrl) ?>" enctype="multipart/form-data">
  <?= SecurityHelper::csrfField() ?>

  <div class="row g-4">
    <!-- Identitas Pribadi -->
    <div class="col-12 col-lg-7">
      <div class="card pbs-card h-100">
        <div class="card-header bg-white py-3">
          <h3 class="h6 mb-0 fw-bold"><i class="bi bi-person-vcard me-2 text-primary"></i>Identitas Pribadi</h3>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-md-5">
              <label for="nik" class="form-label small fw-semibold">NIK <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="nik" name="nik" required maxlength="40"
                     value="<?= SecurityHelper::e($val('nik')) ?>" placeholder="Contoh: PBS-INT-001">
            </div>
            <div class="col-md-7">
              <label for="full_name" class="form-label small fw-semibold">Nama Lengkap <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="full_name" name="full_name" required maxlength="120"
                     value="<?= SecurityHelper::e($val('full_name')) ?>">
            </div>

            <div class="col-md-5">
              <label for="birth_place" class="form-label small fw-semibold">Tempat Lahir</label>
              <input type="text" class="form-control" id="birth_place" name="birth_place" maxlength="100"
                     value="<?= SecurityHelper::e($val('birth_place')) ?>" placeholder="Opsional">
            </div>
            <div class="col-md-4">
              <label for="birth_date" class="form-label small fw-semibold">Tanggal Lahir</label>
              <input type="date" class="form-control" id="birth_date" name="birth_date"
                     value="<?= SecurityHelper::e($val('birth_date')) ?>">
            </div>
            <div class="col-md-3">
              <label for="gender" class="form-label small fw-semibold">Jenis Kelamin</label>
              <select class="form-select" id="gender" name="gender">
                <option value="">-- Opsional --</option>
                <option value="L" <?= $selectedGender === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                <option value="P" <?= $selectedGender === 'P' ? 'selected' : '' ?>>Perempuan</option>
              </select>
            </div>

            <div class="col-md-6">
              <label for="phone" class="form-label small fw-semibold">Nomor Telepon</label>
              <input type="text" class="form-control" id="phone" name="phone" maxlength="30"
                     value="<?= SecurityHelper::e($val('phone')) ?>" placeholder="Contoh: 081234567890">
            </div>
            <div class="col-md-6">
              <label for="email" class="form-label small fw-semibold">Email (Opsional, Unik)</label>
              <input type="email" class="form-control" id="email" name="email" maxlength="120"
                     value="<?= SecurityHelper::e($val('email')) ?>" placeholder="Opsional">
            </div>

            <div class="col-md-6">
              <label for="npwp" class="form-label small fw-semibold">NPWP</label>
              <input type="text" class="form-control" id="npwp" name="npwp" maxlength="30"
                     value="<?= SecurityHelper::e($val('npwp')) ?>" placeholder="Opsional">
            </div>
            <div class="col-md-6">
              <label for="ptkp_status" class="form-label small fw-semibold">Status PTKP</label>
              <select class="form-select" id="ptkp_status" name="ptkp_status">
                <option value="">-- Belum Dikonfirmasi --</option>
                <?php foreach ($ptkpOptions as $ptkp): ?>
                  <option value="<?= SecurityHelper::e($ptkp) ?>" <?= $selectedPtkp === $ptkp ? 'selected' : '' ?>>
                    <?= SecurityHelper::e($ptkp) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12">
              <label for="address" class="form-label small fw-semibold">Alamat Domisili</label>
              <textarea class="form-control" id="address" name="address" rows="2" placeholder="Opsional"><?= SecurityHelper::e($val('address')) ?></textarea>
            </div>

            <div class="col-12">
              <label for="photo" class="form-label small fw-semibold">Foto Karyawan (JPG/PNG/WEBP, Maks 2 MB)</label>
              <input type="file" class="form-control" id="photo" name="photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
              <?php if ($isEdit && !empty($employee['photo_path'])): ?>
                <div class="mt-2 d-flex align-items-center gap-3">
                  <img src="<?= SecurityHelper::e(View::url('/employees/' . (int)$employee['id'] . '/photo')) ?>"
                       alt="Foto saat ini" class="rounded border object-fit-cover" width="56" height="56">
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" id="remove_photo" name="remove_photo" value="1">
                    <label class="form-check-label small text-danger" for="remove_photo">Hapus foto saat ini</label>
                  </div>
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </div>

    <!-- Informasi Pekerjaan -->
    <div class="col-12 col-lg-5">
      <div class="card pbs-card h-100">
        <div class="card-header bg-white py-3">
          <h3 class="h6 mb-0 fw-bold"><i class="bi bi-briefcase me-2 text-primary"></i>Informasi Pekerjaan</h3>
        </div>
        <div class="card-body">
          <div class="row g-3">
            <div class="col-12">
              <label for="division_id" class="form-label small fw-semibold">Divisi <span class="text-danger">*</span></label>
              <?php if ($isDirektur): ?>
                <select class="form-select" id="division_id" name="division_id" required>
                  <option value="">-- Pilih Divisi --</option>
                  <?php foreach ($divisions as $div): ?>
                    <option value="<?= (int)$div['id'] ?>" <?= $selectedDivisionId === (int)$div['id'] ? 'selected' : '' ?>>
                      <?= SecurityHelper::e($div['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              <?php else: ?>
                <input type="text" class="form-control bg-light" value="<?= SecurityHelper::e((string)($authUser['division_name'] ?? '')) ?>" readonly>
                <div class="form-text">Divisi dikunci otomatis sesuai hak akses akun Anda.</div>
              <?php endif; ?>
            </div>

            <div class="col-12">
              <label for="department" class="form-label small fw-semibold">Departemen <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="department" name="department" required maxlength="100"
                     value="<?= SecurityHelper::e($val('department')) ?>" placeholder="Contoh: Produksi / Lapangan / Proyek">
            </div>

            <div class="col-12">
              <label for="position" class="form-label small fw-semibold">Jabatan <span class="text-danger">*</span></label>
              <input type="text" class="form-control" id="position" name="position" required maxlength="100"
                     value="<?= SecurityHelper::e($val('position')) ?>" placeholder="Contoh: Supervisor / Teknisi / Tukang">
            </div>

            <div class="col-12">
              <label for="contract_type" class="form-label small fw-semibold">
                Status Kepegawaian <?= !$isEdit || ($employee['contract_type'] !== null) ? '<span class="text-danger">*</span>' : '' ?>
              </label>
              <select class="form-select" id="contract_type" name="contract_type" <?= !$isEdit || ($employee['contract_type'] !== null) ? 'required' : '' ?>>
                <option value="">-- <?= $isEdit && $employee['contract_type'] === null ? 'Belum Dikonfirmasi (Data Lama)' : 'Pilih Jenis Kontrak' ?> --</option>
                <option value="PKWT" <?= $selectedContract === 'PKWT' ? 'selected' : '' ?>>PKWT (Kontrak Waktu Tertentu)</option>
                <option value="PKWTT" <?= $selectedContract === 'PKWTT' ? 'selected' : '' ?>>PKWTT (Karyawan Tetap)</option>
              </select>
            </div>

            <div class="col-md-6">
              <label for="join_date" class="form-label small fw-semibold">Tanggal Masuk <span class="text-danger">*</span></label>
              <input type="date" class="form-control" id="join_date" name="join_date" required
                     value="<?= SecurityHelper::e($val('join_date')) ?>">
            </div>

            <div class="col-md-6" id="pbsContractEndGroup">
              <label for="contract_end_date" class="form-label small fw-semibold">
                Akhir Kontrak <span class="text-danger d-none" id="pbsContractEndRequiredMark">*</span>
              </label>
              <input type="date" class="form-control" id="contract_end_date" name="contract_end_date"
                     value="<?= SecurityHelper::e($val('contract_end_date')) ?>">
              <div class="form-text">Wajib diisi jika PKWT.</div>
            </div>

            <div class="col-12">
              <label for="employment_status" class="form-label small fw-semibold">Status Karyawan</label>
              <?php if ($isEdit): ?>
                <select class="form-select" id="employment_status" name="employment_status" required>
                  <option value="ACTIVE" <?= $selectedStatus === 'ACTIVE' ? 'selected' : '' ?>>Aktif</option>
                  <option value="INACTIVE" <?= $selectedStatus === 'INACTIVE' ? 'selected' : '' ?>>Nonaktif (Arsip)</option>
                  <option value="RESIGNED" <?= $selectedStatus === 'RESIGNED' ? 'selected' : '' ?>>Resign (Arsip)</option>
                </select>
              <?php else: ?>
                <input type="hidden" name="employment_status" value="ACTIVE">
                <input type="text" class="form-control bg-light" value="Aktif" readonly>
              <?php endif; ?>
            </div>
          </div>

          <hr class="my-4">
          <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary fw-semibold">
              <i class="bi bi-save me-1"></i><?= $isEdit ? 'Simpan Perubahan Karyawan' : 'Simpan Karyawan Baru' ?>
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</form>
