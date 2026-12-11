<?php

use App\Core\View;
use App\Helpers\DecimalHelper;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;

$batchId = (int)$batch['id'];
$status = (string)$batch['status'];
$payStatus = (string)$batch['payment_status'];
$currentRev = (int)$batch['current_revision_no'];
$isViewingCurrent = ($selectedRev === $currentRev);
$isDirektur = !empty($isDirektur);
$canRecalculate = in_array($status, ['DRAFT', 'REVISION_REQUIRED', 'REOPENED'], true);
$canSubmit = ($status === 'DRAFT');
$canApprove = $isDirektur && ($status === 'SUBMITTED');
$canRequestRevision = $isDirektur && in_array($status, ['SUBMITTED', 'APPROVED'], true);
$canFinalize = $isDirektur && ($status === 'APPROVED');
$canReopen = $isDirektur && ($status === 'FINALIZED');
$isFinalOrPaid = in_array($status, ['FINALIZED', 'PAID'], true);
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <a href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>" class="text-decoration-none small">&larr; Kembali ke Daftar Batch Payroll</a>
    <h1 class="h4 mb-1 mt-1">
      <?= SecurityHelper::e((string)($batch['batch_code'] ?? ('Batch #' . $batchId))) ?>
      <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass($status)) ?> ms-2 fs-6">
        <?= SecurityHelper::e(FormatHelper::batchStatusLabel($status)) ?>
      </span>
      <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass($payStatus)) ?> ms-1 fs-6">
        <?= SecurityHelper::e(FormatHelper::paymentStatusLabel($payStatus)) ?>
      </span>
    </h1>
    <div class="small text-muted">
      Divisi: <strong><?= SecurityHelper::e($batch['division_name']) ?></strong> &bull;
      Periode: <strong><?= SecurityHelper::e($batch['period_label']) ?></strong>
      (<span class="badge <?= (string)$batch['period_status'] === 'CLOSED' ? 'bg-secondary' : 'bg-success-subtle text-success' ?>"><?= SecurityHelper::e($batch['period_status']) ?></span>) &bull;
      Revisi Aktif: <strong>#<?= $currentRev ?></strong> &bull;
      Kebijakan: <strong><?= SecurityHelper::e((string)($batch['policy_name'] ?? 'Aktif')) ?></strong>
    </div>
  </div>

  <div class="d-flex flex-wrap gap-2">
    <?php if ($canRecalculate): ?>
      <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsRecalcBatchModal">
        <i class="bi bi-arrow-repeat me-1"></i>Kalkulasi Ulang (Revisi #<?= $currentRev + 1 ?>)
      </button>
    <?php endif; ?>

    <?php if ($canSubmit): ?>
      <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#pbsSubmitBatchModal">
        <i class="bi bi-send me-1"></i>Ajukan ke Direktur (Submit)
      </button>
    <?php endif; ?>

    <?php if ($canApprove): ?>
      <button type="button" class="btn btn-info text-dark btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#pbsApproveBatchModal">
        <i class="bi bi-check2-circle me-1"></i>Setujui Batch (Approve)
      </button>
    <?php endif; ?>

    <?php if ($canRequestRevision): ?>
      <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#pbsRevisionModal">
        <i class="bi bi-reply me-1"></i>Minta Revisi
      </button>
    <?php endif; ?>

    <?php if ($canFinalize): ?>
      <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#pbsFinalizeBatchModal" <?= empty($finalizeReadiness['can_finalize']) ? 'disabled title="Syarat finalisasi belum terpenuhi"' : '' ?>>
        <i class="bi bi-lock-fill me-1"></i>Finalisasi Batch &amp; Potong Kasbon
      </button>
    <?php endif; ?>

    <?php if ($canReopen): ?>
      <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#pbsReopenBatchModal" <?= !empty($hasCompletedTransfer) ? 'disabled title="Reopen diblokir karena masih ada transfer gaji COMPLETED"' : '' ?>>
        <i class="bi bi-unlock me-1"></i>Buka Kembali (Reopen)
      </button>
    <?php endif; ?>

    <?php if ($isFinalOrPaid): ?>
      <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . $batchId)) ?>" class="btn btn-success btn-sm">
        <i class="bi bi-bank me-1"></i>Pembayaran &amp; Rekap Transfer
      </a>
      <a href="<?= SecurityHelper::e(View::url('/payroll-payments/' . $batchId . '/export-excel')) ?>" class="btn btn-outline-success btn-sm">
        <i class="bi bi-file-earmark-excel me-1"></i>Ekspor XLSX
      </a>
      <a href="<?= SecurityHelper::e(View::url('/payslips?batch_id=' . $batchId)) ?>" class="btn btn-outline-dark btn-sm">
        <i class="bi bi-file-earmark-pdf me-1"></i>Slip Gaji Resmi
      </a>
    <?php endif; ?>
  </div>
</div>

<?php if ($status === 'REVISION_REQUIRED' && !empty($batch['revision_note'])): ?>
  <div class="alert alert-warning small">
    <i class="bi bi-exclamation-triangle-fill me-2"></i>
    <strong>Catatan Permintaan Revisi Direktur:</strong> <?= SecurityHelper::e((string)$batch['revision_note']) ?>
  </div>
<?php elseif ($status === 'REOPENED' && !empty($batch['reopen_reason'])): ?>
  <div class="alert alert-danger small">
    <i class="bi bi-unlock-fill me-2"></i>
    <strong>Batch Dibuka Kembali (Reopen):</strong> <?= SecurityHelper::e((string)$batch['reopen_reason']) ?>
    <div class="mt-1">Silakan lakukan <strong>Kalkulasi Ulang</strong> untuk membentuk revisi baru sebelum diajukan kembali.</div>
  </div>
<?php endif; ?>

<?php if ($status === 'APPROVED'): ?>
  <?php if (!empty($finalizeReadiness['can_finalize'])): ?>
    <div class="alert alert-success small">
      <i class="bi bi-shield-check me-2"></i>
      <strong>Siap Difinalisasi:</strong> Periode telah berstatus CLOSED, seluruh data operasional tuntas, PPh 21 tervalidasi (atau nonaktif), dan tidak ada gaji bersih negatif.
    </div>
  <?php else: ?>
    <div class="alert alert-danger small">
      <div class="fw-bold mb-1"><i class="bi bi-x-octagon-fill me-2"></i>Hard Gate Finalisasi Belum Terpenuhi:</div>
      <ul class="mb-0 ps-3">
        <?php foreach (($finalizeReadiness['blockers'] ?? []) as $blocker): ?>
          <li><?= SecurityHelper::e($blocker) ?></li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>
<?php endif; ?>

<?php if ($isFinalOrPaid): ?>
  <?php if ($finalSnapshotMeta !== null): ?>
    <div class="alert alert-success py-2 small d-flex justify-content-between align-items-center flex-wrap gap-2">
      <span>
        <i class="bi bi-patch-check-fill me-2"></i>
        <strong>Snapshot Final Terverifikasi (SHA-256):</strong>
        <code><?= SecurityHelper::e((string)$finalSnapshotMeta['verified_hash']) ?></code>
      </span>
      <span class="text-muted">Dibuat: <?= SecurityHelper::e(FormatHelper::dateTimeId((string)($finalSnapshotMeta['created_at'] ?? ''))) ?></span>
    </div>
  <?php elseif ($finalSnapshotError !== null): ?>
    <div class="alert alert-danger small">
      <i class="bi bi-exclamation-octagon-fill me-2"></i><?= SecurityHelper::e($finalSnapshotError) ?>
    </div>
  <?php endif; ?>
<?php endif; ?>

<!-- KPI Summary Batch -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small">Karyawan Dihitung</div>
        <div class="fs-4 fw-bold mt-1"><?= (int)$batch['total_employees'] ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small">Total Pendapatan Bruto</div>
        <div class="fs-6 fw-bold mt-1"><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_gross'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100">
      <div class="card-body py-3">
        <div class="text-muted small">Total Potongan</div>
        <div class="fs-6 fw-bold mt-1 text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_deductions'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100 border-primary">
      <div class="card-body py-3">
        <div class="text-muted small fw-semibold">Total Gaji Bersih Transfer</div>
        <div class="fs-6 fw-bold mt-1 text-primary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_net_pay'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100 bg-light">
      <div class="card-body py-3">
        <div class="text-muted small">BPJS Perusahaan (Non-Transfer)</div>
        <div class="fs-6 fw-bold mt-1 text-secondary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_employer_bpjs'])) ?></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-4 col-xl-2">
    <div class="card pbs-kpi-card h-100 bg-light">
      <div class="card-body py-3">
        <div class="text-muted small">Info SPD Terpisah (Non-Transfer)</div>
        <div class="fs-6 fw-bold mt-1 text-secondary"><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_separate_spd_info'])) ?></div>
      </div>
    </div>
  </div>
</div>

<!-- Pemilih Revisi -->
<?php if (count($revisions) > 1 || !$isViewingCurrent): ?>
  <div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2 d-flex justify-content-between align-items-center flex-wrap gap-2">
      <div class="small">
        <strong>Riwayat Revisi Perhitungan:</strong>
        <?php if (!$isViewingCurrent): ?>
          <span class="badge bg-warning text-dark ms-1">Sedang melihat Revisi Arsip #<?= $selectedRev ?> (Revisi aktif saat ini #<?= $currentRev ?>)</span>
        <?php else: ?>
          <span class="text-muted ms-1">Menampilkan Revisi Aktif #<?= $selectedRev ?></span>
        <?php endif; ?>
      </div>
      <div class="d-flex flex-wrap gap-1">
        <?php foreach ($revisions as $rev): ?>
          <?php $rNo = (int)$rev['revision_no']; ?>
          <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '?rev=' . $rNo)) ?>"
             class="btn btn-sm <?= $rNo === $selectedRev ? 'btn-dark' : 'btn-outline-secondary' ?>">
            Rev #<?= $rNo ?> <?= !empty($rev['is_current']) ? '(Aktif)' : '' ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
<?php endif; ?>

<!-- Tabel Perhitungan Karyawan -->
<div class="card border-0 shadow-sm mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <h2 class="h6 mb-0 fw-bold"><i class="bi bi-people-fill me-2 text-primary"></i>Hasil Perhitungan Gaji Karyawan (Revisi #<?= $selectedRev ?>)</h2>
    <span class="small text-muted">Menampilkan <?= count($payrolls) ?> karyawan eligible</span>
  </div>
  <div class="card-body">
    <div class="table-responsive">
      <table class="table table-hover align-middle pbs-datatable" id="pbsBatchPayrollsTable">
        <thead class="table-light">
          <tr>
            <th>NIK &amp; Karyawan</th>
            <th>Prorata / Menit Kerja</th>
            <th class="text-end">Gaji Tetap</th>
            <th class="text-end">Pendapatan Bruto</th>
            <th class="text-end">Total Potongan</th>
            <th class="text-end">Gaji Bersih (Transfer)</th>
            <th>Validasi / Catatan</th>
            <th>Status Bayar</th>
            <th class="text-end">Aksi</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payrolls as $pRow): ?>
            <?php
              $pId = (int)$pRow['id'];
              $meta = json_decode((string)($pRow['calculation_meta'] ?? '{}'), true);
              if (!is_array($meta)) {
                  $meta = [];
              }
              $bankSnap = json_decode((string)($pRow['bank_account_snapshot'] ?? 'null'), true);
              $warnings = is_array($meta['warnings'] ?? null) ? $meta['warnings'] : [];
              $pNetNegative = DecimalHelper::isNegative((string)$pRow['net_pay'], 2);

              $quickDetailPayload = [
                  'nik' => (string)$pRow['nik'],
                  'full_name' => (string)$pRow['full_name'],
                  'position' => (string)$pRow['position'],
                  'employment_status' => (string)$pRow['employment_status'],
                  'active_span' => (int)$pRow['active_span_days'] . ' / ' . (int)$pRow['total_period_days'] . ' hari',
                  'prorate_ratio' => (string)$pRow['prorate_ratio'],
                  'effective_work_minutes' => (int)$pRow['effective_work_minutes'] . ' mnt (' . ($meta['work_minutes_source'] ?? '-') . ')',
                  'overtime_minutes' => (int)($meta['total_overtime_minutes'] ?? 0) . ' menit',
                  'late_minutes' => (int)($meta['total_late_minutes'] ?? 0) . ' menit',
                  'absent_days' => (string)($meta['total_absent_days'] ?? '0') . ' hari',
                  'gross_income' => FormatHelper::rupiah((string)$pRow['gross_income']),
                  'total_deductions' => FormatHelper::rupiah((string)$pRow['total_deductions']),
                  'rounding_adjustment' => FormatHelper::rupiah((string)$pRow['rounding_adjustment']),
                  'net_pay' => FormatHelper::rupiah((string)$pRow['net_pay']),
                  'employer_bpjs' => FormatHelper::rupiah(DecimalHelper::add((string)$pRow['bpjs_tk_employer'], (string)$pRow['bpjs_kes_employer'], 2)),
                  'separate_spd' => FormatHelper::rupiah((string)$pRow['separate_spd_amount']),
                  'bank' => is_array($bankSnap) ? ($bankSnap['bank_name'] . ' — ' . $bankSnap['account_number'] . ' (' . $bankSnap['account_holder_name'] . ')') : 'Belum ada rekening aktif',
                  'pph21_note' => (string)($meta['pph21']['note'] ?? 'Nonaktif'),
                  'warnings' => $warnings,
                  'detail_url' => View::url('/payroll-batches/' . $batchId . '/employees/' . $pId),
              ];
            ?>
            <tr class="<?= $pNetNegative ? 'table-danger' : '' ?>">
              <td>
                <div class="fw-semibold"><?= SecurityHelper::e($pRow['full_name']) ?></div>
                <div class="small text-muted">
                  <?= SecurityHelper::e($pRow['nik']) ?> &bull; <?= SecurityHelper::e($pRow['position']) ?>
                  <?php if ((string)$pRow['employment_status'] !== 'ACTIVE'): ?>
                    <span class="badge bg-warning text-dark ms-1"><?= SecurityHelper::e($pRow['employment_status']) ?></span>
                  <?php endif; ?>
                </div>
              </td>
              <td class="small">
                <div><?= (int)$pRow['active_span_days'] ?>/<?= (int)$pRow['total_period_days'] ?> hr (<?= SecurityHelper::e(number_format((float)$pRow['prorate_ratio'] * 100, 1)) ?>%)</div>
                <div class="text-muted"><?= number_format((int)$pRow['effective_work_minutes']) ?> mnt kerja</div>
              </td>
              <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$pRow['fixed_salary_total'])) ?></td>
              <td class="text-end small"><?= SecurityHelper::e(FormatHelper::rupiah((string)$pRow['gross_income'])) ?></td>
              <td class="text-end small text-danger"><?= SecurityHelper::e(FormatHelper::rupiah((string)$pRow['total_deductions'])) ?></td>
              <td class="text-end fw-bold small <?= $pNetNegative ? 'text-danger' : 'text-primary' ?>">
                <?= SecurityHelper::e(FormatHelper::rupiah((string)$pRow['net_pay'])) ?>
              </td>
              <td class="small">
                <?php if ($warnings === []): ?>
                  <span class="text-success"><i class="bi bi-check-circle me-1"></i>Valid</span>
                <?php else: ?>
                  <span class="badge bg-warning text-dark mb-1"><?= count($warnings) ?> catatan</span>
                  <div class="text-muted"><?= SecurityHelper::e($warnings[0]) ?></div>
                <?php endif; ?>
              </td>
              <td>
                <span class="badge <?= SecurityHelper::e(FormatHelper::paymentStatusBadgeClass((string)$pRow['payment_status'])) ?>">
                  <?= SecurityHelper::e(FormatHelper::paymentStatusLabel((string)$pRow['payment_status'])) ?>
                </span>
              </td>
              <td class="text-end text-nowrap">
                <button type="button"
                        class="btn btn-outline-secondary btn-sm btn-payroll-quick-detail"
                        data-detail="<?= SecurityHelper::e(json_encode($quickDetailPayload, JSON_UNESCAPED_UNICODE)) ?>"
                        title="Ringkasan Cepat">
                  <i class="bi bi-info-circle"></i>
                </button>
                <a href="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/employees/' . $pId)) ?>" class="btn btn-outline-primary btn-sm">
                  Rincian
                </a>
                <?php if ($isFinalOrPaid && (int)$pRow['is_current'] === 1): ?>
                  <a href="<?= SecurityHelper::e(View::url('/payslips/' . $pId)) ?>" class="btn btn-outline-danger btn-sm" title="Slip Resmi PDF">
                    <i class="bi bi-file-earmark-pdf"></i>
                  </a>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Reservasi & Potongan Kasbon + Riwayat Status -->
<div class="row g-3 mb-4">
  <div class="col-12 col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-wallet2 me-2 text-primary"></i>Reservasi &amp; Potongan Cicilan Kasbon (Revisi #<?= $selectedRev ?>)
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Karyawan</th>
                <th>No. Kasbon / Termin</th>
                <th class="text-end">Nominal Reservasi</th>
                <th>Status Reservasi</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($loanReservations === []): ?>
                <tr><td colspan="4" class="text-center text-muted py-3">Tidak ada cicilan kasbon jatuh tempo pada revisi ini.</td></tr>
              <?php else: ?>
                <?php foreach ($loanReservations as $lr): ?>
                  <tr>
                    <td class="small">
                      <div class="fw-semibold"><?= SecurityHelper::e($lr['full_name']) ?></div>
                      <div class="text-muted"><?= SecurityHelper::e($lr['nik']) ?></div>
                    </td>
                    <td class="small">
                      <div><?= SecurityHelper::e($lr['loan_number']) ?> (Ke-<?= (int)$lr['installment_no'] ?>)</div>
                      <div class="text-muted">Sisa saldo kini: <?= SecurityHelper::e(FormatHelper::rupiah((string)$lr['current_loan_remaining'])) ?></div>
                    </td>
                    <td class="text-end small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$lr['reserved_amount'])) ?></td>
                    <td>
                      <span class="badge <?= FormatHelper::operationalStatusBadgeClass((string)$lr['status']) ?>"><?= SecurityHelper::e($lr['status']) ?></span>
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

  <div class="col-12 col-lg-6">
    <div class="card border-0 shadow-sm h-100">
      <div class="card-header bg-white fw-semibold">
        <i class="bi bi-clock-history me-2 text-dark"></i>Riwayat Perubahan Status &amp; Approval (Append-Only)
      </div>
      <div class="card-body p-0">
        <div class="table-responsive">
          <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
              <tr>
                <th>Waktu</th>
                <th>Rev</th>
                <th>Transisi Status</th>
                <th class="text-end">Total Net</th>
                <th>Aktor &amp; Catatan</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($histories === []): ?>
                <tr><td colspan="5" class="text-center text-muted py-3">Belum ada histori status.</td></tr>
              <?php else: ?>
                <?php foreach ($histories as $h): ?>
                  <tr>
                    <td class="small"><?= SecurityHelper::e(FormatHelper::dateTimeId($h['created_at'])) ?></td>
                    <td class="small">#<?= (int)$h['revision_no'] ?></td>
                    <td class="small">
                      <span class="text-muted"><?= SecurityHelper::e((string)($h['from_status'] ?? 'NEW')) ?></span> &rarr;
                      <span class="badge <?= SecurityHelper::e(FormatHelper::batchStatusBadgeClass((string)$h['to_status'])) ?>"><?= SecurityHelper::e((string)$h['to_status']) ?></span>
                    </td>
                    <td class="text-end small fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah((string)$h['total_net_pay_snapshot'])) ?></td>
                    <td class="small">
                      <div><strong><?= SecurityHelper::e((string)($h['actor_name'] ?? $h['actor_username'] ?? '-')) ?></strong></div>
                      <div class="text-muted"><?= SecurityHelper::e((string)($h['notes'] ?? '-')) ?></div>
                      <?php if (!empty($h['snapshot_hash'])): ?>
                        <code class="small"><?= SecurityHelper::e(substr((string)$h['snapshot_hash'], 0, 16)) ?>...</code>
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
  </div>
</div>

<!-- Modal Ringkasan Cepat Detail Payroll Karyawan -->
<div class="modal fade" id="pbsPayrollQuickDetailModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-person-vcard me-2 text-primary"></i>Ringkasan Payroll: <span id="pq_emp_name">-</span></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
      </div>
      <div class="modal-body">
        <div class="row g-3 small mb-3">
          <div class="col-md-6">
            <div><strong>NIK / Jabatan:</strong> <span id="pq_nik_pos">-</span></div>
            <div><strong>Masa Aktif / Prorata:</strong> <span id="pq_span">-</span></div>
            <div><strong>Menit Kerja Efektif:</strong> <span id="pq_work_mins">-</span></div>
            <div><strong>Rekening Transfer:</strong> <span id="pq_bank">-</span></div>
          </div>
          <div class="col-md-6">
            <div><strong>Lembur Approved:</strong> <span id="pq_ot">-</span></div>
            <div><strong>Telat / Absen Approved:</strong> <span id="pq_late_abs">-</span></div>
            <div><strong>Info PPh 21:</strong> <span id="pq_pph21">-</span></div>
            <div><strong>BPJS Perusahaan / SPD Terpisah:</strong> <span id="pq_non_transfer">-</span></div>
          </div>
        </div>
        <div class="row g-2 text-center border rounded p-2 bg-light mb-3">
          <div class="col-4">
            <div class="small text-muted">Pendapatan Bruto</div>
            <div class="fw-bold" id="pq_gross">-</div>
          </div>
          <div class="col-4">
            <div class="small text-muted">Total Potongan</div>
            <div class="fw-bold text-danger" id="pq_ded">-</div>
          </div>
          <div class="col-4">
            <div class="small text-muted">Gaji Bersih Transfer</div>
            <div class="fw-bold text-primary" id="pq_net">-</div>
          </div>
        </div>
        <div id="pq_warnings_box" class="alert alert-warning small d-none mb-0"></div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
        <a href="#" id="pq_full_detail_link" class="btn btn-primary">Buka Rincian Item Lengkap</a>
      </div>
    </div>
  </div>
</div>

<?php if ($canRecalculate): ?>
<!-- Modal Konfirmasi Kalkulasi Ulang -->
<div class="modal fade" id="pbsRecalcBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/recalculate')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-arrow-repeat me-2 text-primary"></i>Konfirmasi Kalkulasi Ulang Batch</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small">Kalkulasi ulang akan membuat <strong>Revisi #<?= $currentRev + 1 ?></strong> berstatus <code>DRAFT</code>, melepas reservasi kasbon sementara revisi sebelumnya, dan menghitung ulang seluruh komponen gaji serta catatan operasional APPROVED.</p>
        <label class="form-label">Catatan Kalkulasi Ulang</label>
        <textarea name="note" class="form-control" rows="2" maxlength="500" placeholder="Contoh: Pembaruan data lembur dan komponen tunjangan karyawan"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary pbs-submit-btn">Jalankan Kalkulasi Ulang</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canSubmit): ?>
<!-- Modal Konfirmasi Submit ke Direktur -->
<div class="modal fade" id="pbsSubmitBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/submit')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-send me-2 text-primary"></i>Ajukan Batch Payroll ke Direktur</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small">Mengajukan batch akan mengubah status menjadi <strong>SUBMITTED</strong> dan mengunci sementara data operasional APPROVED yang terhitung pada batch ini agar tidak berubah saat direview Direktur.</p>
        <label class="form-label">Catatan Pengajuan (Opsional)</label>
        <textarea name="notes" class="form-control" rows="2" maxlength="500" placeholder="Contoh: Perhitungan periode telah selesai diperiksa admin divisi"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-primary pbs-submit-btn">Ajukan Sekarang (SUBMIT)</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canApprove): ?>
<!-- Modal Konfirmasi Approval Direktur -->
<div class="modal fade" id="pbsApproveBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/approve')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-check2-circle me-2 text-info"></i>Setujui Batch Payroll (Direktur)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small">Total transfer bersih untuk <strong><?= (int)$batch['total_employees'] ?> karyawan</strong> pada revisi #<?= $currentRev ?> adalah <strong><?= SecurityHelper::e(FormatHelper::rupiah((string)$batch['total_net_pay'])) ?></strong>. Setelah disetujui (<code>APPROVED</code>), tahap berikutnya adalah Finalisasi.</p>
        <label class="form-label">Catatan Persetujuan</label>
        <textarea name="notes" class="form-control" rows="2" maxlength="500" placeholder="Catatan persetujuan Direktur (opsional)"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-info text-dark fw-semibold pbs-submit-btn">Setujui Batch (APPROVE)</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canRequestRevision): ?>
<!-- Modal Minta Revisi Direktur -->
<div class="modal fade" id="pbsRevisionModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/request-revision')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-reply me-2 text-warning"></i>Kembalikan Batch untuk Revisi</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small">Batch akan dikembalikan ke status <strong>REVISION_REQUIRED</strong>, serta kunci operasional dan reservasi kasbon sementara pada revisi ini akan dilepas.</p>
        <label class="form-label">Alasan Permintaan Revisi <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Jelaskan bagian yang harus dikoreksi oleh admin divisi"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-warning pbs-submit-btn">Kembalikan untuk Revisi</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canFinalize): ?>
<!-- Modal Finalisasi Batch -->
<div class="modal fade" id="pbsFinalizeBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/finalize')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-lock-fill me-2 text-success"></i>Finalisasi Batch Payroll (FINALIZED)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <div class="alert alert-warning small">
          <strong>Tindakan Kritis Keuangan:</strong> Finalisasi akan memotong saldo kasbon aktual ke buku besar (<code>loan_ledger</code>), mengunci permanen data operasional batch, dan membekukan <strong>Snapshot SHA-256</strong> untuk slip gaji resmi.
        </div>
        <label class="form-label">Catatan Finalisasi Resmi</label>
        <textarea name="notes" class="form-control" rows="2" maxlength="500" placeholder="Catatan opsional finalisasi Direktur"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-success fw-semibold pbs-submit-btn">Konfirmasi Finalisasi (FINALIZED)</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($canReopen): ?>
<!-- Modal Reopen Batch -->
<div class="modal fade" id="pbsReopenBatchModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-batches/' . $batchId . '/reopen')) ?>" class="modal-content pbs-confirm-submit-form">
      <?= SecurityHelper::csrfField() ?>
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-unlock me-2 text-danger"></i>Buka Kembali Batch Final (Reopen)</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <p class="small">Membuka kembali batch akan membalikkan potongan kasbon batch ini secara atomik melalui entri jurnal <code>REOPEN_REVERSAL</code> dan melepas lock batch pada catatan operasional (tanpa menghapus snapshot lama).</p>
        <label class="form-label">Alasan Pembukaan Kembali (Reopen) <span class="text-danger">*</span></label>
        <textarea name="reason" class="form-control" rows="3" maxlength="500" required placeholder="Wajib isi alasan resmi Direktur untuk audit trail"></textarea>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
        <button type="submit" class="btn btn-danger pbs-submit-btn">Konfirmasi Reopen Batch</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
