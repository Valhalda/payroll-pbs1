<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\BankAccountModel;
use App\Models\EmployeeModel;
use Throwable;

final class BankAccountController extends Controller
{
    public function store(array $params = []): void
    {
        $employeeId = (int)($params['employeeId'] ?? 0);
        $employee = $this->resolveAuthorizedEmployee($employeeId);

        $validation = $this->validateBankInput($_POST, null);
        if (!empty($validation['errors'])) {
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/employees/' . $employeeId);
        }

        $data = $validation['data'];
        $bankModel = new BankAccountModel();

        try {
            $newAccountId = $bankModel->create($employeeId, $data);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] Bank account store error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $this->setFlash('error', 'Gagal menambahkan rekening bank. Pastikan nomor rekening pada bank tersebut belum terdaftar.');
            $this->redirect('/employees/' . $employeeId);
        }

        AuditHelper::log(
            'BANK_ACCOUNT_CREATED',
            'bank_accounts',
            $newAccountId,
            null,
            array_merge($data, ['employee_id' => $employeeId]),
            null,
            (int)$employee['division_id']
        );

        $this->setFlash('success', 'Rekening bank berhasil ditambahkan.');
        $this->redirect('/employees/' . $employeeId);
    }

    public function update(array $params = []): void
    {
        $accountId = (int)($params['id'] ?? 0);
        $existing = $this->resolveAuthorizedBankAccount($accountId);
        $employeeId = (int)$existing['employee_id'];

        $validation = $this->validateBankInput($_POST, $accountId);
        if (!empty($validation['errors'])) {
            $this->setFlash('error', implode(' ', $validation['errors']));
            $this->redirect('/employees/' . $employeeId);
        }

        $data = $validation['data'];
        $bankModel = new BankAccountModel();

        try {
            $bankModel->update($accountId, $employeeId, $data);
        } catch (Throwable $e) {
            error_log('[' . date('Y-m-d H:i:s') . '] Bank account update error: ' . $e->getMessage() . PHP_EOL, 3, BASE_PATH . '/storage/logs/app.log');
            $this->setFlash('error', 'Gagal memperbarui rekening bank.');
            $this->redirect('/employees/' . $employeeId);
        }

        AuditHelper::log(
            'BANK_ACCOUNT_UPDATED',
            'bank_accounts',
            $accountId,
            $existing,
            $data,
            null,
            (int)$existing['employee_division_id']
        );

        $this->setFlash('success', 'Rekening bank berhasil diperbarui.');
        $this->redirect('/employees/' . $employeeId);
    }

    public function setPrimary(array $params = []): void
    {
        $accountId = (int)($params['id'] ?? 0);
        $existing = $this->resolveAuthorizedBankAccount($accountId);
        $employeeId = (int)$existing['employee_id'];

        $bankModel = new BankAccountModel();
        try {
            $bankModel->setPrimary($accountId, $employeeId);
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
            $this->redirect('/employees/' . $employeeId);
        }

        AuditHelper::log(
            'BANK_ACCOUNT_SET_PRIMARY',
            'bank_accounts',
            $accountId,
            ['is_primary' => (int)$existing['is_primary']],
            ['is_primary' => 1, 'employee_id' => $employeeId],
            null,
            (int)$existing['employee_division_id']
        );

        $this->setFlash('success', 'Rekening utama berhasil diperbarui.');
        $this->redirect('/employees/' . $employeeId);
    }

    public function deactivate(array $params = []): void
    {
        $accountId = (int)($params['id'] ?? 0);
        $existing = $this->resolveAuthorizedBankAccount($accountId);
        $employeeId = (int)$existing['employee_id'];

        $bankModel = new BankAccountModel();
        $bankModel->deactivate($accountId, $employeeId);

        AuditHelper::log(
            'BANK_ACCOUNT_DEACTIVATED',
            'bank_accounts',
            $accountId,
            ['is_active' => (int)$existing['is_active'], 'is_primary' => (int)$existing['is_primary']],
            ['is_active' => 0, 'is_primary' => 0, 'employee_id' => $employeeId],
            null,
            (int)$existing['employee_division_id']
        );

        $this->setFlash('success', 'Rekening bank berhasil dinonaktifkan (data historis tetap dipertahankan).');
        $this->redirect('/employees/' . $employeeId);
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
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'employees', $employeeId, null, [
                'target_employee_division_id' => (int)$employee['division_id'],
                'allowed_division_id' => (int)$scopedDivisionId,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            $this->abort(403, 'Akses ditolak. Rekening karyawan divisi lain tidak dapat diakses.');
        }

        return $employee;
    }

    private function resolveAuthorizedBankAccount(int $accountId): array
    {
        if ($accountId <= 0) {
            $this->abort(404, 'ID rekening bank tidak valid.');
        }

        $bankModel = new BankAccountModel();
        $account = $bankModel->findByIdWithEmployee($accountId);
        if (!$account) {
            $this->abort(404, 'Data rekening bank tidak ditemukan.');
        }

        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        if ($scopedDivisionId !== null && (int)$account['employee_division_id'] !== (int)$scopedDivisionId) {
            AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'bank_accounts', $accountId, null, [
                'target_division_id' => (int)$account['employee_division_id'],
                'allowed_division_id' => (int)$scopedDivisionId,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            $this->abort(403, 'Akses ditolak. Rekening bank milik karyawan divisi lain.');
        }

        return $account;
    }

    /**
     * @return array{data: array<string, mixed>, errors: array<int, string>}
     */
    private function validateBankInput(array $post, ?int $excludeAccountId): array
    {
        $errors = [];
        $bankName = strtoupper(SecurityHelper::sanitizeString($post['bank_name'] ?? '', 80));
        $holderName = SecurityHelper::sanitizeString($post['account_holder_name'] ?? '', 120);
        $rawNumber = SecurityHelper::sanitizeString($post['account_number'] ?? '', 60);
        $normalizedNumber = preg_replace('/[\s\-]+/', '', $rawNumber) ?? '';

        if ($bankName === '') {
            $errors[] = 'Nama bank wajib diisi.';
        }

        if ($holderName === '') {
            $errors[] = 'Nama pemilik rekening wajib diisi.';
        }

        if ($normalizedNumber === '' || !preg_match('/^[0-9]{5,30}$/', $normalizedNumber)) {
            $errors[] = 'Nomor rekening wajib diisi dan harus berupa 5–30 digit angka.';
        } else {
            $bankModel = new BankAccountModel();
            if ($bankModel->bankNumberExists($bankName, $normalizedNumber, $excludeAccountId)) {
                $errors[] = 'Nomor rekening ' . $normalizedNumber . ' pada bank ' . $bankName . ' sudah terdaftar.';
            }
        }

        $isActive = isset($post['is_active']) ? (int)!empty($post['is_active']) : 1;
        $isPrimary = ($isActive === 1 && !empty($post['is_primary'])) ? 1 : 0;

        return [
            'errors' => $errors,
            'data' => [
                'bank_name' => $bankName,
                'account_holder_name' => $holderName,
                'account_number' => $normalizedNumber,
                'is_primary' => $isPrimary,
                'is_active' => $isActive,
            ],
        ];
    }
}
