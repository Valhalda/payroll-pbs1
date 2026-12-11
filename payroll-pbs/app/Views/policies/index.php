<?php

use App\Core\View;
use App\Helpers\FormatHelper;
use App\Helpers\SecurityHelper;
use App\Models\PolicyModel;

$lateBaseCodes = PolicyModel::decodeJsonList($policy['late_base_components'] ?? null, ['KINERJA', 'TRANSPORT', 'MAKAN']);
$absenceFixedCodes = PolicyModel::decodeJsonList($policy['absence_fixed_components'] ?? null, ['GAJI_POKOK', 'KINERJA', 'TRANSPORT', 'MAKAN']);
$bpjsTkBaseCodes = PolicyModel::decodeJsonList($policy['bpjs_tk_base_components'] ?? null, ['GAJI_POKOK']);
$bpjsKesBaseCodes = PolicyModel::decodeJsonList($policy['bpjs_kes_base_components'] ?? null, ['GAJI_POKOK']);
$pph21Params = PolicyModel::decodeJsonAssoc($policy['pph21_params'] ?? null, [
    'flat_rate_percent' => 0,
    'ter_category_default' => 'A',
]);
$pph21NeedsValidation = !isset($policy['pph21_needs_validation']) || !empty($policy['pph21_needs_validation']);
?>
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
  <div>
    <h2 class="h5 fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>Kebijakan Payroll</h2>
    <small class="text-muted">
      Pengaturan formula keterlambatan, ketidakhadiran, lembur, pembulatan, BPJS, dan PPh21. Setiap perubahan tersimpan sebagai riwayat versi append-only.
    </small>
  </div>
  <div>
    <?php if ($policy['division_id'] === null): ?>
      <span class="badge bg-dark">Scope: Global Default Perusahaan</span>
    <?php else: ?>
      <span class="badge <?= ($policy['division_code'] ?? '') === 'INTERIOR' ? 'bg-primary' : 'bg-info text-dark' ?>">
        Scope: <?= SecurityHelper::e($policy['division_name'] ?? 'Divisi') ?>
      </span>
    <?php endif; ?>
  </div>
</div>

<?php if ($isDirektur): ?>
  <ul class="nav nav-pills mb-3 gap-2">
    <li class="nav-item">
      <a class="nav-link <?= $scopeParam === 'GLOBAL' ? 'active' : 'bg-white border' ?>"
         href="<?= SecurityHelper::e(View::url('/payroll-policies?scope=GLOBAL')) ?>">
        <i class="bi bi-globe2 me-1"></i>Global Perusahaan
      </a>
    </li>
    <?php foreach ($divisions as $div): ?>
      <?php $divScope = 'DIV_' . (int)$div['id']; ?>
      <li class="nav-item">
        <a class="nav-link <?= $scopeParam === $divScope ? 'active' : 'bg-white border' ?>"
           href="<?= SecurityHelper::e(View::url('/payroll-policies?scope=' . $divScope)) ?>">
          <i class="bi bi-building me-1"></i><?= SecurityHelper::e($div['name']) ?>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
<?php endif; ?>

<div class="card pbs-card mb-4">
  <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
      <h3 class="h6 mb-0 fw-bold"><?= SecurityHelper::e($policy['policy_name']) ?></h3>
      <small class="text-muted">Berlaku mulai <?= SecurityHelper::e(FormatHelper::dateId($policy['effective_from'])) ?></small>
    </div>
    <a href="<?= SecurityHelper::e(View::url('/payroll-simulation')) ?>" class="btn btn-outline-primary btn-sm">
      <i class="bi bi-calculator me-1"></i>Uji di Simulasi Komponen
    </a>
  </div>
  <div class="card-body">
    <form method="POST" action="<?= SecurityHelper::e(View::url('/payroll-policies')) ?>">
      <?= SecurityHelper::csrfField() ?>
      <input type="hidden" name="policy_id" value="<?= (int)$policy['id'] ?>">

      <div class="row g-3 mb-4">
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Nama Kebijakan <span class="text-danger">*</span></label>
          <input type="text" name="policy_name" class="form-control" required maxlength="120" value="<?= SecurityHelper::e($policy['policy_name']) ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label small fw-semibold">Catatan Umum Kebijakan</label>
          <input type="text" name="notes" class="form-control" maxlength="500" value="<?= SecurityHelper::e((string)($policy['notes'] ?? '')) ?>">
        </div>
      </div>

      <!-- 1. Kebijakan Keterlambatan -->
      <div class="border rounded p-3 mb-4 bg-light-subtle">
        <h4 class="h6 fw-bold border-bottom pb-2 mb-3"><i class="bi bi-alarm me-2 text-primary"></i>1. Kebijakan Keterlambatan</h4>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Jam Kerja Default / Hari</label>
            <input type="number" step="0.25" min="0.5" max="24" name="default_work_hours_per_day" class="form-control"
                   value="<?= SecurityHelper::e((string)$policy['default_work_hours_per_day']) ?>" required>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Referensi Menit Kerja Bulanan (Opsional)</label>
            <input type="number" min="1" name="late_work_minutes_monthly" class="form-control"
                   value="<?= $policy['late_work_minutes_monthly'] !== null ? (int)$policy['late_work_minutes_monthly'] : '' ?>"
                   placeholder="Kosongkan = Dinamis per periode">
            <div class="form-text">
              Tidak dikunci ke 12.480; periode payroll tetap menghitung dinamis (hari kerja × jam/hari × 60).
              <?php if ($latestPeriod): ?>
                Periode terbaru: <strong><?= number_format((int)$latestPeriod['total_work_minutes'], 0, ',', '.') ?></strong> menit.
              <?php endif; ?>
            </div>
          </div>
          <div class="col-md-4 d-flex align-items-center">
            <div class="form-check mt-3">
              <input class="form-check-input" type="checkbox" name="late_minutes_validated" value="1" id="late_minutes_validated"
                     <?= !empty($policy['late_minutes_validated']) ? 'checked' : '' ?>>
              <label class="form-check-label small fw-semibold" for="late_minutes_validated">
                Menit kerja referensi telah divalidasi perusahaan
              </label>
            </div>
          </div>
        </div>

        <div class="mb-3">
          <label class="form-label small fw-semibold">Komponen Basis Potongan Keterlambatan <span class="text-danger">*</span></label>
          <div class="d-flex flex-wrap gap-3">
            <?php foreach ($earningComponents as $comp): ?>
              <?php $cCode = (string)$comp['code']; ?>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="late_base_components[]" value="<?= SecurityHelper::e($cCode) ?>"
                       id="late_comp_<?= SecurityHelper::e($cCode) ?>"
                       <?= in_array($cCode, $lateBaseCodes, true) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="late_comp_<?= SecurityHelper::e($cCode) ?>">
                  <?= SecurityHelper::e($comp['name']) ?> (<code><?= SecurityHelper::e($cCode) ?></code>)
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <div>
          <label class="form-label small fw-semibold">Catatan Rumus Keterlambatan</label>
          <input type="text" name="late_policy_notes" class="form-control form-control-sm"
                 value="<?= SecurityHelper::e((string)($policy['late_policy_notes'] ?? '')) ?>">
        </div>
      </div>

      <!-- 2. Kebijakan Ketidakhadiran -->
      <div class="border rounded p-3 mb-4 bg-light-subtle">
        <h4 class="h6 fw-bold border-bottom pb-2 mb-3"><i class="bi bi-calendar-x me-2 text-primary"></i>2. Kebijakan Ketidakhadiran</h4>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Pembagi Hari Potongan Absen</label>
            <input type="number" min="1" max="366" name="absence_divisor" class="form-control"
                   value="<?= (int)$policy['absence_divisor'] ?>" required>
            <div class="form-text">Rumus default: <code>(Gaji Tetap / <?= (int)$policy['absence_divisor'] ?>) × Hari Tidak Hadir</code>.</div>
          </div>
          <div class="col-md-8 d-flex align-items-center">
            <div class="alert alert-secondary py-2 px-3 small mb-0 w-100">
              Potongan ketidakhadiran mengurangi total gaji bersih <strong>tepat satu kali</strong>. Bonus kehadiran terkunci <strong>Nonaktif (0)</strong>.
            </div>
          </div>
        </div>

        <div>
          <label class="form-label small fw-semibold">Komponen Pembentuk "Gaji Tetap" (Basis Potongan Absen) <span class="text-danger">*</span></label>
          <div class="d-flex flex-wrap gap-3">
            <?php foreach ($earningComponents as $comp): ?>
              <?php $cCode = (string)$comp['code']; ?>
              <div class="form-check">
                <input class="form-check-input" type="checkbox" name="absence_fixed_components[]" value="<?= SecurityHelper::e($cCode) ?>"
                       id="abs_comp_<?= SecurityHelper::e($cCode) ?>"
                       <?= in_array($cCode, $absenceFixedCodes, true) ? 'checked' : '' ?>>
                <label class="form-check-label small" for="abs_comp_<?= SecurityHelper::e($cCode) ?>">
                  <?= SecurityHelper::e($comp['name']) ?> (<code><?= SecurityHelper::e($cCode) ?></code>)
                </label>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- 3. Kebijakan Lembur & Pembulatan -->
      <div class="border rounded p-3 mb-4 bg-light-subtle">
        <h4 class="h6 fw-bold border-bottom pb-2 mb-3"><i class="bi bi-clock me-2 text-primary"></i>3. Kebijakan Lembur &amp; Pembulatan Nominal</h4>
        <div class="row g-3 mb-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Pengali Tarif Lembur</label>
            <input type="number" step="0.01" min="0.1" name="overtime_multiplier" class="form-control"
                   value="<?= SecurityHelper::e((string)$policy['overtime_multiplier']) ?>" required>
            <div class="form-text">Default perusahaan: <code>1.5</code>.</div>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Pembagi Jam Bulanan Lembur</label>
            <input type="number" min="1" name="overtime_divisor" class="form-control"
                   value="<?= (int)$policy['overtime_divisor'] ?>" required>
            <div class="form-text">Default perusahaan: <code>173</code> (rumus <code>1.5 × 1/173 × Dasar</code>).</div>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Komponen Dasar Lembur</label>
            <select name="overtime_base_code" class="form-select" required>
              <?php foreach ($earningComponents as $comp): ?>
                <?php $cCode = (string)$comp['code']; ?>
                <option value="<?= SecurityHelper::e($cCode) ?>" <?= strtoupper((string)$policy['overtime_base_code']) === $cCode ? 'selected' : '' ?>>
                  <?= SecurityHelper::e($comp['name']) ?> (<?= SecurityHelper::e($cCode) ?>)
                </option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label small fw-semibold">Mode Pembulatan Nominal</label>
            <select class="form-select" name="rounding_mode">
              <?php foreach ([
                  'NONE' => 'Tanpa Pembulatan (NONE)',
                  'ROUND_1' => 'Ke Rp 1 Terdekat',
                  'ROUND_100' => 'Ke Rp 100 Terdekat',
                  'ROUND_1000' => 'Ke Rp 1.000 Terdekat',
                  'FLOOR_100' => 'Bulat Bawah Rp 100',
                  'CEIL_100' => 'Bulat Atas Rp 100',
              ] as $k => $label): ?>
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
      </div>

      <!-- 4. Kebijakan BPJS -->
      <div class="border rounded p-3 mb-4 bg-light-subtle">
        <h4 class="h6 fw-bold border-bottom pb-2 mb-3"><i class="bi bi-shield-plus me-2 text-primary"></i>4. Kebijakan BPJS Ketenagakerjaan &amp; Kesehatan</h4>
        <div class="row g-3 mb-3">
          <div class="col-md-6">
            <div class="border rounded p-3 bg-white h-100">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="bpjs_tk_enabled" name="bpjs_tk_enabled" value="1" <?= !empty($policy['bpjs_tk_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-bold" for="bpjs_tk_enabled">Aktifkan BPJS Ketenagakerjaan</label>
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">Mode</label>
                <select class="form-select form-select-sm" name="bpjs_tk_mode">
                  <option value="FIXED" <?= $policy['bpjs_tk_mode'] === 'FIXED' ? 'selected' : '' ?>>Nominal Tetap (Rp)</option>
                  <option value="PERCENTAGE" <?= $policy['bpjs_tk_mode'] === 'PERCENTAGE' ? 'selected' : '' ?>>Persentase (%)</option>
                </select>
              </div>
              <div class="row g-2 mb-3">
                <div class="col-6">
                  <label class="form-label small">Porsi Karyawan</label>
                  <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_tk_emp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_tk_emp_value']) ?>">
                </div>
                <div class="col-6">
                  <label class="form-label small">Porsi Perusahaan</label>
                  <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_tk_comp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_tk_comp_value']) ?>">
                </div>
              </div>
              <label class="form-label small fw-semibold">Basis Komponen (Jika Persentase)</label>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach ($earningComponents as $comp): ?>
                  <?php $cCode = (string)$comp['code']; ?>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="bpjs_tk_base_components[]" value="<?= SecurityHelper::e($cCode) ?>"
                           id="tk_comp_<?= SecurityHelper::e($cCode) ?>" <?= in_array($cCode, $bpjsTkBaseCodes, true) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="tk_comp_<?= SecurityHelper::e($cCode) ?>"><?= SecurityHelper::e($cCode) ?></label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>

          <div class="col-md-6">
            <div class="border rounded p-3 bg-white h-100">
              <div class="form-check form-switch mb-3">
                <input class="form-check-input" type="checkbox" id="bpjs_kes_enabled" name="bpjs_kes_enabled" value="1" <?= !empty($policy['bpjs_kes_enabled']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-bold" for="bpjs_kes_enabled">Aktifkan BPJS Kesehatan</label>
              </div>
              <div class="mb-2">
                <label class="form-label small fw-semibold">Mode</label>
                <select class="form-select form-select-sm" name="bpjs_kes_mode">
                  <option value="FIXED" <?= $policy['bpjs_kes_mode'] === 'FIXED' ? 'selected' : '' ?>>Nominal Tetap (Rp)</option>
                  <option value="PERCENTAGE" <?= $policy['bpjs_kes_mode'] === 'PERCENTAGE' ? 'selected' : '' ?>>Persentase (%)</option>
                </select>
              </div>
              <div class="row g-2 mb-3">
                <div class="col-6">
                  <label class="form-label small">Porsi Karyawan</label>
                  <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_kes_emp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_kes_emp_value']) ?>">
                </div>
                <div class="col-6">
                  <label class="form-label small">Porsi Perusahaan</label>
                  <input type="number" step="0.01" min="0" class="form-control form-control-sm" name="bpjs_kes_comp_value" value="<?= SecurityHelper::e((string)$policy['bpjs_kes_comp_value']) ?>">
                </div>
              </div>
              <label class="form-label small fw-semibold">Basis Komponen (Jika Persentase)</label>
              <div class="d-flex flex-wrap gap-2">
                <?php foreach ($earningComponents as $comp): ?>
                  <?php $cCode = (string)$comp['code']; ?>
                  <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="bpjs_kes_base_components[]" value="<?= SecurityHelper::e($cCode) ?>"
                           id="kes_comp_<?= SecurityHelper::e($cCode) ?>" <?= in_array($cCode, $bpjsKesBaseCodes, true) ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="kes_comp_<?= SecurityHelper::e($cCode) ?>"><?= SecurityHelper::e($cCode) ?></label>
                  </div>
                <?php endforeach; ?>
              </div>
            </div>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Batas Atas Upah BPJS (Rp)</label>
            <input type="number" step="1000" min="0" name="bpjs_salary_cap_max" class="form-control"
                   value="<?= SecurityHelper::e((string)$policy['bpjs_salary_cap_max']) ?>">
            <div class="form-text">Isi 0 jika tanpa batas atas upah.</div>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Catatan BPJS</label>
            <input type="text" name="bpjs_notes" class="form-control" value="<?= SecurityHelper::e((string)($policy['bpjs_notes'] ?? '')) ?>">
          </div>
        </div>
      </div>

      <!-- 5. Kebijakan PPh21 -->
      <div class="border rounded p-3 mb-4 bg-light-subtle">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 border-bottom pb-2 mb-3">
          <h4 class="h6 fw-bold mb-0"><i class="bi bi-receipt me-2 text-primary"></i>5. Kebijakan PPh21 (Konfigurasi Awal)</h4>
          <?php if ($pph21NeedsValidation): ?>
            <span class="badge bg-warning text-dark"><i class="bi bi-exclamation-triangle me-1"></i>Perlu Validasi Perusahaan &amp; Pajak</span>
          <?php else: ?>
            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Tervalidasi oleh <?= SecurityHelper::e($policy['pph21_validated_by_username'] ?? 'Direktur') ?></span>
          <?php endif; ?>
        </div>

        <div class="alert alert-warning py-2 small mb-3">
          <strong>Pemberitahuan Penting:</strong> File referensi pajak resmi perusahaan belum divalidasi secara final.
          Konfigurasi PPh21 pada tahap ini hanya bersifat persiapan &amp; simulasi dan <strong>bukan perhitungan pajak resmi</strong> sebelum disahkan Direktur / konsultan pajak.
        </div>

        <div class="row g-3 mb-3">
          <div class="col-md-3 d-flex align-items-center">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" id="pph21_enabled" name="pph21_enabled" value="1" <?= !empty($policy['pph21_enabled']) ? 'checked' : '' ?>>
              <label class="form-check-label fw-bold small" for="pph21_enabled">Aktifkan Simulasi PPh21</label>
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label small fw-semibold">Metode Perhitungan</label>
            <select name="pph21_method" class="form-select">
              <option value="NONE" <?= $policy['pph21_method'] === 'NONE' ? 'selected' : '' ?>>Tidak Dihitung (NONE)</option>
              <option value="TER_PP58_2023" <?= $policy['pph21_method'] === 'TER_PP58_2023' ? 'selected' : '' ?>>Estimasi TER (PP 58/2023)</option>
              <option value="PROGRESSIVE_PASAL_17" <?= $policy['pph21_method'] === 'PROGRESSIVE_PASAL_17' ? 'selected' : '' ?>>Estimasi Progresif Pasal 17</option>
              <option value="FLAT_PERCENTAGE" <?= $policy['pph21_method'] === 'FLAT_PERCENTAGE' ? 'selected' : '' ?>>Persentase Flat Kebijakan</option>
              <option value="MANUAL" <?= $policy['pph21_method'] === 'MANUAL' ? 'selected' : '' ?>>Input Manual</option>
            </select>
          </div>
          <div class="col-md-2">
            <label class="form-label small fw-semibold">Tarif Flat (%)</label>
            <input type="number" step="0.01" min="0" max="50" name="pph21_flat_rate_percent" class="form-control"
                   value="<?= SecurityHelper::e((string)($pph21Params['flat_rate_percent'] ?? 0)) ?>">
          </div>
          <div class="col-md-3">
            <label class="form-label small fw-semibold">Kategori TER Default (Jika PTKP NULL)</label>
            <select name="pph21_ter_category_default" class="form-select">
              <?php foreach (['A', 'B', 'C'] as $cat): ?>
                <option value="<?= $cat ?>" <?= ($pph21Params['ter_category_default'] ?? 'A') === $cat ? 'selected' : '' ?>>Kategori <?= $cat ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="row g-3">
          <div class="col-md-4">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="pph21_use_ptkp" value="1" id="pph21_use_ptkp" <?= !empty($policy['pph21_use_ptkp']) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="pph21_use_ptkp">Gunakan Status PTKP Karyawan (jika terisi)</label>
            </div>
            <?php if ($isDirektur): ?>
              <div class="form-check mt-2">
                <input class="form-check-input" type="checkbox" name="confirm_pph21_validated" value="1" id="confirm_pph21_validated"
                       <?= !$pph21NeedsValidation ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold text-success" for="confirm_pph21_validated">
                  Konfirmasi Direktur: Rumus PPh21 sudah divalidasi perusahaan
                </label>
              </div>
            <?php endif; ?>
          </div>
          <div class="col-md-8">
            <label class="form-label small fw-semibold">Catatan Validasi / Kebijakan PPh21</label>
            <input type="text" name="pph21_notes" class="form-control form-control-sm"
                   value="<?= SecurityHelper::e((string)($policy['pph21_notes'] ?? '')) ?>"
                   placeholder="Contoh: Menunggu konfirmasi tarif resmi dari konsultan pajak">
          </div>
        </div>
      </div>

      <!-- Alasan Perubahan & Submit -->
      <div class="row g-3 align-items-end">
        <div class="col-md-8">
          <label class="form-label small fw-semibold">Alasan Perubahan Kebijakan (Wajib untuk Riwayat &amp; Audit Log) <span class="text-danger">*</span></label>
          <input type="text" name="change_reason" class="form-control" required maxlength="500" placeholder="Contoh: Penyesuaian basis komponen keterlambatan dan konfigurasi BPJS">
        </div>
        <div class="col-md-4 d-grid">
          <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i>Simpan Kebijakan (Catat Versi Baru)
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Riwayat Perubahan Kebijakan Append-Only -->
<div class="card pbs-card">
  <div class="card-header bg-white py-3">
    <h3 class="h6 mb-0 fw-bold"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Perubahan Kebijakan (Append-Only)</h3>
  </div>
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>Versi</th>
            <th>Waktu</th>
            <th>Pengubah</th>
            <th>Scope</th>
            <th>Alasan Perubahan</th>
            <th>Ringkasan Parameter Baru</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($histories)): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">Belum ada riwayat perubahan kebijakan tercatat.</td></tr>
          <?php else: ?>
            <?php foreach ($histories as $hist): ?>
              <?php $snap = json_decode((string)$hist['new_snapshot'], true) ?: []; ?>
              <tr>
                <td><span class="badge bg-primary">v<?= (int)$hist['version_no'] ?></span></td>
                <td class="small text-nowrap"><?= SecurityHelper::e(FormatHelper::dateTimeId($hist['created_at'])) ?></td>
                <td class="small"><?= SecurityHelper::e($hist['changed_by_username'] ?? '-') ?> (<?= SecurityHelper::e($hist['changed_by_role'] ?? '-') ?>)</td>
                <td class="small"><?= SecurityHelper::e($hist['division_name'] ?? 'Global') ?></td>
                <td class="small"><?= SecurityHelper::e($hist['change_reason'] ?: '-') ?></td>
                <td class="small">
                  Absen: /<?= (int)($snap['absence_divisor'] ?? 26) ?> |
                  Lembur: <?= SecurityHelper::e((string)($snap['overtime_multiplier'] ?? '1.5')) ?>×(1/<?= (int)($snap['overtime_divisor'] ?? 173) ?>) |
                  BPJS TK: <?= !empty($snap['bpjs_tk_enabled']) ? 'Aktif' : 'Nonaktif' ?> |
                  PPh21: <?= SecurityHelper::e((string)($snap['pph21_method'] ?? 'NONE')) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
