<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$periods = $summary['periods'] ?? [];
$batches = $summary['batches'] ?? [];
$recentActivities = $summary['recent_activities'] ?? [];
?>
<div class="row g-3 mb-4">
  <div class="col-12 col-md-4">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Karyawan Divisi Eksterior</div>
            <div class="fs-3 fw-bold mt-1"><?= (int)($summary['active_employees'] ?? 0) ?></div>
            <div class="small text-muted">Total terdaftar: <?= (int)($summary['total_employees'] ?? 0) ?></div>
          </div>
          <span class="badge bg-info-subtle text-info p-2"><i class="bi bi-people fs-5"></i></span>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Periode Terbuka (Eksterior)</div>
            <div class="fs-3 fw-bold mt-1"><?= (int)($summary['open_periods_count'] ?? 0) ?></div>
            <div class="small text-muted">Menit kerja dihitung dinamis</div>
          </div>
          <span class="badge bg-primary-subtle text-primary p-2"><i class="bi bi-calendar3 fs-5"></i></span>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-md-4">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <div class="text-muted small fw-semibold">Kebijakan Aktif</div>
            <div class="fs-6 fw-bold mt-2">Pembulatan: <?= SecurityHelper::e((string)($policy['rounding_mode'] ?? 'NONE')) ?></div>
            <div class="small text-muted">
              BPJS TK: <?= !empty($policy['bpjs_tk_enabled']) ? 'Aktif' : 'Nonaktif (0)' ?> |
              BPJS Kes: <?= !empty($policy['bpjs_kes_enabled']) ? 'Aktif' : 'Nonaktif (0)' ?>
            </div>
          </div>
          <span class="badge bg-secondary-subtle text-secondary p-2"><i class="bi bi-sliders fs-5"></i></span>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-12 col-lg-8">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-file-earmark-spreadsheet me-2 text-info"></i>Ringkasan Payroll Divisi Eksterior</h2>
        <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="btn btn-primary btn-sm">Buka Proses Payroll</a>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Batch &amp; Periode</th>
                <th class="text-center">Karyawan</th>
                <th class="text-end">Total Pendapatan</th>
                <th class="text-end">Total Potongan</th>
                <th class="text-end">Gaji Bersih</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($batches)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">Belum ada batch payroll pada Divisi Eksterior.</td></tr>
              <?php else: ?>
                <?php foreach ($batches as $b): ?>
                  <tr>
                    <td>
                      <div class="fw-semibold small"><?= SecurityHelper::e((string)($b['batch_code'] ?? ('Batch #' . $b['id']))) ?></div>
                      <div class="small text-muted"><?= SecurityHelper::e($b['period_label']) ?> (Rev #<?= (int)$b['current_revision_no'] ?>)</div>
                    </td>
                    <td class="text-center small"><?= (int)$b['total_employees'] ?></td>
                    <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_gross'] ?? '0')) ?></td>
                    <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_deductions'] ?? '0')) ?></td>
                    <td class="text-end small fw-bold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($b['total_net_pay'] ?? '0')) ?></td>
                    <td><span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass($b['status'])) ?>"><?= SecurityHelper::e($b['status']) ?></span></td>
                    <td class="text-end">
                      <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$b['id'])) ?>" class="btn btn-outline-primary btn-sm">Detail</a>
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="col-12 col-lg-4">
    <div class="card pbs-card h-100">
      <div class="card-header bg-white py-3">
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-signpost-split me-2 text-info"></i>Navigasi Divisi Eksterior</h2>
      </div>
      <div class="card-body">
        <div class="list-group list-group-flush">
          <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calculator me-2 text-primary"></i>Proses &amp; Kalkulasi Payroll Eksterior</span>
            <span class="badge bg-primary">Aktif</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/payroll-payments')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-bank me-2 text-success"></i>Pembayaran &amp; Rekap Transfer Excel</span>
            <span class="badge bg-success">Aktif</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/payslips')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>Slip Gaji Resmi Divisi Eksterior</span>
            <span class="badge bg-danger">PDF</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-calendar-range me-2"></i>Periode Kerja Eksterior</span>
            <span class="badge bg-secondary">P5</span>
          </a>
          <a href="<?= SecurityHelper::e(View::url('/employees')) ?>" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">
            <span><i class="bi bi-people me-2"></i>Data Karyawan Eksterior</span>
            <span class="badge bg-secondary">P3</span>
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
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-calendar-range me-2 text-info"></i>Periode Kerja Divisi Eksterior</h2>
        <span class="badge bg-info text-dark">Scope: EKSTERIOR</span>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Periode</th>
                <th>Hari Kerja</th>
                <th>Jam/Hari</th>
                <th>Total Menit Kerja</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($periods)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">Belum ada periode penggajian untuk Divisi Eksterior.</td></tr>
              <?php else: ?>
                <?php foreach ($periods as $p): ?>
                  <tr>
                    <td class="fw-semibold"><?= SecurityHelper::e($p['period_label']) ?></td>
                    <td><?= (int)$p['working_days'] ?> hari</td>
                    <td><?= SecurityHelper::e((string)$p['work_hours_per_day']) ?> jam</td>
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
        <h2 class="h6 mb-0 fw-bold"><i class="bi bi-activity me-2 text-info"></i>Aktivitas Payroll Terbaru (Eksterior)</h2>
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
              <tr><th>Waktu</th><th>Batch</th><th>Status</th><th>Oleh</th></tr>
            </thead>
            <tbody>
              <?php if (empty($recentActivities)): ?>
                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada aktivitas payroll untuk Divisi Eksterior.</td></tr>
              <?php else: ?>
                <?php foreach ($recentActivities as $act): ?>
                  <tr>
                    <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($act['created_at'])) ?></td>
                    <td class="small">
                      <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . (int)$act['batch_id'])) ?>" class="fw-semibold text-decoration-none">
                        <?= SecurityHelper::e((string)($act['batch_code'] ?? ('Batch #' . $act['batch_id']))) ?>
                      </a>
                      <div class="text-muted"><?= SecurityHelper::e((string)($act['period_label'] ?? '')) ?></div>
                    </td>
                    <td class="small"><span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass((string)$act['to_status'])) ?>"><?= SecurityHelper::e((string)$act['to_status']) ?></span></td>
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
