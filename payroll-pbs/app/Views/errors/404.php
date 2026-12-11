<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

?>
<div class="card pbs-card">
  <div class="card-body p-4 text-center">
    <div class="text-warning mb-3"><i class="bi bi-exclamation-circle fs-1"></i></div>
    <h2 class="h5 fw-bold">Halaman Tidak Ditemukan (404)</h2>
    <p class="text-muted mb-4"><?= SecurityHelper::e($errorMessage ?: 'Halaman yang Anda tuju tidak tersedia.') ?></p>
    <a href="<?= SecurityHelper::e(View::url(!empty($authUser) ? '/dashboard' : '/login')) ?>" class="btn btn-primary btn-sm">
      Kembali ke Halaman Utama
    </a>
  </div>
</div>
