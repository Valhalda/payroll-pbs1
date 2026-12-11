<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Kasbon Karyawan (Pinjaman &amp; Angsuran)</h1>
    <p class="text-muted small mb-0">Kelola plafon kasbon per karyawan, pengajuan, persetujuan jadwal angsuran, pencairan terpisah, dan pelunasan manual (potongan payroll otomatis berjalan di Phase 6).</p>
  </div>
  <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsCreateLoanModal">
    <i class="bi bi-plus-lg me-1"></i>Ajukan Kasbon Baru
  </button>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/loans')) ?>" class="row g-2 align-items-end">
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
        <label class="form-label small mb-1">Status</label>
        <select name="status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <?php foreach (['DRAFT', 'SUBMITTED', 'ACTIVE', 'PAID_OFF', 'REJECTED', 'CANCELLED'] as $st): ?>
            <option value="<?= $st ?>" <?= ($filters['status'] ?? '') === $st ? 'selected' : '' ?>><?= $st ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/loans')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<ul class="nav nav-tabs mb-3" role="tablist">
  <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabLoansList" type="button">Daftar Kasbon (<?= count($loans) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLoanLimits" type="button">Plafon Kasbon Karyawan (<?= count($employeeLimits) ?>)</button></li>
  <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabLoanHistory" type="button">Riwayat Perubahan</button></li>
</ul>

<div class="tab-content">
  <div class="tab-pane fade show active" id="tabLoansList">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle pbs-datatable" id="pbsLoansTable">
            <thead class="table-light">
              <tr>
                <th>No. Kasbon</th>
                <th>Karyawan</th>
                <th>Pokok &amp; Sisa</th>
                <th>Skema &amp; Tenor</th>
                <th>Approval / Pencairan</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($loans as $l): ?>
                <tr>
                  <td class="small fw-semibold">
                    <a href="<?= SecurityHelper::e(View::url('/loans/' . (int)$l['id'])) ?>" class="text-decoration-none">
                      <?= SecurityHelper::e($l['loan_number']) ?>
                    </a>
                    <div class="text-muted fw-normal"><?= SecurityHelper::e(FormatHelper::dateId($l['loan_date'])) ?></div>
                  </td>
                  <td>
                    <div class="fw-semibold"><?= SecurityHelper::e($l['full_name']) ?></div>
                    <div class="small text-muted"><?= SecurityHelper::e($l['nik']) ?> &bull; <?= SecurityHelper::e($l['division_name']) ?></div>
                  </td>
                  <td class="small">
                    <div class="fw-semibold">Pokok: <?= SecurityHelper::e(FormatHelper::rupiah($l['principal_amount'])) ?></div>
                    <div class="<?= (float)$l['remaining_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                      Sisa: <?= SecurityHelper::e(FormatHelper::rupiah($l['remaining_balance'])) ?>
                    </div>
                  </td>
                  <td class="small">
                    <span class="badge bg-light text-dark border"><?= SecurityHelper::e($l['installment_scheme']) ?></span>
                    <div class="text-muted mt-1"><?= (int)$l['tenor_months'] ?> bulan</div>
                  </td>
                  <td class="small">
                    <div>Approval: <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$l['approval_status']) ?>"><?= SecurityHelper::e($l['approval_status']) ?></span></div>
                    <div class="mt-1">Pencairan: <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$l['disbursement_status']) ?>"><?= SecurityHelper::e($l['disbursement_status']) ?></span></div>
                  </td>
                  <td>
                    <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$l['status']) ?>">
                      <?= SecurityHelper::e(FormatHelper::operationalStatusLabel((string)$l['status'])) ?>
                    </span>
                  </td>
                  <td class="text-end">
                    <a href="<?= SecurityHelper::e(View::url('/loans/' . (int)$l['id'])) ?>" class="btn btn-outline-primary btn-sm">Kelola / Detail</a>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabLoanLimits">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-hover align-middle pbs-datatable" id="pbsLoanLimitsTable">
            <thead class="table-light">
              <tr>
                <th>Karyawan</th>
                <th>Divisi</th>
                <th>Plafon Saat Ini</th>
                <th>Kasbon Berjalan / Diajukan</th>
                <th>Sisa Kuota Plafon</th>
                <th class="text-end">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($employeeLimits as $emp): ?>
                <?php $quota = max(0.0, (float)$emp['loan_limit'] - (float)$emp['committed_balance']); ?>
                <tr>
                  <td>
                    <div class="fw-semibold"><?= SecurityHelper::e($emp['full_name']) ?></div>
                    <div class="small text-muted"><?= SecurityHelper::e($emp['nik']) ?> &bull; <?= SecurityHelper::e($emp['position']) ?></div>
                  </td>
                  <td class="small"><?= SecurityHelper::e($emp['division_name']) ?></td>
                  <td class="fw-semibold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($emp['loan_limit'])) ?></td>
                  <td class="small"><?= SecurityHelper::e(FormatHelper::rupiah($emp['committed_balance'])) ?></td>
                  <td class="small fw-semibold <?= $quota > 0 ? 'text-success' : 'text-muted' ?>"><?= SecurityHelper::e(FormatHelper::rupiah($quota)) ?></td>
                  <td class="text-end">
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm btn-edit-loan-limit"
                            data-emp-id="<?= (int)$emp['id'] ?>"
                            data-emp-name="<?= SecurityHelper::e($emp['full_name'] . ' (' . $emp['nik'] . ')') ?>"
                            data-current-limit="<?= SecurityHelper::e((string)$emp['loan_limit']) ?>">
                      Atur Plafon
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <div class="tab-pane fade" id="tabLoanHistory">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light"><tr><th>Waktu</th><th>Entitas</th><th>Aksi</th><th>Status</th><th>Alasan</th><th>Oleh</th></tr></thead>
            <tbody>
              <?php if ($histories === []): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">Belum ada riwayat kasbon.</td></tr>
              <?php else: ?>
                <?php foreach ($histories as $h): ?>
                  <tr>
                    <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
                    <td class="small"><?= SecurityHelper::e($h['entity_type']) ?> #<?= (int)$h['entity_id'] ?></td>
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

<!-- Modal Ajukan Kasbon -->
<div class="modal fade" id="pbsCreateLoanModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/loans')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($idempotencyToken) ?>">
      <div class="modal-header">
        <h5 class="modal-title">Ajukan Kasbon Karyawan</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-md-6">
          <label class="form-label">Karyawan <span class="text-danger">*</span></label>
          <select name="employee_id" class="form-select" required>
            <option value="">-- Pilih Karyawan (Plafon &gt; 0) --</option>
            <?php foreach ($employeeLimits as $emp): ?>
              <?php $sisaPlafon = max(0.0, (float)$emp['loan_limit'] - (float)$emp['committed_balance']); ?>
              <option value="<?= (int)$emp['id'] ?>">
                <?= SecurityHelper::e($emp['nik'] . ' — ' . $emp['full_name'] . ' (Sisa Plafon: ' . FormatHelper::rupiah($sisaPlafon) . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label">Periode Mulai Cicilan (Opsional)</label>
          <select name="start_payroll_period_id" class="form-select">
            <option value="">-- Bulan Pengajuan (atau sesuaikan saat approval) --</option>
            <?php foreach ($openPeriods as $p): ?>
              <option value="<?= (int)$p['id'] ?>"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$p['period_year'], (int)$p['period_month']) . ' — ' . $p['division_name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tanggal Pengajuan <span class="text-danger">*</span></label>
          <input type="date" name="loan_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Nominal Pokok (Rp) <span class="text-danger">*</span></label>
          <input type="number" name="principal_amount" id="loan_principal_input" class="form-control" min="10000" step="1000" required>
        </div>
        <div class="col-md-4">
          <label class="form-label">Tenor (Bulan) <span class="text-danger">*</span></label>
          <input type="number" name="tenor_months" id="loan_tenor_input" class="form-control" min="1" max="36" value="3" required>
        </div>
        <div class="col-md-6">
          <label class="form-label">Skema Cicilan <span class="text-danger">*</span></label>
          <select name="installment_scheme" id="loan_scheme_select" class="form-select" required>
            <option value="FIXED_AMOUNT">FIXED_AMOUNT (Nominal Tetap / Bulan)</option>
            <option value="PERCENTAGE_SALARY">PERCENTAGE_SALARY (% dari Gaji Tetap)</option>
            <option value="MANUAL">MANUAL (Jadwal Kustom saat Approval)</option>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label" id="loan_inst_val_label">Nominal / Nilai Skema</label>
          <input type="number" name="installment_value" id="loan_inst_val_input" class="form-control" step="0.01" min="0" placeholder="Otomatis Pokok/Tenor jika 0 pada FIXED_AMOUNT">
        </div>
        <div class="col-12">
          <div class="small p-2 rounded bg-light border" id="loan_installment_preview">Estimasi cicilan akan muncul saat nominal &amp; tenor diisi.</div>
        </div>
        <div class="col-12">
          <label class="form-label">Alasan / Keperluan Kasbon <span class="text-danger">*</span></label>
          <textarea name="reason" class="form-control" rows="2" required placeholder="Contoh: Biaya pengobatan keluarga / kebutuhan mendesak"></textarea>
        </div>
        <div class="col-12">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="submit_now" value="1" id="loan_submit_now" checked>
            <label class="form-check-label small" for="loan_submit_now">Langsung ajukan (SUBMITTED) untuk ditinjau &amp; disetujui</label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Pengajuan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal Atur Plafon Kasbon -->
<div class="modal fade" id="pbsEditLoanLimitModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/limits/update')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="employee_id" id="limit_emp_id">
      <div class="modal-header">
        <h5 class="modal-title">Atur Plafon Kasbon: <span id="limit_emp_name"></span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body row g-3">
        <div class="col-12">
          <label class="form-label">Plafon Maksimal Kasbon (Rp) <span class="text-danger">*</span></label>
          <input type="number" name="loan_limit" id="limit_amount_input" class="form-control" min="0" step="10000" required>
        </div>
        <div class="col-12">
          <label class="form-label">Alasan Penetapan / Perubahan Plafon <span class="text-danger">*</span></label>
          <input type="text" name="reason" class="form-control" required placeholder="Contoh: Penetapan plafon kasbon awal karyawan tetap">
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary">Simpan Plafon</button>
      </div>
    </form>
  </div>
</div>
