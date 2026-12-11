<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$divisions = $overview['divisions'] ?? [];
$batchStatusSummary = $overview['batch_status_summary'] ?? [];
$recentBatches = $overview['recent_batches'] ?? [];
$periods = $overview['periods'] ?? [];
$recentActivities = $overview['recent_activities'] ?? [];
?>
<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Total Karyawan Perusahaan</div>
            <div class="fs-3 fw-bold mt-1"><?= (int)($overview['active_employees'] ?? 0) ?></div>
            <div class="small text-muted">Total terdaftar semua divisi: <?= (int)($overview['total_employees'] ?? 0) ?></div>
          </div>
          <span class="badge bg-dark-subtle text-dark p-2"><i class="bi bi-buildings fs-5"></i></span>
        </div>
      </div>
    </div>
  </div>

  <?php foreach ($divisions as $div): ?>
    <div class="col-12 col-md-4">
      <div class="card pbs-kpi-card h-100">
        <div class="card-body">
          <div class="d-flex justify-content-between align-items-start">
            <div>
              <div class="text-muted small fw-semibold"><?= SecurityHelper::e($div['name']) ?></div>
              <div class="fs-3 fw-bold mt-1"><?= (int)$div['active_employees'] ?> <span class="fs-6 fw-normal text-muted">aktif</span></div>
              <div class="small text-muted">Periode terbuka: <?= (int)$div['open_periods'] ?></div>
            </div>
            <a href="<?= SecurityHelper::e(View::url('/division/' . strtolower($div['code']) . '/overview')) ?>" class="btn btn-outline-primary btn-sm">
              Buka Divisi
            </a>
          </div>
        </div>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-7">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-clipboard-check me-2 text-primary"></i>Ringkasan Payroll Batch Per Periode</h2>
        <div class="d-flex gap-2 align-items-center">
          <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-folder2-open me-1"></i>Kelola &amp; Setujui Payroll
          </a>
        </div>
      </div>
      <div class="card-body">
        <?php if (empty($batchStatusSummary)): ?>
          <div class="alert alert-light border mb-0 small text-muted">
            Belum ada batch penggajian yang dibuat. Admin divisi atau Direktur dapat membuat batch DRAFT dari menu <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>">Proses &amp; Approval Payroll</a>.
          </div>
        <?php else: ?>
          <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach ($batchStatusSummary as $st): ?>
              <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass($st['status'])) ?> fs-6 px-3 py-2">
                <?= SecurityHelper::e(FormatHelper::batchStatusLabel((string)$st['status'])) ?>: <?= (int)$st['total_batches'] ?>
              </span>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <?php if (!empty($recentBatches)): ?>
          <div class="table-responsive mt-3">
            <table class="table table-sm table-hover align-middle mb-0">
              <thead class="table-light">
                <tr>
                  <th>Batch / Divisi</th>
                  <th>Periode</th>
                  <th class="text-center">Karyawan</th>
                  <th class="text-end">Pendapatan</th>
                  <th class="text-end">Potongan</th>
                  <th class="text-end">Gaji Bersih</th>
                  <th>Status</th>
                  <th class="text-end">Aksi</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($recentBatches as $b): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold small"><?= SecurityHelper::e((string)($b['batch_code'] ?? ('BATCH #' . $b['id']))) ?></div>
                      <div class="small text-muted"><?= SecurityHelper::e($b['division_code']) ?> &bull; Rev #<?= (int)$b['current_revision_no'] ?></div>
                    </td>
                    <td class="small"><?= SecurityHelper::e($b['period_label']) ?></td>
                    <td class="text-center small"><?= (int)$b['total_employees'] ?></td>
                    <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_gross'] ?? '0')) ?></td>
                    <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_deductions'] ?? '0')) ?></td>
                    <td class="text-end small fw-bold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_net_pay'] ?? '0')) ?></td>
                    <td>
                      <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass($b['status'])) ?>"><?= SecurityHelper::e($b['status']) ?></span>
                    </td>
                    <td class="text-end">
                      <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$b['id'])) ?>" class="btn btn-outline-primary btn-sm">Detail</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-gear-wide-connected me-2 text-dark"></i>Akses Cepat Direktur (Global)</h2>
      </div>
      <div class="card-body">
        <div class="list-group list-group-flush">
          <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-check2-square me-2 text-primary"></i>Proses, Approval &amp; Finalisasi Payroll</span>
            <span class="badge bg-primary">Global</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/payroll-payments')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-bank me-2 text-success"></i>Pembayaran Gaji &amp; Ekspor Excel Bank</span>
            <span class="badge bg-success">Global</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/payslips')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>Slip Gaji Resmi (Snapshot PDF)</span>
            <span class="badge bg-danger">Global</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/direktur/policies')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-sliders me-2"></i>Kebijakan Payroll (BPJS, PPh 21, Lembur)</span>
            <span class="badge bg-dark">Direktur</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/employees')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-person-badge me-2"></i>Data Karyawan Seluruh Divisi</span>
            <span class="badge bg-secondary">Aktif</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/direktur/audit-logs')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-journal-text me-2"></i>Audit Log Aktivitas Keamanan</span>
            <span class="badge bg-secondary">Aktif</span>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <div class="col-12 col-lg-7">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-calendar3 me-2 text-primary"></i>Daftar Periode Kerja Seluruh Divisi</h2>
        <a href="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>" class="btn btn-outline-secondary btn-sm">Kelola Periode</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Divisi</th>
                <th>Periode</th>
                <th>Hari Kerja</th>
                <th>Total Menit Kerja</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($periods)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada periode terdaftar.</td></tr>
              <?php else: ?>
                <?php foreach ($periods as $p): ?>
                  <tr>
                    <td><span class="badge <?= $p['division_code'] === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>"><?= SecurityHelper::e($p['division_code']) ?></span></td>
                    <td class="fw-semibold"><?= SecurityHelper::e($p['period_label']) ?></td>
                    <td><?= (int)$p['working_days'] ?> hari</td>
                    <td><?= number_format((int)$p['total_work_minutes'], 0, ',', '.') ?> menit</td>
                    <td><span class="badge <?= $p['status'] === 'OPEN' ? 'bg-success' : 'bg-secondary' ?>"><?= SecurityHelper::e($p['status']) ?></span></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-5">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-activity me-2 text-success"></i>Aktivitas Payroll Terbaru</h2>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Waktu</th>
                <th>Batch / Periode</th>
                <th>Transisi</th>
                <th>Oleh</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($recentActivities)): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada aktivitas proses payroll.</td></tr>
              <?php else: ?>
                <?php foreach ($recentActivities as $act): ?>
                  <tr>
                    <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($act['created_at'])) ?></td>
                    <td class="small">
                      <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$act['batch_id'])) ?>" class="fw-semibold text-decoration-none">
                        <?= SecurityHelper::e((string)($act['batch_code'] ?? ('Batch #' . $act['batch_id']))) ?>
                      </a>
                      <div class="text-muted"><?= SecurityHelper::e((string)($act['division_code'] ?? '')) ?> &bull; <?= SecurityHelper::e((string)($act['period_label'] ?? '')) ?></div>
                    </td>
                    <td class="small">
                      <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass((string)$act['to_status'])) ?>"><?= SecurityHelper::e((string)$act['to_status']) ?></span>
                    </td>
                    <td class="small"><?= SecurityHelper::e((string)($act['actor_name'] ?? '-')) ?></td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>
