<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Lembur Karyawan</h1>
    <p class="text-muted small mb-0">Pencatatan jam lembur (mendukung lintas tengah malam &amp; validasi overlap rentang waktu). Tarif referensi mengikuti Kebijakan Payroll Phase 4.</p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreateOvertimeModal">
    <i class="bi bi-plus-lg me-1"></i>Catat Lembur
  </button>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/overtime')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-md-3">
          <label class="form-label small mb-1">Divisi</label>
          <select name="division_id" class="form-select form-select-sm">
            <option value="">Semua Divisi</option>
            <?php foreach ($divisions as $div): ?>
              <option value="<?= (int)$div['id'] ?>" <?= (int)($filters['division_id'] ?? 0) === (int)$div['id'] ? 'selected' : '' ?>><?= SecurityHelper::e($div['name']) ?></option>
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
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua</option>
          <?php foreach (['DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED'] as $st): ?>
            <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/overtime')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsOvertimeTable">
        <thead class="table-light">
          <tr>
            <th>Tanggal</th>
            <th>Karyawan</th>
            <th>Rentang Waktu</th>
            <th>Durasi</th>
            <th>Estimasi Ref. Kebijakan</th>
            <th>Status</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($overtimeRecords as $ot): ?>
            <?php $id = (int)$ot['id']; $locked = (int)$ot['is_locked'] === 1 || (string)$ot['period_status'] === 'CLOSED'; ?>
            <tr>
              <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateId($ot['overtime_date'])) ?></td>
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($ot['full_name']) ?></div>
                <div class="small text-muted"><?= SecurityHelper::e($ot['nik']) ?> &bull; <?= SecurityHelper::e($ot['division_name']) ?></div>
              </td>
              <td class="small">
                <?php if (!empty($ot['start_time']) && !empty($ot['end_time'])): ?>
                  <?= SecurityHelper::e(substr((string)$ot['start_time'], 0, 5)) ?> - <?= SecurityHelper::e(substr((string)$ot['end_time'], 0, 5)) ?>
                  <?php if ((int)$ot['is_overnight'] === 1): ?>
                    <span class="badge bg-dark">Lintas Tengah Malam (+1h)</span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-muted">Durasi langsung</span>
                <?php endif; ?>
                <?php if (!empty($ot['description'])): ?>
                  <div class="text-muted"><?= SecurityHelper::e($ot['description']) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="fw-semibold"><?= (int)$ot['hours'] ?> jam <?= (int)$ot['minutes'] ?> menit</span>
                <div class="small text-muted">(<?= (int)$ot['duration_minutes'] ?> menit)</div>
              </td>
              <td class="small">
                <div><?= SecurityHelper::e(FormatHelper::rupiah($ot['total_amount'])) ?></div>
                <div class="text-muted">Ref: <?= (float)$ot['multiplier_ref'] ?> &times; 1/<?= (int)$ot['divisor_ref'] ?></div>
              </td>
              <td><span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$ot['status']) ?>"><?= SecurityHelper::e($ot['status']) ?></span></td>
              <td class="text-end text-nowrap">
                <?php if (!$locked): ?>
                  <button type="button"
                          class="btn btn-outline-secondary btn-sm btn-correct-overtime"
                          data-action-url="<?= SecurityHelper::e(View::url('/overtime/' . $id . '/correct')) ?>"
                          data-label="<?= SecurityHelper::e($ot['full_name'] . ' (' . FormatHelper::dateId($ot['overtime_date']) . ')') ?>"
                          data-start="<?= SecurityHelper::e(substr((string)($ot['start_time'] ?? '17:00'), 0, 5)) ?>"
                          data-end="<?= SecurityHelper::e(substr((string)($ot['end_time'] ?? '19:00'), 0, 5)) ?>"
                          data-overnight="<?= (int)$ot['is_overnight'] ?>"
                          data-desc="<?= SecurityHelper::e((string)($ot['description'] ?? '')) ?>">
                    Koreksi
                  </button>
                  <?php if ((string)$ot['status'] === 'DRAFT'): ?>
                    <form method="POST" action="<?= SecurityHelper::e(View::url('/overtime/' . $id . '/transition')) ?>" class="d-inline">
                      <?= SecurityHelper::csrfField() ?>
                      <input type="hidden" name="target_status" value="SUBMITTED">
                      <button type="submit" class="btn btn-outline-primary btn-sm">Ajukan</button>
                    </form>
                  <?php endif; ?>
                  <?php if (in_array((string)$ot['status'], ['DRAFT', 'SUBMITTED'], true)): ?>
                    <form method="POST" action="<?= SecurityHelper::e(View::url('/overtime/' . $id . '/transition')) ?>" class="d-inline">
                      <?= SecurityHelper::csrfField() ?>
                      <input type="hidden" name="target_status" value="APPROVED">
                      <button type="submit" class="btn btn-outline-success btn-sm">Setujui</button>
                    </form>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm btn-reject-generic"
                            data-action-url="<?= SecurityHelper::e(View::url('/overtime/' . $id . '/transition')) ?>"
                            data-target-status="REJECTED"
                            data-label="<?= SecurityHelper::e($ot['full_name']) ?>">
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

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history me-2"></i>Riwayat Perubahan Lembur</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>Waktu</th><th>ID</th><th>Aksi</th><th>Status</th><th>Alasan</th><th>Oleh</th></tr></thead>
        <tbody>
          <?php if ($histories === []): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">Belum ada riwayat lembur.</td></tr>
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

<!-- Modal Catat Lembur -->
<div class="modal fade" id="pbsCreateOvertimeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/overtime')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($idempotencyToken) ?>">
      <div class="modal-header">
        <h5 class="modal-title">Catat Lembur Karyawan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Periode Kerja (OPEN) <span class="text-danger">*</span></label>
          <select name="payroll_period_id" class="form-select" required>
            <option value="">-- Pilih Periode OPEN --</option>
            <?php foreach ($openPeriods as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' — ' . $p['division_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Karyawan <span class="text-danger">*</span></label>
          <select name="employee_id" class="form-select" required>
            <option value="">-- Pilih Karyawan --</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= (int)$emp['id'] ?>"><?= SecurityHelper::e($emp['nik'] . ' — ' . $emp['full_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tanggal Lembur <span class="text-danger">*</span></label>
          <input type="date" name="overtime_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Mulai <span class="text-danger">*</span></label>
          <input type="time" name="start_time" class="form-control" value="17:30" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Jam Selesai <span class="text-danger">*</span></label>
          <input type="time" name="end_time" class="form-control" value="20:30" required>
        </div>
        <div class="col-md-6">
          <div class="form-check mt-2">
            <input class="form-check-input" type="checkbox" name="is_overnight" value="1" id="ot_overnight_chk">
            <label class="form-check-label small" for="ot_overnight_chk">Lintas tengah malam (otomatis aktif jika Jam Selesai &le; Jam Mulai)</label>
          </div>
        </div>
        <div class="col-md-6">
          <label class="form-label">Status Awal</label>
          <select name="status" class="form-select">
            <option value="DRAFT">DRAFT</option>
            <option value="SUBMITTED">SUBMITTED</option>
          </select>
        </div>
        <div class="col-12">
          <label class="form-label">Uraian Pekerjaan Lembur</label>
          <input type="text" name="description" class="form-control" maxlength="255" placeholder="Contoh: Penyelesaian proyek interior showroom">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Lembur</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Koreksi Lembur -->
<div class="modal fade" id="pbsCorrectOvertimeModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" id="pbsCorrectOvertimeForm" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title">Koreksi Lembur: <span id="corr_ot_label"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Jam Mulai <span class="text-danger">*</span></label>
          <input type="time" name="start_time" id="corr_ot_start" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Jam Selesai <span class="text-danger">*</span></label>
          <input type="time" name="end_time" id="corr_ot_end" class="form-control" required>
        </div>
        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_overnight" value="1" id="corr_ot_overnight">
            <label class="form-check-label small" for="corr_ot_overnight">Lintas tengah malam</label>
          </div>
        </div>
        <div class="col-12">
          <label class="form-label">Uraian Pekerjaan</label>
          <input type="text" name="description" id="corr_ot_desc" class="form-control" maxlength="255">
        </div>
        <div class="col-12">
          <label class="form-label">Alasan Koreksi <span class="text-danger">*</span></label>
          <input type="text" name="correction_reason" class="form-control" required>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Koreksi</button>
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
        <textarea name="reason" class="form-control" rows="2" required></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger">Tolak</button>
      </div>
    </form>
  </div>
</div>
