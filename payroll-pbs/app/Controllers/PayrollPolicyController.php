<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\DivisionModel;
use App\Models\PolicyModel;
use App\Models\SalaryComponentModel;
use Throwable;

final class PayrollPolicyController extends Controller
{
    private const ALLOWED_ROUNDING_MODES = ['NONE', 'ROUND_1', 'ROUND_100', 'ROUND_1000', 'FLOOR_100', 'CEIL_100'];
    private const ALLOWED_ROUNDING_SCOPES = ['NET_PAY_ONLY', 'PER_ITEM'];
    private const ALLOWED_BPJS_MODES = ['FIXED', 'PERCENTAGE'];
    private const ALLOWED_PPH21_METHODS = ['NONE', 'TER_PP58_2023', 'PROGRESSIVE_PASAL_17', 'FLAT_PERCENTAGE', 'MANUAL'];

    public function index(array $params = []): void
    {
        if (!PolicyModel::hasPhase4Schema()) {
            $this->setFlash('error', 'Database Phase 4 belum dimigrasi. Silakan impor database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $policyModel = new PolicyModel();
        $divisionModel = new DivisionModel();
        $compModel = new SalaryComponentModel();

        // Tentukan scope target yang sedang dibuka
        if ($role === 'DIREKTUR') {
            $scopeParam = strtoupper(SecurityHelper::sanitizeString($_GET['scope'] ?? 'GLOBAL', 20));
            if ($scopeParam === 'DIV_1') {
                $targetDivisionId = 1;
            } elseif ($scopeParam === 'DIV_2') {
                $targetDivisionId = 2;
            } else {
                $scopeParam = 'GLOBAL';
                $targetDivisionId = null;
            }
        } else {
            $scopeParam = SecurityHelper::sanitizeString($_GET['scope'] ?? '', 20);
            if ($scopeParam !== '' && strtoupper($scopeParam) !== 'DIV_' . $scopedDivisionId) {
                AuditHelper::log('CROSS_DIVISION_POLICY_ACCESS_DENIED', 'payroll_policies', null, null, [
                    'requested_scope' => $scopeParam,
                    'allowed_division_id' => $scopedDivisionId,
                ]);
                $this->abort(403, 'Akses ditolak. Anda hanya berwenang mengelola kebijakan divisi Anda sendiri.');
            }
            $targetDivisionId = $scopedDivisionId;
            $scopeParam = 'DIV_' . $scopedDivisionId;
        }

        $policy = $policyModel->getExactPolicyForDivision($targetDivisionId) ?? $policyModel->getActivePolicy($targetDivisionId);
        if (!$policy) {
            $this->abort(404, 'Kebijakan payroll untuk scope ini belum tersedia.');
        }

        $componentOptions = $targetDivisionId !== null
            ? $compModel->getAvailableForDivision($targetDivisionId, true)
            : $compModel->listWithFilters(null, ['scope' => 'GLOBAL', 'status' => 'ACTIVE']);

        $earningComponents = array_values(array_filter(
            $componentOptions,
            static fn(array $c): bool => $c['category'] === 'EARNING'
        ));

        $latestPeriod = $targetDivisionId !== null ? $policyModel->getLatestPeriodForDivision($targetDivisionId) : null;
        $histories = $policyModel->getHistories((int)$policy['id'], $scopedDivisionId, 50);
        $divisions = $role === 'DIREKTUR' ? $divisionModel->getAllActive() : [];

        $this->render('policies/index', [
            'pageTitle' => 'Kebijakan Payroll Perusahaan & Divisi',
            'activeMenu' => 'policies',
            'policy' => $policy,
            'scopeParam' => $scopeParam,
            'targetDivisionId' => $targetDivisionId,
            'divisions' => $divisions,
            'earningComponents' => $earningComponents,
            'latestPeriod' => $latestPeriod,
            'histories' => $histories,
            'isDirektur' => $role === 'DIREKTUR',
            'useDataTables' => true,
        ]);
    }

    public function update(array $params = []): void
    {
        if (!PolicyModel::hasPhase4Schema()) {
            $this->setFlash('error', 'Database Phase 4 belum dimigrasi. Silakan impor database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $policyId = (int)($_POST['policy_id'] ?? 0);
        $policyModel = new PolicyModel();
        $existing = $policyModel->findById($policyId);

        if (!$existing) {
            $this->setFlash('error', 'Kebijakan payroll tidak ditemukan.');
            $this->redirect('/payroll-policies');
        }

        $policyDivId = $existing['division_id'] !== null ? (int)$existing['division_id'] : null;

        // Otorisasi ketat: admin divisi hanya boleh ubah kebijakan divisinya sendiri
        if ($role !== 'DIREKTUR') {
            if ($policyDivId === null || $policyDivId !== $scopedDivisionId) {
                AuditHelper::log('CROSS_DIVISION_POLICY_UPDATE_DENIED', 'payroll_policies', $policyId, null, [
                    'policy_division_id' => $policyDivId,
                    'allowed_division_id' => $scopedDivisionId,
                ]);
                $this->abort(403, 'Akses ditolak. Anda tidak berwenang mengubah kebijakan Global atau divisi lain.');
            }
        }

        $redirectScope = $policyDivId === null ? 'GLOBAL' : 'DIV_' . $policyDivId;

        $policyName = SecurityHelper::sanitizeString($_POST['policy_name'] ?? (string)$existing['policy_name'], 120);
        $workHours = (float)($_POST['default_work_hours_per_day'] ?? 8.0);

        // late_work_minutes_monthly opsional (NULL jika dikosongkan; tidak memaksa 12480)
        $lateMinRaw = trim((string)($_POST['late_work_minutes_monthly'] ?? ''));
        $lateWorkMinutes = null;
        if ($lateMinRaw !== '') {
            $lateWorkMinutes = (int)$lateMinRaw;
        }
        $lateMinutesValidated = ($lateWorkMinutes !== null && $lateWorkMinutes > 0 && isset($_POST['late_minutes_validated'])) ? 1 : 0;

        $lateBaseComponents = $this->sanitizeCodeArray($_POST['late_base_components'] ?? []);
        $latePolicyNotes = trim((string)($_POST['late_policy_notes'] ?? ''));

        $absenceDivisor = (int)($_POST['absence_divisor'] ?? 26);
        $absenceFixedComponents = $this->sanitizeCodeArray($_POST['absence_fixed_components'] ?? []);

        $otMult = (float)($_POST['overtime_multiplier'] ?? 1.5);
        $otDiv = (int)($_POST['overtime_divisor'] ?? 173);
        $otBaseCode = strtoupper(SecurityHelper::sanitizeString($_POST['overtime_base_code'] ?? 'GAJI_POKOK', 50));

        $roundingMode = SecurityHelper::sanitizeString($_POST['rounding_mode'] ?? 'NONE', 20);
        $roundingScope = SecurityHelper::sanitizeString($_POST['rounding_scope'] ?? 'NET_PAY_ONLY', 20);

        $bpjsTkEnabled = isset($_POST['bpjs_tk_enabled']) ? 1 : 0;
        $bpjsTkMode = SecurityHelper::sanitizeString($_POST['bpjs_tk_mode'] ?? 'FIXED', 20);
        $bpjsTkEmp = max(0.0, (float)($_POST['bpjs_tk_emp_value'] ?? 0));
        $bpjsTkComp = max(0.0, (float)($_POST['bpjs_tk_comp_value'] ?? 0));
        $bpjsTkBase = $this->sanitizeCodeArray($_POST['bpjs_tk_base_components'] ?? ['GAJI_POKOK']);

        $bpjsKesEnabled = isset($_POST['bpjs_kes_enabled']) ? 1 : 0;
        $bpjsKesMode = SecurityHelper::sanitizeString($_POST['bpjs_kes_mode'] ?? 'FIXED', 20);
        $bpjsKesEmp = max(0.0, (float)($_POST['bpjs_kes_emp_value'] ?? 0));
        $bpjsKesComp = max(0.0, (float)($_POST['bpjs_kes_comp_value'] ?? 0));
        $bpjsKesBase = $this->sanitizeCodeArray($_POST['bpjs_kes_base_components'] ?? ['GAJI_POKOK']);
        $bpjsCap = max(0.0, (float)($_POST['bpjs_salary_cap_max'] ?? 0));
        $bpjsNotes = trim((string)($_POST['bpjs_notes'] ?? ''));

        // PPh21 Configuration & Validation Marker
        $pph21Enabled = isset($_POST['pph21_enabled']) ? 1 : 0;
        $pph21Method = strtoupper(SecurityHelper::sanitizeString($_POST['pph21_method'] ?? 'NONE', 30));
        $pph21UsePtkp = isset($_POST['pph21_use_ptkp']) ? 1 : 0;
        $pph21FlatPercent = max(0.0, min(50.0, (float)($_POST['pph21_flat_rate_percent'] ?? 0)));
        $pph21TerDefault = strtoupper(SecurityHelper::sanitizeString($_POST['pph21_ter_category_default'] ?? 'A', 5));
        if (!in_array($pph21TerDefault, ['A', 'B', 'C'], true)) {
            $pph21TerDefault = 'A';
        }
        $pph21Notes = trim((string)($_POST['pph21_notes'] ?? ''));

        // Penanda validasi PPh21: hanya boleh ditandai tervalidasi secara sadar oleh Direktur, default tetap 1 (Perlu Validasi)
        $markValidated = ($role === 'DIREKTUR' && isset($_POST['confirm_pph21_validated']));
        $pph21NeedsValidation = $markValidated ? 0 : 1;
        $pph21ValidatedBy = $markValidated ? $userId : null;
        $pph21ValidatedAt = $markValidated ? date('Y-m-d H:i:s') : null;

        $policyNotes = trim((string)($_POST['notes'] ?? ''));
        $changeReason = SecurityHelper::sanitizeString($_POST['change_reason'] ?? '', 500);

        $errors = [];
        if ($policyName === '') {
            $errors[] = 'Nama kebijakan wajib diisi.';
        }
        if ($workHours <= 0 || $workHours > 24) {
            $errors[] = 'Jam kerja default per hari harus antara 0.25 hingga 24 jam.';
        }
        if ($lateWorkMinutes !== null && $lateWorkMinutes <= 0) {
            $errors[] = 'Menit kerja bulanan referensi harus lebih besar dari 0 jika diisi.';
        }
        if (empty($lateBaseComponents)) {
            $errors[] = 'Minimal satu komponen pembentuk basis keterlambatan wajib dipilih.';
        }
        if ($absenceDivisor <= 0 || $absenceDivisor > 366) {
            $errors[] = 'Pembagi potongan absen harus antara 1 hingga 366.';
        }
        if (empty($absenceFixedComponents)) {
            $errors[] = 'Minimal satu komponen pembentuk Gaji Tetap (basis absen) wajib dipilih.';
        }
        if ($otMult <= 0 || $otDiv <= 0 || $otBaseCode === '') {
            $errors[] = 'Parameter lembur (pengali, pembagi, dan komponen dasar) harus valid dan positif.';
        }
        if (!in_array($roundingMode, self::ALLOWED_ROUNDING_MODES, true) || !in_array($roundingScope, self::ALLOWED_ROUNDING_SCOPES, true)) {
            $errors[] = 'Mode atau cakupan pembulatan tidak valid.';
        }
        if (!in_array($bpjsTkMode, self::ALLOWED_BPJS_MODES, true) || !in_array($bpjsKesMode, self::ALLOWED_BPJS_MODES, true)) {
            $errors[] = 'Mode perhitungan BPJS tidak valid.';
        }
        if (!in_array($pph21Method, self::ALLOWED_PPH21_METHODS, true)) {
            $errors[] = 'Metode PPh21 tidak valid.';
        }
        if ($changeReason === '') {
            $errors[] = 'Alasan perubahan kebijakan wajib diisi untuk riwayat versi kebijakan.';
        }

        if (!empty($errors)) {
            $this->setFlash('error', implode(' ', $errors));
            $this->redirect('/payroll-policies?scope=' . urlencode($redirectScope));
        }

        $newData = [
            'policy_name' => $policyName,
            'default_work_hours_per_day' => number_format($workHours, 2, '.', ''),
            'late_work_minutes_monthly' => $lateWorkMinutes,
            'late_minutes_validated' => $lateMinutesValidated,
            'late_base_components' => json_encode($lateBaseComponents, JSON_UNESCAPED_UNICODE),
            'late_policy_notes' => $latePolicyNotes !== '' ? $latePolicyNotes : null,
            'absence_divisor' => $absenceDivisor,
            'absence_fixed_components' => json_encode($absenceFixedComponents, JSON_UNESCAPED_UNICODE),
            'overtime_multiplier' => number_format($otMult, 4, '.', ''),
            'overtime_divisor' => $otDiv,
            'overtime_base_code' => $otBaseCode,
            'rounding_mode' => $roundingMode,
            'rounding_scope' => $roundingScope,
            'bpjs_tk_enabled' => $bpjsTkEnabled,
            'bpjs_tk_mode' => $bpjsTkMode,
            'bpjs_tk_emp_value' => number_format($bpjsTkEmp, 4, '.', ''),
            'bpjs_tk_comp_value' => number_format($bpjsTkComp, 4, '.', ''),
            'bpjs_tk_base_components' => json_encode($bpjsTkBase ?: ['GAJI_POKOK'], JSON_UNESCAPED_UNICODE),
            'bpjs_kes_enabled' => $bpjsKesEnabled,
            'bpjs_kes_mode' => $bpjsKesMode,
            'bpjs_kes_emp_value' => number_format($bpjsKesEmp, 4, '.', ''),
            'bpjs_kes_comp_value' => number_format($bpjsKesComp, 4, '.', ''),
            'bpjs_kes_base_components' => json_encode($bpjsKesBase ?: ['GAJI_POKOK'], JSON_UNESCAPED_UNICODE),
            'bpjs_salary_cap_max' => number_format($bpjsCap, 2, '.', ''),
            'bpjs_notes' => $bpjsNotes !== '' ? $bpjsNotes : null,
            'pph21_enabled' => $pph21Enabled,
            'pph21_method' => $pph21Method,
            'pph21_use_ptkp' => $pph21UsePtkp,
            'pph21_params' => json_encode([
                'flat_rate_percent' => $pph21FlatPercent,
                'ter_category_default' => $pph21TerDefault,
            ], JSON_UNESCAPED_UNICODE),
            'pph21_needs_validation' => $pph21NeedsValidation,
            'pph21_validated_by' => $pph21ValidatedBy,
            'pph21_validated_at' => $pph21ValidatedAt,
            'pph21_notes' => $pph21Notes !== '' ? $pph21Notes : null,
            'notes' => $policyNotes !== '' ? $policyNotes : null,
        ];

        try {
            $result = $policyModel->updatePolicyWithHistory($policyId, $newData, $userId, $changeReason);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] Policy update error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $this->setFlash('error', 'Gagal menyimpan pembaruan kebijakan payroll.');
            $this->redirect('/payroll-policies?scope=' . urlencode($redirectScope));
        }

        AuditHelper::log('PAYROLL_POLICY_UPDATED', 'payroll_policies', $policyId, $result['old'], [
            'version_no' => $result['version_no'],
            'change_reason' => $changeReason,
            'policy_name' => $policyName,
            'late_work_minutes_monthly' => $lateWorkMinutes,
            'late_minutes_validated' => $lateMinutesValidated,
            'pph21_method' => $pph21Method,
            'pph21_needs_validation' => $pph21NeedsValidation,
        ], $userId, $policyDivId);

        $this->setFlash('success', 'Kebijakan "' . $policyName . '" berhasil diperbarui (Versi #' . $result['version_no'] . ') dan tercatat ke riwayat serta Audit Log.');
        $this->redirect('/payroll-policies?scope=' . urlencode($redirectScope));
    }

    private function sanitizeCodeArray(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }
        $clean = [];
        foreach ($raw as $item) {
            $code = strtoupper(preg_replace('/[^A-Z0-9_]/i', '', (string)$item) ?? '');
            if ($code !== '' && !in_array($code, $clean, true)) {
                $clean[] = $code;
            }
        }
        return $clean;
    }
}
