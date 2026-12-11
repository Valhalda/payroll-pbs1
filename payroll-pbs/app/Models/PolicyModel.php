<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use PDO;
use Throwable;

final class PolicyModel
{
    private PDO $db;
    private static ?bool $phase4SchemaCache = null;
    private static ?bool $phase5SchemaCache = null;
    private static ?bool $phase6SchemaCache = null;
    private static ?bool $phase7SchemaCache = null;

    /** @var array<string, string> Index Phase 7 untuk performa laporan (index_name => table_name) */
    public const PHASE7_REPORTING_INDEXES = [
        'idx_periods_ym_div' => 'payroll_periods',
        'idx_batches_div_status_pay' => 'payroll_batches',
        'idx_payrolls_emp_curr_period' => 'payrolls',
        'idx_payrolls_batch_curr_pay' => 'payrolls',
        'idx_payroll_items_code_cat' => 'payroll_items',
        'idx_payment_type_stat_date' => 'payment_transactions',
        'idx_payment_div_date_stat' => 'payment_transactions',
        'idx_loan_ledger_type_created' => 'loan_ledger',
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /**
     * Mengecek apakah skema database Phase 4 sudah dimigrasi (kolom & tabel baru tersedia).
     * Mencegah HTTP 500 pada Dashboard atau modul Phase 2-3 bila user belum sempat mengimpor SQL migrasi Phase 4.
     */
    public static function hasPhase4Schema(): bool
    {
        if (self::$phase4SchemaCache !== null) {
            return self::$phase4SchemaCache;
        }

        try {
            $db = Database::getConnection();
            $stmtCols = $db->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND (
                     (TABLE_NAME = 'payroll_policies' AND COLUMN_NAME IN ('pph21_validated_by', 'late_work_minutes_monthly', 'updated_by'))
                     OR (TABLE_NAME = 'salary_component_types' AND COLUMN_NAME IN ('is_active', 'component_group', 'scope_key'))
                   )"
            );
            $colCount = (int)$stmtCols->fetchColumn();

            $stmtTables = $db->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('payroll_policy_histories', 'employee_salary_component_histories')"
            );
            $tableCount = (int)$stmtTables->fetchColumn();

            self::$phase4SchemaCache = ($colCount >= 6 && $tableCount >= 2);
        } catch (Throwable) {
            self::$phase4SchemaCache = false;
        }

        return self::$phase4SchemaCache;
    }

    /**
     * Mengecek apakah skema database Phase 5 sudah dimigrasi.
     */
    public static function hasPhase5Schema(): bool
    {
        if (self::$phase5SchemaCache !== null) {
            return self::$phase5SchemaCache;
        }

        try {
            $db = Database::getConnection();
            $stmtTables = $db->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('attendance_records', 'operational_change_histories')"
            );
            $tableCount = (int)$stmtTables->fetchColumn();

            $stmtCols = $db->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND (
                     (TABLE_NAME = 'payroll_periods' AND COLUMN_NAME IN ('cutoff_date', 'closed_by', 'closed_at'))
                     OR (TABLE_NAME = 'loans' AND COLUMN_NAME IN ('approval_status', 'disbursement_status'))
                     OR (TABLE_NAME = 'overtime_records' AND COLUMN_NAME IN ('start_at', 'end_at'))
                     OR (TABLE_NAME = 'spd_transactions' AND COLUMN_NAME IN ('receipt_path', 'actual_amount'))
                   )"
            );
            $colCount = (int)$stmtCols->fetchColumn();

            self::$phase5SchemaCache = ($tableCount >= 2 && $colCount >= 9);
        } catch (Throwable) {
            self::$phase5SchemaCache = false;
        }

        return self::$phase5SchemaCache;
    }

    /**
     * Mengecek apakah skema database Phase 6 sudah dimigrasi.
     */
    public static function hasPhase6Schema(): bool
    {
        if (self::$phase6SchemaCache !== null) {
            return self::$phase6SchemaCache;
        }

        try {
            $db = Database::getConnection();
            $stmtTables = $db->query(
                "SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND TABLE_NAME IN ('loan_installment_reservations', 'payroll_snapshots')"
            );
            $tableCount = (int)$stmtTables->fetchColumn();

            $stmtCols = $db->query(
                "SELECT COUNT(*) FROM information_schema.COLUMNS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND (
                     (TABLE_NAME = 'payroll_batches' AND COLUMN_NAME IN ('batch_code', 'payment_status', 'total_employer_bpjs'))
                     OR (TABLE_NAME = 'payrolls' AND COLUMN_NAME IN ('prorate_ratio', 'payment_status', 'calculation_meta', 'snapshot_hash'))
                     OR (TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'locked_by_batch_id')
                     OR (TABLE_NAME = 'late_records' AND COLUMN_NAME = 'locked_by_batch_id')
                     OR (TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'locked_by_batch_id')
                   )"
            );
            $colCount = (int)$stmtCols->fetchColumn();

            self::$phase6SchemaCache = ($tableCount >= 2 && $colCount >= 10);
        } catch (Throwable) {
            self::$phase6SchemaCache = false;
        }

        return self::$phase6SchemaCache;
    }

    /**
     * Mengecek apakah 8 indeks komposit optimasi laporan Phase 7 sudah terpasang.
     * Bersifat NON-BLOCKING: laporan dan dashboard tetap berjalan normal meski indeks belum dimigrasi.
     */
    public static function hasPhase7Schema(): bool
    {
        if (self::$phase7SchemaCache !== null) {
            return self::$phase7SchemaCache;
        }

        $status = self::getPhase7IndexStatus();
        self::$phase7SchemaCache = (bool)$status['ready'];
        return self::$phase7SchemaCache;
    }

    /**
     * Mengembalikan detail status 8 indeks komposit Phase 7 untuk diagnostik / banner non-blocking.
     *
     * @return array{ready: bool, found_count: int, expected_count: int, missing: array<int, string>, present: array<int, string>}
     */
    public static function getPhase7IndexStatus(): array
    {
        $expectedCount = count(self::PHASE7_REPORTING_INDEXES);
        try {
            $db = Database::getConnection();
            $stmt = $db->query(
                "SELECT DISTINCT TABLE_NAME, INDEX_NAME
                 FROM information_schema.STATISTICS
                 WHERE TABLE_SCHEMA = DATABASE()
                   AND (
                     (TABLE_NAME = 'payroll_periods' AND INDEX_NAME = 'idx_periods_ym_div')
                     OR (TABLE_NAME = 'payroll_batches' AND INDEX_NAME = 'idx_batches_div_status_pay')
                     OR (TABLE_NAME = 'payrolls' AND INDEX_NAME IN ('idx_payrolls_emp_curr_period', 'idx_payrolls_batch_curr_pay'))
                     OR (TABLE_NAME = 'payroll_items' AND INDEX_NAME = 'idx_payroll_items_code_cat')
                     OR (TABLE_NAME = 'payment_transactions' AND INDEX_NAME IN ('idx_payment_type_stat_date', 'idx_payment_div_date_stat'))
                     OR (TABLE_NAME = 'loan_ledger' AND INDEX_NAME = 'idx_loan_ledger_type_created')
                   )"
            );
            $foundMap = [];
            foreach ($stmt->fetchAll() as $row) {
                $foundMap[(string)$row['INDEX_NAME']] = (string)$row['TABLE_NAME'];
            }

            $present = [];
            $missing = [];
            foreach (self::PHASE7_REPORTING_INDEXES as $indexName => $tableName) {
                if (isset($foundMap[$indexName]) && $foundMap[$indexName] === $tableName) {
                    $present[] = $tableName . '.' . $indexName;
                } else {
                    $missing[] = $tableName . '.' . $indexName;
                }
            }

            return [
                'ready' => count($missing) === 0,
                'found_count' => count($present),
                'expected_count' => $expectedCount,
                'missing' => $missing,
                'present' => $present,
            ];
        } catch (Throwable) {
            return [
                'ready' => false,
                'found_count' => 0,
                'expected_count' => $expectedCount,
                'missing' => array_map(
                    static fn(string $idx, string $tbl): string => $tbl . '.' . $idx,
                    array_keys(self::PHASE7_REPORTING_INDEXES),
                    array_values(self::PHASE7_REPORTING_INDEXES)
                ),
                'present' => [],
            ];
        }
    }

    public static function resetSchemaCaches(): void
    {
        self::$phase4SchemaCache = null;
        self::$phase5SchemaCache = null;
        self::$phase6SchemaCache = null;
        self::$phase7SchemaCache = null;
    }

    public static function decodeJsonList(?string $json, array $default = []): array
    {
        if ($json === null || trim($json) === '') {
            return $default;
        }
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            return $default;
        }
        return array_values(array_filter(array_map(static fn($v): string => strtoupper(trim((string)$v)), $decoded)));
    }

    public static function decodeJsonAssoc(?string $json, array $default = []): array
    {
        if ($json === null || trim($json) === '') {
            return $default;
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? array_merge($default, $decoded) : $default;
    }

    /**
     * Mengambil kebijakan aktif dengan fallback Global (dipakai oleh Dashboard & Simulasi).
     * Sengaja hanya membaca kolom p.* dan divisions agar 100% kompatibel dengan skema Phase 2-4.
     */
    public function getActivePolicy(?int $divisionId = null): ?array
    {
        if ($divisionId !== null) {
            $stmt = $this->db->prepare(
                'SELECT p.*, d.code AS division_code, d.name AS division_name
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 WHERE p.is_active = 1 AND (p.division_id = :division_id OR p.division_id IS NULL)
                 ORDER BY (p.division_id IS NULL) ASC, p.effective_from DESC, p.id DESC
                 LIMIT 1'
            );
            $stmt->execute([':division_id' => $divisionId]);
        } else {
            $stmt = $this->db->query(
                'SELECT p.*, d.code AS division_code, d.name AS division_name
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 WHERE p.is_active = 1 AND p.division_id IS NULL
                 ORDER BY p.effective_from DESC, p.id DESC
                 LIMIT 1'
            );
        }

        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Mengambil kebijakan eksak untuk scope tertentu (NULL = Global, 1 = Interior, 2 = Eksterior).
     */
    public function getExactPolicyForDivision(?int $divisionId): ?array
    {
        if ($divisionId === null) {
            if (!self::hasPhase4Schema()) {
                return $this->getActivePolicy(null);
            }
            $stmt = $this->db->query(
                'SELECT p.*, d.code AS division_code, d.name AS division_name,
                        uv.username AS pph21_validated_by_username
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 LEFT JOIN users uv ON uv.id = p.pph21_validated_by
                 WHERE p.is_active = 1 AND p.division_id IS NULL
                 ORDER BY p.effective_from DESC, p.id DESC
                 LIMIT 1'
            );
            $row = $stmt->fetch();
            return $row ?: null;
        }

        if (self::hasPhase4Schema()) {
            $stmt = $this->db->prepare(
                'SELECT p.*, d.code AS division_code, d.name AS division_name,
                        uv.username AS pph21_validated_by_username
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 LEFT JOIN users uv ON uv.id = p.pph21_validated_by
                 WHERE p.is_active = 1 AND p.division_id = :division_id
                 ORDER BY p.effective_from DESC, p.id DESC
                 LIMIT 1'
            );
        } else {
            $stmt = $this->db->prepare(
                'SELECT p.*, d.code AS division_code, d.name AS division_name
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 WHERE p.is_active = 1 AND p.division_id = :division_id
                 ORDER BY p.effective_from DESC, p.id DESC
                 LIMIT 1'
            );
        }
        $stmt->execute([':division_id' => $divisionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listManageablePolicies(?int $scopedDivisionId): array
    {
        if (self::hasPhase4Schema()) {
            $sql = 'SELECT p.*, d.code AS division_code, d.name AS division_name,
                           uu.username AS updated_by_username
                    FROM payroll_policies p
                    LEFT JOIN divisions d ON d.id = p.division_id
                    LEFT JOIN users uu ON uu.id = p.updated_by
                    WHERE p.is_active = 1';
        } else {
            $sql = 'SELECT p.*, d.code AS division_code, d.name AS division_name,
                           NULL AS updated_by_username
                    FROM payroll_policies p
                    LEFT JOIN divisions d ON d.id = p.division_id
                    WHERE p.is_active = 1';
        }
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND p.division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        }

        $sql .= ' ORDER BY (p.division_id IS NOT NULL) ASC, p.division_id ASC, p.id ASC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        if (self::hasPhase4Schema()) {
            $stmt = $this->db->prepare(
                'SELECT p.*, d.code AS division_code, d.name AS division_name,
                        uv.username AS pph21_validated_by_username
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 LEFT JOIN users uv ON uv.id = p.pph21_validated_by
                 WHERE p.id = :id
                 LIMIT 1'
            );
        } else {
            $stmt = $this->db->prepare(
                'SELECT p.*, d.code AS division_code, d.name AS division_name,
                        NULL AS pph21_validated_by_username
                 FROM payroll_policies p
                 LEFT JOIN divisions d ON d.id = p.division_id
                 WHERE p.id = :id
                 LIMIT 1'
            );
        }
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function getLatestPeriodForDivision(int $divisionId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM payroll_periods
             WHERE division_id = :division_id
             ORDER BY period_year DESC, period_month DESC, id DESC
             LIMIT 1'
        );
        $stmt->execute([':division_id' => $divisionId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * Memperbarui kebijakan payroll serta menyimpan snapshot append-only ke payroll_policy_histories.
     * Menjaga ID baris payroll_policies tetap utuh agar FK dari payroll_batches tetap konsisten.
     */
    public function updatePolicyWithHistory(int $id, array $data, int $userId, string $changeReason = ''): array
    {
        $existing = $this->findById($id);
        if (!$existing) {
            throw new \RuntimeException('Kebijakan payroll tidak ditemukan.');
        }

        $this->db->beginTransaction();
        try {
            $stmtVer = $this->db->prepare(
                'SELECT COALESCE(MAX(version_no), 0) + 1 FROM payroll_policy_histories WHERE policy_id = :policy_id'
            );
            $stmtVer->execute([':policy_id' => $id]);
            $nextVersion = (int)$stmtVer->fetchColumn();

            $stmt = $this->db->prepare(
                'UPDATE payroll_policies SET
                    policy_name = :policy_name,
                    default_work_hours_per_day = :work_hours,
                    late_work_minutes_monthly = :late_work_minutes_monthly,
                    late_minutes_validated = :late_minutes_validated,
                    late_base_components = :late_base_components,
                    late_policy_notes = :late_policy_notes,
                    absence_divisor = :absence_divisor,
                    absence_fixed_components = :absence_fixed_components,
                    absence_bonus_enabled = 0,
                    overtime_multiplier = :ot_mult,
                    overtime_divisor = :ot_div,
                    overtime_base_code = :overtime_base_code,
                    rounding_mode = :rounding_mode,
                    rounding_scope = :rounding_scope,
                    bpjs_tk_enabled = :bpjs_tk_enabled,
                    bpjs_tk_mode = :bpjs_tk_mode,
                    bpjs_tk_emp_value = :bpjs_tk_emp_value,
                    bpjs_tk_comp_value = :bpjs_tk_comp_value,
                    bpjs_tk_base_components = :bpjs_tk_base_components,
                    bpjs_kes_enabled = :bpjs_kes_enabled,
                    bpjs_kes_mode = :bpjs_kes_mode,
                    bpjs_kes_emp_value = :bpjs_kes_emp_value,
                    bpjs_kes_comp_value = :bpjs_kes_comp_value,
                    bpjs_kes_base_components = :bpjs_kes_base_components,
                    bpjs_salary_cap_max = :bpjs_salary_cap_max,
                    bpjs_notes = :bpjs_notes,
                    pph21_enabled = :pph21_enabled,
                    pph21_method = :pph21_method,
                    pph21_use_ptkp = :pph21_use_ptkp,
                    pph21_params = :pph21_params,
                    pph21_needs_validation = :pph21_needs_validation,
                    pph21_validated_by = :pph21_validated_by,
                    pph21_validated_at = :pph21_validated_at,
                    pph21_notes = :pph21_notes,
                    notes = :notes,
                    updated_by = :updated_by
                 WHERE id = :id'
            );

            $stmt->execute([
                ':policy_name' => $data['policy_name'],
                ':work_hours' => $data['default_work_hours_per_day'],
                ':late_work_minutes_monthly' => $data['late_work_minutes_monthly'],
                ':late_minutes_validated' => (int)$data['late_minutes_validated'],
                ':late_base_components' => $data['late_base_components'],
                ':late_policy_notes' => $data['late_policy_notes'],
                ':absence_divisor' => (int)$data['absence_divisor'],
                ':absence_fixed_components' => $data['absence_fixed_components'],
                ':ot_mult' => $data['overtime_multiplier'],
                ':ot_div' => (int)$data['overtime_divisor'],
                ':overtime_base_code' => $data['overtime_base_code'],
                ':rounding_mode' => $data['rounding_mode'],
                ':rounding_scope' => $data['rounding_scope'],
                ':bpjs_tk_enabled' => (int)$data['bpjs_tk_enabled'],
                ':bpjs_tk_mode' => $data['bpjs_tk_mode'],
                ':bpjs_tk_emp_value' => $data['bpjs_tk_emp_value'],
                ':bpjs_tk_comp_value' => $data['bpjs_tk_comp_value'],
                ':bpjs_tk_base_components' => $data['bpjs_tk_base_components'],
                ':bpjs_kes_enabled' => (int)$data['bpjs_kes_enabled'],
                ':bpjs_kes_mode' => $data['bpjs_kes_mode'],
                ':bpjs_kes_emp_value' => $data['bpjs_kes_emp_value'],
                ':bpjs_kes_comp_value' => $data['bpjs_kes_comp_value'],
                ':bpjs_kes_base_components' => $data['bpjs_kes_base_components'],
                ':bpjs_salary_cap_max' => $data['bpjs_salary_cap_max'],
                ':bpjs_notes' => $data['bpjs_notes'],
                ':pph21_enabled' => (int)$data['pph21_enabled'],
                ':pph21_method' => $data['pph21_method'],
                ':pph21_use_ptkp' => (int)$data['pph21_use_ptkp'],
                ':pph21_params' => $data['pph21_params'],
                ':pph21_needs_validation' => (int)$data['pph21_needs_validation'],
                ':pph21_validated_by' => $data['pph21_validated_by'],
                ':pph21_validated_at' => $data['pph21_validated_at'],
                ':pph21_notes' => $data['pph21_notes'],
                ':notes' => $data['notes'],
                ':updated_by' => $userId,
                ':id' => $id,
            ]);

            $updated = $this->findById($id) ?? $data;

            $stmtHist = $this->db->prepare(
                'INSERT INTO payroll_policy_histories (
                    policy_id, division_id, version_no, old_snapshot, new_snapshot, change_reason, changed_by
                ) VALUES (
                    :policy_id, :division_id, :version_no, :old_snapshot, :new_snapshot, :change_reason, :changed_by
                )'
            );
            $stmtHist->execute([
                ':policy_id' => $id,
                ':division_id' => $existing['division_id'],
                ':version_no' => $nextVersion,
                ':old_snapshot' => json_encode($existing, JSON_UNESCAPED_UNICODE),
                ':new_snapshot' => json_encode($updated, JSON_UNESCAPED_UNICODE),
                ':change_reason' => $changeReason !== '' ? $changeReason : 'Pembaruan parameter kebijakan payroll',
                ':changed_by' => $userId,
            ]);

            $this->db->commit();

            return [
                'old' => $existing,
                'new' => $updated,
                'version_no' => $nextVersion,
            ];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function getHistories(?int $policyId = null, ?int $scopedDivisionId = null, int $limit = 50): array
    {
        $limit = max(1, min(200, $limit));
        $sql = 'SELECT h.*, p.policy_name, d.code AS division_code, d.name AS division_name,
                       u.username AS changed_by_username, u.full_name AS changed_by_name, u.role AS changed_by_role
                FROM payroll_policy_histories h
                INNER JOIN payroll_policies p ON p.id = h.policy_id
                LEFT JOIN divisions d ON d.id = h.division_id
                LEFT JOIN users u ON u.id = h.changed_by
                WHERE 1 = 1';
        $params = [];

        if ($policyId !== null) {
            $sql .= ' AND h.policy_id = :policy_id';
            $params[':policy_id'] = $policyId;
        }
        if ($scopedDivisionId !== null) {
            $sql .= ' AND h.division_id = :division_id';
            $params[':division_id'] = $scopedDivisionId;
        }

        $sql .= ' ORDER BY h.id DESC LIMIT ' . $limit;
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }
}
