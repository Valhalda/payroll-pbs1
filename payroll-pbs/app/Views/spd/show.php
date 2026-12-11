<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$spdId = (int)$spd['id'];
$status = (string)$spd['status'];
$category = (string)$spd['spd_category'];
$channel = (string)$spd['payment_channel'];
$settleStatus = (string)($spd['settlement_status'] ?? '');
$settleChannel = (string)($spd['settlement_channel'] ?? '');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <a href="<?= SecurityHelper::e(View::url('/spd')) ?>" class="text-decoration-none small">&larr; Kembali ke Daftar SPD</a>
    <h1 class="h4 mb-0 mt-1"><?= SecurityHelper::e($spd['spd_number']) ?> — <?= SecurityHelper::e($spd['full_name']) ?></h1>
  </div>
  <span class="badge fs-6 <?= FormatHelper::operationalStatusBadgeClass($status) ?>">
    <?= SecurityHelper::e(FormatHelper::operationalStatusLabel($status)) ?>
  </span>
</div>

<div class="row g-3 mb-4">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Informasi Perjalanan Dinas</div>
      <div class="card-body">
        <dl class="row mb-0 small">
          <dt class="col-sm-4 text-muted">Karyawan</dt>
          <dd class="col-sm-8 fw-semibold"><?= SecurityHelper::e($spd['full_name']) ?> (<?= SecurityHelper::e($spd['nik']) ?>)</dd>
          <dt class="col-sm-4 text-muted">Divisi &amp; Periode</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e($spd['division_name']) ?> &bull; <?= SecurityHelper::e(FormatHelper::periodLabel((int)$spd['period_year'], (int)$spd['period_month'])) ?></dd>
          <dt class="col-sm-4 text-muted">Kategori &amp; Saluran</dt>
          <dd class="col-sm-8"><span class="badge bg-light text-dark border"><?= SecurityHelper::e($category) ?></span> &bull; Saluran: <strong><?= SecurityHelper::e($channel) ?></strong></dd>
          <dt class="col-sm-4 text-muted">Tujuan &amp; Jadwal</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e($spd['destination']) ?> (<?= SecurityHelper::e(FormatHelper::dateId($spd['departure_date'])) ?> s.d. <?= SecurityHelper::e(FormatHelper::dateId($spd['return_date'])) ?>)</dd>
          <dt class="col-sm-4 text-muted">Keperluan</dt>
          <dd class="col-sm-8"><?= SecurityHelper::e($spd['purpose']) ?></dd>
          <dt class="col-sm-4 text-muted">Nominal Pengajuan</dt>
          <dd class="col-sm-8 fw-bold fs-6 text-primary"><?= SecurityHelper::e(FormatHelper::rupiah($spd['amount'])) ?></dd>
          <?php if ($spd['actual_amount'] !== null): ?>
            <dt class="col-sm-4 text-muted">Realisasi Aktual</dt>
            <dd class="col-sm-8 fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($spd['actual_amount'])) ?></dd>
          <?php endif; ?>
          <dt class="col-sm-4 text-muted">Lampiran Awal</dt>
          <dd class="col-sm-8">
            <?php if (!empty($spd['receipt_path'])): ?>
              <a href="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/receipt/spd')) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-file-earmark-arrow-down me-1"></i>Lihat Bukti / Dokumen
              </a>
            <?php else: ?>
              <span class="text-muted">Tidak ada lampiran</span>
            <?php endif; ?>
          </dd>
        </dl>
      </div>
    </div>
  </div>

  <div class="col-lg-5">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">Tindakan &amp; Alur Kerja SPD</div>
      <div class="card-body">
        <?php if ($status === 'DRAFT'): ?>
          <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/approve')) ?>" class="mb-2">
            <?= SecurityHelper::csrfField() ?>
            <div class="input-group input-group-sm mb-2">
              <input type="text" name="note" class="form-control" placeholder="Catatan persetujuan (opsional)">
              <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Setujui (APPROVE)</button>
            </div>
          </form>
          <button type="button" class="btn btn-outline-danger btn-sm me-1" data-bs-toggle="modal" data-bs-target="#pbsSpdRejectModal">Tolak</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsSpdCancelModal">Batalkan (Non-Destruktif)</button>
        <?php elseif ($status === 'APPROVED'): ?>
          <?php if ($category === 'ADVANCE'): ?>
            <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/disburse')) ?>" class="border rounded p-2 bg-light mb-2">
              <?= SecurityHelper::csrfField() ?>
              <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
              <div class="fw-semibold small mb-2">Catat Pencairan Uang Muka SPD (Terpisah dari Gaji)</div>
              <div class="mb-2">
                <label class="form-label small mb-1">Tanggal Pencairan</label>
                <input type="datetime-local" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">No. Referensi Transfer/Kas</label>
                <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="Otomatis jika dikosongkan">
              </div>
              <?php if ($activeBanks !== []): ?>
                <div class="mb-2">
                  <label class="form-label small mb-1">Rekening Karyawan (Opsional)</label>
                  <select name="bank_account_id" class="form-select form-select-sm">
                    <option value="">-- Kas / Lainnya --</option>
                    <?php foreach ($activeBanks as $b): ?>
                      <option value="<?= (int)$b['id'] ?>"><?= SecurityHelper::e($b['bank_name'] . ' — ' . $b['account_number']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php endif; ?>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="chkDisbSpd" required>
                <label class="form-check-label small" for="chkDisbSpd">Saya verifikasi pencairan manual ini telah dilakukan (bukan integrasi bank otomatis).</label>
              </div>
              <button type="submit" class="btn btn-primary btn-sm w-100">Tandai Uang Muka Dicairkan</button>
            </form>
          <?php elseif ($channel === 'SEPARATE'): ?>
            <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/pay-separate')) ?>" class="border rounded p-2 bg-light mb-2">
              <?= SecurityHelper::csrfField() ?>
              <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
              <div class="fw-semibold small mb-2">Catat Pembayaran Terpisah Reimburse SPD</div>
              <div class="mb-2">
                <label class="form-label small mb-1">Tanggal Bayar</label>
                <input type="datetime-local" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">No. Referensi</label>
                <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="Otomatis jika dikosongkan">
              </div>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="chkPaySepSpd" required>
                <label class="form-check-label small" for="chkPaySepSpd">Saya verifikasi pembayaran terpisah ini tidak masuk ke total transfer gaji.</label>
              </div>
              <button type="submit" class="btn btn-success btn-sm w-100">Tandai Dibayar Terpisah</button>
            </form>
          <?php else: ?>
            <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/queue-payroll')) ?>" class="mb-2">
              <?= SecurityHelper::csrfField() ?>
              <button type="submit" class="btn btn-primary btn-sm w-100">Masukkan ke Antrean Payroll Phase 6</button>
            </form>
          <?php endif; ?>
          <button type="button" class="btn btn-outline-danger btn-sm me-1" data-bs-toggle="modal" data-bs-target="#pbsSpdRejectModal">Tolak</button>
          <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsSpdCancelModal">Batalkan</button>
        <?php elseif ($status === 'DISBURSED' && $category === 'ADVANCE'): ?>
          <?php if ($settleStatus === 'READY_FOR_SETTLEMENT' && $settleChannel === 'SEPARATE'): ?>
            <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/pay-separate')) ?>" class="border rounded p-2 bg-light mb-2">
              <?= SecurityHelper::csrfField() ?>
              <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
              <div class="fw-semibold small mb-2">Penyelesaian Selisih LPJ Secara Terpisah (<?= SecurityHelper::e((string)$spd['settlement_direction']) ?>)</div>
              <div class="small mb-2">Nominal selisih: <strong><?= SecurityHelper::e(FormatHelper::rupiah($spd['settlement_variance_amount'] ?? 0)) ?></strong></div>
              <div class="mb-2">
                <label class="form-label small mb-1">Tanggal Penyelesaian</label>
                <input type="datetime-local" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d\TH:i') ?>" required>
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">No. Referensi</label>
                <input type="text" name="payment_ref" class="form-control form-control-sm" placeholder="Otomatis jika dikosongkan">
              </div>
              <div class="form-check mb-2">
                <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="chkSettleSep" required>
                <label class="form-check-label small" for="chkSettleSep">Saya verifikasi penyelesaian selisih manual ini.</label>
              </div>
              <button type="submit" class="btn btn-success btn-sm w-100">Selesaikan Selisih Terpisah</button>
            </form>
          <?php else: ?>
            <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/settle')) ?>" enctype="multipart/form-data" class="border rounded p-2 bg-light">
              <?= SecurityHelper::csrfField() ?>
              <div class="fw-semibold small mb-2">Input Pertanggungjawaban (LPJ) Uang Muka</div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small mb-1">Uang Muka</label>
                  <input type="text" class="form-control form-control-sm" id="spd_adv_amount_ref" data-amount="<?= (float)$spd['amount'] ?>" value="<?= SecurityHelper::e(FormatHelper::rupiah($spd['amount'])) ?>" readonly>
                </div>
                <div class="col-6">
                  <label class="form-label small mb-1">Realisasi Biaya (Rp) <span class="text-danger">*</span></label>
                  <input type="number" name="realized_amount" id="spd_realized_input" class="form-control form-control-sm" min="0" step="100" required>
                </div>
              </div>
              <div class="small mb-2 p-2 rounded bg-white border" id="spd_variance_preview">Masukkan nominal realisasi untuk melihat status selisih (Impas / SPD_GANTUNGAN / SPD_REIMBURSE).</div>
              <div class="row g-2 mb-2">
                <div class="col-6">
                  <label class="form-label small mb-1">Saluran Penyelesaian</label>
                  <select name="settlement_channel" class="form-select form-select-sm">
                    <option value="PAYROLL">PAYROLL (Antrean Phase 6)</option>
                    <option value="SEPARATE">SEPARATE (Terpisah)</option>
                  </select>
                </div>
                <div class="col-6">
                  <label class="form-label small mb-1">Kebijakan Cut-off</label>
                  <select name="cutoff_action" class="form-select form-select-sm">
                    <option value="DEDUCT_FULL_IN_PAYROLL">Potong/Proses di Periode Ini</option>
                    <option value="DEFER_TO_NEXT_PERIOD">Tunda ke Periode Berikutnya</option>
                    <option value="NONE">Tidak Berlaku</option>
                  </select>
                </div>
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">Tanggal LPJ</label>
                <input type="date" name="settlement_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">Upload Nota LPJ (JPG/PNG/PDF max 3MB)</label>
                <input type="file" name="receipt_file" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.webp,.pdf">
              </div>
              <div class="mb-2">
                <label class="form-label small mb-1">Catatan Keputusan</label>
                <input type="text" name="decision_note" class="form-control form-control-sm">
              </div>
              <button type="submit" class="btn btn-primary btn-sm w-100">Simpan LPJ Uang Muka</button>
            </form>
          <?php endif; ?>
        <?php else: ?>
          <p class="small text-muted mb-0">Status saat ini: <strong><?= SecurityHelper::e($status) ?></strong>. <?php if ($status === 'REJECTED' && !empty($spd['rejection_reason'])): ?>Alasan: <?= SecurityHelper::e($spd['rejection_reason']) ?><?php elseif ($status === 'CANCELLED' && !empty($spd['cancel_reason'])): ?>Alasan batal: <?= SecurityHelper::e($spd['cancel_reason']) ?><?php endif; ?></p>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php if (!empty($spd['settlement_id'])): ?>
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Ringkasan LPJ / Settlement Uang Muka</div>
    <div class="card-body row g-3 small">
      <div class="col-md-3"><span class="text-muted d-block">No. LPJ</span><strong><?= SecurityHelper::e((string)$spd['settlement_number']) ?></strong></div>
      <div class="col-md-3"><span class="text-muted d-block">Realisasi / Selisih</span><strong><?= SecurityHelper::e(FormatHelper::rupiah($spd['settlement_realized_amount'])) ?></strong> (Selisih: <?= SecurityHelper::e(FormatHelper::rupiah($spd['settlement_variance_amount'])) ?>)</div>
      <div class="col-md-3"><span class="text-muted d-block">Arah &amp; Saluran</span><strong><?= SecurityHelper::e((string)$spd['settlement_direction']) ?></strong> / <?= SecurityHelper::e((string)($spd['settlement_channel'] ?? '-')) ?></div>
      <div class="col-md-3">
        <span class="text-muted d-block">Status Settlement</span>
        <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$spd['settlement_status']) ?>"><?= SecurityHelper::e((string)$spd['settlement_status']) ?></span>
        <?php if (!empty($spd['settlement_receipt_path'])): ?>
          <div class="mt-1"><a href="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/receipt/settlement')) ?>" target="_blank">Lihat Nota LPJ</a></div>
        <?php endif; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">Pencatatan Transaksi Pembayaran / Pencairan SPD (Non-Destruktif)</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light">
          <tr><th>Tanggal</th><th>Referensi</th><th>Jenis</th><th>Arah</th><th>Nominal</th><th>Status</th><th>Dicatat Oleh</th><th class="text-end">Reversal</th></tr>
        </thead>
        <tbody>
          <?php if ($payments === []): ?>
            <tr><td colspan="8" class="text-center text-muted py-3">Belum ada pencatatan pembayaran terpisah atau pencairan.</td></tr>
          <?php else: ?>
            <?php foreach ($payments as $pay): ?>
              <tr>
                <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($pay['payment_date'])) ?></td>
                <td class="small fw-semibold">
                  <?= SecurityHelper::e($pay['payment_ref']) ?>
                  <?php if (!empty($pay['reference_payment_ref'])): ?>
                    <div class="text-muted fw-normal">Koreksi dari: <?= SecurityHelper::e((string)$pay['reference_payment_ref']) ?></div>
                  <?php endif; ?>
                </td>
                <td class="small"><?= SecurityHelper::e($pay['payment_type']) ?></td>
                <td class="small"><?= SecurityHelper::e($pay['direction']) ?></td>
                <td class="small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($pay['amount'])) ?></td>
                <td><span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$pay['status']) ?>"><?= SecurityHelper::e($pay['status']) ?></span></td>
                <td class="small"><?= SecurityHelper::e((string)($pay['paid_by_name'] ?? '-')) ?></td>
                <td class="text-end">
                  <?php if ((string)$pay['status'] === 'COMPLETED'): ?>
                    <button type="button" class="btn btn-outline-danger btn-sm btn-reverse-spd-pay"
                            data-payment-id="<?= (int)$pay['id'] ?>"
                            data-payment-ref="<?= SecurityHelper::e($pay['payment_ref']) ?>">
                      Reverse
                    </button>
                  <?php else: ?>
                    <span class="small text-muted"><?= SecurityHelper::e((string)($pay['reversal_reason'] ?? 'Reversed')) ?></span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-header bg-white fw-semibold">Riwayat Perubahan Status SPD</div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-sm align-middle mb-0">
        <thead class="table-light"><tr><th>Waktu</th><th>Aksi</th><th>Status</th><th>Keterangan</th><th>Oleh</th></tr></thead>
        <tbody>
          <?php foreach ($histories as $h): ?>
            <tr>
              <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
              <td><span class="badge bg-light text-dark border"><?= SecurityHelper::e($h['action_type']) ?></span></td>
              <td class="small"><?= SecurityHelper::e((string)($h['old_status'] ?? '-')) ?> &rarr; <?= SecurityHelper::e((string)($h['new_status'] ?? '-')) ?></td>
              <td class="small"><?= SecurityHelper::e((string)($h['reason'] ?? '-')) ?></td>
              <td class="small"><?= SecurityHelper::e((string)($h['actor_name'] ?? $h['actor_username'] ?? '-')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Modal Tolak SPD -->
<div class="modal fade" id="pbsSpdRejectModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/reject')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header"><h5 class="modal-title">Tolak SPD</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Tolak SPD</button></div>
    </form>
  </div>
</div>

<!-- Modal Batal SPD -->
<div class="modal fade" id="pbsSpdCancelModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/cancel')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header"><h5 class="modal-title">Batalkan SPD (Non-Destruktif)</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label">Alasan Pembatalan <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="2" required></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button><button type="submit" class="btn btn-secondary">Konfirmasi Batal</button></div>
    </form>
  </div>
</div>

<!-- Modal Reverse Payment SPD -->
<div class="modal fade" id="pbsSpdReversePayModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/spd/' . $spdId . '/reverse-payment')) ?>" class="modal-content">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="payment_id" id="rev_spd_payment_id">
      <div class="modal-header"><h5 class="modal-title">Reverse Pencatatan Pembayaran: <span id="rev_spd_payment_ref"></span></h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
      <div class="modal-body">
        <label class="form-label">Alasan Reversal <span class="text-danger">*</span></label>
        <textarea name="reversal_reason" class="form-control" rows="2" required placeholder="Alasan pembatalan pencatatan (data tetap tersimpan sebagai REVERSED)"></textarea>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger">Konfirmasi Reverse</button></div>
    </form>
  </div>
</div>
