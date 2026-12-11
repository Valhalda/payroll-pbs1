<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use RuntimeException;
use Throwable;

final class BankAccountModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function listByEmployee(int $employeeId): array
    {
        $stmt = $this->db->prepare(
            'SELECT ba.*,
                    (SELECT COUNT(*) FROM payment_transactions pt WHERE pt.bank_account_id = ba.id) AS historical_usage_count
             FROM bank_accounts ba
             WHERE ba.employee_id = :employee_id
             ORDER BY ba.is_active DESC, ba.is_primary DESC, ba.id ASC'
        );
        $stmt->execute([':employee_id' => $employeeId]);
        return $stmt->fetchAll();
    }

    public function findByIdWithEmployee(int $accountId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT ba.*, e.division_id AS employee_division_id, e.full_name AS employee_name, e.nik AS employee_nik
             FROM bank_accounts ba
             INNER JOIN employees e ON e.id = ba.employee_id
             WHERE ba.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $accountId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function bankNumberExists(string $bankName, string $accountNumber, ?int $excludeId = null): bool
    {
        if ($excludeId !== null) {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM bank_accounts WHERE bank_name = :bank_name AND account_number = :account_number AND id <> :id LIMIT 1'
            );
            $stmt->execute([
                ':bank_name' => $bankName,
                ':account_number' => $accountNumber,
                ':id' => $excludeId,
            ]);
        } else {
            $stmt = $this->db->prepare(
                'SELECT 1 FROM bank_accounts WHERE bank_name = :bank_name AND account_number = :account_number LIMIT 1'
            );
            $stmt->execute([
                ':bank_name' => $bankName,
                ':account_number' => $accountNumber,
            ]);
        }

        return (bool)$stmt->fetchColumn();
    }

    public function create(int $employeeId, array $data): int
    {
        $isActive = !empty($data['is_active']) ? 1 : 0;
        $isPrimary = ($isActive === 1 && !empty($data['is_primary'])) ? 1 : 0;

        $this->db->beginTransaction();
        try {
            $lockStmt = $this->db->prepare('SELECT id FROM employees WHERE id = :emp_id FOR UPDATE');
            $lockStmt->execute([':emp_id' => $employeeId]);
            if (!$lockStmt->fetchColumn()) {
                throw new RuntimeException('Karyawan tidak ditemukan.');
            }

            // Jika karyawan belum punya rekening aktif utama & rekening baru aktif, otomatis jadi utama jika diminta
            if ($isPrimary === 1) {
                $resetStmt = $this->db->prepare('UPDATE bank_accounts SET is_primary = 0 WHERE employee_id = :emp_id');
                $resetStmt->execute([':emp_id' => $employeeId]);
            }

            $insertStmt = $this->db->prepare(
                'INSERT INTO bank_accounts (employee_id, bank_name, account_holder_name, account_number, is_primary, is_active)
                 VALUES (:employee_id, :bank_name, :account_holder_name, :account_number, :is_primary, :is_active)'
            );
            $insertStmt->execute([
                ':employee_id' => $employeeId,
                ':bank_name' => $data['bank_name'],
                ':account_holder_name' => $data['account_holder_name'],
                ':account_number' => $data['account_number'],
                ':is_primary' => $isPrimary,
                ':is_active' => $isActive,
            ]);

            $newId = (int)$this->db->lastInsertId();
            $this->db->commit();
            return $newId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function update(int $accountId, int $employeeId, array $data): void
    {
        $isActive = !empty($data['is_active']) ? 1 : 0;
        $isPrimary = ($isActive === 1 && !empty($data['is_primary'])) ? 1 : 0;

        $this->db->beginTransaction();
        try {
            $lockStmt = $this->db->prepare('SELECT id FROM employees WHERE id = :emp_id FOR UPDATE');
            $lockStmt->execute([':emp_id' => $employeeId]);

            if ($isPrimary === 1) {
                $resetStmt = $this->db->prepare('UPDATE bank_accounts SET is_primary = 0 WHERE employee_id = :emp_id AND id <> :id');
                $resetStmt->execute([':emp_id' => $employeeId, ':id' => $accountId]);
            }

            $updStmt = $this->db->prepare(
                'UPDATE bank_accounts
                 SET bank_name = :bank_name,
                     account_holder_name = :account_holder_name,
                     account_number = :account_number,
                     is_primary = :is_primary,
                     is_active = :is_active
                 WHERE id = :id AND employee_id = :employee_id'
            );
            $updStmt->execute([
                ':bank_name' => $data['bank_name'],
                ':account_holder_name' => $data['account_holder_name'],
                ':account_number' => $data['account_number'],
                ':is_primary' => $isPrimary,
                ':is_active' => $isActive,
                ':id' => $accountId,
                ':employee_id' => $employeeId,
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function setPrimary(int $accountId, int $employeeId): void
    {
        $this->db->beginTransaction();
        try {
            $lockStmt = $this->db->prepare('SELECT id FROM employees WHERE id = :emp_id FOR UPDATE');
            $lockStmt->execute([':emp_id' => $employeeId]);

            $checkStmt = $this->db->prepare('SELECT is_active FROM bank_accounts WHERE id = :id AND employee_id = :emp_id FOR UPDATE');
            $checkStmt->execute([':id' => $accountId, ':emp_id' => $employeeId]);
            $isActive = $checkStmt->fetchColumn();
            if ($isActive === false || (int)$isActive !== 1) {
                throw new RuntimeException('Hanya rekening aktif yang dapat dijadikan rekening utama.');
            }

            $resetStmt = $this->db->prepare('UPDATE bank_accounts SET is_primary = 0 WHERE employee_id = :emp_id');
            $resetStmt->execute([':emp_id' => $employeeId]);

            $setStmt = $this->db->prepare('UPDATE bank_accounts SET is_primary = 1 WHERE id = :id AND employee_id = :emp_id');
            $setStmt->execute([':id' => $accountId, ':emp_id' => $employeeId]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function deactivate(int $accountId, int $employeeId): void
    {
        $stmt = $this->db->prepare(
            'UPDATE bank_accounts
             SET is_active = 0, is_primary = 0
             WHERE id = :id AND employee_id = :employee_id'
        );
        $stmt->execute([
            ':id' => $accountId,
            ':employee_id' => $employeeId,
        ]);
    }
}
