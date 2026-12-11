<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Periode Kerja Payroll</h1>
    <p class="text-muted small mb-0">Kelola periode kerja per divisi, validasi kelengkapan operasional sebelum penutupan (CLOSED), dan pantau riwayat perubahan.</p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreatePeriodModal">
    <i class="bi bi-plus-lg me-1"></i>Buat Periode Kerja
  </button>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>" class="row g-2 align-items-end">
      <?php if ($isDirektur): ?>
        <div class="col-md-3">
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
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <option value="OPEN" <?= ($filters['status'] ?? '') === 'OPEN' ? 'selected' : '' ?>>OPEN</option>
          <option value="CLOSED" <?= ($filters['status'] ?? '') === 'CLOSED' ? 'selected' : '' ?>>CLOSED</option>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label small mb-1">Tahun</label>
        <input type="number" name="year" class="form-control form-control-sm" min="2020" max="2100" value="<?= !empty($filters['year']) ? (int)$filters['year'] : '' ?>" placeholder="Semua">
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsPeriodsTable">
        <thead class="table-light">
          <tr>
            <th>Periode</th>
            <th>Divisi</th>
            <th>Rentang Tanggal</th>
            <th>Hari Kerja</th>
            <th>Cut-off</th>
            <th>Status</th>
            <th>Kesiapan Tutup</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($periods as $p): ?>
            <?php
              $pid = (int)$p['id'];
              $isOpen = (string)$p['status'] === 'OPEN';
              $readiness = $readinessMap[$pid] ?? null;
            ?>
            <tr>
              <td class="fw-semibold">
                <?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month'])) ?>
                <?php if (!empty($p['notes'])): ?>
                  <div class="small text-muted fw-normal"><?= SecurityHelper::e($p['notes']) ?></div>
                <?php endif; ?>
              </td>
              <td><span class="badge bg-light text-dark border"><?= SecurityHelper::e($p['division_name']) ?></span></td>
              <td class="small"><?= SecurityHelper::e(FormatHelper::dateId($p['start_date'])) ?> s.d. <?= SecurityHelper::e(FormatHelper::dateId($p['end_date'])) ?></td>
              <td><?= (int)$p['working_days'] ?> hari</td>
              <td class="small"><?= SecurityHelper::e(FormatHelper::dateId($p['cutoff_date'])) ?></td>
              <td>
                <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$p['status']) ?>">
                  <?= SecurityHelper::e(FormatHelper::operationalStatusLabel((string)$p['status'])) ?>
                </span>
                <?php if (!$isOpen && !empty($p['closed_at'])): ?>
                  <div class="small text-muted mt-1">Ditutup <?= SecurityHelper::e(FormatHelper::dateTimeId($p['closed_at'])) ?></div>
                <?php endif; ?>
              </td>
              <td class="small">
                <?php if ($isOpen && $readiness !== null): ?>
                  <?php if ($readiness['can_close']): ?>
                    <span class="text-success"><i class="bi bi-check-circle me-1"></i>Siap ditutup</span>
                  <?php else: ?>
                    <span class="text-warning-emphasis"><i class="bi bi-exclamation-circle me-1"></i><?= count($readiness['blockers']) ?> item pending</span>
                    <ul class="mb-0 ps-3 text-muted">
                      <?php foreach ($readiness['blockers'] as $b): ?>
                        <li><?= SecurityHelper::e($b) ?></li>
                      <?php endforeach; ?>
                    </ul>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-muted">Terkunci</span>
                <?php endif; ?>
              </td>
              <td class="text-end text-nowrap">
                <?php if ($isOpen): ?>
                  <button type="button"
                          class="btn btn-outline-primary btn-sm btn-edit-period"
                          data-action-url="<?= SecurityHelper::e(View::url('/payroll-periods/' . $pid . '/update')) ?>"
                          data-label="<?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' (' . $p['division_name'] . ')') ?>"
                          data-start-date="<?= SecurityHelper::e($p['start_date']) ?>"
                          data-end-date="<?= SecurityHelper::e($p['end_date']) ?>"
                          data-working-days="<?= (int)$p['working_days'] ?>"
                          data-cutoff-date="<?= SecurityHelper::e((string)($p['cutoff_date'] ?? '')) ?>"
                          data-notes="<?= SecurityHelper::e((string)($p['notes'] ?? '')) ?>">
                    <i class="bi bi-pencil"></i> Ubah
                  </button>
                  <button type="button"
                          class="btn btn-outline-danger btn-sm btn-close-period"
                          data-action-url="<?= SecurityHelper::e(View::url('/payroll-periods/' . $pid . '/close')) ?>"
                          data-label="<?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' (' . $p['division_name'] . ')') ?>"
                          <?= ($readiness !== null && !$readiness['can_close']) ? 'disabled title="Selesaikan item pending terlebih dahulu"' : '' ?>>
                    <i class="bi bi-lock"></i> Tutup
                  </button>
                <?php elseif ($isDirektur): ?>
                  <button type="button"
                          class="btn btn-outline-warning btn-sm btn-reopen-period"
                          data-action-url="<?= SecurityHelper::e(View::url('/payroll-periods/' . $pid . '/reopen')) ?>"
                          data-label="<?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' (' . $p['division_name'] . ')') ?>">
                    <i class="bi bi-unlock"></i> Buka Kembali
                  </button>
                <?php else: ?>
                  <span class="badge bg-secondary">CLOSED</span>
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
  <div class="card-header bg-white fw-semibold"><i class="bi bi-clock-history me-2"></i>Riwayat Perubahan Periode Kerja</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Waktu</th>
            <th>Divisi</th>
            <th>Aksi</th>
            <th>Status</th>
            <th>Alasan</th>
            <th>Oleh</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($histories === []): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">Belum ada riwayat perubahan periode.</td></tr>
          <?php else: ?>
            <?php foreach ($histories as $h): ?>
              <tr>
                <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
                <td class="small"><?= SecurityHelper::e((string)($h['division_name'] ?? '-')) ?></td>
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

<!-- Modal Buat Periode -->
<div class="modal fade" id="pbsCreatePeriodModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title">Buat Periode Kerja Baru</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <?php if ($isDirektur): ?>
          <div class="col-12">
            <label class="form-label">Divisi <span class="text-danger">*</span></label>
            <select name="division_id" class="form-select" required>
              <?php foreach ($divisions as $div): ?>
                <option value="<?= (int)$div['id'] ?>"><?= SecurityHelper::e($div['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <div class="col-md-6">
          <label class="form-label">Tahun <span class="text-danger">*</span></label>
          <input type="number" name="period_year" class="form-control" min="2020" max="2100" value="<?= (int)date('Y') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Bulan <span class="text-danger">*</span></label>
          <select name="period_month" class="form-select" required>
            <?php for ($m = 1; $m <= 12; $m++): ?>
              <option value="<?= $m ?>" <?= (int)date('n') === $m ? 'selected' : '' ?>><?= SecurityHelper::e(FormatHelper::monthNameId($m)) ?></option>
            <?php endfor; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
          <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-01') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Tanggal Akhir <span class="text-danger">*</span></label>
          <input type="date" name="end_date" class="form-control" value="<?= date('Y-m-t') ?>" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Hari Kerja <span class="text-danger">*</span></label>
          <input type="number" name="working_days" class="form-control" min="1" max="31" value="26" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Tanggal Cut-off</label>
          <input type="date" name="cutoff_date" class="form-control" value="<?= date('Y-m-t') ?>">
        </div>
        <div class="col-12">
          <label class="form-label">Catatan</label>
          <textarea name="notes" class="form-control" rows="2" placeholder="Catatan opsional periode kerja"></textarea>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Periode OPEN</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Ubah Periode OPEN -->
<div class="modal fade" id="pbsEditPeriodModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" id="pbsEditPeriodForm" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title">Ubah Periode OPEN: <span id="edit_period_label"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
          <input type="date" name="start_date" id="edit_period_start" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Tanggal Akhir <span class="text-danger">*</span></label>
          <input type="date" name="end_date" id="edit_period_end" class="form-control" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Hari Kerja <span class="text-danger">*</span></label>
          <input type="number" name="working_days" id="edit_period_days" class="form-control" min="1" max="31" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Tanggal Cut-off</label>
          <input type="date" name="cutoff_date" id="edit_period_cutoff" class="form-control">
        </div>
        <div class="col-12">
          <label class="form-label">Catatan</label>
          <textarea name="notes" id="edit_period_notes" class="form-control" rows="2"></textarea>
        </div>
        <div class="col-12">
          <label class="form-label">Alasan Perubahan <span class="text-danger">*</span></label>
          <input type="text" name="reason" class="form-control" required placeholder="Wajib isi alasan untuk audit trail">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Perubahan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Tutup / Buka Kembali Periode -->
<div class="modal fade" id="pbsClosePeriodModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" id="pbsClosePeriodForm" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title" id="close_period_title">Tutup Periode Kerja</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small mb-3">Target periode: <strong id="close_period_label">-</strong></p>
        <label class="form-label">Alasan / Catatan Resmi <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required placeholder="Contoh: Seluruh absensi, lembur, dan SPD periode ini telah tervalidasi."></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger" id="close_period_submit_btn">Konfirmasi</button>
      </div>
    </form>
  </div>
</div>
