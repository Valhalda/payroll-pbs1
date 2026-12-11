<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

if (empty($policy)) {
    echo '<div class="alert alert-warning">Kebijakan default belum ditemukan di database.</div>';
    return;
}
?>
<div class="card pbs-card">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center">
    <div>
      <h2 class="h6 mb-0 fw-bold"><i class="bi bi-sliders me-2 text-primary"></i><?= SecurityHelper::e($policy['policy_name']) ?></h2>
      <small class="text-muted">Perubahan kebijakan hanya berwenang dilakukan oleh Direktur dan tercatat ke Audit Log.</small>
    </div>
    <span class="badge bg-dark">Khusus DIREKTUR</span>
  </div>
  <div class="card-body">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/direktur/policies')) ?>">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="policy_id" value="<?= (int)$policy['id'] ?>">

      <h3 class="h6 fw-bold border-bottom pb-2 mb-3">1. Parameter Kerja, Absensi &amp; Lembur</h3>
      <div class="row g-3 mb-4">
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Jam Kerja Default / Hari</label>
          <input type="number" step="0.25" min="1" max="24" class="form-control" name="default_work_hours_per_day" value="<?= SecurityHelper::e((string)$policy['default_work_hours_per_day']) ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Pembagi Potongan Absen</label>
          <input type="number" min="1" class="form-control" name="absence_divisor" value="<?= (int)$policy['absence_divisor'] ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Pengali Lembur</label>
          <input type="number" step="0.01" min="0.1" class="form-control" name="overtime_multiplier" value="<?= SecurityHelper::e((string)$policy['overtime_multiplier']) ?>" required>
        </div>
        <div class="col-md-3">
          <label class="form-label small fw-semibold">Pembagi Lembur</label>
          <input type="number" min="1" class="form-control" name="overtime_divisor" value="<?= (int)$policy['overtime_divisor'] ?>" required>
        </div>
      </div>

      <h3 class="h6 fw-bold border-bottom pb-2 mb-3">2. Konfigurasi Pembulatan Nominal</h3>
      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Mode Pembulatan</label>
          <select class="form-select" name="rounding_mode">
            <?php foreach (['NONE' => 'Tanpa Pembulatan (NONE)', 'ROUND_1' => 'Ke Rp 1 Terdekat', 'ROUND_100' => 'Ke Rp 100 Terdekat', 'ROUND_1000' => 'Ke Rp 1.000 Terdekat', 'FLOOR_100' => 'Bulat Bawah Rp 100', 'CEIL_100' => 'Bulat Atas Rp 100'] as $k => $label): ?>
              <option value="<?= $k ?>" <?= $policy['rounding_mode'] === $k ? 'selected' : '' ?>><?= SecurityHelper::e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Cakupan Pembulatan</label>
          <select class="form-select" name="rounding_scope">
            <option value="NET_PAY_ONLY" <?= $policy['rounding_scope'] === 'NET_PAY_ONLY' ? 'selected' : '' ?>>Hanya Total Gaji Bersih (Net Pay)</option>
            <option value="PER_ITEM" <?= $policy['rounding_scope'] === 'PER_ITEM' ? 'selected' : '' ?>>Per Komponen Item</option>
          </select>
        </div>
      </div>

      <h3 class="h6 fw-bold border-bottom pb-2 mb-3">3. Konfigurasi BPJS Ketenagakerjaan &amp; Kesehatan</h3>
      <div class="row g-3 mb-4">
        <div class="col-md-6 border rounded p-3 bg-light">
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="bpjs_tk_enabled" name="bpjs_tk_enabled" value="1" <?= !empty($policy['bpjs_tk_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="bpjs_tk_enabled">Aktifkan BPJS Ketenagakerjaan</label>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Mode Perhitungan</label>
            <select class="form-select form-select-sm" name="bpjs_tk_mode">
              <option value="FIXED" <?= $policy['bpjs_tk_mode'] === 'FIXED' ? 'selected' : '' ?>>Nominal Tetap (Rp)</option>
              <option value="PERCENTAGE" <?= $policy['bpjs_tk_mode'] === 'PERCENTAGE' ? 'selected' : '' ?>>Persentase (%)</option>
            </select>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small">Porsi Karyawan</label>
              <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_tk_emp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_tk_emp_value']) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small">Porsi Perusahaan</label>
              <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_tk_comp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_tk_comp_value']) ?>">
            </div>
          </div>
        </div>

        <div class="col-md-6 border rounded p-3 bg-light">
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" id="bpjs_kes_enabled" name="bpjs_kes_enabled" value="1" <?= !empty($policy['bpjs_kes_enabled']) ? 'checked' : '' ?>>
            <label class="form-check-label fw-bold" for="bpjs_kes_enabled">Aktifkan BPJS Kesehatan</label>
          </div>
          <div class="mb-2">
            <label class="form-label small fw-semibold">Mode Perhitungan</label>
            <select class="form-select form-select-sm" name="bpjs_kes_mode">
              <option value="FIXED" <?= $policy['bpjs_kes_mode'] === 'FIXED' ? 'selected' : '' ?>>Nominal Tetap (Rp)</option>
              <option value="PERCENTAGE" <?= $policy['bpjs_kes_mode'] === 'PERCENTAGE' ? 'selected' : '' ?>>Persentase (%)</option>
            </select>
          </div>
          <div class="row g-2">
            <div class="col-6">
              <label class="form-label small">Porsi Karyawan</label>
              <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_kes_emp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_kes_emp_value']) ?>">
            </div>
            <div class="col-6">
              <label class="form-label small">Porsi Perusahaan</label>
              <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_kes_comp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_kes_comp_value']) ?>">
            </div>
          </div>
        </div>

        <div class="col-md-4">
          <label class="form-label small fw-semibold">Batas Atas Upah BPJS (Jika Persentase)</label>
          <input type="number" step="1000" min="0" class="form-control" name="bpjs_salary_cap_max" value="<?= SecurityHelper::e((string)$policy['bpjs_salary_cap_max']) ?>">
        </div>
      </div>

      <button type="submit" class="btn btn-primary">
        <i class="bi bi-save me-1"></i>Simpan Kebijakan Payroll
      </button>
    </form>
  </div>
</div>
