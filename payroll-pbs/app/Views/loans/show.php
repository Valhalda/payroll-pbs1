<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$loanId = (int)$loan['id'];
$status = (string)$loan['status'];
$approvalStatus = (string)$loan['approval_status'];
$disburseStatus = (string)$loan['disbursement_status'];
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <a href="<?= SecurityHelper::e(View::url('/loans')) ?>" class="text-decoration-none small">&larr; Kembali ke Daftar Kasbon</a>
    <h1 class="h4 mb-0 mt-1"><?= SecurityHelper::e($loan['loan_number']) ?> — <?= SecurityHelper::e($loan['full_name']) ?></h1>
  </div>
  <div class="d-flex gap-2">
    <span class="badge <?= FormatHelper::operationalStatusBadgeClass($status) ?> fs-6"><?= SecurityHelper::e(FormatHelper::operationalStatusLabel($status)) ?></span>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Informasi Kasbon &amp; Plafon</div>
      <div class="card-body">
        <dl class="row small mb-0">
          <dt class="col-sm-4 text-muted">Karyawan</dt>
          <dd class="col-sm-8 fw-semibold"><?= SecurityHelper::e($loan['full_name']) ?> (<?= SecurityHelper::e($loan['nik']) ?>)</dd>
          <dt class="col-sm-4 text-muted">Divisi &amp; Tanggal</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e($loan['division_name']) ?> &bull; <?= SecurityHelper::e(FormatHelper::dateId($loan['loan_date'])) ?></dd>
          <dt class="col-sm-4 text-muted">Plafon Saat Pengajuan</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e(FormatHelper::rupiah($loan['loan_limit_snapshot'])) ?></dd>
          <dt class="col-sm-4 text-muted">Pokok Kasbon</dt>
          <dd class="col-sm-8 fw-bold text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($loan['principal_amount'])) ?></dd>
          <dt class="col-sm-4 text-muted">Sisa Saldo Kasbon</dt>
          <dd class="col-sm-8 fw-bold <?= (float)$loan['remaining_balance'] > 0 ? 'text-danger' : 'text-success' ?> fs-6"><?= SecurityHelper::e(FormatHelper::rupiah($loan['remaining_balance'])) ?></dd>
          <dt class="col-sm-4 text-muted">Skema &amp; Tenor</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e($loan['installment_scheme']) ?> &bull; <?= (int)$loan['tenor_months'] ?> bulan</dd>
          <dt class="col-sm-4 text-muted">Status Approval</dt>
          <dd class="col-sm-8"><span class="badge <?= FormatHelper::operationalStatusBadgeClass($approvalStatus) ?>"><?= SecurityHelper::e($approvalStatus) ?></span></dd>
          <dt class="col-sm-4 text-muted">Status Pencairan</dt>
          <dd class="col-sm-8"><span class="badge <?= FormatHelper::operationalStatusBadgeClass($disburseStatus) ?>"><?= SecurityHelper::e($disburseStatus) ?></span></dd>
          <dt class="col-sm-4 text-muted">Alasan Pengajuan</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e((string)($loan['reason'] ?? '-')) ?></dd>
        </dl>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Tindakan Kasbon</div>
      <div class="card-body">
        <?php if (in_array($status, ['DRAFT', 'SUBMITTED'], true) && $approvalStatus === 'PENDING'): ?>
          <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/' . $loanId . '/approve')) ?>" class="border rounded p-2 bg-light mb-2">
            <?= SecurityHelper::csrfField() ?>
            <div class="fw-semibold small mb-2">Setujui Pengajuan &amp; Bentuk Jadwal Angsuran</div>
            <?php if ((string)$loan['installment_scheme'] === 'MANUAL'): ?>
              <div class="mb-2">
                <label class="form-label small mb-1">Nominal Angsuran per Bulan (pisahkan koma, total harus <?= SecurityHelper::e(FormatHelper::rupiah($loan['principal_amount'])) ?>)</label>
                <input type="text" name="manual_installments_csv" class="form-control form-control-sm" placeholder="Contoh: 500000, 500000, 500000">
              </div>
            <?php endif; ?>
            <div class="mb-2">
              <input type="text" name="note" class="form-control form-control-sm" placeholder="Catatan persetujuan (opsional)">
            </div>
            <button type="submit" class="btn btn-success btn-sm w-100"><i class="bi bi-check-circle me-1"></i>Setujui Kasbon (APPROVE)</button>
          </form>
          <button type="button" class="btn btn-outline-danger btn-sm me-1" data-bs-toggle="modal" data-bs-target="#pbsLoanRejectModal">Tolak</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsLoanCancelModal">Batalkan</button>

        <?php elseif ($status === 'ACTIVE' && $approvalStatus === 'APPROVED' && $disburseStatus === 'PENDING'): ?>
          <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/' . $loanId . '/disburse')) ?>" class="border rounded p-2 bg-light mb-2">
            <?= SecurityHelper::csrfField() ?>
            <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
            <div class="fw-semibold small mb-2">Catat Pencairan Kasbon (Terverifikasi Manual)</div>
            <div class="mb-2">
              <label class="form-label small mb-1">Tanggal Pencairan</label>
              <input type="datetime-local" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
            <div class="mb-2">
              <label class="form-label small mb-1">No. Referensi Pencairan</label>
              <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="Otomatis jika dikosongkan">
            </div>
            <?php if ($activeBanks !== []): ?>
              <div class="mb-2">
                <label class="form-label small mb-1">Rekening Tujuan (Opsional)</label>
                <select name="bank_account_id" class="form-select form-select-sm">
                  <option value="">-- Kas / Tunai --</option>
                  <?php foreach ($activeBanks as $b): ?>
                    <option value="<?= (int)$b['id'] ?>"><?= SecurityHelper::e($b['bank_name'] . ' — ' . $b['account_number']) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            <?php endif; ?>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="chkDisbLoan" required>
              <label class="form-check-label small" for="chkDisbLoan">Saya verifikasi uang kasbon telah dicairkan secara manual.</label>
            </div>
            <button type="submit" class="btn btn-primary btn-sm w-100">Tandai Kasbon Dicairkan (DISBURSED)</button>
          </form>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsLoanCancelModal">Batalkan Kasbon</button>

        <?php elseif ($status === 'ACTIVE' && $disburseStatus === 'DISBURSED'): ?>
          <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/' . $loanId . '/repay-manual')) ?>" class="border rounded p-2 bg-light">
            <?= SecurityHelper::csrfField() ?>
            <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
            <div class="fw-semibold small mb-2">Catat Pelunasan / Angsuran Manual (Non-Payroll)</div>
            <div class="mb-2">
              <label class="form-label small mb-1">Target Angsuran (Opsional)</label>
              <select name="installment_id" class="form-select form-select-sm">
                <option value="">-- Otomatis berurutan dari angsuran terawal --</option>
                <?php foreach ($installments as $inst): ?>
                  <?php if ((string)$inst['status'] === 'SCHEDULED'): ?>
                    <option value="<?= (int)$inst['id'] ?>">
                      Ke-<?= (int)$inst['installment_no'] ?> (<?= sprintf('%02d/%04d', (int)$inst['due_month'], (int)$inst['due_year']) ?> — Sisa <?= SecurityHelper::e(FormatHelper::rupiah((float)$inst['scheduled_amount'] - (float)$inst['paid_amount'])) ?>)
                    </option>
                  <?php endif; ?>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="row g-2 mb-2">
              <div class="col-6">
                <label class="form-label small mb-1">Nominal Bayar (Rp) <span class="text-danger">*</span></label>
                <input type="number" name="amount" class="form-control form-control-sm" min="100" max="<?= (float)$loan['remaining_balance'] ?>" step="100" required>
              </div>
              <div class="col-6">
                <label class="form-label small mb-1">Tanggal Bayar</label>
                <input type="datetime-local" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
              </div>
            </div>
            <div class="mb-2">
              <label class="form-label small mb-1">No. Referensi / Kuitansi</label>
              <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="Otomatis jika dikosongkan">
            </div>
            <div class="mb-2">
              <label class="form-label small mb-1">Catatan</label>
              <input type="text" name="notes" class="form-control form-control-sm" maxlength="255">
            </div>
            <div class="form-check mb-2">
              <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="chkRepayLoan" required>
              <label class="form-check-label small" for="chkRepayLoan">Saya verifikasi setoran pelunasan manual ini benar-benar diterima.</label>
            </div>
            <button type="submit" class="btn btn-success btn-sm w-100">Simpan Pelunasan Manual</button>
          </form>
        <?php else: ?>
          <p class="small text-muted mb-0">Kasbon berstatus <strong><?= SecurityHelper::e($status) ?></strong>. <?php if (!empty($loan['rejection_reason'])): ?>Alasan ditolak: <?= SecurityHelper::e($loan['rejection_reason']) ?><?php elseif (!empty($loan['cancel_reason'])): ?>Alasan batal: <?= SecurityHelper::e($loan['cancel_reason']) ?><?php endif; ?></p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">Jadwal Angsuran Kasbon (<?= count($installments) ?> Termin)</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr><th>Ke-</th><th>Jatuh Tempo</th><th>Periode Payroll</th><th>Tagihan</th><th>Terbayar</th><th>Status</th><th>Catatan</th></tr>
        </thead>
        <tbody>
          <?php if ($installments === []): ?>
            <tr><td colspan="7" class="text-center text-muted py-3">Jadwal angsuran dibentuk saat kasbon disetujui (APPROVE).</td></tr>
          <?php else: ?>
            <?php foreach ($installments as $inst): ?>
              <tr>
                <td class="fw-semibold">#<?= (int)$inst['installment_no'] ?></td>
                <td class="small"><?= SecurityHelper::e(FormatHelper::periodLabel((int)$inst['due_year'], (int)$inst['due_month'])) ?></td>
                <td class="small"><?= $inst['payroll_period_id'] ? 'Periode #' . (int)$inst['payroll_period_id'] : '<span class="text-muted">Belum dibuat (ditautkan saat periode dibuka)</span>' ?></td>
                <td class="small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($inst['scheduled_amount'])) ?></td>
                <td class="small"><?= SecurityHelper::e(FormatHelper::rupiah($inst['paid_amount'])) ?></td>
                <td><span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$inst['status']) ?>"><?= SecurityHelper::e($inst['status']) ?></span></td>
                <td class="small text-muted"><?= SecurityHelper::e((string)($inst['notes'] ?? '-')) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">Buku Besar Kasbon (Loan Ledger — Append-Only)</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>Waktu</th><th>Jenis Mutasi</th><th>Nominal (+/-)</th><th>Saldo Setelah</th><th>Keterangan</th><th>Oleh</th></tr></thead>
        <tbody>
          <?php if ($ledger === []): ?>
            <tr><td colspan="6" class="text-center text-muted py-3">Belum ada mutasi buku besar (muncul setelah pencairan/pelunasan).</td></tr>
          <?php else: ?>
            <?php foreach ($ledger as $lg): ?>
              <tr>
                <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($lg['created_at'])) ?></td>
                <td><span class="badge bg-light text-dark border"><?= SecurityHelper::e($lg['entry_type']) ?></span></td>
                <td class="small fw-semibold <?= (float)$lg['signed_amount'] >= 0 ? 'text-primary' : 'text-success' ?>">
                  <?= SecurityHelper::e(FormatHelper::rupiah($lg['signed_amount'])) ?>
                </td>
                <td class="small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($lg['balance_after'])) ?></td>
                <td class="small"><?= SecurityHelper::e((string)($lg['notes'] ?? '-')) ?></td>
                <td class="small"><?= SecurityHelper::e((string)($lg['actor_name'] ?? $lg['actor_username'] ?? '-')) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tolak Kasbon -->
<div class="modal fade" id="pbsLoanRejectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/' . $loanId . '/reject')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header"><h5 class="modal-title">Tolak Pengajuan Kasbon</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Tolak Kasbon</button></div>
    </form>
  </div>
</div>

<!-- Modal Batal Kasbon -->
<div class="modal fade" id="pbsLoanCancelModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/loans/' . $loanId . '/cancel')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header"><h5 class="modal-title">Batalkan Kasbon (Non-Destruktif)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label">Alasan Pembatalan <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button><button type="submit" class="btn btn-secondary">Konfirmasi Batal</button></div>
    </form>
  </div>
</div>
