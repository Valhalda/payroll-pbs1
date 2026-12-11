<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Absensi Karyawan</h1>
    <p class="text-muted small mb-0">Catatan absensi harian menjadi sumber utama (tersinkron otomatis dengan rekap periode, keterlambatan, dan absen tak berbayar).</p>
  </div>
  <div class="d-flex gap-2">
    <a href="<?= SecurityHelper::e(View::url('/attendance/template')) ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-download me-1"></i>Template CSV
    </a>
    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsImportAttendanceModal">
      <i class="bi bi-upload me-1"></i>Impor CSV / Excel
    </button>
    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreateAttendanceModal">
      <i class="bi bi-plus-lg me-1"></i>Catat Absensi
    </button>
  </div>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/attendance')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-md-2">
          <label class="form-label small mb-1">Divisi</label>
          <select name="division_id" class="form-select form-select-sm">
            <option value="">Semua Divisi</option>
            <?php foreach ($divisions as $div): ?>
              <option value="<?= (int)$div['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$div['id'] ? 'selected' : '' ?>>
                <?= SecurityHelper::e($div['name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      <?php endif; ?>
      <div class="col-md-3">
        <label class="form-label small mb-1">Periode Kerja</label>
        <select name="payroll_period_id" class="form-select form-select-sm">
          <option value="">Semua Periode</option>
          <?php foreach ($allPeriods as $p): ?>
            <option value="<?= (int)$p['id'] ?>" <?= (int)($filters['payroll_period_id'] ?? 0) === (int)$p['id'] ? 'selected' : '' ?>>
              <?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' (' . $p['division_code'] . ')') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Status Kehadiran</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua</option>
          <?php foreach (['HADIR', 'IZIN', 'SAKIT', 'CUTI', 'TIDAK_HADIR'] as $st): ?>
            <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Validasi</label>
        <select name="validation_status" class="form-select form-select-sm">
          <option value="">Semua</option>
          <?php foreach (['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'] as $vs): ?>
            <option value="<?= $vs ?>" <?= ($filters['validation_status'] ?? '') === $vs ? 'selected' : '' ?>><?= $vs ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/attendance')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabAttDaily" type="button">Absensi Harian (<?= count($dailyRecords) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAttRecap" type="button">Rekap Periode Tersinkron (<?= count($periodRecaps) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabAttHistory" type="button">Riwayat Perubahan</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="tabAttDaily">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle pbs-datatable" id="pbsAttendanceDailyTable">
            <thead class="table-light">
              <tr>
                <th>Tanggal</th>
                <th>Karyawan</th>
                <th>Periode</th>
                <th>Shift</th>
                <th>Status</th>
                <th>Jam &amp; Terlambat</th>
                <th>Validasi</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($dailyRecords as $row): ?>
                <?php $id = (int)$row['id']; $locked = (int)$row['is_locked'] === 1 || (string)$row['period_status'] === 'CLOSED'; ?>
                <tr>
                  <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateId($row['work_date'])) ?></td>
                  <td>
                    <div class="fw-semibold"><?= SecurityHelper::e($row['full_name']) ?></div>
                    <div class="small text-muted"><?= SecurityHelper::e($row['nik']) ?> &bull; <?= SecurityHelper::e($row['division_name']) ?></div>
                  </td>
                  <td class="small"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$row['period_year'], (int)$row['period_month'])) ?></td>
                  <td class="small"><span class="badge bg-light text-dark border"><?= SecurityHelper::e($row['shift_code']) ?></span></td>
                  <td>
                    <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$row['status']) ?>"><?= SecurityHelper::e($row['status']) ?></span>
                    <?php if ((int)$row['is_unpaid_absence'] === 1): ?>
                      <div class="small text-danger mt-1">Unpaid Absence</div>
                    <?php elseif (in_array((string)$row['status'], ['SAKIT', 'CUTI'], true)): ?>
                      <div class="small text-success mt-1">Tidak dipotong otomatis</div>
                    <?php endif; ?>
                  </td>
                  <td class="small">
                    <?php if ($row['check_in_time'] || $row['check_out_time']): ?>
                      <?= SecurityHelper::e(substr((string)$row['check_in_time'], 0, 5)) ?> - <?= SecurityHelper::e(substr((string)$row['check_out_time'], 0, 5)) ?>
                      <div class="text-muted"><?= SecurityHelper::e(FormatHelper::minutesToHoursLabel((int)$row['work_duration_minutes'])) ?></div>
                    <?php else: ?>
                      <span class="text-muted">-</span>
                    <?php endif; ?>
                    <?php if ((int)$row['late_minutes'] > 0): ?>
                      <div class="text-warning-emphasis fw-semibold">Terlambat: <?= (int)$row['late_minutes'] ?> mnt</div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$row['validation_status']) ?>"><?= SecurityHelper::e($row['validation_status']) ?></span>
                    <?php if ((int)$row['correction_count'] > 0): ?>
                      <div class="small text-muted">Koreksi <?= (int)$row['correction_count'] ?>x</div>
                    <?php endif; ?>
                  </td>
                  <td class="text-end text-nowrap">
                    <?php if (!$locked): ?>
                      <button type="button"
                              class="btn btn-outline-secondary btn-sm btn-correct-attendance"
                              data-action-url="<?= SecurityHelper::e(View::url('/attendance/' . $id . '/correct')) ?>"
                              data-emp-name="<?= SecurityHelper::e($row['full_name'] . ' (' . FormatHelper::dateId($row['work_date']) . ')') ?>"
                              data-shift="<?= SecurityHelper::e($row['shift_code']) ?>"
                              data-status="<?= SecurityHelper::e($row['status']) ?>"
                              data-in="<?= SecurityHelper::e(substr((string)($row['check_in_time'] ?? ''), 0, 5)) ?>"
                              data-out="<?= SecurityHelper::e(substr((string)($row['check_out_time'] ?? ''), 0, 5)) ?>"
                              data-late="<?= (int)$row['late_minutes'] ?>"
                              data-unpaid="<?= (int)$row['is_unpaid_absence'] ?>"
                              data-notes="<?= SecurityHelper::e((string)($row['notes'] ?? '')) ?>">
                        Koreksi
                      </button>
                      <?php if ((string)$row['validation_status'] === 'DRAFT'): ?>
                        <form method="POST" action="<?= SecurityHelper::e(View::url('/attendance/' . $id . '/transition')) ?>" class="d-inline">
                          <?= SecurityHelper::csrfField() ?>
                          <input type="hidden" name="target_status" value="SUBMITTED">
                          <button type="submit" class="btn btn-outline-primary btn-sm">Ajukan</button>
                        </form>
                      <?php endif; ?>
                      <?php if (in_array((string)$row['validation_status'], ['DRAFT', 'SUBMITTED'], true)): ?>
                        <form method="POST" action="<?= SecurityHelper::e(View::url('/attendance/' . $id . '/transition')) ?>" class="d-inline">
                          <?= SecurityHelper::csrfField() ?>
                          <input type="hidden" name="target_status" value="APPROVED">
                          <button type="submit" class="btn btn-outline-success btn-sm">Setujui</button>
                        </form>
                        <button type="button"
                                class="btn btn-outline-danger btn-sm btn-reject-generic"
                                data-action-url="<?= SecurityHelper::e(View::url('/attendance/' . $id . '/transition')) ?>"
                                data-target-status="REJECTED"
                                data-label="<?= SecurityHelper::e($row['full_name'] . ' (' . FormatHelper::dateId($row['work_date']) . ')') ?>">
                          Tolak
                        </button>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="badge bg-secondary"><i class="bi bi-lock"></i> Terkunci</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabAttRecap">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle pbs-datatable" id="pbsAttendanceRecapTable">
            <thead class="table-light">
              <tr>
                <th>Periode</th>
                <th>Karyawan</th>
                <th>Divisi</th>
                <th class="text-center">Hadir</th>
                <th class="text-center">Sakit</th>
                <th class="text-center">Izin</th>
                <th class="text-center">Cuti</th>
                <th class="text-center">Tidak Hadir</th>
                <th class="text-center">Tervalidasi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($periodRecaps as $r): ?>
                <tr>
                  <td class="small"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$r['period_year'], (int)$r['period_month'])) ?></td>
                  <td>
                    <div class="fw-semibold"><?= SecurityHelper::e($r['full_name']) ?></div>
                    <div class="small text-muted"><?= SecurityHelper::e($r['nik']) ?></div>
                  </td>
                  <td class="small"><?= SecurityHelper::e($r['division_name']) ?></td>
                  <td class="text-center fw-semibold text-success"><?= (int)$r['present_days'] ?></td>
                  <td class="text-center"><?= (int)$r['sick_days'] ?></td>
                  <td class="text-center"><?= (int)$r['permission_days'] ?></td>
                  <td class="text-center"><?= (int)$r['leave_days'] ?></td>
                  <td class="text-center fw-semibold text-danger"><?= (int)$r['absent_days'] ?></td>
                  <td class="text-center"><span class="badge bg-primary"><?= (int)$r['approved_days'] ?> hari</span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabAttHistory">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Waktu</th>
                <th>ID Entri</th>
                <th>Aksi</th>
                <th>Status</th>
                <th>Alasan / Keterangan</th>
                <th>Oleh</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($histories === []): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">Belum ada riwayat perubahan absensi.</td></tr>
              <?php else: ?>
                <?php foreach ($histories as $h): ?>
                  <tr>
                    <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
                    <td class="small">#<?= (int)$h['entity_id'] ?></td>
                    <td><span class="badge bg-light text-dark border"><?= SecurityHelper::e($h['action_type']) ?></span></td>
                    <td class="small"><?= SecurityHelper::e((string)($h['old_status'] ?? '-')) ?> &rarr; <?= SecurityHelper::e((string)($h['new_status'] ?? '-')) ?></td>
                    <td class="small"><?= SecurityHelper::e((string)($h['reason'] ?? '-')) ?></td>
                    <td class="small"><?= SecurityHelper::e((string)($h['actor_name'] ?? $h['actor_username'] ?? '-')) ?></td>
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

<!-- Modal Catat Absensi -->
<div class="modal fade" id="pbsCreateAttendanceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/attendance')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($idempotencyToken) ?>">
      <div class="modal-header">
        <h5 class="modal-title">Catat Absensi Harian</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Periode Kerja (OPEN) <span class="text-danger">*</span></label>
          <select name="payroll_period_id" class="form-select" required>
            <option value="">-- Pilih Periode OPEN --</option>
            <?php foreach ($openPeriods as $p): ?>
              <option value="<?= (int)$p['id'] ?>">
                <?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' — ' . $p['division_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Karyawan <span class="text-danger">*</span></label>
          <select name="employee_id" class="form-select" required>
            <option value="">-- Pilih Karyawan --</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>">
                <?= SecurityHelper::e($emp['nik'] . ' — ' . $emp['full_name'] . ' (' . $emp['division_code'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tanggal <span class="text-danger">*</span></label>
          <input type="date" name="work_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Shift</label>
          <input type="text" name="shift_code" class="form-control" value="REGULER" maxlength="30">
        </div>
        <div class="col-md-4">
          <label class="form-label">Status Kehadiran <span class="text-danger">*</span></label>
          <select name="status" class="form-select" required>
            <option value="HADIR">HADIR</option>
            <option value="IZIN">IZIN</option>
            <option value="SAKIT">SAKIT</option>
            <option value="CUTI">CUTI</option>
            <option value="TIDAK_HADIR">TIDAK_HADIR</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Masuk</label>
          <input type="time" name="check_in_time" class="form-control" value="08:00">
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Pulang</label>
          <input type="time" name="check_out_time" class="form-control" value="17:00">
        </div>
        <div class="col-md-4">
          <label class="form-label">Keterlambatan (Menit)</label>
          <input type="number" name="late_minutes" class="form-control" min="0" max="600" value="0">
        </div>
        <div class="col-md-6">
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_unpaid_absence" value="1" id="att_unpaid_chk">
            <label class="form-check-label small" for="att_unpaid_chk">Tandai sebagai Unpaid Absence (khusus IZIN tanpa upah / TIDAK_HADIR; SAKIT &amp; CUTI tidak otomatis dipotong)</label>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label">Status Awal</label>
          <select name="validation_status" class="form-select">
            <option value="DRAFT">DRAFT</option>
            <option value="SUBMITTED">SUBMITTED (Siap Validasi)</option>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label">Catatan</label>
          <input type="text" name="notes" class="form-control" maxlength="500" placeholder="Keterangan tambahan opsional">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Absensi</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Koreksi Absensi -->
<div class="modal fade" id="pbsCorrectAttendanceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" id="pbsCorrectAttendanceForm" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title">Koreksi Absensi: <span id="corr_att_emp_name"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-4">
          <label class="form-label">Shift</label>
          <input type="text" name="shift_code" id="corr_att_shift" class="form-control" maxlength="30" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Status Kehadiran</label>
          <select name="status" id="corr_att_status" class="form-select" required>
            <option value="HADIR">HADIR</option>
            <option value="IZIN">IZIN</option>
            <option value="SAKIT">SAKIT</option>
            <option value="CUTI">CUTI</option>
            <option value="TIDAK_HADIR">TIDAK_HADIR</option>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Terlambat (Menit)</label>
          <input type="number" name="late_minutes" id="corr_att_late" class="form-control" min="0" max="600">
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Masuk</label>
          <input type="time" name="check_in_time" id="corr_att_in" class="form-control">
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Pulang</label>
          <input type="time" name="check_out_time" id="corr_att_out" class="form-control">
        </div>
        <div class="col-md-4 d-flex align-items-end">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_unpaid_absence" value="1" id="corr_att_unpaid">
            <label class="form-check-label small" for="corr_att_unpaid">Unpaid Absence</label>
          </div>
        </div>
        <div class="col-12">
          <label class="form-label">Catatan</label>
          <input type="text" name="notes" id="corr_att_notes" class="form-control" maxlength="500">
        </div>
        <div class="col-12">
          <label class="form-label">Alasan Koreksi <span class="text-danger">*</span></label>
          <input type="text" name="correction_reason" class="form-control" required placeholder="Wajib diisi; snapshot sebelum &amp; sesudah akan disimpan">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Koreksi</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Impor CSV/Excel -->
<div class="modal fade" id="pbsImportAttendanceModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/attendance/import')) ?>" enctype="multipart/form-data" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title">Impor Absensi Massal (CSV / Excel)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Periode Kerja Tujuan (OPEN) <span class="text-danger">*</span></label>
          <select name="payroll_period_id" class="form-select" required>
            <option value="">-- Pilih Periode OPEN --</option>
            <?php foreach ($openPeriods as $p): ?>
              <option value="<?= (int)$p['id'] ?>">
                <?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' — ' . $p['division_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="mb-3">
          <label class="form-label">File Absensi (.csv / .xlsx) <span class="text-danger">*</span></label>
          <input type="file" name="attendance_file" class="form-control" accept=".csv,.xlsx,.xls" required>
        </div>
        <p class="small text-muted mb-0">Impor dijalankan dalam transaksi database atomik: jika ada 1 baris tidak valid atau duplikat, seluruh impor akan di-rollback.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Proses Impor</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Penolakan Generik -->
<div class="modal fade" id="pbsRejectGenericModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" id="pbsRejectGenericForm" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="target_status" id="reject_generic_target_status" value="REJECTED">
      <div class="modal-header">
        <h5 class="modal-title">Tolak Catatan: <span id="reject_generic_label"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required placeholder="Jelaskan alasan penolakan"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger">Tolak Catatan</button>
      </div>
    </form>
  </div>
</div>
