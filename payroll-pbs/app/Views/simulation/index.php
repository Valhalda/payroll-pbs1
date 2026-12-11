<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;
?>
<div class="alert alert-warning border-start border-4 border-warning mb-3">
  <div class="fw-bold"><i class="bi bi-exclamation-triangle-fill me-2"></i>MODE SIMULASI / PREVIEW KOMPONEN (NON-TRANSAKSI)</div>
  <div class="small">
    Halaman ini hanya melakukan simulasi kalkulasi berdasarkan komponen aktif karyawan &amp; kebijakan divisi.
    <strong>Tidak ada data yang disimpan</strong> ke payroll bulanan, batch, slip gaji resmi, maupun pemotongan angsuran kasbon.
  </div>
</div>

<div class="row g-4">
  <!-- Form Parameter Simulasi -->
  <div class="col-12 col-lg-5">
    <div class="card pbs-card">
      <div class="card-header bg-white py-3">
        <h2 class="h6 fw-bold mb-0"><i class="bi bi-sliders2 me-2 text-primary"></i>Parameter Simulasi</h2>
      </div>
      <div class="card-body">
        <?php if (empty($employees)): ?>
          <div class="alert alert-info mb-0">Belum ada karyawan aktif pada scope Anda untuk disimulasikan.</div>
        <?php else: ?>
          <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-simulation')) ?>">
            <?= SecurityHelper::csrfField() ?>

            <div class="mb-3">
              <label class="form-label small fw-semibold">Pilih Karyawan Aktif <span class="text-danger">*</span></label>
              <select name="employee_id" class="form-select" required>
                <?php foreach ($employees as $emp): ?>
                  <option value="<?= (int)$emp['id'] ?>" <?= ($selectedEmployee && (int)$selectedEmployee['id'] === (int)$emp['id']) ? 'selected' : '' ?>>
                    [<?= SecurityHelper::e($emp['division_code']) ?>] <?= SecurityHelper::e($emp['nik']) ?> — <?= SecurityHelper::e($emp['full_name']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="border rounded p-2 mb-3 bg-light">
              <div class="small fw-semibold mb-2">Sumber Total Menit Kerja Bulanan</div>
              <select name="work_minutes_source" class="form-select form-select-sm mb-2">
                <option value="DYNAMIC_PERIOD" <?= ($simInput['work_minutes_source'] ?? '') === 'DYNAMIC_PERIOD' ? 'selected' : '' ?>>
                  Dinamis Periode (Hari Kerja × Jam/Hari × 60)
                </option>
                <option value="POLICY_VALIDATED" <?= ($simInput['work_minutes_source'] ?? '') === 'POLICY_VALIDATED' ? 'selected' : '' ?>>
                  Nilai Kebijakan (Jika Dikonfigurasi)
                </option>
                <option value="MANUAL_MINUTES" <?= ($simInput['work_minutes_source'] ?? '') === 'MANUAL_MINUTES' ? 'selected' : '' ?>>
                  Input Menit Kerja Manual Simulasi
                </option>
              </select>

              <div class="row g-2">
                <div class="col-4">
                  <label class="form-label small mb-0">Hari Kerja</label>
                  <input type="number" min="1" max="31" name="working_days" class="form-control form-control-sm" value="<?= (int)$simInput['working_days'] ?>">
                </div>
                <div class="col-4">
                  <label class="form-label small mb-0">Jam/Hari</label>
                  <input type="number" step="0.25" min="0.5" max="24" name="work_hours_per_day" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['work_hours_per_day']) ?>">
                </div>
                <div class="col-4">
                  <label class="form-label small mb-0">Manual (Mnt)</label>
                  <input type="number" min="0" name="manual_total_work_minutes" class="form-control form-control-sm" value="<?= (int)$simInput['manual_total_work_minutes'] ?>">
                </div>
              </div>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-4">
                <label class="form-label small fw-semibold">Terlambat (Menit)</label>
                <input type="number" min="0" name="late_minutes" class="form-control form-control-sm" value="<?= (int)$simInput['late_minutes'] ?>">
              </div>
              <div class="col-4">
                <label class="form-label small fw-semibold">Tidak Hadir (Hari)</label>
                <input type="number" step="0.5" min="0" name="absent_days" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['absent_days']) ?>">
              </div>
              <div class="col-4">
                <label class="form-label small fw-semibold">Lembur (Jam)</label>
                <input type="number" step="0.25" min="0" name="overtime_hours" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['overtime_hours']) ?>">
              </div>
            </div>

            <div class="row g-2 mb-3">
              <div class="col-6">
                <label class="form-label small fw-semibold">Insentif Simulasi (Rp)</label>
                <input type="number" step="1000" min="0" name="incentive_amount" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['incentive_amount']) ?>">
              </div>
              <div class="col-6">
                <label class="form-label small fw-semibold">PPh21 Manual (Rp)</label>
                <input type="number" step="1000" min="0" name="manual_pph21_override" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['manual_pph21_override']) ?>">
              </div>
            </div>

            <div class="border rounded p-2 mb-3 bg-light-subtle">
              <div class="small fw-semibold mb-2">Simulasi Komponen SPD (Pemisahan Transfer)</div>
              <div class="row g-2">
                <div class="col-12">
                  <label class="form-label small mb-0">SPD Masuk Payroll (Rp)</label>
                  <input type="number" step="1000" min="0" name="spd_payroll_reimburse" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['spd_payroll_reimburse']) ?>">
                </div>
                <div class="col-6">
                  <label class="form-label small mb-0 text-primary">SPD Dibayar Terpisah (Rp)</label>
                  <input type="number" step="1000" min="0" name="spd_separate_reimburse" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['spd_separate_reimburse']) ?>">
                  <div class="form-text">Tidak masuk transfer gaji.</div>
                </div>
                <div class="col-6">
                  <label class="form-label small mb-0 text-danger">Potongan Gantungan SPD (Rp)</label>
                  <input type="number" step="1000" min="0" name="spd_gantungan_deduction" class="form-control form-control-sm" value="<?= SecurityHelper::e((string)$simInput['spd_gantungan_deduction']) ?>">
                </div>
              </div>
            </div>

            <div class="d-grid">
              <button type="submit" class="btn btn-primary">
                <i class="bi bi-play-circle me-1"></i>Hitung Simulasi Komponen
              </button>
            </div>
          </form>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Hasil Simulasi -->
  <div class="col-12 col-lg-7">
    <?php if ($selectedEmployee && $simulationResult): ?>
      <div class="card pbs-card mb-3">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
          <div>
            <h3 class="h6 fw-bold mb-0">Hasil Simulasi: <?= SecurityHelper::e($selectedEmployee['full_name']) ?></h3>
            <small class="text-muted">
              Kebijakan aktif: <strong><?= SecurityHelper::e($policy['policy_name'] ?? '-') ?></strong> &bull;
              PTKP: <strong><?= SecurityHelper::e($selectedEmployee['ptkp_status'] ?: 'Belum dikonfirmasi') ?></strong>
            </small>
          </div>
          <a href="<?= SecurityHelper::e(View::url('/employees/' . (int)$selectedEmployee['id'] . '/salary-components')) ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-sliders me-1"></i>Atur Komponen Karyawan
          </a>
        </div>
        <div class="card-body">
          <?php if (!empty($simulationResult['warnings'])): ?>
            <div class="alert alert-warning py-2 small mb-3">
              <div class="fw-bold mb-1"><i class="bi bi-exclamation-circle me-1"></i>Catatan &amp; Validasi Simulasi:</div>
              <ul class="mb-0 ps-3">
                <?php foreach ($simulationResult['warnings'] as $warn): ?>
                  <li><?= SecurityHelper::e($warn) ?></li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div class="small text-muted mb-3">
            <strong>Basis Menit Kerja:</strong> <?= SecurityHelper::e($simulationResult['minutes_info']['label']) ?>
          </div>

          <!-- Rincian Pendapatan -->
          <h4 class="h6 fw-bold text-success border-bottom pb-1">A. Rincian Pendapatan (Masuk Payroll)</h4>
          <table class="table table-sm mb-3">
            <?php if (empty($simulationResult['base_earnings'])): ?>
              <tr><td class="text-muted small" colspan="2">Belum ada komponen pendapatan aktif ditetapkan untuk karyawan ini.</td></tr>
            <?php else: ?>
              <?php foreach ($simulationResult['base_earnings'] as $item): ?>
                <tr>
                  <td><?= SecurityHelper::e($item['name']) ?> (<code><?= SecurityHelper::e($item['code']) ?></code>)</td>
                  <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($item['amount'])) ?></td>
                </tr>
              <?php endforeach; ?>
            <?php endif; ?>
            <tr>
              <td>
                Upah Lembur (<?= SecurityHelper::e((string)$simulationResult['overtime']['hours']) ?> jam &times; <?= SecurityHelper::e((string)$simulationResult['overtime']['multiplier']) ?> / <?= (int)$simulationResult['overtime']['divisor'] ?> &times; <?= SecurityHelper::e($simulationResult['overtime']['base_code']) ?>)
              </td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['overtime']['pay'])) ?></td>
            </tr>
            <tr>
              <td>Insentif Simulasi</td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['variable_earnings']['incentive_amount'])) ?></td>
            </tr>
            <tr>
              <td>Tambahan / Reimburse SPD (Masuk Payroll)</td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['variable_earnings']['spd_payroll_reimburse'])) ?></td>
            </tr>
            <tr class="table-success">
              <th>Total Pendapatan Bruto (Simulasi)</th>
              <th class="text-end"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['summary']['gross_income'])) ?></th>
            </tr>
          </table>

          <!-- Rincian Potongan -->
          <h4 class="h6 fw-bold text-danger border-bottom pb-1">B. Rincian Potongan</h4>
          <table class="table table-sm mb-3">
            <tr>
              <td>
                Potongan Keterlambatan (<?= (int)$simulationResult['late']['minutes'] ?> mnt &times; <?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['late']['base_total'])) ?> / <?= number_format((int)$simulationResult['minutes_info']['total_work_minutes'], 0, ',', '.') ?> mnt)
              </td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['late']['deduction'])) ?></td>
            </tr>
            <tr>
              <td>
                Potongan Ketidakhadiran (<?= SecurityHelper::e((string)$simulationResult['absence']['days']) ?> hr &times; <?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['absence']['fixed_total'])) ?> / <?= (int)$simulationResult['absence']['divisor'] ?>)
              </td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['absence']['deduction'])) ?></td>
            </tr>
            <tr>
              <td>BPJS Ketenagakerjaan (Porsi Karyawan)</td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['bpjs']['tk_employee'])) ?></td>
            </tr>
            <tr>
              <td>BPJS Kesehatan (Porsi Karyawan)</td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['bpjs']['kes_employee'])) ?></td>
            </tr>
            <tr>
              <td>
                Potongan PPh21 (<?= SecurityHelper::e($simulationResult['pph21']['detail']) ?>)
                <?php if ($simulationResult['pph21']['needs_validation']): ?>
                  <span class="badge bg-warning text-dark">Perlu Validasi</span>
                <?php endif; ?>
              </td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['pph21']['amount'])) ?></td>
            </tr>
            <tr>
              <td>Potongan Penyelesaian / Gantungan SPD</td>
              <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['spd_deduction']['spd_gantungan_deduction'])) ?></td>
            </tr>
            <?php foreach ($simulationResult['recurring_deductions'] as $rd): ?>
              <tr>
                <td><?= SecurityHelper::e($rd['name']) ?> (<code><?= SecurityHelper::e($rd['code']) ?></code>)</td>
                <td class="text-end fw-semibold"><?= SecurityHelper::e(FormatHelper::rupiah($rd['amount'])) ?></td>
              </tr>
            <?php endforeach; ?>
            <tr class="table-danger">
              <th>Total Potongan (Simulasi)</th>
              <th class="text-end"><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['summary']['total_deductions'])) ?></th>
            </tr>
          </table>

          <!-- Ringkasan Akhir -->
          <div class="p-3 rounded bg-primary-subtle border border-primary mb-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
              <div>
                <div class="small text-primary-emphasis fw-semibold">Estimasi Gaji Bersih Transfer (Simulasi)</div>
                <div class="small text-muted">
                  Mode Pembulatan: <?= SecurityHelper::e($simulationResult['summary']['rounding_mode']) ?>
                  (Penyesuaian: <?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['summary']['rounding_adjustment'])) ?>)
                </div>
              </div>
              <div class="h4 fw-bold text-primary mb-0">
                <?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['summary']['net_pay_transfer'])) ?>
              </div>
            </div>
          </div>

          <!-- Informasi Terpisah (Non-Transfer Gaji) -->
          <div class="border rounded p-3 bg-light small">
            <div class="fw-bold mb-1"><i class="bi bi-info-circle me-1 text-secondary"></i>Informasi Non-Transfer Payroll (Tidak Masuk Gaji Bersih)</div>
            <div class="d-flex justify-content-between">
              <span>SPD Dibayar Terpisah (tidak masuk total transfer gaji):</span>
              <strong><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['separate_payments']['spd_separate_reimburse'])) ?></strong>
            </div>
            <div class="d-flex justify-content-between">
              <span>Kontribusi Perusahaan BPJS TK:</span>
              <strong><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['bpjs']['tk_company'])) ?></strong>
            </div>
            <div class="d-flex justify-content-between">
              <span>Kontribusi Perusahaan BPJS Kesehatan:</span>
              <strong><?= SecurityHelper::e(FormatHelper::rupiah($simulationResult['bpjs']['kes_company'])) ?></strong>
            </div>
          </div>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>
