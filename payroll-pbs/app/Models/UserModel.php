<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class UserModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.division_id, u.username, u.email, u.password_hash, u.full_name, u.role, u.is_active, u.last_login_at,
                    d.code AS division_code, d.name AS division_name
             FROM users u
             LEFT JOIN divisions d ON d.id = u.division_id
             WHERE u.username = :username
             LIMIT 1'
        );
        $stmt->execute([':username' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT u.id, u.division_id, u.username, u.email, u.password_hash, u.full_name, u.role, u.is_active, u.last_login_at,
                    d.code AS division_code, d.name AS division_name
             FROM users u
             LEFT JOIN divisions d ON d.id = u.division_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function updateLastLogin(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    public function updatePasswordHash(int $id, string $newHash): void
    {
        $stmt = $this->db->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $stmt->execute([
            ':hash' => $newHash,
            ':id' => $id,
        ]);
    }

    public function updateProfile(int $id, string $fullName, string $email): void
    {
        $stmt = $this->db->prepare('UPDATE users SET full_name = :full_name, email = :email WHERE id = :id');
        $stmt->execute([
            ':full_name' => $fullName,
            ':email' => $email,
            ':id' => $id,
        ]);
    }

    public function emailExistsForOther(string $email, int $excludeUserId): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM users WHERE email = :email AND id <> :id LIMIT 1');
        $stmt->execute([
            ':email' => $email,
            ':id' => $excludeUserId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function listAllForDirektur(): array
    {
        $stmt = $this->db->query(
            'SELECT u.id, u.username, u.email, u.full_name, u.role, u.is_active, u.last_login_at,
                    d.code AS division_code, d.name AS division_name
             FROM users u
             LEFT JOIN divisions d ON d.id = u.division_id
             ORDER BY u.id ASC'
        );
        return $stmt->fetchAll();
    }
}
