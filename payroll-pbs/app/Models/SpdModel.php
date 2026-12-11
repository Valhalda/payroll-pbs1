<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Helpers\SecurityHelper;
use PDO;
use RuntimeException;
use Throwable;

final class SpdModel
{
    private PDO $db;
    private OperationalHistoryModel $historyModel;

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->historyModel = new OperationalHistoryModel();
    }

    public function listWithFilters(?int $scopedDivisionId, array $filters = []): array
    {
        $sql = 'SELECT st.*,
                       e.nik, e.full_name, e.position,
                       d.code AS division_code, d.name AS division_name,
                       pp.period_year, pp.period_month, pp.status AS period_status,
                       ss.id AS settlement_id, ss.settlement_number, ss.realized_amount AS settled_realized_amount,
                       ss.variance_amount, ss.settlement_direction, ss.settlement_channel,
                       ss.cutoff_action, ss.settlement_status
                FROM spd_transactions st
                INNER JOIN employees e ON e.id = st.employee_id
                INNER JOIN divisions d ON d.id = st.division_id
                INNER JOIN payroll_periods pp ON pp.id = st.payroll_period_id
                LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
                WHERE 1 = 1';
        $params = [];

        if ($scopedDivisionId !== null) {
            $sql .= ' AND st.division_id = :scoped_division_id';
            $params[':scoped_division_id'] = $scopedDivisionId;
        } elseif (!empty($filters['division_id'])) {
            $sql .= ' AND st.division_id = :filter_division_id';
            $params[':filter_division_id'] = (int)$filters['division_id'];
        }

        if (!empty($filters['payroll_period_id'])) {
            $sql .= ' AND st.payroll_period_id = :period_id';
            $params[':period_id'] = (int)$filters['payroll_period_id'];
        }

        if (!empty($filters['spd_category']) && in_array($filters['spd_category'], ['REIMBURSE', 'ADVANCE'], true)) {
            $sql .= ' AND st.spd_category = :spd_category';
            $params[':spd_category'] = $filters['spd_category'];
        }

        if (!empty($filters['status'])) {
            $sql .= ' AND st.status = :status';
            $params[':status'] = $filters['status'];
        }

        $sql .= ' ORDER BY st.departure_date DESC, st.id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT st.*,
                    e.nik, e.full_name, e.position, e.department,
                    d.code AS division_code, d.name AS division_name,
                    pp.period_year, pp.period_month, pp.status AS period_status,
                    uc.full_name AS created_by_name,
                    ua.full_name AS approved_by_name,
                    ur.full_name AS rejected_by_name,
                    ud.full_name AS disbursed_by_name,
                    up.full_name AS paid_by_name,
                    ucan.full_name AS cancelled_by_name,
                    ss.id AS settlement_id, ss.settlement_number, ss.advance_amount AS settlement_advance_amount,
                    ss.realized_amount AS settlement_realized_amount, ss.variance_amount AS settlement_variance_amount,
                    ss.receipt_path AS settlement_receipt_path, ss.settlement_direction, ss.settlement_channel,
                    ss.cutoff_action, ss.settlement_status, ss.settlement_date, ss.decision_note,
                    ss.notes AS settlement_notes
             FROM spd_transactions st
             INNER JOIN employees e ON e.id = st.employee_id
             INNER JOIN divisions d ON d.id = st.division_id
             INNER JOIN payroll_periods pp ON pp.id = st.payroll_period_id
             LEFT JOIN users uc ON uc.id = st.created_by
             LEFT JOIN users ua ON ua.id = st.approved_by
             LEFT JOIN users ur ON ur.id = st.rejected_by
             LEFT JOIN users ud ON ud.id = st.disbursed_by
             LEFT JOIN users up ON up.id = st.paid_by
             LEFT JOIN users ucan ON ucan.id = st.cancelled_by
             LEFT JOIN spd_settlements ss ON ss.spd_id = st.id
             WHERE st.id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function listPaymentsForSpd(int $spdId): array
    {
        $stmt = $this->db->prepare(
            'SELECT pt.*,
                    u.full_name AS paid_by_name,
                    ur.full_name AS reversed_by_name,
                    pref.payment_ref AS reference_payment_ref
             FROM payment_transactions pt
             LEFT JOIN users u ON u.id = pt.paid_by
             LEFT JOIN users ur ON ur.id = pt.reversed_by
             LEFT JOIN payment_transactions pref ON pref.id = pt.reference_payment_id
             WHERE pt.spd_id = :spd_id
             ORDER BY pt.id DESC'
        );
        $stmt->execute([':spd_id' => $spdId]);
        return $stmt->fetchAll();
    }

    public function generateSpdNumber(int $divisionId, string $category): string
    {
        $divCode = $divisionId === 1 ? 'INT' : 'EKS';
        $catCode = $category === 'ADVANCE' ? 'UM' : 'RMB';
        $ym = date('Ym');
        return 'SPD-' . $divCode . '-' . $catCode . '-' . $ym . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    }

    public function createSpd(array $input, int $userId): int
    {
        $idem = trim((string)($input['idempotency_key'] ?? ''));
        if ($idem !== '') {
            $stmtDup = $this->db->prepare('SELECT id FROM spd_transactions WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            $exist = $stmtDup->fetchColumn();
            if ($exist) {
                return (int)$exist;
            }
        } else {
            $idem = SecurityHelper::generateIdempotencyKey('spd');
        }

        $this->db->beginTransaction();
        try {
            $category = strtoupper(trim((string)($input['spd_category'] ?? 'REIMBURSE')));
            if (!in_array($category, ['REIMBURSE', 'ADVANCE'], true)) {
                throw new RuntimeException('Kategori SPD harus REIMBURSE atau ADVANCE.');
            }

            // Uang muka (ADVANCE) wajib saluran SEPARATE agar tidak masuk transfer gaji kotor
            $paymentChannel = strtoupper(trim((string)($input['payment_channel'] ?? 'SEPARATE')));
            if ($category === 'ADVANCE') {
                $paymentChannel = 'SEPARATE';
            } elseif (!in_array($paymentChannel, ['PAYROLL', 'SEPARATE'], true)) {
                throw new RuntimeException('Saluran pembayaran SPD tidak valid.');
            }

            $departureDate = trim((string)($input['departure_date'] ?? ''));
            $returnDate = trim((string)($input['return_date'] ?? ''));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $departureDate) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate)) {
                throw new RuntimeException('Tanggal berangkat dan kembali harus berformat YYYY-MM-DD.');
            }
            if ($returnDate < $departureDate) {
                throw new RuntimeException('Tanggal kembali tidak boleh lebih awal dari tanggal berangkat.');
            }

            $amount = round((float)($input['amount'] ?? 0), 2);
            if ($amount <= 0) {
                throw new RuntimeException('Nominal pengajuan SPD harus lebih besar dari 0.');
            }

            $period = $this->lockOpenPeriod((int)$input['payroll_period_id'], (int)$input['division_id']);
            $employee = $this->validateActiveEmployee((int)$input['employee_id'], (int)$input['division_id']);

            $destination = SecurityHelper::sanitizeString((string)($input['destination'] ?? ''), 150);
            $purpose = SecurityHelper::sanitizeString((string)($input['purpose'] ?? ''), 1000);
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 1000);
            if ($destination === '' || $purpose === '') {
                throw new RuntimeException('Tujuan dan keperluan dinas SPD wajib diisi.');
            }

            $spdNumber = trim((string)($input['spd_number'] ?? ''));
            if ($spdNumber === '') {
                $spdNumber = $this->generateSpdNumber((int)$employee['division_id'], $category);
            }

            $stmt = $this->db->prepare(
                "INSERT INTO spd_transactions (
                    payroll_period_id, employee_id, division_id, spd_number, spd_category,
                    departure_date, return_date, destination, purpose, receipt_path, notes,
                    amount, actual_amount, payment_channel, status, idempotency_key, created_by
                ) VALUES (
                    :pid, :emp_id, :div_id, :spd_number, :category,
                    :dep_date, :ret_date, :destination, :purpose, :receipt_path, :notes,
                    :amount, NULL, :channel, 'DRAFT', :idem, :created_by
                )"
            );
            $stmt->execute([
                ':pid' => (int)$period['id'],
                ':emp_id' => (int)$employee['id'],
                ':div_id' => (int)$employee['division_id'],
                ':spd_number' => $spdNumber,
                ':category' => $category,
                ':dep_date' => $departureDate,
                ':ret_date' => $returnDate,
                ':destination' => $destination,
                ':purpose' => $purpose,
                ':receipt_path' => $input['receipt_path'] ?? null,
                ':notes' => $notes !== '' ? $notes : null,
                ':amount' => $amount,
                ':channel' => $paymentChannel,
                ':idem' => $idem,
                ':created_by' => $userId,
            ]);

            $spdId = (int)$this->db->lastInsertId();
            $created = $this->findById($spdId);

            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$employee['division_id'],
                'CREATED',
                null,
                'DRAFT',
                'Pembuatan pengajuan SPD ' . $spdNumber . ' (' . $category . ')',
                null,
                $created,
                $userId
            );

            $this->db->commit();
            return $spdId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function approveSpd(int $spdId, string $note, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ((string)$old['status'] !== 'DRAFT') {
                throw new RuntimeException('Hanya SPD berstatus DRAFT yang dapat disetujui.');
            }
            $this->lockOpenPeriod((int)$old['payroll_period_id'], (int)$old['division_id']);

            $this->db->prepare(
                "UPDATE spd_transactions
                 SET status = 'APPROVED',
                     approved_by = :approved_by,
                     approved_at = NOW(),
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':approved_by' => $userId,
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'APPROVED',
                'DRAFT',
                'APPROVED',
                $note !== '' ? trim($note) : 'Persetujuan pengajuan SPD',
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function rejectSpd(int $spdId, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan penolakan SPD wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if (!in_array((string)$old['status'], ['DRAFT', 'APPROVED'], true)) {
                throw new RuntimeException('SPD pada status saat ini tidak dapat ditolak.');
            }

            $this->db->prepare(
                "UPDATE spd_transactions
                 SET status = 'REJECTED',
                     rejected_by = :rejected_by,
                     rejected_at = NOW(),
                     rejection_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':rejected_by' => $userId,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'REJECTED',
                (string)$old['status'],
                'REJECTED',
                trim($reason),
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pembatalan non-destruktif (tidak ada DELETE fisik).
     */
    public function cancelSpd(int $spdId, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan pembatalan SPD wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if (!in_array((string)$old['status'], ['DRAFT', 'APPROVED'], true)) {
                throw new RuntimeException('SPD yang sudah dicairkan, dibayar, atau masuk antrean payroll tidak dapat dibatalkan langsung.');
            }
            if ($old['locked_by_payroll_id'] !== null || (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id']))) {
                throw new RuntimeException('SPD sudah terkunci oleh transaksi/batch payroll.');
            }

            $this->db->prepare(
                "UPDATE spd_transactions
                 SET status = 'CANCELLED',
                     cancelled_by = :cancelled_by,
                     cancelled_at = NOW(),
                     cancel_reason = :reason,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':cancelled_by' => $userId,
                ':reason' => trim($reason),
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'CANCELLED',
                (string)$old['status'],
                'CANCELLED',
                trim($reason),
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pencairan Uang Muka SPD (ADVANCE) yang dicatat terpisah dan diverifikasi manual (bukan gateway bank).
     */
    public function disburseAdvance(int $spdId, array $input, int $userId): array
    {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Konfirmasi pencatatan manual terverifikasi wajib dicentang sebelum menandai uang muka SPD dicairkan.');
        }

        $idem = trim((string)($input['idempotency_key'] ?? '')) ?: SecurityHelper::generateIdempotencyKey('spd_disb');

        $this->db->beginTransaction();
        try {
            $stmtDup = $this->db->prepare('SELECT id FROM payment_transactions WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            if ($stmtDup->fetchColumn()) {
                $this->db->commit();
                $cur = $this->findById($spdId);
                return ['old' => $cur, 'new' => $cur];
            }

            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ((string)$old['spd_category'] !== 'ADVANCE') {
                throw new RuntimeException('Pencairan uang muka hanya berlaku untuk SPD kategori ADVANCE.');
            }
            if ((string)$old['status'] !== 'APPROVED') {
                throw new RuntimeException('Uang muka SPD hanya dapat dicairkan jika berstatus APPROVED.');
            }

            // Cegah double disbursement
            $stmtPaid = $this->db->prepare(
                "SELECT id FROM payment_transactions
                 WHERE spd_id = :spd_id AND payment_type = 'SPD_ADVANCE_DISBURSEMENT' AND status = 'COMPLETED' LIMIT 1"
            );
            $stmtPaid->execute([':spd_id' => $spdId]);
            if ($stmtPaid->fetchColumn()) {
                throw new RuntimeException('Uang muka SPD ini sudah memiliki catatan pencairan aktif.');
            }

            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $paymentRef = SecurityHelper::sanitizeString((string)($input['payment_ref'] ?? ''), 80);
            if ($paymentRef === '') {
                $paymentRef = 'PAY-SPD-UM-' . date('YmdHis') . '-' . $spdId;
            }
            $bankAccountId = !empty($input['bank_account_id']) ? (int)$input['bank_account_id'] : null;
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 500);

            $this->db->prepare(
                "UPDATE spd_transactions
                 SET status = 'DISBURSED',
                     disbursed_by = :disbursed_by,
                     disbursed_at = :disbursed_at,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':disbursed_by' => $userId,
                ':disbursed_at' => $paymentDate,
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $refReversedId = $this->findLatestReversedPaymentId($spdId, 'SPD_ADVANCE_DISBURSEMENT');

            // Buat catatan payment_transactions (pencatatan internal manual terpisah)
            $this->db->prepare(
                "INSERT INTO payment_transactions (
                    division_id, spd_id, bank_account_id, payment_ref, idempotency_key,
                    direction, payment_type, amount, status, payment_date,
                    manual_verified_flag, paid_by, reference_payment_id, notes
                ) VALUES (
                    :div_id, :spd_id, :bank_id, :pay_ref, :idem,
                    'OUTFLOW', 'SPD_ADVANCE_DISBURSEMENT', :amount, 'COMPLETED', :pay_date,
                    1, :paid_by, :ref_pay_id, :notes
                )"
            )->execute([
                ':div_id' => (int)$old['division_id'],
                ':spd_id' => $spdId,
                ':bank_id' => $bankAccountId,
                ':pay_ref' => $paymentRef,
                ':idem' => $idem,
                ':amount' => (float)$old['amount'],
                ':pay_date' => $paymentDate,
                ':paid_by' => $userId,
                ':ref_pay_id' => $refReversedId,
                ':notes' => $notes !== '' ? $notes : 'Pencairan Uang Muka SPD ' . $old['spd_number'],
            ]);

            // Inisialisasi spd_settlements jika belum ada
            $stmtSettleCheck = $this->db->prepare('SELECT id FROM spd_settlements WHERE spd_id = :spd_id LIMIT 1');
            $stmtSettleCheck->execute([':spd_id' => $spdId]);
            if (!$stmtSettleCheck->fetchColumn()) {
                $this->db->prepare(
                    "INSERT INTO spd_settlements (
                        spd_id, settlement_number, division_id, advance_amount,
                        realized_amount, variance_amount, settlement_direction,
                        settlement_status, idempotency_key, created_by
                    ) VALUES (
                        :spd_id, :settle_no, :div_id, :adv_amount,
                        0.00, 0.00, 'EVEN',
                        'PENDING_REPORT', :idem, :created_by
                    )"
                )->execute([
                    ':spd_id' => $spdId,
                    ':settle_no' => 'LPJ-' . $old['spd_number'],
                    ':div_id' => (int)$old['division_id'],
                    ':adv_amount' => (float)$old['amount'],
                    ':idem' => SecurityHelper::generateIdempotencyKey('lpj_init'),
                    ':created_by' => $userId,
                ]);
            }

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'DISBURSED',
                'APPROVED',
                'DISBURSED',
                'Pencairan uang muka SPD tercatat (Ref: ' . $paymentRef . ')',
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pertanggungjawaban (LPJ / Settlement) untuk Uang Muka SPD (ADVANCE).
     * Selisih kurang pakai => DEDUCT_FROM_EMPLOYEE (SPD_GANTUNGAN).
     * Selisih lebih pakai => PAY_TO_EMPLOYEE (SPD_REIMBURSE).
     */
    public function submitSettlement(int $spdId, array $input, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ((string)$old['spd_category'] !== 'ADVANCE') {
                throw new RuntimeException('LPJ/Settlement hanya berlaku untuk SPD kategori Uang Muka (ADVANCE).');
            }
            if ((string)$old['status'] !== 'DISBURSED') {
                throw new RuntimeException('LPJ hanya dapat diinput ketika uang muka berstatus DISBURSED.');
            }
            if ($old['locked_by_payroll_id'] !== null || (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id']))) {
                throw new RuntimeException('SPD sudah terkunci di batch payroll dan LPJ tidak dapat diubah.');
            }

            $advanceAmount = round((float)$old['amount'], 2);
            $realizedAmount = round((float)($input['realized_amount'] ?? -1), 2);
            if ($realizedAmount < 0) {
                throw new RuntimeException('Realisasi biaya SPD tidak boleh bernilai negatif.');
            }

            $diff = round($realizedAmount - $advanceAmount, 2);
            if (abs($diff) < 0.01) {
                $direction = 'EVEN';
                $variance = 0.00;
                $channel = null;
                $cutoffAction = 'NONE';
                $settleStatus = 'SETTLED_SEPARATELY';
                $newSpdStatus = 'SETTLED';
            } elseif ($diff < 0) {
                // Realisasi < Uang Muka => sisa uang di karyawan (SPD_GANTUNGAN)
                $direction = 'DEDUCT_FROM_EMPLOYEE';
                $variance = round(abs($diff), 2);
                $channel = strtoupper(trim((string)($input['settlement_channel'] ?? 'PAYROLL')));
                if (!in_array($channel, ['PAYROLL', 'SEPARATE'], true)) {
                    throw new RuntimeException('Saluran penyelesaian SPD Gantungan tidak valid.');
                }
                $cutoffAction = $channel === 'PAYROLL'
                    ? strtoupper(trim((string)($input['cutoff_action'] ?? 'DEDUCT_FULL_IN_PAYROLL')))
                    : 'NONE';
                if (!in_array($cutoffAction, ['NONE', 'DEFER_TO_NEXT_PERIOD', 'DEDUCT_FULL_IN_PAYROLL'], true)) {
                    $cutoffAction = 'DEDUCT_FULL_IN_PAYROLL';
                }
                $settleStatus = $channel === 'PAYROLL' ? 'INCLUDED_IN_PAYROLL' : 'READY_FOR_SETTLEMENT';
                $newSpdStatus = $channel === 'PAYROLL' ? 'INCLUDED_IN_PAYROLL' : 'DISBURSED';
            } else {
                // Realisasi > Uang Muka => perusahaan mengganti selisih (SPD_REIMBURSE)
                $direction = 'PAY_TO_EMPLOYEE';
                $variance = round($diff, 2);
                $channel = strtoupper(trim((string)($input['settlement_channel'] ?? 'SEPARATE')));
                if (!in_array($channel, ['PAYROLL', 'SEPARATE'], true)) {
                    throw new RuntimeException('Saluran penyelesaian penggantian SPD tidak valid.');
                }
                $cutoffAction = 'NONE';
                $settleStatus = $channel === 'PAYROLL' ? 'INCLUDED_IN_PAYROLL' : 'READY_FOR_SETTLEMENT';
                $newSpdStatus = $channel === 'PAYROLL' ? 'INCLUDED_IN_PAYROLL' : 'DISBURSED';
            }

            $settlementDate = trim((string)($input['settlement_date'] ?? date('Y-m-d')));
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $settlementDate)) {
                $settlementDate = date('Y-m-d');
            }
            $decisionNote = SecurityHelper::sanitizeString((string)($input['decision_note'] ?? ''), 1000);
            $receiptPath = $input['receipt_path'] ?? null;

            $stmtSettle = $this->db->prepare('SELECT * FROM spd_settlements WHERE spd_id = :spd_id FOR UPDATE');
            $stmtSettle->execute([':spd_id' => $spdId]);
            $existingSettle = $stmtSettle->fetch();

            if ($existingSettle) {
                $this->db->prepare(
                    'UPDATE spd_settlements
                     SET realized_amount = :realized,
                         variance_amount = :variance,
                         receipt_path = COALESCE(:receipt_path, receipt_path),
                         settlement_direction = :direction,
                         settlement_channel = :channel,
                         cutoff_action = :cutoff_action,
                         settlement_status = :settle_status,
                         settlement_date = :settle_date,
                         decision_by = :decision_by,
                         decision_at = NOW(),
                         decision_note = :decision_note,
                         updated_by = :updated_by
                     WHERE id = :id'
                )->execute([
                    ':realized' => $realizedAmount,
                    ':variance' => $variance,
                    ':receipt_path' => $receiptPath,
                    ':direction' => $direction,
                    ':channel' => $channel,
                    ':cutoff_action' => $cutoffAction,
                    ':settle_status' => $settleStatus,
                    ':settle_date' => $settlementDate,
                    ':decision_by' => $userId,
                    ':decision_note' => $decisionNote !== '' ? $decisionNote : null,
                    ':updated_by' => $userId,
                    ':id' => (int)$existingSettle['id'],
                ]);
            } else {
                $this->db->prepare(
                    'INSERT INTO spd_settlements (
                        spd_id, settlement_number, division_id, advance_amount,
                        realized_amount, variance_amount, receipt_path,
                        settlement_direction, settlement_channel, cutoff_action,
                        settlement_status, settlement_date, decision_by, decision_at,
                        decision_note, idempotency_key, created_by
                    ) VALUES (
                        :spd_id, :settle_no, :div_id, :adv_amount,
                        :realized, :variance, :receipt_path,
                        :direction, :channel, :cutoff_action,
                        :settle_status, :settle_date, :decision_by, NOW(),
                        :decision_note, :idem, :created_by
                    )'
                )->execute([
                    ':spd_id' => $spdId,
                    ':settle_no' => 'LPJ-' . $old['spd_number'],
                    ':div_id' => (int)$old['division_id'],
                    ':adv_amount' => $advanceAmount,
                    ':realized' => $realizedAmount,
                    ':variance' => $variance,
                    ':receipt_path' => $receiptPath,
                    ':direction' => $direction,
                    ':channel' => $channel,
                    ':cutoff_action' => $cutoffAction,
                    ':settle_status' => $settleStatus,
                    ':settle_date' => $settlementDate,
                    ':decision_by' => $userId,
                    ':decision_note' => $decisionNote !== '' ? $decisionNote : null,
                    ':idem' => SecurityHelper::generateIdempotencyKey('lpj'),
                    ':created_by' => $userId,
                ]);
            }

            $this->db->prepare(
                'UPDATE spd_transactions
                 SET actual_amount = :actual_amount,
                     status = :status,
                     receipt_path = COALESCE(:receipt_path, receipt_path),
                     updated_by = :updated_by
                 WHERE id = :id'
            )->execute([
                ':actual_amount' => $realizedAmount,
                ':status' => $newSpdStatus,
                ':receipt_path' => $receiptPath,
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'SETTLEMENT_SUBMITTED',
                (string)$old['status'],
                $newSpdStatus,
                'LPJ Uang Muka SPD: realisasi Rp ' . number_format($realizedAmount, 2, ',', '.') . ' (' . $direction . ')',
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Pencatatan pembayaran/pengembalian terpisah (SPD REIMBURSE SEPARATE atau selisih LPJ SEPARATE).
     * Tidak pernah mengubah transfer gaji / batch payroll.
     */
    public function recordSeparateSettlementOrPayment(int $spdId, array $input, int $userId): array
    {
        if (empty($input['manual_verified_flag'])) {
            throw new RuntimeException('Konfirmasi pencatatan transaksi manual terverifikasi wajib dicentang.');
        }

        $idem = trim((string)($input['idempotency_key'] ?? '')) ?: SecurityHelper::generateIdempotencyKey('spd_sep');

        $this->db->beginTransaction();
        try {
            $stmtDup = $this->db->prepare('SELECT id FROM payment_transactions WHERE idempotency_key = :idem LIMIT 1');
            $stmtDup->execute([':idem' => $idem]);
            if ($stmtDup->fetchColumn()) {
                $this->db->commit();
                $cur = $this->findById($spdId);
                return ['old' => $cur, 'new' => $cur];
            }

            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ($old['locked_by_payroll_id'] !== null || (PolicyModel::hasPhase6Schema() && !empty($old['locked_by_batch_id']))) {
                throw new RuntimeException('SPD sudah terkunci di batch payroll sehingga tidak dapat diubah ke pembayaran terpisah.');
            }

            $paymentDate = $this->normalizeDateTime((string)($input['payment_date'] ?? date('Y-m-d H:i:s')));
            $paymentRef = SecurityHelper::sanitizeString((string)($input['payment_ref'] ?? ''), 80);
            $bankAccountId = !empty($input['bank_account_id']) ? (int)$input['bank_account_id'] : null;
            $notes = SecurityHelper::sanitizeString((string)($input['notes'] ?? ''), 500);

            if ((string)$old['spd_category'] === 'REIMBURSE') {
                if ((string)$old['status'] !== 'APPROVED') {
                    throw new RuntimeException('SPD Reimburse harus berstatus APPROVED sebelum ditandai dibayar terpisah.');
                }
                if ((string)$old['payment_channel'] !== 'SEPARATE') {
                    throw new RuntimeException('SPD Reimburse ini menggunakan saluran PAYROLL, bukan SEPARATE.');
                }

                $stmtPaid = $this->db->prepare(
                    "SELECT id FROM payment_transactions WHERE spd_id = :spd_id AND payment_type = 'SPD_REIMBURSE_SEPARATE' AND status = 'COMPLETED' LIMIT 1"
                );
                $stmtPaid->execute([':spd_id' => $spdId]);
                if ($stmtPaid->fetchColumn()) {
                    throw new RuntimeException('Pembayaran terpisah untuk SPD ini sudah tercatat.');
                }

                $payAmount = round((float)$old['amount'], 2);
                if ($paymentRef === '') {
                    $paymentRef = 'PAY-SPD-RMB-' . date('YmdHis') . '-' . $spdId;
                }

                $refReversedId = $this->findLatestReversedPaymentId($spdId, 'SPD_REIMBURSE_SEPARATE');

                $this->db->prepare(
                    "INSERT INTO payment_transactions (
                        division_id, spd_id, bank_account_id, payment_ref, idempotency_key,
                        direction, payment_type, amount, status, payment_date,
                        manual_verified_flag, paid_by, reference_payment_id, notes
                    ) VALUES (
                        :div_id, :spd_id, :bank_id, :pay_ref, :idem,
                        'OUTFLOW', 'SPD_REIMBURSE_SEPARATE', :amount, 'COMPLETED', :pay_date,
                        1, :paid_by, :ref_pay_id, :notes
                    )"
                )->execute([
                    ':div_id' => (int)$old['division_id'],
                    ':spd_id' => $spdId,
                    ':bank_id' => $bankAccountId,
                    ':pay_ref' => $paymentRef,
                    ':idem' => $idem,
                    ':amount' => $payAmount,
                    ':pay_date' => $paymentDate,
                    ':paid_by' => $userId,
                    ':ref_pay_id' => $refReversedId,
                    ':notes' => $notes !== '' ? $notes : 'Pembayaran terpisah Reimburse SPD ' . $old['spd_number'],
                ]);

                $this->db->prepare(
                    "UPDATE spd_transactions
                     SET status = 'PAID_SEPARATELY',
                         actual_amount = :actual_amount,
                         paid_by = :paid_by,
                         paid_at = :paid_at,
                         updated_by = :updated_by
                     WHERE id = :id"
                )->execute([
                    ':actual_amount' => $payAmount,
                    ':paid_by' => $userId,
                    ':paid_at' => $paymentDate,
                    ':updated_by' => $userId,
                    ':id' => $spdId,
                ]);

                $newStatus = 'PAID_SEPARATELY';
            } else {
                // ADVANCE selisih LPJ yang diselesaikan terpisah
                $stmtSettle = $this->db->prepare('SELECT * FROM spd_settlements WHERE spd_id = :spd_id FOR UPDATE');
                $stmtSettle->execute([':spd_id' => $spdId]);
                $settle = $stmtSettle->fetch();
                if (!$settle || (string)$settle['settlement_status'] !== 'READY_FOR_SETTLEMENT' || (string)$settle['settlement_channel'] !== 'SEPARATE') {
                    throw new RuntimeException('LPJ SPD tidak berada pada status siap penyelesaian terpisah.');
                }

                $variance = round((float)$settle['variance_amount'], 2);
                if ($variance <= 0) {
                    throw new RuntimeException('Nominal selisih penyelesaian bernilai 0.');
                }

                $isRefundFromEmployee = (string)$settle['settlement_direction'] === 'DEDUCT_FROM_EMPLOYEE';
                $direction = $isRefundFromEmployee ? 'INFLOW' : 'OUTFLOW';
                $payType = $isRefundFromEmployee ? 'SPD_ADVANCE_REFUND' : 'SPD_REIMBURSE_SEPARATE';
                if ($paymentRef === '') {
                    $paymentRef = 'PAY-SPD-STL-' . date('YmdHis') . '-' . $spdId;
                }
                $refReversedId = $this->findLatestReversedPaymentId($spdId, $payType);

                $this->db->prepare(
                    "INSERT INTO payment_transactions (
                        division_id, spd_id, spd_settlement_id, bank_account_id, payment_ref, idempotency_key,
                        direction, payment_type, amount, status, payment_date,
                        manual_verified_flag, paid_by, reference_payment_id, notes
                    ) VALUES (
                        :div_id, :spd_id, :settle_id, :bank_id, :pay_ref, :idem,
                        :direction, :pay_type, :amount, 'COMPLETED', :pay_date,
                        1, :paid_by, :ref_pay_id, :notes
                    )"
                )->execute([
                    ':div_id' => (int)$old['division_id'],
                    ':spd_id' => $spdId,
                    ':settle_id' => (int)$settle['id'],
                    ':bank_id' => $bankAccountId,
                    ':pay_ref' => $paymentRef,
                    ':idem' => $idem,
                    ':direction' => $direction,
                    ':pay_type' => $payType,
                    ':amount' => $variance,
                    ':pay_date' => $paymentDate,
                    ':paid_by' => $userId,
                    ':ref_pay_id' => $refReversedId,
                    ':notes' => $notes !== '' ? $notes : 'Penyelesaian selisih LPJ SPD ' . $old['spd_number'],
                ]);

                $this->db->prepare(
                    "UPDATE spd_settlements
                     SET settlement_status = 'SETTLED_SEPARATELY',
                         updated_by = :updated_by
                     WHERE id = :id"
                )->execute([
                    ':updated_by' => $userId,
                    ':id' => (int)$settle['id'],
                ]);

                $this->db->prepare(
                    "UPDATE spd_transactions
                     SET status = 'PAID_SEPARATELY',
                         paid_by = :paid_by,
                         paid_at = :paid_at,
                         updated_by = :updated_by
                     WHERE id = :id"
                )->execute([
                    ':paid_by' => $userId,
                    ':paid_at' => $paymentDate,
                    ':updated_by' => $userId,
                    ':id' => $spdId,
                ]);

                $newStatus = 'PAID_SEPARATELY';
            }

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'SEPARATE_PAYMENT_RECORDED',
                (string)$old['status'],
                $newStatus,
                'Pencatatan pembayaran/pengembalian terpisah SPD (Ref: ' . $paymentRef . ')',
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Tandai Reimburse PAYROLL siap masuk antrean payroll Phase 6 (tanpa menghitung payroll di Phase 5).
     */
    public function queuePayrollReimburse(int $spdId, int $userId): array
    {
        $this->db->beginTransaction();
        try {
            $stmtLock = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtLock->execute([':id' => $spdId]);
            $old = $stmtLock->fetch();
            if (!$old) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ((string)$old['spd_category'] !== 'REIMBURSE' || (string)$old['payment_channel'] !== 'PAYROLL') {
                throw new RuntimeException('Hanya SPD Reimburse saluran PAYROLL yang dapat dimasukkan ke antrean payroll Phase 6.');
            }
            if ((string)$old['status'] !== 'APPROVED') {
                throw new RuntimeException('SPD harus berstatus APPROVED terlebih dahulu.');
            }

            $this->db->prepare(
                "UPDATE spd_transactions
                 SET status = 'INCLUDED_IN_PAYROLL',
                     actual_amount = amount,
                     updated_by = :updated_by
                 WHERE id = :id"
            )->execute([
                ':updated_by' => $userId,
                ':id' => $spdId,
            ]);

            $new = $this->findById($spdId) ?? $old;
            $this->historyModel->record(
                'spd_transactions',
                $spdId,
                (int)$old['division_id'],
                'QUEUED_FOR_PAYROLL',
                'APPROVED',
                'INCLUDED_IN_PAYROLL',
                'SPD Reimburse ditandai siap diproses oleh modul Payroll Phase 6',
                $old,
                $new,
                $userId
            );

            $this->db->commit();
            return ['old' => $old, 'new' => $new];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Reversal catatan pembayaran SPD (non-destruktif; tidak menghapus row payment_transactions).
     */
    public function reversePayment(int $paymentId, int $spdId, string $reason, int $userId): array
    {
        if (trim($reason) === '') {
            throw new RuntimeException('Alasan reversal catatan pembayaran wajib diisi.');
        }

        $this->db->beginTransaction();
        try {
            $stmtPay = $this->db->prepare('SELECT * FROM payment_transactions WHERE id = :id AND spd_id = :spd_id FOR UPDATE');
            $stmtPay->execute([':id' => $paymentId, ':spd_id' => $spdId]);
            $oldPay = $stmtPay->fetch();
            if (!$oldPay) {
                throw new RuntimeException('Transaksi pencatatan pembayaran tidak ditemukan.');
            }
            if ((string)$oldPay['status'] !== 'COMPLETED') {
                throw new RuntimeException('Transaksi ini sudah berstatus REVERSED.');
            }

            $stmtSpd = $this->db->prepare('SELECT * FROM spd_transactions WHERE id = :id FOR UPDATE');
            $stmtSpd->execute([':id' => $spdId]);
            $oldSpd = $stmtSpd->fetch();
            if (!$oldSpd) {
                throw new RuntimeException('Data SPD tidak ditemukan.');
            }
            if ($oldSpd['locked_by_payroll_id'] !== null || (PolicyModel::hasPhase6Schema() && !empty($oldSpd['locked_by_batch_id']))) {
                throw new RuntimeException('SPD sudah terkunci di batch payroll sehingga catatan pembayaran tidak dapat di-reverse di Phase 5.');
            }

            $this->db->prepare(
                "UPDATE payment_transactions
                 SET status = 'REVERSED',
                     reversed_by = :rev_by,
                     reversed_at = NOW(),
                     reversal_reason = :reason
                 WHERE id = :id"
            )->execute([
                ':rev_by' => $userId,
                ':reason' => trim($reason),
                ':id' => $paymentId,
            ]);

            if ((string)$oldPay['payment_type'] === 'SPD_ADVANCE_DISBURSEMENT') {
                $this->db->prepare(
                    "UPDATE spd_transactions SET status = 'APPROVED', disbursed_by = NULL, disbursed_at = NULL, updated_by = :uid WHERE id = :id"
                )->execute([':uid' => $userId, ':id' => $spdId]);
            } elseif ((string)$oldPay['payment_type'] === 'SPD_REIMBURSE_SEPARATE' && (string)$oldSpd['spd_category'] === 'REIMBURSE') {
                $this->db->prepare(
                    "UPDATE spd_transactions SET status = 'APPROVED', paid_by = NULL, paid_at = NULL, updated_by = :uid WHERE id = :id"
                )->execute([':uid' => $userId, ':id' => $spdId]);
            } elseif (in_array((string)$oldPay['payment_type'], ['SPD_ADVANCE_REFUND', 'SPD_REIMBURSE_SEPARATE'], true) && (string)$oldSpd['spd_category'] === 'ADVANCE') {
                $this->db->prepare(
                    "UPDATE spd_settlements SET settlement_status = 'READY_FOR_SETTLEMENT', updated_by = :uid WHERE spd_id = :spd_id"
                )->execute([':uid' => $userId, ':spd_id' => $spdId]);
                $this->db->prepare(
                    "UPDATE spd_transactions SET status = 'DISBURSED', paid_by = NULL, paid_at = NULL, updated_by = :uid WHERE id = :id"
                )->execute([':uid' => $userId, ':id' => $spdId]);
            }

            $newSpd = $this->findById($spdId) ?? $oldSpd;
            $this->historyModel->record(
                'payment_transactions',
                $paymentId,
                (int)$oldSpd['division_id'],
                'REVERSED',
                'COMPLETED',
                'REVERSED',
                trim($reason),
                $oldPay,
                $newSpd,
                $userId
            );

            $this->db->commit();
            return ['old' => $oldPay, 'new' => $newSpd];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function lockOpenPeriod(int $periodId, int $divisionId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM payroll_periods WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $periodId]);
        $period = $stmt->fetch();
        if (!$period) {
            throw new RuntimeException('Periode kerja tidak ditemukan.');
        }
        if ((int)$period['division_id'] !== $divisionId) {
            throw new RuntimeException('Periode kerja tidak sesuai dengan divisi karyawan.');
        }
        if ((string)$period['status'] !== 'OPEN') {
            throw new RuntimeException('Periode kerja sudah CLOSED.');
        }
        return $period;
    }

    private function validateActiveEmployee(int $employeeId, int $divisionId): array
    {
        $stmt = $this->db->prepare('SELECT id, division_id, employment_status FROM employees WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $employeeId]);
        $emp = $stmt->fetch();
        if (!$emp) {
            throw new RuntimeException('Karyawan tidak ditemukan.');
        }
        if ((int)$emp['division_id'] !== $divisionId) {
            throw new RuntimeException('Karyawan tidak terdaftar pada divisi ini.');
        }
        if ((string)$emp['employment_status'] !== 'ACTIVE') {
            throw new RuntimeException('Karyawan tidak berstatus ACTIVE.');
        }
        return $emp;
    }

    private function findLatestReversedPaymentId(int $spdId, string $paymentType): ?int
    {
        $stmt = $this->db->prepare(
            "SELECT id
             FROM payment_transactions
             WHERE spd_id = :spd_id AND payment_type = :pay_type AND status = 'REVERSED'
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([
            ':spd_id' => $spdId,
            ':pay_type' => $paymentType,
        ]);
        $val = $stmt->fetchColumn();
        return $val ? (int)$val : null;
    }

    private function normalizeDateTime(string $value): string
    {
        $ts = strtotime($value);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : date('Y-m-d H:i:s');
    }
}
