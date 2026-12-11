<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

?>
<div class="card pbs-card border-danger">
  <div class="card-body p-4 text-center">
    <div class="text-danger mb-3"><i class="bi bi-shield-x fs-1"></i></div>
    <h2 class="h5 fw-bold">Akses Ditolak (403)</h2>
    <p class="text-muted mb-4"><?= SecurityHelper::e($errorMessage ?: 'Anda tidak memiliki hak akses untuk permintaan ini.') ?></p>
    <a href="<?= SecurityHelper::e(View::url(!empty($authUser) ? '/dashboard' : '/login')) ?>" class="btn btn-primary btn-sm">
      Kembali ke Halaman Utama
    </a>
  </div>
</div>
