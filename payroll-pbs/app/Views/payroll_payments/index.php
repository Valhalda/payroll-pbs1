<?php

use App\Core\View;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$isDirektur = !empty($isDirektur);
$actionIdemToken = SecurityHelper::generateIdempotencyKey('pay_sal');
$bulkIdemToken = SecurityHelper::generateIdempotencyKey('pay_blk');
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h4 mb-1">Pembayaran Gaji &amp; Rekap Transfer Bank (XLSX)</h1>
    <p class="text-muted small mb-0">Kelola pencatatan transfer gaji manual terverifikasi, reversal transaksi non-destruktif, serta ekspor rekap transfer Excel tanpa mencampur SPD terpisah.</p>
  </div>
  <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="btn btn-outline-primary btn-sm">
    <i class="bi bi-folder2-open me-1"></i>Daftar Batch Payroll
  </a>
</div>

<div class="card border-0 shadow-sm mb-3">
  <div class="card-body py-2">
    <form method="GET" action="<?= SecurityHelper::e(View::url('/payroll-payments')) ?>" class="row g-2 align-items-end">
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
        <label class="form-label small mb-1">Status Pembayaran Batch</label>
        <select name="payment_status" class="form-select form-select-sm">
          <option value="">Semua Status</option>
          <?php foreach (['UNPAID', 'PARTIAL', 'PAID', 'REVERSED'] as $ps): ?>
            <option value="<?= $ps ?>" <?= ($filters['payment_status'] ?? '') === $ps ? 'selected' : '' ?>>
              <?= SecurityHelper::e(FormatHelper::paymentStatusLabel($ps)) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-3">
        <button type="submit" class="btn btn-outline-primary btn-sm me-1"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= SecurityHelper::e(View::url('/payroll-payments')) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Daftar Batch Siap Bayar / Sudah Dibayar -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white fw-semibold">Batch Payroll Terfinalisasi (Siap Transfer / Terbayar)</div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Kode Batch</th>
            <th>Divisi &amp; Periode</th>
            <th class="text-center">Progres Bayar</th>
            <th class="text-end">Total Transfer Gaji</th>
            <th class="text-end">Sudah Terbayar</th>
            <th>Status Batch / Bayar</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($eligibleBatches === []): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada batch berstatus FINALIZED atau PAID.</td></tr>
          <?php else: ?>
            <?php foreach ($eligibleBatches as $eb): ?>
              <?php $isSelected = ((int)$selectedBatchId === (int)$eb['id']); ?>
              <tr class="<?= $isSelected ? 'table-primary' : '' ?>">
                <td class="fw-semibold small"><?= SecurityHelper::e((string)($eb['batch_code'] ?? ('BATCH-' . $eb['id']))) ?></td>
                <td class="small"><?= SecurityHelper::e($eb['division_name']) ?> &bull; <?= SecurityHelper::e($eb['period_label']) ?> (Rev #<?= (int)$eb['current_revision_no'] ?>)</td>
                <td class="text-center small"><?= (int)$eb['paid_employees_count'] ?> / <?= (int)$eb['payable_employees_count'] ?> karyawan</td>
                <td class="text-end small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$eb['total_net_pay'])) ?></td>
                <td class="text-end small text-success fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$eb['total_paid_amount'])) ?></td>
                <td>
                  <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass((string)$eb['status'])) ?>"><?= SecurityHelper::e($eb['status']) ?></span>
                  <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$eb['payment_status'])) ?>"><?= SecurityHelper::e(FormatHelper::paymentStatusLabel((string)$eb['payment_status'])) ?></span>
                </td>
                <td class="text-end text-nowrap">
                  <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . (int)$eb['id'])) ?>" class="btn btn-sm <?= $isSelected ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <?= $isSelected ? 'Terpilih' : 'Buka Rekap' ?>
                  </a>
                  <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . (int)$eb['id'] . '/export-excel')) ?>" class="btn btn-outline-success btn-sm" title="Ekspor XLSX">
                    <i class="bi bi-file-earmark-excel"></i>
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<?php if ($recapError !== null): ?>
  <div class="alert alert-danger small"><?= SecurityHelper::e($recapError) ?></div>
<?php elseif ($recap !== null): ?>
  <?php
    $selBatch = $recap['batch'];
    $selBatchId = (int)$selBatch['id'];
    $rows = $recap['rows'];
    $payments = $recap['payments'];
    $sum = $recap['summary'];
  ?>

  <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
    <h2 class="h5 mb-0">
      Rekap Transfer: <?= SecurityHelper::e((string)($selBatch['batch_code'] ?? ('Batch #' . $selBatchId))) ?>
      <span class="small text-muted fw-normal">(<?= SecurityHelper::e($selBatch['division_name']) ?> &mdash; <?= SecurityHelper::e($selBatch['period_label']) ?>)</span>
    </h2>
    <div class="d-flex flex-wrap gap-2">
      <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . $selBatchId . '/export-excel')) ?>" class="btn btn-success btn-sm">
        <i class="bi bi-file-earmark-excel me-1"></i>Ekspor Rekap Transfer (.xlsx)
      </a>
      <?php if ((int)$sum['unpaid_count'] > 0): ?>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsBulkPaymentModal">
          <i class="bi bi-cash-coin me-1"></i>Catat Pembayaran Massal (<?= (int)$sum['unpaid_count'] ?> Karyawan)
        </button>
      <?php endif; ?>
    </div>
  </div>

  <!-- Summary Cards -->
  <div class="row g-3 mb-3">
    <div class="col-6 col-lg-3">
      <div class="card pbs-kpi-card h-100">
        <div class="card-body py-3">
          <div class="text-muted small">Total Kewajiban Transfer Gaji</div>
          <div class="fs-5 fw-bold text-primary mt-1"><?= SecurityHelper::e(FormatHelper::rupiah((string)$sum['total_transfer_due'])) ?></div>
          <div class="small text-muted"><?= (int)$sum['payable_count'] ?> karyawan payable</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card pbs-kpi-card h-100">
        <div class="card-body py-3">
          <div class="text-muted small">Sudah Dibayar</div>
          <div class="fs-5 fw-bold text-success mt-1"><?= SecurityHelper::e(FormatHelper::rupiah((string)$sum['total_paid'])) ?></div>
          <div class="small text-muted"><?= (int)$sum['paid_count'] ?> transaksi COMPLETED</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card pbs-kpi-card h-100">
        <div class="card-body py-3">
          <div class="text-muted small">Sisa Belum Dibayar</div>
          <div class="fs-5 fw-bold text-danger mt-1"><?= SecurityHelper::e(FormatHelper::rupiah((string)$sum['total_remaining'])) ?></div>
          <div class="small text-muted"><?= (int)$sum['unpaid_count'] ?> karyawan belum lunas</div>
        </div>
      </div>
    </div>
    <div class="col-6 col-lg-3">
      <div class="card pbs-kpi-card h-100 bg-light">
        <div class="card-body py-3">
          <div class="text-muted small">Info SPD Dibayar Terpisah</div>
          <div class="fs-5 fw-bold text-secondary mt-1"><?= SecurityHelper::e(FormatHelper::rupiah((string)$sum['separate_spd_info_total'])) ?></div>
          <div class="small text-muted">Dikecualikan dari total transfer gaji</div>
        </div>
      </div>
    </div>
  </div>

  <div class="alert alert-info py-2 small mb-3">
    <i class="bi bi-shield-exclamation me-2"></i>
    <strong>Pemisahan Saluran Keuangan:</strong> Nilai transfer di bawah murni merupakan gaji bersih payroll (<code>net_pay</code>). SPD dengan saluran <code>SEPARATE</code> tidak pernah digabung ke total transfer gaji maupun ekspor XLSX ini.
  </div>

  <!-- Tabel Karyawan & Rekening Transfer -->
  <div class="card border-0 shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Daftar Karyawan &amp; Rekening Transfer Gaji</div>
    <div class="card-body">
      <div class="table-responsive">
        <table class="table table-hover align-middle pbs-datatable" id="pbsPayrollTransferTable">
          <thead class="table-light">
            <tr>
              <th>NIK &amp; Karyawan</th>
              <th>Rekening Bank Tujuan</th>
              <th class="text-end">Bruto</th>
              <th class="text-end">Potongan</th>
              <th class="text-end">Nominal Transfer</th>
              <th>Status Bayar</th>
              <th class="text-end">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($rows as $r): ?>
              <?php
                $pId = (int)$r['id'];
                $bank = $r['bank_snapshot_resolved'] ?? null;
                $activeBanks = $r['active_banks'] ?? [];
                $bankOptions = [];
                foreach ($activeBanks as $ab) {
                    $bankOptions[] = [
                        'id' => (int)$ab['id'],
                        'label' => $ab['bank_name'] . ' — ' . $ab['account_number'] . ' (a.n. ' . $ab['account_holder_name'] . ')' . (!empty($ab['is_primary']) ? ' [Utama]' : ''),
                    ];
                }
                if ($bankOptions === [] && is_array($bank) && !empty($bank['bank_account_id'])) {
                    $bankOptions[] = [
                        'id' => (int)$bank['bank_account_id'],
                        'label' => $bank['bank_name'] . ' — ' . $bank['account_number'] . ' (a.n. ' . $bank['account_holder_name'] . ')',
                    ];
                }
              ?>
              <tr>
                <td>
                  <div class="fw-semibold"><?= SecurityHelper::e($r['full_name']) ?></div>
                  <div class="small text-muted"><?= SecurityHelper::e($r['nik']) ?> &bull; <?= SecurityHelper::e($r['position']) ?></div>
                </td>
                <td class="small">
                  <?php if (is_array($bank)): ?>
                    <strong><?= SecurityHelper::e((string)$bank['bank_name']) ?></strong> &bull;
                    <code><?= SecurityHelper::e((string)$bank['account_number']) ?></code>
                    <div class="text-muted">a.n. <?= SecurityHelper::e((string)$bank['account_holder_name']) ?></div>
                  <?php else: ?>
                    <span class="text-danger"><i class="bi bi-exclamation-circle me-1"></i>Belum ada rekening aktif</span>
                  <?php endif; ?>
                </td>
                <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$r['gross_income'])) ?></td>
                <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$r['total_deductions'])) ?></td>
                <td class="text-end fw-bold small text-primary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$r['net_pay'])) ?></td>
                <td>
                  <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$r['payment_status'])) ?>">
                    <?= SecurityHelper::e(FormatHelper::paymentStatusLabel((string)$r['payment_status'])) ?>
                  </span>
                  <?php if (!empty($r['completed_payment_ref'])): ?>
                    <div class="small text-muted">Ref: <code><?= SecurityHelper::e((string)$r['completed_payment_ref']) ?></code></div>
                  <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                  <?php if (empty($r['is_payable'])): ?>
                    <span class="badge bg-light text-muted border">Rp 0 (Non-Payable)</span>
                  <?php elseif (!empty($r['is_paid_completed'])): ?>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm btn-reverse-payroll-payment"
                            data-action-url="<?= SecurityHelper::e(View::url('/payroll-payments/' . (int)$r['completed_payment_id'] . '/reverse')) ?>"
                            data-payment-ref="<?= SecurityHelper::e((string)$r['completed_payment_ref']) ?>"
                            data-emp-name="<?= SecurityHelper::e($r['full_name']) ?>"
                            data-amount="<?= SecurityHelper::e(FormatHelper::rupiah((string)$r['net_pay'])) ?>"
                            data-batch-id="<?= $selBatchId ?>">
                      <i class="bi bi-arrow-counterclockwise me-1"></i>Reversal
                    </button>
                  <?php else: ?>
                    <button type="button"
                            class="btn btn-primary btn-sm btn-record-payroll-payment"
                            data-action-url="<?= SecurityHelper::e(View::url('/payroll-payments/' . $selBatchId . '/record')) ?>"
                            data-payroll-id="<?= $pId ?>"
                            data-emp-name="<?= SecurityHelper::e($r['full_name'] . ' (' . $r['nik'] . ')') ?>"
                            data-net-pay="<?= SecurityHelper::e(FormatHelper::rupiah((string)$r['net_pay'])) ?>"
                            data-banks="<?= SecurityHelper::e(json_encode($bankOptions, JSON_UNESCAPED_UNICODE)) ?>"
                            <?= $bankOptions === [] ? 'disabled title="Tambahkan rekening bank aktif karyawan terlebih dahulu"' : '' ?>>
                      <i class="bi bi-check2-square me-1"></i>Catat Transfer
                    </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Riwayat Transaksi Pembayaran & Reversal -->
  <div class="card border-0 shadow-sm">
    <div class="card-header bg-white fw-semibold">
      <i class="bi bi-receipt me-2 text-dark"></i>Riwayat Transaksi Pembayaran &amp; Reversal (Append-Only Ledger)
    </div>
    <div class="card-body p-0">
      <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Tanggal</th>
              <th>Ref Transaksi</th>
              <th>Karyawan</th>
              <th>Tipe / Arah</th>
              <th>Rekening</th>
              <th class="text-end">Nominal</th>
              <th>Status</th>
              <th>Keterangan / Alasan</th>
              <th>Oleh</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($payments === []): ?>
              <tr><td colspan="9" class="text-center text-muted py-3">Belum ada transaksi pembayaran gaji tercatat untuk batch ini.</td></tr>
            <?php else: ?>
              <?php foreach ($payments as $pt): ?>
                <tr>
                  <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($pt['payment_date'])) ?></td>
                  <td class="small">
                    <code><?= SecurityHelper::e($pt['payment_ref']) ?></code>
                    <?php if (!empty($pt['reference_payment_ref'])): ?>
                      <div class="text-muted">Merujuk: <code><?= SecurityHelper::e($pt['reference_payment_ref']) ?></code></div>
                    <?php endif; ?>
                  </td>
                  <td class="small">
                    <div class="fw-semibold"><?= SecurityHelper::e((string)($pt['employee_name'] ?? '-')) ?></div>
                    <div class="text-muted"><?= SecurityHelper::e((string)($pt['nik'] ?? '')) ?></div>
                  </td>
                  <td class="small">
                    <span class="badge <?= (string)$pt['is_reversal'] === '1' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
                      <?= SecurityHelper::e($pt['payment_type']) ?> (<?= SecurityHelper::e($pt['direction']) ?>)
                    </span>
                  </td>
                  <td class="small">
                    <?= !empty($pt['bank_name']) ? SecurityHelper::e($pt['bank_name'] . ' — ' . $pt['account_number']) : '-' ?>
                  </td>
                  <td class="text-end small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$pt['amount'])) ?></td>
                  <td>
                    <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$pt['status'])) ?>"><?= SecurityHelper::e($pt['status']) ?></span>
                  </td>
                  <td class="small">
                    <?= SecurityHelper::e((string)($pt['notes'] ?? '-')) ?>
                    <?php if (!empty($pt['reversal_reason'])): ?>
                      <div class="text-danger">Alasan Reversal: <?= SecurityHelper::e($pt['reversal_reason']) ?></div>
                    <?php endif; ?>
                  </td>
                  <td class="small"><?= SecurityHelper::e((string)($pt['paid_by_name'] ?? '-')) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Modal Catat Transfer Tunggal -->
  <div class="modal fade" id="pbsRecordSinglePaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" id="pbsRecordSinglePaymentForm" class="modal-content pbs-confirm-submit-form">
        <?= SecurityHelper::csrfField() ?>
        <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($actionIdemToken) ?>">
        <input type="hidden" name="payroll_id" id="rec_pay_payroll_id" value="">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-bank me-2 text-primary"></i>Catat Transfer Gaji Karyawan</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="border rounded p-2 bg-light small mb-3">
            <div>Karyawan: <strong id="rec_pay_emp_name">-</strong></div>
            <div>Nominal Transfer Penuh: <strong class="text-primary fs-6" id="rec_pay_net_pay">-</strong></div>
          </div>
          <div class="mb-3">
            <label class="form-label">Rekening Tujuan Aktif <span class="text-danger">*</span></label>
            <select name="bank_account_id" id="rec_pay_bank_select" class="form-select" required></select>
          </div>
          <div class="row g-2 mb-3">
            <div class="col-md-6">
              <label class="form-label">Tanggal &amp; Jam Transfer <span class="text-danger">*</span></label>
              <input type="datetime-local" name="payment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">No. Referensi Bank</label>
              <input type="text" name="payment_ref" class="form-control" maxlength="80" placeholder="Otomatis jika kosong">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Catatan Transfer</label>
            <input type="text" name="notes" class="form-control" maxlength="400" placeholder="Contoh: Transfer via m-Banking / Payroll BCA">
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="rec_pay_verified" required>
            <label class="form-check-label small" for="rec_pay_verified">
              Saya memverifikasi transfer manual sebesar nominal penuh di atas telah benar-benar dieksekusi ke rekening karyawan.
            </label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary pbs-submit-btn">Simpan Pencatatan Transfer</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Pembayaran Massal -->
  <div class="modal fade" id="pbsBulkPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-payments/' . $selBatchId . '/bulk-record')) ?>" class="modal-content pbs-confirm-submit-form">
        <?= SecurityHelper::csrfField() ?>
        <input type="hidden" name="idempotency_key" value="<?= SecurityHelper::e($bulkIdemToken) ?>">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-cash-coin me-2 text-primary"></i>Catat Pembayaran Massal Batch</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info small">
            Sistem akan mencatat transaksi transfer gaji untuk <strong><?= (int)$sum['unpaid_count'] ?> karyawan</strong> yang belum dibayar dengan total sisa kewajiban sebesar <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)$sum['total_remaining'])) ?></strong> menggunakan rekening aktif utama masing-masing karyawan.
          </div>
          <div class="row g-2 mb-3">
            <div class="col-md-6">
              <label class="form-label">Tanggal &amp; Jam Transfer <span class="text-danger">*</span></label>
              <input type="datetime-local" name="payment_date" class="form-control" value="<?= date('Y-m-d\TH:i') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Awalan Referensi Batch</label>
              <input type="text" name="payment_ref_prefix" class="form-control" maxlength="50" placeholder="Otomatis jika kosong">
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Catatan Transfer Massal</label>
            <input type="text" name="notes" class="form-control" maxlength="400" placeholder="Contoh: Eksekusi transfer payroll bulanan via Internet Banking Bisnis">
          </div>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="manual_verified_flag" value="1" id="bulk_pay_verified" required>
            <label class="form-check-label small" for="bulk_pay_verified">
              Saya memverifikasi seluruh transfer gaji karyawan pada batch ini telah dibayarkan sesuai rekap bank.
            </label>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-primary pbs-submit-btn">Catat Semua Transfer</button>
        </div>
      </form>
    </div>
  </div>

  <!-- Modal Reversal Pembayaran Non-Destruktif -->
  <div class="modal fade" id="pbsReversePayrollPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
      <form method="POST" id="pbsReversePayrollPaymentForm" class="modal-content pbs-confirm-submit-form">
        <?= SecurityHelper::csrfField() ?>
        <input type="hidden" name="batch_id" id="rev_pay_batch_id" value="<?= $selBatchId ?>">
        <div class="modal-header">
          <h5 class="modal-title"><i class="bi bi-arrow-counterclockwise me-2 text-danger"></i>Reversal Pembayaran Gaji (Non-Destruktif)</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="border rounded p-2 bg-light small mb-3">
            <div>Karyawan: <strong id="rev_pay_emp_name">-</strong></div>
            <div>Ref Transaksi: <code id="rev_pay_ref">-</code> &bull; Nominal: <strong id="rev_pay_amount">-</strong></div>
          </div>
          <p class="small text-muted">Transaksi lama tidak akan dihapus, melainkan ditandai <code>REVERSED</code> dan dibuatkan entri jurnal balik <code>PAYROLL_REVERSAL</code> (INFLOW) sehingga dapat dicatat ulang ke transaksi pengganti yang terhubung.</p>
          <label class="form-label">Alasan Reversal <span class="text-danger">*</span></label>
          <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Contoh: Retur transfer bank karena rekening lama tertutup, diganti ke rekening baru"></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
          <button type="submit" class="btn btn-danger pbs-submit-btn">Konfirmasi Reversal Pembayaran</button>
        </div>
      </form>
    </div>
  </div>
<?php endif; ?>
