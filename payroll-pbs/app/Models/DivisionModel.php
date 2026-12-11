<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;

final class DivisionModel
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getAllActive(): array
    {
        $stmt = $this->db->query('SELECT id, code, name, description, is_active FROM divisions WHERE is_active = 1 ORDER BY id ASC');
        return $stmt->fetchAll();
    }

    public function findByCode(string $code): ?array
    {
        $stmt = $this->db->prepare('SELECT id, code, name, description, is_active FROM divisions WHERE code = :code LIMIT 1');
        $stmt->execute([':code' => strtoupper($code)]);
        $row = $stmt->fetch();
        return $row ?: null;
    }
}
