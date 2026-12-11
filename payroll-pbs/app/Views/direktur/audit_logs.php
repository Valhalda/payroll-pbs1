<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

?>
<div class="card pbs-card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h2 class="h6 mb-0 fw-bold"><i class="bi bi-journal-text me-2 text-primary"></i>Audit Log Sistem (Append-Only)</h2>
      <small class="text-muted">Menampilkan 150 aktivitas terbaru (password dan token sensitif tidak pernah dicatat).</small>
    </div>

    <form method="GET" action="<?= SecurityHelper::e(View::url('/direktur/audit-logs')) ?>" class="d-flex gap-2">
      <select name="action" class="form-select form-select-sm">
        <option value="">Semua Aksi</option>
        <?php foreach ($actions as $act): ?>
          <option value="<?= SecurityHelper::e($act) ?>" <?= ($selectedAction ?? '') === $act ? 'selected' : '' ?>><?= SecurityHelper::e($act) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-outline-primary btn-sm">Filter</button>
    </form>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Waktu</th>
            <th>Pengguna</th>
            <th>Divisi</th>
            <th>Aksi</th>
            <th>Entitas</th>
            <th>IP</th>
            <th>Detail Baru</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($logs)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada catatan audit.</td></tr>
          <?php else: ?>
            <?php foreach ($logs as $log): ?>
              <tr>
                <td class="text-nowrap small"><?= SecurityHelper::e(FormatHelper::dateTimeId($log['created_at'])) ?></td>
                <td>
                  <?php if (!empty($log['username'])): ?>
                    <span class="fw-semibold"><?= SecurityHelper::e($log['username']) ?></span>
                    <span class="badge bg-light text-dark border"><?= SecurityHelper::e((string)$log['role']) ?></span>
                  <?php else: ?>
                    <span class="text-muted">Guest / Anonim</span>
                  <?php endif; ?>
                </td>
                <td><?= SecurityHelper::e($log['division_code'] ?? '-') ?></td>
                <td>
                  <span class="badge <?= str_contains($log['action'], 'DENIED') || str_contains($log['action'], 'FAILED') ? 'bg-danger' : 'bg-secondary' ?>">
                    <?= SecurityHelper::e($log['action']) ?>
                  </span>
                </td>
                <td class="small"><?= SecurityHelper::e($log['entity_type']) ?> <?= $log['entity_id'] ? '#' . (int)$log['entity_id'] : '' ?></td>
                <td class="small text-muted"><?= SecurityHelper::e((string)$log['ip_address']) ?></td>
                <td class="small"><code class="text-wrap"><?= SecurityHelper::e((string)($log['new_values'] ?? '-')) ?></code></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
