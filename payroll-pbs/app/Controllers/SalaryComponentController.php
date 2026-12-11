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

final class SalaryComponentController extends Controller
{
    private const ALLOWED_GROUPS = ['FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION'];
    private const ALLOWED_METHODS = ['FIXED', 'VARIABLE', 'FORMULA', 'PERCENTAGE', 'ATTENDANCE_BASED', 'LOAN_BASED'];

    public function index(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'scope' => $scopedDivisionId === null ? SecurityHelper::sanitizeString($_GET['scope'] ?? 'ALL', 20) : 'OWN',
            'category' => SecurityHelper::sanitizeString($_GET['category'] ?? '', 20),
            'component_group' => SecurityHelper::sanitizeString($_GET['component_group'] ?? '', 30),
            'status' => SecurityHelper::sanitizeString($_GET['status'] ?? 'ACTIVE', 20),
        ];

        $model = new SalaryComponentModel();
        $divisionModel = new DivisionModel();

        $components = $model->listWithFilters($scopedDivisionId, $filters);
        $divisions = $divisionModel->getAllActive();

        $this->render('salary_components/index', [
            'pageTitle' => 'Master Komponen Gaji',
            'activeMenu' => 'salary_components',
            'components' => $components,
            'divisions' => $divisions,
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'useDataTables' => true,
        ]);
    }

    public function store(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        // Scope divisi: DIREKTUR boleh GLOBAL (null) atau divisi; admin divisi terkunci ke divisinya
        if ($role === 'DIREKTUR') {
            $scopeTarget = SecurityHelper::sanitizeString($_POST['target_scope'] ?? 'GLOBAL', 20);
            if ($scopeTarget === 'GLOBAL' || $scopeTarget === '') {
                $targetDivisionId = null;
            } else {
                $targetDivisionId = (int)$scopeTarget;
                $divModel = new DivisionModel();
                if ($targetDivisionId <= 0 || !$divModel->findById($targetDivisionId)) {
                    $this->setFlash('error', 'Target divisi komponen tidak valid.');
                    $this->redirect('/salary-components');
                }
            }
        } else {
            if ($scopedDivisionId === null || $scopedDivisionId <= 0) {
                $this->abort(403, 'Scope divisi tidak valid.');
            }
            $targetDivisionId = $scopedDivisionId;
        }

        $validation = $this->validateInput($_POST, false);
        if (!empty($validation['errors'])) {
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/salary-components');
        }

        $data = $validation['data'];
        $data['division_id'] = $targetDivisionId;
        $data['user_id'] = $userId;

        $model = new SalaryComponentModel();
        $conflict = $model->hasCodeConflict($data['code'], $targetDivisionId, null);
        if ($conflict !== null) {
            $this->setFlash('error', $conflict);
            $this->redirect('/salary-components');
        }

        try {
            $newId = $model->create($data);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] SalaryComponent create error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $this->setFlash('error', 'Gagal menyimpan komponen gaji baru.');
            $this->redirect('/salary-components');
        }

        AuditHelper::log('SALARY_COMPONENT_CREATED', 'salary_component_types', $newId, null, $data, $userId, $targetDivisionId);
        $this->setFlash('success', 'Komponen gaji "' . $data['name'] . '" (' . $data['code'] . ') berhasil ditambahkan.');
        $this->redirect('/salary-components');
    }

    public function update(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $id = (int)($params['id'] ?? 0);
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $model = new SalaryComponentModel();
        $existing = $model->findById($id);
        if (!$existing) {
            $this->abort(404, 'Komponen gaji tidak ditemukan.');
        }

        if (!$model->canManage($existing, $role, $scopedDivisionId)) {
            AuditHelper::log('SALARY_COMPONENT_UNAUTHORIZED_EDIT', 'salary_component_types', $id, null, [
                'role' => $role,
                'component_division_id' => $existing['division_id'],
            ]);
            $this->abort(403, 'Anda tidak berwenang mengubah komponen Global atau milik divisi lain.');
        }

        $isSystem = !empty($existing['is_system']);
        $validation = $this->validateInput($_POST, $isSystem, $existing);
        if (!empty($validation['errors'])) {
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/salary-components');
        }

        $data = $validation['data'];
        $data['user_id'] = $userId;

        $targetDivId = $existing['division_id'] !== null ? (int)$existing['division_id'] : null;
        $conflict = $model->hasCodeConflict($data['code'], $targetDivId, $id);
        if ($conflict !== null) {
            $this->setFlash('error', $conflict);
            $this->redirect('/salary-components');
        }

        try {
            $model->update($id, $data);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] SalaryComponent update error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $this->setFlash('error', 'Gagal memperbarui komponen gaji.');
            $this->redirect('/salary-components');
        }

        AuditHelper::log('SALARY_COMPONENT_UPDATED', 'salary_component_types', $id, $existing, $data, $userId, $targetDivId);
        $this->setFlash('success', 'Komponen gaji "' . $data['name'] . '" berhasil diperbarui.');
        $this->redirect('/salary-components');
    }

    public function toggleStatus(array $params = []): void
    {
        $this->ensurePhase4Migrated();
        $id = (int)($params['id'] ?? 0);
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $model = new SalaryComponentModel();
        $existing = $model->findById($id);
        if (!$existing) {
            $this->abort(404, 'Komponen gaji tidak ditemukan.');
        }

        if (!$model->canManage($existing, $role, $scopedDivisionId)) {
            AuditHelper::log('SALARY_COMPONENT_UNAUTHORIZED_STATUS', 'salary_component_types', $id, null, [
                'role' => $role,
                'component_division_id' => $existing['division_id'],
            ]);
            $this->abort(403, 'Anda tidak berwenang mengubah status komponen ini.');
        }

        $targetActive = (int)($_POST['target_active'] ?? ($existing['is_active'] ? 0 : 1)) ? 1 : 0;

        if (!empty($existing['is_system']) && $targetActive === 0) {
            $this->setFlash('error', 'Komponen sistem inti (' . $existing['code'] . ') tidak dapat dinonaktifkan karena dibutuhkan oleh mesin penggajian.');
            $this->redirect('/salary-components');
        }

        $usedCount = $targetActive === 0 ? $model->isUsedByEmployeeComponents($id) : 0;
        $notes = SecurityHelper::sanitizeString($_POST['status_notes'] ?? '', 500);
        if ($notes === '') {
            $notes = null;
        }

        $model->setActiveStatus($id, $targetActive, $userId, $notes);

        $targetDivId = $existing['division_id'] !== null ? (int)$existing['division_id'] : null;
        AuditHelper::log('SALARY_COMPONENT_STATUS_CHANGED', 'salary_component_types', $id, [
            'is_active' => (int)$existing['is_active'],
        ], [
            'is_active' => $targetActive,
            'notes' => $notes,
            'active_employee_assignments' => $usedCount,
        ], $userId, $targetDivId);

        $label = $targetActive ? 'diaktifkan kembali' : 'dinonaktifkan';
        $extra = ($targetActive === 0 && $usedCount > 0) ? " (Catatan: masih terpasang pada {$usedCount} penetapan aktif karyawan)." : '.';
        $this->setFlash('success', 'Komponen "' . $existing['name'] . '" berhasil ' . $label . $extra);
        $this->redirect('/salary-components');
    }

    private function validateInput(array $post, bool $isSystem, array $existing = []): array
    {
        $errors = [];

        $code = $isSystem
            ? (string)($existing['code'] ?? '')
            : strtoupper(SecurityHelper::sanitizeString($post['code'] ?? '', 50));
        $name = SecurityHelper::sanitizeString($post['name'] ?? '', 100);
        $category = $isSystem
            ? (string)($existing['category'] ?? 'EARNING')
            : strtoupper(SecurityHelper::sanitizeString($post['category'] ?? '', 20));
        $group = strtoupper(SecurityHelper::sanitizeString($post['component_group'] ?? '', 30));
        $method = strtoupper(SecurityHelper::sanitizeString($post['calculation_method'] ?? 'FIXED', 30));
        $description = trim((string)($post['description'] ?? ''));
        $notes = trim((string)($post['notes'] ?? ''));
        $sortOrder = (int)($post['sort_order'] ?? 100);
        $isActive = $isSystem ? 1 : (isset($post['is_active']) ? 1 : 0);

        if (!$isSystem && !preg_match('/^[A-Z0-9_]{2,50}$/', $code)) {
            $errors[] = 'Kode komponen wajib 2–50 karakter huruf kapital, angka, atau garis bawah (_).';
        }
        if ($name === '') {
            $errors[] = 'Nama komponen wajib diisi.';
        }
        if (!in_array($category, ['EARNING', 'DEDUCTION'], true)) {
            $errors[] = 'Kategori harus EARNING atau DEDUCTION.';
        }

        if ($category === 'DEDUCTION') {
            $group = 'DEDUCTION';
        } elseif (!in_array($group, ['FIXED_EARNING', 'VARIABLE_EARNING'], true)) {
            $errors[] = 'Kelompok pendapatan harus FIXED_EARNING atau VARIABLE_EARNING.';
        }

        if (!in_array($method, self::ALLOWED_METHODS, true)) {
            $errors[] = 'Metode perhitungan komponen tidak valid.';
        }

        if ($isSystem && !empty($existing['component_group'])) {
            // Komponen sistem tetap menjaga konsistensi kategori
            $group = $category === 'DEDUCTION' ? 'DEDUCTION' : $group;
        }

        $isFixed = $group === 'FIXED_EARNING' ? 1 : 0;

        return [
            'errors' => $errors,
            'data' => [
                'code' => $code,
                'name' => $name,
                'category' => $category,
                'component_group' => $group,
                'is_fixed' => $isFixed,
                'calculation_method' => $method,
                'description' => $description !== '' ? $description : null,
                'is_active' => $isActive,
                'sort_order' => max(1, min(9999, $sortOrder)),
                'notes' => $notes !== '' ? $notes : null,
            ],
        ];
    }

    private function ensurePhase4Migrated(): void
    {
        if (!PolicyModel::hasPhase4Schema()) {
            $this->setFlash('error', 'Database Phase 4 belum dimigrasi. Silakan impor database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin terlebih dahulu.');
            $this->redirect('/dashboard');
        }
    }
}
