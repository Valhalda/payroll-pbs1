<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

$title = $pageTitle ?? 'Payroll System — PT. Putra Bangsa Sejati';
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= SecurityHelper::e($title) ?></title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
  <?php if (!empty($useDataTables)): ?>
    <link href="https://cdn.datatables.net/2.1.8/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <?php endif; ?>
  <link href="<?= SecurityHelper::e(View::asset('css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="pbs-layout">
  <?php require BASE_PATH . '/app/Views/layouts/sidebar.php'; ?>

  <div class="pbs-main">
    <?php require BASE_PATH . '/app/Views/layouts/topbar.php'; ?>

    <main class="pbs-content">
      <?php if (!empty($flashSuccess)): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
          <i class="bi bi-check-circle-fill me-2"></i><?= SecurityHelper::e($flashSuccess) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endif; ?>

      <?php if (!empty($flashError)): ?>
        <div class="alert alert-danger alert-dismissible fade show" role="alert">
          <i class="bi bi-exclamation-triangle-fill me-2"></i><?= SecurityHelper::e($flashError) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endif; ?>

      <?php if (!empty($flashWarning)): ?>
        <div class="alert alert-warning alert-dismissible fade show" role="alert">
          <i class="bi bi-info-circle-fill me-2"></i><?= SecurityHelper::e($flashWarning) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
      <?php endif; ?>

      <?= $content ?>
    </main>

    <footer class="bg-white border-top px-4 py-2 small text-muted d-flex justify-content-between flex-wrap gap-2">
      <span>&copy; <?= date('Y') ?> PT. Putra Bangsa Sejati — Employee Payroll Management System</span>
      <span>Phase 6: Payroll Processing &amp; Salary Finalization</span>
    </footer>
  </div>
</div>

<!-- Modal Informasi Modul -->
<div class="modal fade" id="pbsNextPhaseModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-layers me-2 text-primary"></i><span id="pbsNextPhaseModuleName">Modul</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <p class="mb-2">Modul ini dijadwalkan untuk pengembangan <strong id="pbsNextPhaseTarget">tahap berikutnya</strong> sesuai roadmap pembangunan bertahap.</p>
        <p class="small text-muted mb-0">Saat ini seluruh modul Phase 2–6 (Autentikasi, Karyawan &amp; Rekening, Komponen &amp; Kebijakan Payroll, Data Operasional, hingga Pemrosesan Payroll, Persetujuan, Pembayaran, dan Slip Gaji PDF) sudah aktif.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Mengerti</button>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php if (!empty($useDataTables)): ?>
  <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
  <script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>
<?php endif; ?>
<script src="<?= SecurityHelper::e(View::asset('js/app.js')) ?>"></script>
</body>
</html>
