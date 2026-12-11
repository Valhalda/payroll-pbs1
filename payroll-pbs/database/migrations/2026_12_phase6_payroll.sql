-- ============================================================================
-- Migration Phase 6 — Payroll Processing & Salary Finalization
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
--
-- Kompatibel untuk MySQL 8.0+ dan MariaDB 10.4+ (XAMPP Windows).
-- Idempoten: aman dijalankan berulang pada database Phase 5 yang sudah berisi data.
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabel Baru: loan_installment_reservations
--    Reservasi cicilan kasbon per batch & revisi (tidak memotong saldo kasbon
--    sebelum batch FINALIZED; menghindari unique conflict saat recalculate DRAFT)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loan_installment_reservations` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `revision_no` INT UNSIGNED NOT NULL,
  `payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `loan_id` BIGINT UNSIGNED NOT NULL,
  `installment_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `reservation_seq` INT UNSIGNED NOT NULL DEFAULT 1,
  `active_lock_installment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reserved_amount` DECIMAL(15,2) NOT NULL,
  `status` ENUM('RESERVED', 'APPLIED', 'RELEASED', 'REVERSED') NOT NULL DEFAULT 'RESERVED',
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loan_res_batch_rev_inst_gen` (`batch_id`, `revision_no`, `installment_id`, `reservation_seq`),
  UNIQUE KEY `uq_loan_res_active_inst` (`active_lock_installment_id`),
  KEY `idx_loan_res_loan_status` (`loan_id`, `status`),
  KEY `idx_loan_res_batch_rev_status` (`batch_id`, `revision_no`, `status`),
  KEY `idx_loan_res_payroll` (`payroll_id`),
  CONSTRAINT `chk_loan_res_amount` CHECK (`reserved_amount` > 0),
  CONSTRAINT `chk_loan_res_seq` CHECK (`reservation_seq` >= 1),
  CONSTRAINT `fk_loan_res_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_payroll`
    FOREIGN KEY (`payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_loan`
    FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_installment`
    FOREIGN KEY (`installment_id`) REFERENCES `loan_installments` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_res_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel Baru: payroll_snapshots
--    Snapshot JSON + SHA-256 terpisah untuk Draft Calculation, Final Batch,
--    dan Slip Gaji Resmi Karyawan (append-only untuk integritas audit).
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_snapshots` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `revision_no` INT UNSIGNED NOT NULL,
  `payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `target_payroll_key` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `snapshot_type` ENUM('CALCULATION_SNAPSHOT', 'FINAL_BATCH_SNAPSHOT', 'EMPLOYEE_SLIP_SNAPSHOT') NOT NULL,
  `snapshot_seq` INT UNSIGNED NOT NULL DEFAULT 1,
  `snapshot_json` LONGTEXT NOT NULL,
  `snapshot_hash` CHAR(64) NOT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payroll_snapshot_scope` (`batch_id`, `revision_no`, `snapshot_type`, `target_payroll_key`, `snapshot_seq`),
  KEY `idx_payroll_snapshots_payroll` (`payroll_id`, `snapshot_type`),
  KEY `idx_payroll_snapshots_div` (`division_id`, `batch_id`),
  CONSTRAINT `chk_payroll_snapshot_seq` CHECK (`snapshot_seq` >= 1),
  CONSTRAINT `fk_payroll_snap_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_snap_payroll`
    FOREIGN KEY (`payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_snap_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_snap_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Stored Procedure Idempoten untuk Ekstensi Kolom, Index & Constraint Phase 6
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `sp_migrate_phase6_payroll`;

DELIMITER $$

CREATE PROCEDURE `sp_migrate_phase6_payroll`()
BEGIN
  -- --------------------------------------------------------------------------
  -- A. payroll_batches
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'batch_code'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `batch_code` VARCHAR(60) NULL DEFAULT NULL AFTER `id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND INDEX_NAME = 'uq_payroll_batches_code'
  ) THEN
    ALTER TABLE `payroll_batches` ADD UNIQUE KEY `uq_payroll_batches_code` (`batch_code`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'payment_status'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `payment_status` ENUM('UNPAID', 'PARTIAL', 'PAID', 'REVERSED') NOT NULL DEFAULT 'UNPAID' AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'total_employer_bpjs'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `total_employer_bpjs` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total_net_pay`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'total_separate_spd_info'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `total_separate_spd_info` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total_employer_bpjs`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'reopened_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `reopened_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `paid_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'reopened_at'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `reopened_at` TIMESTAMP NULL DEFAULT NULL AFTER `reopened_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'reopen_reason'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `reopen_reason` TEXT NULL AFTER `reopened_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'locked_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `locked_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'created_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `created_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `revision_note`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND CONSTRAINT_NAME = 'fk_payroll_batches_reopened_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD CONSTRAINT `fk_payroll_batches_reopened_by` FOREIGN KEY (`reopened_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND CONSTRAINT_NAME = 'fk_payroll_batches_locked_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD CONSTRAINT `fk_payroll_batches_locked_by` FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND CONSTRAINT_NAME = 'fk_payroll_batches_created_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD CONSTRAINT `fk_payroll_batches_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_batches' AND CONSTRAINT_NAME = 'fk_payroll_batches_updated_by'
  ) THEN
    ALTER TABLE `payroll_batches` ADD CONSTRAINT `fk_payroll_batches_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- B. payrolls
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'prorate_ratio'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `prorate_ratio` DECIMAL(10,8) NOT NULL DEFAULT 1.00000000 AFTER `revision_no`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'active_span_days'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `active_span_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `prorate_ratio`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'total_period_days'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `total_period_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `active_span_days`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'effective_work_minutes'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `effective_work_minutes` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `total_period_days`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'bpjs_tk_employer'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `bpjs_tk_employer` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total_deductions`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'bpjs_kes_employer'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `bpjs_kes_employer` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `bpjs_tk_employer`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'separate_spd_amount'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `separate_spd_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `bpjs_kes_employer`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'payment_status'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `payment_status` ENUM('UNPAID', 'PAID', 'REVERSED') NOT NULL DEFAULT 'UNPAID' AFTER `net_pay`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'bank_account_snapshot'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `bank_account_snapshot` LONGTEXT NULL AFTER `payment_status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'calculation_meta'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `calculation_meta` LONGTEXT NULL AFTER `bank_account_snapshot`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payrolls' AND COLUMN_NAME = 'snapshot_hash'
  ) THEN
    ALTER TABLE `payrolls` ADD COLUMN `snapshot_hash` CHAR(64) NULL DEFAULT NULL AFTER `calculation_meta`;
  END IF;

  -- --------------------------------------------------------------------------
  -- C. payroll_items
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_items' AND COLUMN_NAME = 'component_group'
  ) THEN
    ALTER TABLE `payroll_items` ADD COLUMN `component_group` ENUM('FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION') NULL DEFAULT NULL AFTER `category`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_items' AND COLUMN_NAME = 'is_prorated'
  ) THEN
    ALTER TABLE `payroll_items` ADD COLUMN `is_prorated` TINYINT(1) NOT NULL DEFAULT 0 AFTER `amount`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_items' AND COLUMN_NAME = 'formula_note'
  ) THEN
    ALTER TABLE `payroll_items` ADD COLUMN `formula_note` VARCHAR(255) NULL DEFAULT NULL AFTER `source_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_items' AND COLUMN_NAME = 'sort_order'
  ) THEN
    ALTER TABLE `payroll_items` ADD COLUMN `sort_order` INT NOT NULL DEFAULT 0 AFTER `formula_note`;
  END IF;

  -- --------------------------------------------------------------------------
  -- D. payroll_status_histories
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_status_histories' AND COLUMN_NAME = 'total_employees_snapshot'
  ) THEN
    ALTER TABLE `payroll_status_histories` ADD COLUMN `total_employees_snapshot` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_status_histories' AND COLUMN_NAME = 'total_gross_snapshot'
  ) THEN
    ALTER TABLE `payroll_status_histories` ADD COLUMN `total_gross_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total_employees_snapshot`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_status_histories' AND COLUMN_NAME = 'total_deductions_snapshot'
  ) THEN
    ALTER TABLE `payroll_status_histories` ADD COLUMN `total_deductions_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `total_gross_snapshot`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_status_histories' AND COLUMN_NAME = 'snapshot_hash'
  ) THEN
    ALTER TABLE `payroll_status_histories` ADD COLUMN `snapshot_hash` CHAR(64) NULL DEFAULT NULL AFTER `total_net_pay_snapshot`;
  END IF;

  -- --------------------------------------------------------------------------
  -- E. payment_transactions
  -- --------------------------------------------------------------------------
  ALTER TABLE `payment_transactions`
    MODIFY COLUMN `payment_type` ENUM(
      'PAYROLL_TRANSFER',
      'PAYROLL_REVERSAL',
      'SPD_REIMBURSE_SEPARATE',
      'SPD_ADVANCE_DISBURSEMENT',
      'SPD_ADVANCE_REFUND',
      'LOAN_DISBURSEMENT',
      'LOAN_MANUAL_REPAYMENT'
    ) NOT NULL;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND COLUMN_NAME = 'batch_revision_no'
  ) THEN
    ALTER TABLE `payment_transactions` ADD COLUMN `batch_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `batch_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND COLUMN_NAME = 'is_reversal'
  ) THEN
    ALTER TABLE `payment_transactions` ADD COLUMN `is_reversal` TINYINT(1) NOT NULL DEFAULT 0 AFTER `direction`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND INDEX_NAME = 'idx_payment_payroll_type_status'
  ) THEN
    ALTER TABLE `payment_transactions` ADD KEY `idx_payment_payroll_type_status` (`payroll_id`, `payment_type`, `status`);
  END IF;

  -- --------------------------------------------------------------------------
  -- F. Batch Lock Columns di Tabel Operasional (Tanpa mengubah is_locked Phase 5)
  -- --------------------------------------------------------------------------
  -- F.1 overtime_records
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'locked_by_batch_id'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `is_locked`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'locked_by_payroll_id'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_batch_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'locked_revision_no'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_payroll_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND CONSTRAINT_NAME = 'fk_overtime_locked_batch'
  ) THEN
    ALTER TABLE `overtime_records` ADD CONSTRAINT `fk_overtime_locked_batch` FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND CONSTRAINT_NAME = 'fk_overtime_locked_payroll'
  ) THEN
    ALTER TABLE `overtime_records` ADD CONSTRAINT `fk_overtime_locked_payroll` FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;

  -- F.2 late_records
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'locked_by_batch_id'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `is_locked`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'locked_by_payroll_id'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_batch_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'locked_revision_no'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_payroll_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND CONSTRAINT_NAME = 'fk_late_locked_batch'
  ) THEN
    ALTER TABLE `late_records` ADD CONSTRAINT `fk_late_locked_batch` FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND CONSTRAINT_NAME = 'fk_late_locked_payroll'
  ) THEN
    ALTER TABLE `late_records` ADD CONSTRAINT `fk_late_locked_payroll` FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;

  -- F.3 absence_records
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'locked_by_batch_id'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `is_locked`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'locked_by_payroll_id'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_batch_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'locked_revision_no'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_payroll_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND CONSTRAINT_NAME = 'fk_absence_locked_batch'
  ) THEN
    ALTER TABLE `absence_records` ADD CONSTRAINT `fk_absence_locked_batch` FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND CONSTRAINT_NAME = 'fk_absence_locked_payroll'
  ) THEN
    ALTER TABLE `absence_records` ADD CONSTRAINT `fk_absence_locked_payroll` FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;

  -- F.4 spd_transactions (sudah memiliki locked_by_payroll_id)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'locked_by_batch_id'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_payroll_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'locked_revision_no'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_batch_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_locked_batch'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_locked_batch` FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;

  -- F.5 spd_settlements (sudah memiliki locked_by_payroll_id)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'locked_by_batch_id'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_payroll_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'locked_revision_no'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL AFTER `locked_by_batch_id`;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND CONSTRAINT_NAME = 'fk_spd_settle_locked_batch'
  ) THEN
    ALTER TABLE `spd_settlements` ADD CONSTRAINT `fk_spd_settle_locked_batch` FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
  END IF;

  -- Backfill batch_code untuk batch existing jika ada
  UPDATE `payroll_batches`
  SET `batch_code` = CONCAT('PAY-', `division_id`, '-', `payroll_period_id`, '-', LPAD(`id`, 4, '0'))
  WHERE `batch_code` IS NULL OR `batch_code` = '';
END$$

DELIMITER ;

CALL `sp_migrate_phase6_payroll`();

DROP PROCEDURE IF EXISTS `sp_migrate_phase6_payroll`;
