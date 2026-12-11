<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

?>
<div class="pbs-auth-wrapper d-flex align-items-center justify-content-center p-3">
  <div class="card pbs-auth-card bg-white">
    <div class="card-body p-4 p-sm-5">
      <div class="text-center mb-4">
        <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary mb-3" style="width: 56px; height: 56px;">
          <i class="bi bi-building-lock fs-3"></i>
        </div>
        <h1 class="h5 fw-bold mb-1">PT. PUTRA BANGSA SEJATI</h1>
        <p class="text-muted small mb-0">Employee Payroll Management System</p>
      </div>

      <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success small py-2" role="alert">
          <i class="bi bi-check-circle-fill me-1"></i><?= SecurityHelper::e($flashSuccess) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger small py-2" role="alert">
          <i class="bi bi-exclamation-triangle-fill me-1"></i><?= SecurityHelper::e($flashError) ?>
        </div>
      <?php endif; ?>

      <?php if (!empty($flashWarning)): ?>
        <div class="alert alert-warning small py-2" role="alert">
          <i class="bi bi-info-circle-fill me-1"></i><?= SecurityHelper::e($flashWarning) ?>
        </div>
      <?php endif; ?>

      <form method="POST" action="<?= SecurityHelper::e(View::url('/login')) ?>" autocomplete="off">
        <?= SecurityHelper::csrfField() ?>

        <div class="mb-3">
          <label for="username" class="form-label small fw-semibold">Username</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-person"></i></span>
            <input type="text" class="form-control" id="username" name="username" required autofocus maxlength="60" placeholder="Masukkan username">
          </div>
        </div>

        <div class="mb-4">
          <label for="password" class="form-label small fw-semibold">Password</label>
          <div class="input-group">
            <span class="input-group-text bg-light"><i class="bi bi-key"></i></span>
            <input type="password" class="form-control" id="password" name="password" required placeholder="Masukkan password">
          </div>
        </div>

        <button type="submit" class="btn btn-primary w-100 fw-semibold py-2">
          <i class="bi bi-box-arrow-in-right me-1"></i>Masuk ke Sistem
        </button>
      </form>

      <div class="mt-4 pt-3 border-top text-center">
        <small class="text-muted">Akses terbatas sesuai divisi &amp; kewenangan (Interior / Eksterior / Direktur).</small>
      </div>
    </div>
  </div>
</div>
