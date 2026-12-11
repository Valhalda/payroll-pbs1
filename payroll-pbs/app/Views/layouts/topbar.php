<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$role = (string)($authUser['role'] ?? '');
$fullName = (string)($authUser['full_name'] ?? 'Pengguna');
$divName = $authUser['division_name'] ?? 'Seluruh Perusahaan';
?>
<header class="pbs-topbar d-flex align-items-center justify-content-between gap-3">
  <div class="d-flex align-items-center gap-2">
    <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" id="pbsSidebarToggle" aria-label="Toggle Menu">
      <i class="bi bi-list"></i>
    </button>
    <h1 class="h6 mb-0 fw-semibold text-dark"><?= SecurityHelper::e($pageTitle ?? 'Dashboard') ?></h1>
  </div>

  <div class="d-flex align-items-center gap-3">
    <div class="d-none d-md-flex align-items-center gap-2">
      <span class="badge <?= SecurityHelper::e(FormatHelper::roleBadgeClass($role)) ?>">
        <?= SecurityHelper::e(FormatHelper::roleLabel($role)) ?>
      </span>
      <span class="badge bg-light text-dark border">
        <i class="bi bi-diagram-3 me-1"></i><?= SecurityHelper::e((string)$divName) ?>
      </span>
    </div>

    <div class="text-end d-none d-sm-block">
      <div class="small fw-semibold"><?= SecurityHelper::e($fullName) ?></div>
      <div class="text-muted" style="font-size: 0.75rem;">@<?= SecurityHelper::e((string)($authUser['username'] ?? '')) ?></div>
    </div>

    <form method="POST" action="<?= SecurityHelper::e(View::url('/logout')) ?>" class="m-0">
      <?= SecurityHelper::csrfField() ?>
      <button type="submit" class="btn btn-outline-danger btn-sm">
        <i class="bi bi-box-arrow-right me-1"></i>Keluar
      </button>
    </form>
  </div>
</header>
