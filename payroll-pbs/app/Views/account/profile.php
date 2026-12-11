<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

?>
<div class="row g-4">
  <div class="col-12 col-lg-6">
    <div class="card pbs-card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-person-gear me-2 text-primary"></i>Informasi Akun</h2>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= SecurityHelper::e(View::url('/account/profile')) ?>">
          <?= SecurityHelper::csrfField() ?>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Username</label>
            <input type="text" class="form-control bg-light" value="<?= SecurityHelper::e($user['username']) ?>" readonly>
          </div>

          <div class="mb-3">
            <label class="form-label small fw-semibold">Role &amp; Divisi</label>
            <input type="text" class="form-control bg-light" value="<?= SecurityHelper::e(FormatHelper::roleLabel($user['role'])) ?> — <?= SecurityHelper::e($user['division_name'] ?? 'Semua Divisi') ?>" readonly>
          </div>

          <div class="mb-3">
            <label for="full_name" class="form-label small fw-semibold">Nama Lengkap</label>
            <input type="text" class="form-control" id="full_name" name="full_name" required maxlength="120" value="<?= SecurityHelper::e($user['full_name']) ?>">
          </div>

          <div class="mb-3">
            <label for="email" class="form-label small fw-semibold">Email</label>
            <input type="email" class="form-control" id="email" name="email" required maxlength="120" value="<?= SecurityHelper::e($user['email']) ?>">
          </div>

          <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-save me-1"></i>Simpan Perubahan Profil
          </button>
        </form>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-6">
    <div class="card pbs-card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-key-fill me-2 text-warning"></i>Ubah Password</h2>
      </div>
      <div class="card-body">
        <form method="POST" action="<?= SecurityHelper::e(View::url('/account/password')) ?>">
          <?= SecurityHelper::csrfField() ?>

          <div class="mb-3">
            <label for="current_password" class="form-label small fw-semibold">Password Saat Ini</label>
            <input type="password" class="form-control" id="current_password" name="current_password" required>
          </div>

          <div class="mb-3">
            <label for="new_password" class="form-label small fw-semibold">Password Baru (min. 8 karakter)</label>
            <input type="password" class="form-control" id="new_password" name="new_password" required minlength="8">
          </div>

          <div class="mb-3">
            <label for="confirm_password" class="form-label small fw-semibold">Konfirmasi Password Baru</label>
            <input type="password" class="form-control" id="confirm_password" name="confirm_password" required minlength="8">
          </div>

          <button type="submit" class="btn btn-warning btn-sm fw-semibold">
            <i class="bi bi-shield-check me-1"></i>Perbarui Password
          </button>
        </form>
      </div>
    </div>
  </div>
</div>
