<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Helpers\UploadHelper;
use App\Models\BankAccountModel;
use App\Models\DivisionModel;
use App\Models\EmployeeModel;
use App\Models\EmployeeSalaryComponentModel;
use App\Models\PolicyModel;
use Throwable;

final class EmployeeController extends Controller
{
    private const PTKP_OPTIONS = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public function index(array $params = []): void
    {
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $filters = [
            'division_id' => $scopedDivisionId === null ? (int)($_GET['filter_division_id'] ?? 0) : $scopedDivisionId,
            'department' => SecurityHelper::sanitizeString($_GET['department'] ?? '', 100),
            'position' => SecurityHelper::sanitizeString($_GET['position'] ?? '', 100),
            'employment_status' => SecurityHelper::sanitizeString($_GET['status'] ?? 'ACTIVE', 20),
        ];

        if (!in_array($filters['employment_status'], ['ACTIVE', 'INACTIVE', 'RESIGNED', 'ALL'], true)) {
            $filters['employment_status'] = 'ACTIVE';
        }

        $employeeModel = new EmployeeModel();
        $divisionModel = new DivisionModel();

        $employees = $employeeModel->listWithFilters($scopedDivisionId, $filters);
        $filterOptions = $employeeModel->getFilterOptions($scopedDivisionId);
        $divisions = $scopedDivisionId === null ? $divisionModel->getAllActive() : [];

        $this->render('employees/index', [
            'pageTitle' => 'Manajemen Data Karyawan',
            'activeMenu' => 'employees',
            'employees' => $employees,
            'divisions' => $divisions,
            'filterOptions' => $filterOptions,
            'filters' => $filters,
            'scopedDivisionId' => $scopedDivisionId,
            'useDataTables' => true,
        ]);
    }

    public function create(array $params = []): void
    {
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $divisionModel = new DivisionModel();
        $divisions = $divisionModel->getAllActive();
        $oldInput = $_SESSION['_old_input'] ?? [];
        unset($_SESSION['_old_input']);

        $this->render('employees/form', [
            'pageTitle' => 'Tambah Karyawan Baru',
            'activeMenu' => 'employees',
            'mode' => 'create',
            'employee' => null,
            'oldInput' => $oldInput,
            'divisions' => $divisions,
            'scopedDivisionId' => $scopedDivisionId,
            'ptkpOptions' => self::PTKP_OPTIONS,
        ]);
    }

    public function store(array $params = []): void
    {
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $validation = $this->validateEmployeeInput($_POST, $scopedDivisionId, null, true);
        if (!empty($validation['errors'])) {
            $_SESSION['_old_input'] = $_POST;
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/employees/create');
        }

        $data = $validation['data'];

        // Upload foto opsional (finfo MIME, maks 2 MB, nama acak)
        if (isset($_FILES['photo'])) {
            $upload = UploadHelper::uploadEmployeePhoto($_FILES['photo']);
            if ($upload['error'] !== null) {
                $_SESSION['_old_input'] = $_POST;
                $this->setFlash('error', $upload['error']);
                $this->redirect('/employees/create');
            }
            $data['photo_path'] = $upload['filename'];
        } else {
            $data['photo_path'] = null;
        }

        $employeeModel = new EmployeeModel();
        try {
            $newId = $employeeModel->create($data);
        } catch (Throwable $e) {
            if (!empty($data['photo_path'])) {
                UploadHelper::deleteEmployeePhotoIfExists($data['photo_path']);
            }
            error_log('[' . date('Y-m-d H:i:s') . '] Employee create error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $_SESSION['_old_input'] = $_POST;
            $this->setFlash('error', 'Gagal menyimpan data karyawan. Pastikan NIK dan Email tidak duplikat.');
            $this->redirect('/employees/create');
        }

        AuditHelper::log('EMPLOYEE_CREATED', 'employees', $newId, null, $data, null, (int)$data['division_id']);

        $this->setFlash('success', 'Data karyawan "' . $data['full_name'] . '" berhasil ditambahkan.');
        $this->redirect('/employees/' . $newId);
    }

    public function show(array $params = []): void
    {
        $employeeId = (int)($params['id'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);

        $bankModel = new BankAccountModel();
        $employeeModel = new EmployeeModel();
        $empSalaryModel = new EmployeeSalaryComponentModel();

        $bankAccounts = $bankModel->listByEmployee($employeeId);
        $salaryComponents = PolicyModel::hasPhase4Schema()
            ? $empSalaryModel->getActiveComponentsForEmployee($employeeId, date('Y-m-d'))
            : [];
        $auditHistory = $employeeModel->getAuditHistoryForEmployee($employeeId, 35);

        $this->render('employees/show', [
            'pageTitle' => 'Detail Karyawan — ' . $employee['full_name'],
            'activeMenu' => 'employees',
            'employee' => $employee,
            'bankAccounts' => $bankAccounts,
            'salaryComponents' => $salaryComponents,
            'auditHistory' => $auditHistory,
        ]);
    }

    public function edit(array $params = []): void
    {
        $employeeId = (int)($params['id'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);

        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $divisionModel = new DivisionModel();
        $divisions = $divisionModel->getAllActive();
        $oldInput = $_SESSION['_old_input'] ?? [];
        unset($_SESSION['_old_input']);

        $this->render('employees/form', [
            'pageTitle' => 'Edit Karyawan — ' . $employee['full_name'],
            'activeMenu' => 'employees',
            'mode' => 'edit',
            'employee' => $employee,
            'oldInput' => $oldInput,
            'divisions' => $divisions,
            'scopedDivisionId' => $scopedDivisionId,
            'ptkpOptions' => self::PTKP_OPTIONS,
        ]);
    }

    public function update(array $params = []): void
    {
        $employeeId = (int)($params['id'] ?? 0);
        $existing = $this->resolveAuthorizedEmployee($employeeId);

        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $validation = $this->validateEmployeeInput($_POST, $scopedDivisionId, $existing, false);
        if (!empty($validation['errors'])) {
            $_SESSION['_old_input'] = $_POST;
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/employees/' . $employeeId . '/edit');
        }

        $data = $validation['data'];
        $data['photo_path'] = $existing['photo_path'];

        $removePhoto = !empty($_POST['remove_photo']);
        if ($removePhoto && !empty($existing['photo_path'])) {
            $data['photo_path'] = null;
        }

        $newUploadedPhoto = null;
        if (isset($_FILES['photo']) && (int)($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = UploadHelper::uploadEmployeePhoto($_FILES['photo']);
            if ($upload['error'] !== null) {
                $_SESSION['_old_input'] = $_POST;
                $this->setFlash('error', $upload['error']);
                $this->redirect('/employees/' . $employeeId . '/edit');
            }
            $newUploadedPhoto = $upload['filename'];
            $data['photo_path'] = $newUploadedPhoto;
        }

        $employeeModel = new EmployeeModel();
        try {
            $employeeModel->update($employeeId, $data);
        } catch (Throwable $e) {
            if ($newUploadedPhoto !== null) {
                UploadHelper::deleteEmployeePhotoIfExists($newUploadedPhoto);
            }
            error_log('[' . date('Y-m-d H:i:s') . '] Employee update error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $_SESSION['_old_input'] = $_POST;
            $this->setFlash('error', 'Gagal memperbarui data karyawan.');
            $this->redirect('/employees/' . $employeeId . '/edit');
        }

        if (($newUploadedPhoto !== null || $removePhoto) && !empty($existing['photo_path'])) {
            UploadHelper::deleteEmployeePhotoIfExists($existing['photo_path']);
        }

        AuditHelper::log('EMPLOYEE_UPDATED', 'employees', $employeeId, $existing, $data, null, (int)$data['division_id']);

        $this->setFlash('success', 'Data karyawan "' . $data['full_name'] . '" berhasil diperbarui.');
        $this->redirect('/employees/' . $employeeId);
    }

    public function archive(array $params = []): void
    {
        $employeeId = (int)($params['id'] ?? 0);
        $existing = $this->resolveAuthorizedEmployee($employeeId);

        $targetStatus = SecurityHelper::sanitizeString($_POST['archive_status'] ?? 'INACTIVE', 20);
        if (!in_array($targetStatus, ['INACTIVE', 'RESIGNED'], true)) {
            $targetStatus = 'INACTIVE';
        }

        if ($existing['employment_status'] === $targetStatus) {
            $this->setFlash('warning', 'Karyawan sudah berstatus arsip (' . $targetStatus . ').');
            $this->redirect('/employees/' . $employeeId);
        }

        $actorId = (int)$_SESSION['auth_user']['id'];
        $employeeModel = new EmployeeModel();
        $employeeModel->archive($employeeId, $actorId, $targetStatus);

        AuditHelper::log(
            'EMPLOYEE_ARCHIVED',
            'employees',
            $employeeId,
            [
                'employment_status' => $existing['employment_status'],
                'archived_at' => $existing['archived_at'],
                'archived_by' => $existing['archived_by'],
            ],
            [
                'employment_status' => $targetStatus,
                'archived_by' => $actorId,
            ],
            null,
            (int)$existing['division_id']
        );

        $this->setFlash('success', 'Karyawan "' . $existing['full_name'] . '" berhasil diarsipkan (data historis tetap dipertahankan).');
        $this->redirect('/employees');
    }

    public function photo(array $params = []): void
    {
        $employeeId = (int)($params['id'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);

        $resolved = UploadHelper::resolveSafePhotoPath($employee['photo_path'] ?? null);
        if ($resolved === null) {
            http_response_code(404);
            exit('Foto tidak tersedia.');
        }

        header('Content-Type: ' . $resolved['mime']);
        header('Content-Length: ' . filesize($resolved['path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=3600');
        readfile($resolved['path']);
        exit;
    }

    private function resolveAuthorizedEmployee(int $employeeId): array
    {
        if ($employeeId <= 0) {
            $this->abort(404, 'ID karyawan tidak valid.');
        }

        $employeeModel = new EmployeeModel();
        $employee = $employeeModel->findById($employeeId);

        if (!$employee) {
            $this->abort(404, 'Data karyawan tidak ditemukan.');
        }

        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        if ($scopedDivisionId !== null && (int)$employee['division_id'] !== (int)$scopedDivisionId) {
            AuditHelper::log(
                'CROSS_DIVISION_ACCESS_DENIED',
                'employees',
                $employeeId,
                null,
                [
                    'target_employee_division_id' => (int)$employee['division_id'],
                    'allowed_division_id' => (int)$scopedDivisionId,
                    'uri' => $_SERVER['REQUEST_URI'] ?? '',
                ]
            );
            $this->abort(403, 'Akses ditolak. Anda tidak memiliki kewenangan mengakses data karyawan divisi lain.');
        }

        return $employee;
    }

    /**
     * @return array{data: array<string, mixed>, errors: array<int, string>}
     */
    private function validateEmployeeInput(array $post, ?int $scopedDivisionId, ?array $existing, bool $isCreate): array
    {
        $errors = [];
        $employeeModel = new EmployeeModel();
        $divisionModel = new DivisionModel();

        // Penentuan divisi ketat di backend
        if ($scopedDivisionId !== null) {
            $divisionId = $scopedDivisionId;
        } else {
            $divisionId = (int)($post['division_id'] ?? ($existing['division_id'] ?? 0));
            $validDivisions = array_map(static fn(array $d): int => (int)$d['id'], $divisionModel->getAllActive());
            if (!in_array($divisionId, $validDivisions, true)) {
                $errors[] = 'Divisi karyawan tidak valid.';
            }
        }

        $nik = SecurityHelper::sanitizeString($post['nik'] ?? '', 40);
        if ($nik === '' || !preg_match('/^[A-Za-z0-9.\-_]{3,40}$/', $nik)) {
            $errors[] = 'NIK wajib diisi (3–40 karakter alfanumerik, titik, atau strip).';
        } elseif ($employeeModel->nikExists($nik, $existing ? (int)$existing['id'] : null)) {
            $errors[] = 'NIK "' . $nik . '" sudah terdaftar pada karyawan lain.';
        }

        $fullName = SecurityHelper::sanitizeString($post['full_name'] ?? '', 120);
        if ($fullName === '') {
            $errors[] = 'Nama lengkap wajib diisi.';
        }

        $department = SecurityHelper::sanitizeString($post['department'] ?? '', 100);
        if ($department === '') {
            $errors[] = 'Departemen wajib diisi.';
        }

        $position = SecurityHelper::sanitizeString($post['position'] ?? '', 100);
        if ($position === '') {
            $errors[] = 'Jabatan wajib diisi.';
        }

        $joinDate = SecurityHelper::sanitizeString($post['join_date'] ?? '', 10);
        if (!$this->isValidDate($joinDate)) {
            $errors[] = 'Tanggal masuk wajib diisi dengan format tanggal yang valid (YYYY-MM-DD).';
        }

        // Aturan contract_type (PKWT / PKWTT): wajib untuk karyawan baru; data lama boleh NULL bila belum dikonfirmasi
        $contractTypeRaw = SecurityHelper::sanitizeString($post['contract_type'] ?? '', 10);
        $contractType = $contractTypeRaw !== '' ? $contractTypeRaw : null;

        if ($isCreate && $contractType === null) {
            $errors[] = 'Status kepegawaian (PKWT atau PKWTT) wajib dipilih untuk karyawan baru.';
        } elseif ($contractType !== null && !in_array($contractType, ['PKWT', 'PKWTT'], true)) {
            $errors[] = 'Status kepegawaian harus PKWT atau PKWTT.';
        } elseif (!$isCreate && $contractType === null && $existing !== null && $existing['contract_type'] !== null) {
            $errors[] = 'Status kepegawaian tidak boleh dikosongkan.';
        }

        $contractEndDateRaw = SecurityHelper::sanitizeString($post['contract_end_date'] ?? '', 10);
        $contractEndDate = $contractEndDateRaw !== '' ? $contractEndDateRaw : null;

        if ($contractType === 'PKWT') {
            if ($contractEndDate === null || !$this->isValidDate($contractEndDate)) {
                $errors[] = 'Tanggal berakhir kontrak wajib diisi untuk karyawan PKWT.';
            } elseif ($this->isValidDate($joinDate) && $contractEndDate < $joinDate) {
                $errors[] = 'Tanggal berakhir kontrak tidak boleh lebih awal dari tanggal masuk.';
            }
        } elseif ($contractType === 'PKWTT') {
            // PKWTT tidak terikat tanggal akhir kontrak
            $contractEndDate = null;
        } elseif ($contractEndDate !== null && !$this->isValidDate($contractEndDate)) {
            $errors[] = 'Format tanggal berakhir kontrak tidak valid.';
        }

        $employmentStatus = SecurityHelper::sanitizeString($post['employment_status'] ?? ($existing['employment_status'] ?? 'ACTIVE'), 20);
        if (!in_array($employmentStatus, ['ACTIVE', 'INACTIVE', 'RESIGNED'], true)) {
            $errors[] = 'Status karyawan tidak valid.';
        }

        $birthPlace = SecurityHelper::sanitizeString($post['birth_place'] ?? '', 100);
        $birthPlace = $birthPlace !== '' ? $birthPlace : null;

        $birthDateRaw = SecurityHelper::sanitizeString($post['birth_date'] ?? '', 10);
        $birthDate = $birthDateRaw !== '' ? $birthDateRaw : null;
        if ($birthDate !== null && (!$this->isValidDate($birthDate) || $birthDate >= date('Y-m-d'))) {
            $errors[] = 'Tanggal lahir tidak valid.';
        }

        $genderRaw = SecurityHelper::sanitizeString($post['gender'] ?? '', 5);
        $gender = $genderRaw !== '' ? $genderRaw : null;
        if ($gender !== null && !in_array($gender, ['L', 'P'], true)) {
            $errors[] = 'Jenis kelamin harus L atau P.';
        }

        $phoneRaw = SecurityHelper::sanitizeString($post['phone'] ?? '', 30);
        $phone = $phoneRaw !== '' ? $phoneRaw : null;
        if ($phone !== null && !preg_match('/^[0-9+\-\s()]{6,30}$/', $phone)) {
            $errors[] = 'Format nomor telepon tidak valid (6–30 karakter angka/+/spasi/strip).';
        }

        $emailRaw = SecurityHelper::sanitizeString($post['email'] ?? '', 120);
        $email = $emailRaw !== '' ? strtolower($emailRaw) : null;
        if ($email !== null) {
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Format email karyawan tidak valid.';
            } elseif ($employeeModel->emailExists($email, $existing ? (int)$existing['id'] : null)) {
                $errors[] = 'Email "' . $email . '" sudah digunakan oleh karyawan lain.';
            }
        }

        $npwpRaw = SecurityHelper::sanitizeString($post['npwp'] ?? '', 30);
        $npwp = $npwpRaw !== '' ? $npwpRaw : null;
        if ($npwp !== null && !preg_match('/^[0-9.\-\s]{15,30}$/', $npwp)) {
            $errors[] = 'Format NPWP tidak valid (gunakan 15–16 digit atau format titik/strip).';
        }

        // PTKP opsional (NULL sampai dikonfirmasi, tidak otomatis TK/0)
        $ptkpRaw = SecurityHelper::sanitizeString($post['ptkp_status'] ?? '', 10);
        $ptkpStatus = $ptkpRaw !== '' ? $ptkpRaw : null;
        if ($ptkpStatus !== null && !in_array($ptkpStatus, self::PTKP_OPTIONS, true)) {
            $errors[] = 'Status PTKP tidak valid.';
        }

        $addressRaw = trim((string)($post['address'] ?? ''));
        $address = $addressRaw !== '' ? $addressRaw : null;

        return [
            'errors' => $errors,
            'data' => [
                'division_id' => $divisionId,
                'department' => $department,
                'nik' => $nik,
                'full_name' => $fullName,
                'birth_place' => $birthPlace,
                'birth_date' => $birthDate,
                'gender' => $gender,
                'position' => $position,
                'contract_type' => $contractType,
                'join_date' => $joinDate,
                'contract_end_date' => $contractEndDate,
                'employment_status' => $employmentStatus,
                'phone' => $phone,
                'email' => $email,
                'npwp' => $npwp,
                'ptkp_status' => $ptkpStatus,
                'address' => $address,
            ],
        ];
    }

    private function isValidDate(string $date): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            return false;
        }
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        return checkdate($m, $d, $y);
    }
}
