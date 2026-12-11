<?php

use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

?>
<div class="card pbs-card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <h2 class="h6 mb-0 fw-bold"><i class="bi bi-people-fill me-2 text-primary"></i>Daftar Akun Pengguna Sistem</h2>
    <span class="badge bg-dark">Khusus DIREKTUR</span>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Username</th>
            <th>Nama Lengkap</th>
            <th>Email</th>
            <th>Role</th>
            <th>Divisi</th>
            <th>Status</th>
            <th>Login Terakhir</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($users as $u): ?>
            <tr>
              <td class="fw-semibold"><?= SecurityHelper::e($u['username']) ?></td>
              <td><?= SecurityHelper::e($u['full_name']) ?></td>
              <td><?= SecurityHelper::e($u['email']) ?></td>
              <td><span class="badge <?= SecurityHelper::e(FormatHelper::roleBadgeClass($u['role'])) ?>"><?= SecurityHelper::e($u['role']) ?></span></td>
              <td><?= SecurityHelper::e($u['division_name'] ?? 'Seluruh Perusahaan') ?></td>
              <td><span class="badge <?= !empty($u['is_active']) ? 'bg-success' : 'bg-danger' ?>"><?= !empty($u['is_active']) ? 'Aktif' : 'Nonaktif' ?></span></td>
              <td class="small text-muted"><?= SecurityHelper::e(FormatHelper::dateTimeId($u['last_login_at'])) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
