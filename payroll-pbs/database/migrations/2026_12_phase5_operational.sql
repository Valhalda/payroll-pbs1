-- ============================================================================
-- Migration Phase 5 — Operational Payroll Data Management
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
--
-- Kompatibel untuk MySQL 8.0+ dan MariaDB 10.4+ (XAMPP Windows).
-- Idempoten: aman dijalankan pada database Phase 4 yang sudah berisi data.
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Tabel Baru: attendance_records (Sumber Absensi Harian)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `work_date` DATE NOT NULL,
  `shift_code` VARCHAR(30) NOT NULL DEFAULT 'REGULER',
  `status` ENUM('HADIR', 'IZIN', 'SAKIT', 'CUTI', 'TIDAK_HADIR') NOT NULL DEFAULT 'HADIR',
  `check_in_time` TIME NULL DEFAULT NULL,
  `check_out_time` TIME NULL DEFAULT NULL,
  `work_duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `late_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_unpaid_absence` TINYINT(1) NOT NULL DEFAULT 0,
  `validation_status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT',
  `source_type` ENUM('MANUAL', 'IMPORT') NOT NULL DEFAULT 'MANUAL',
  `correction_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `last_correction_reason` TEXT NULL,
  `rejection_reason` TEXT NULL,
  `notes` TEXT NULL,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `validated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `validated_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_att_rec_emp_date` (`employee_id`, `work_date`),
  UNIQUE KEY `uq_att_rec_idempotency` (`idempotency_key`),
  KEY `idx_att_rec_period_div` (`payroll_period_id`, `division_id`, `validation_status`),
  KEY `idx_att_rec_div_date` (`division_id`, `work_date`),
  CONSTRAINT `fk_att_rec_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_att_rec_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_att_rec_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_att_rec_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_att_rec_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_att_rec_validated_by`
    FOREIGN KEY (`validated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Tabel Baru: operational_change_histories (Histori Append-Only Phase 5)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `operational_change_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` VARCHAR(60) NOT NULL,
  `entity_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NULL DEFAULT NULL,
  `action_type` VARCHAR(40) NOT NULL,
  `old_status` VARCHAR(40) NULL DEFAULT NULL,
  `new_status` VARCHAR(40) NULL DEFAULT NULL,
  `reason` TEXT NULL,
  `old_snapshot` LONGTEXT NULL,
  `new_snapshot` LONGTEXT NULL,
  `acted_by` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_op_hist_entity` (`entity_type`, `entity_id`, `created_at`),
  KEY `idx_op_hist_div` (`division_id`, `created_at`),
  CONSTRAINT `fk_op_hist_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_op_hist_actor`
    FOREIGN KEY (`acted_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Stored Procedure Idempoten untuk Ekstensi Kolom, Index & Constraint
-- ----------------------------------------------------------------------------
DROP PROCEDURE IF EXISTS `sp_migrate_phase5_operational`;

DELIMITER $$

CREATE PROCEDURE `sp_migrate_phase5_operational`()
BEGIN
  -- --------------------------------------------------------------------------
  -- A. payroll_periods
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND COLUMN_NAME = 'cutoff_date'
  ) THEN
    ALTER TABLE `payroll_periods` ADD COLUMN `cutoff_date` DATE NULL DEFAULT NULL AFTER `end_date`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `payroll_periods` ADD COLUMN `notes` TEXT NULL AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND COLUMN_NAME = 'closed_by'
  ) THEN
    ALTER TABLE `payroll_periods` ADD COLUMN `closed_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND COLUMN_NAME = 'closed_at'
  ) THEN
    ALTER TABLE `payroll_periods` ADD COLUMN `closed_at` TIMESTAMP NULL DEFAULT NULL AFTER `closed_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `payroll_periods` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods'
      AND CONSTRAINT_NAME = 'fk_payroll_periods_closed_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `payroll_periods`
      ADD CONSTRAINT `fk_payroll_periods_closed_by`
      FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods' AND INDEX_NAME = 'uq_payroll_periods_div_ym'
  ) THEN
    ALTER TABLE `payroll_periods` ADD UNIQUE KEY `uq_payroll_periods_div_ym` (`division_id`, `period_year`, `period_month`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'loan_limit'
  ) THEN
    ALTER TABLE `employees` ADD COLUMN `loan_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `archived_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_periods'
      AND CONSTRAINT_NAME = 'fk_payroll_periods_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `payroll_periods`
      ADD CONSTRAINT `fk_payroll_periods_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- B. attendance (rekap periode)
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'permission_days'
  ) THEN
    ALTER TABLE `attendance` ADD COLUMN `permission_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `sick_days`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'approved_days'
  ) THEN
    ALTER TABLE `attendance` ADD COLUMN `approved_days` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `absent_days`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `attendance` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attendance'
      AND CONSTRAINT_NAME = 'fk_attendance_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `attendance`
      ADD CONSTRAINT `fk_attendance_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- C. late_records
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'attendance_record_id'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `attendance_record_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `division_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'shift_code'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `shift_code` VARCHAR(30) NOT NULL DEFAULT 'REGULER' AFTER `late_date`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'status'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT' AFTER `is_locked`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'approved_by'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'approved_at'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `approved_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'rejection_reason'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `rejection_reason` TEXT NULL AFTER `approved_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'correction_reason'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `correction_reason` TEXT NULL AFTER `rejection_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'idempotency_key'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `idempotency_key` VARCHAR(120) NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `late_records` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND INDEX_NAME = 'uq_late_emp_date_shift'
  ) THEN
    ALTER TABLE `late_records` ADD UNIQUE KEY `uq_late_emp_date_shift` (`employee_id`, `late_date`, `shift_code`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND INDEX_NAME = 'uq_late_attendance_rec'
  ) THEN
    ALTER TABLE `late_records` ADD UNIQUE KEY `uq_late_attendance_rec` (`attendance_record_id`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records' AND INDEX_NAME = 'uq_late_idempotency'
  ) THEN
    ALTER TABLE `late_records` ADD UNIQUE KEY `uq_late_idempotency` (`idempotency_key`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records'
      AND CONSTRAINT_NAME = 'fk_late_attendance_rec' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `late_records`
      ADD CONSTRAINT `fk_late_attendance_rec`
      FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records'
      AND CONSTRAINT_NAME = 'fk_late_approved_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `late_records`
      ADD CONSTRAINT `fk_late_approved_by`
      FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'late_records'
      AND CONSTRAINT_NAME = 'fk_late_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `late_records`
      ADD CONSTRAINT `fk_late_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- D. absence_records
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'attendance_record_id'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `attendance_record_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `division_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'days_count'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `days_count` DECIMAL(4,2) NOT NULL DEFAULT 1.00 AFTER `absence_type`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'status'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT' AFTER `is_locked`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'approved_by'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'approved_at'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `approved_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'rejection_reason'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `rejection_reason` TEXT NULL AFTER `approved_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'correction_reason'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `correction_reason` TEXT NULL AFTER `rejection_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'idempotency_key'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `idempotency_key` VARCHAR(120) NULL DEFAULT NULL AFTER `reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `absence_records` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND INDEX_NAME = 'uq_absence_attendance_rec'
  ) THEN
    ALTER TABLE `absence_records` ADD UNIQUE KEY `uq_absence_attendance_rec` (`attendance_record_id`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records' AND INDEX_NAME = 'uq_absence_idempotency'
  ) THEN
    ALTER TABLE `absence_records` ADD UNIQUE KEY `uq_absence_idempotency` (`idempotency_key`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records'
      AND CONSTRAINT_NAME = 'fk_absence_attendance_rec' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `absence_records`
      ADD CONSTRAINT `fk_absence_attendance_rec`
      FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records'
      AND CONSTRAINT_NAME = 'fk_absence_approved_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `absence_records`
      ADD CONSTRAINT `fk_absence_approved_by`
      FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'absence_records'
      AND CONSTRAINT_NAME = 'fk_absence_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `absence_records`
      ADD CONSTRAINT `fk_absence_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- E. overtime_records (lintas tengah malam & time-range overlap)
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'start_time'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `start_time` TIME NULL DEFAULT NULL AFTER `overtime_date`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'end_time'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `end_time` TIME NULL DEFAULT NULL AFTER `start_time`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'is_overnight'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `is_overnight` TINYINT(1) NOT NULL DEFAULT 0 AFTER `end_time`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'start_at'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `start_at` DATETIME NULL DEFAULT NULL AFTER `is_overnight`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'end_at'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `end_at` DATETIME NULL DEFAULT NULL AFTER `start_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'duration_minutes'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `minutes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'status'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT' AFTER `is_locked`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'approved_by'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'approved_at'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `approved_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'rejection_reason'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `rejection_reason` TEXT NULL AFTER `approved_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'correction_reason'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `correction_reason` TEXT NULL AFTER `rejection_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'idempotency_key'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `idempotency_key` VARCHAR(120) NULL DEFAULT NULL AFTER `description`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `overtime_records` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND INDEX_NAME = 'idx_overtime_emp_range'
  ) THEN
    ALTER TABLE `overtime_records` ADD KEY `idx_overtime_emp_range` (`employee_id`, `start_at`, `end_at`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records' AND INDEX_NAME = 'uq_overtime_idempotency'
  ) THEN
    ALTER TABLE `overtime_records` ADD UNIQUE KEY `uq_overtime_idempotency` (`idempotency_key`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records'
      AND CONSTRAINT_NAME = 'fk_overtime_approved_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `overtime_records`
      ADD CONSTRAINT `fk_overtime_approved_by`
      FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'overtime_records'
      AND CONSTRAINT_NAME = 'fk_overtime_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `overtime_records`
      ADD CONSTRAINT `fk_overtime_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- F. spd_transactions & spd_settlements
  -- --------------------------------------------------------------------------
  ALTER TABLE `spd_transactions`
    MODIFY COLUMN `status` ENUM('DRAFT', 'APPROVED', 'REJECTED', 'DISBURSED', 'SETTLED', 'INCLUDED_IN_PAYROLL', 'PAID_SEPARATELY', 'CANCELLED') NOT NULL DEFAULT 'DRAFT';

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'actual_amount'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `actual_amount` DECIMAL(15,2) NULL DEFAULT NULL AFTER `amount`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'receipt_path'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `receipt_path` VARCHAR(255) NULL DEFAULT NULL AFTER `purpose`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `notes` TEXT NULL AFTER `receipt_path`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'approved_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `idempotency_key`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'approved_at'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `approved_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'rejected_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `rejected_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `approved_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'rejected_at'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `rejected_at` TIMESTAMP NULL DEFAULT NULL AFTER `rejected_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'rejection_reason'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `rejection_reason` TEXT NULL AFTER `rejected_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'disbursed_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `disbursed_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `rejection_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'disbursed_at'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `disbursed_at` TIMESTAMP NULL DEFAULT NULL AFTER `disbursed_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'paid_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `paid_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `disbursed_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'paid_at'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `paid_at` TIMESTAMP NULL DEFAULT NULL AFTER `paid_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'cancelled_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `cancelled_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `paid_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'cancelled_at'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancelled_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'cancel_reason'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `cancel_reason` TEXT NULL AFTER `cancelled_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_approved_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_approved_by` FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_rejected_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_rejected_by` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_disbursed_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_disbursed_by` FOREIGN KEY (`disbursed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_paid_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_paid_by` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_cancelled_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_transactions' AND CONSTRAINT_NAME = 'fk_spd_updated_by'
  ) THEN
    ALTER TABLE `spd_transactions` ADD CONSTRAINT `fk_spd_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- spd_settlements extensions
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'settlement_number'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `settlement_number` VARCHAR(60) NULL DEFAULT NULL AFTER `spd_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'receipt_path'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `receipt_path` VARCHAR(255) NULL DEFAULT NULL AFTER `variance_amount`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'settlement_date'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `settlement_date` DATE NULL DEFAULT NULL AFTER `settlement_status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'created_by'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `created_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `spd_settlements` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND INDEX_NAME = 'uq_spd_settlement_number'
  ) THEN
    ALTER TABLE `spd_settlements` ADD UNIQUE KEY `uq_spd_settlement_number` (`settlement_number`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND CONSTRAINT_NAME = 'fk_spd_settle_created_by'
  ) THEN
    ALTER TABLE `spd_settlements` ADD CONSTRAINT `fk_spd_settle_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'spd_settlements' AND CONSTRAINT_NAME = 'fk_spd_settle_updated_by'
  ) THEN
    ALTER TABLE `spd_settlements` ADD CONSTRAINT `fk_spd_settle_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- G. loans & loan_installments
  -- --------------------------------------------------------------------------
  ALTER TABLE `loans`
    MODIFY COLUMN `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
    MODIFY COLUMN `status` ENUM('DRAFT', 'SUBMITTED', 'ACTIVE', 'REJECTED', 'PAID_OFF', 'CANCELLED') NOT NULL DEFAULT 'DRAFT';

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'approval_status'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `approval_status` ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING' AFTER `status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'disbursement_status'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `disbursement_status` ENUM('PENDING', 'DISBURSED', 'CANCELLED') NOT NULL DEFAULT 'PENDING' AFTER `approval_status`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'start_payroll_period_id'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `start_payroll_period_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `division_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'loan_limit_snapshot'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `loan_limit_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `principal_amount`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'installment_scheme'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `installment_scheme` ENUM('FIXED_AMOUNT', 'PERCENTAGE_SALARY', 'MANUAL') NOT NULL DEFAULT 'FIXED_AMOUNT' AFTER `tenor_months`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'installment_value'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `installment_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000 AFTER `installment_scheme`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'reason'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `reason` TEXT NULL AFTER `remaining_balance`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'approved_at'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `approved_at` TIMESTAMP NULL DEFAULT NULL AFTER `approved_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'rejected_by'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `rejected_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `approved_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'rejected_at'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `rejected_at` TIMESTAMP NULL DEFAULT NULL AFTER `rejected_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'rejection_reason'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `rejection_reason` TEXT NULL AFTER `rejected_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'disbursed_by'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `disbursed_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `rejection_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'disbursed_at'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `disbursed_at` TIMESTAMP NULL DEFAULT NULL AFTER `disbursed_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'cancelled_by'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `cancelled_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `disbursed_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'cancelled_at'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancelled_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'cancel_reason'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `cancel_reason` TEXT NULL AFTER `cancelled_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'idempotency_key'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `idempotency_key` VARCHAR(120) NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'created_by'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `created_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `idempotency_key`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `loans` ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND INDEX_NAME = 'uq_loans_idempotency'
  ) THEN
    ALTER TABLE `loans` ADD UNIQUE KEY `uq_loans_idempotency` (`idempotency_key`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_start_period'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_start_period` FOREIGN KEY (`start_payroll_period_id`) REFERENCES `payroll_periods` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_rejected_by'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_rejected_by` FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_disbursed_by'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_disbursed_by` FOREIGN KEY (`disbursed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_cancelled_by'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_cancelled_by` FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_created_by'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loans' AND CONSTRAINT_NAME = 'fk_loans_updated_by'
  ) THEN
    ALTER TABLE `loans` ADD CONSTRAINT `fk_loans_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- loan_installments: izinkan payroll_period_id NULL untuk bulan masa depan + due_year/due_month
  ALTER TABLE `loan_installments`
    MODIFY COLUMN `payroll_period_id` BIGINT UNSIGNED NULL DEFAULT NULL;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loan_installments' AND COLUMN_NAME = 'due_year'
  ) THEN
    ALTER TABLE `loan_installments` ADD COLUMN `due_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `payroll_period_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loan_installments' AND COLUMN_NAME = 'due_month'
  ) THEN
    ALTER TABLE `loan_installments` ADD COLUMN `due_month` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `due_year`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loan_installments' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `loan_installments` ADD COLUMN `notes` VARCHAR(255) NULL DEFAULT NULL AFTER `paid_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'loan_installments' AND INDEX_NAME = 'idx_loan_inst_due_ym'
  ) THEN
    ALTER TABLE `loan_installments` ADD KEY `idx_loan_inst_due_ym` (`due_year`, `due_month`, `status`);
  END IF;

  -- --------------------------------------------------------------------------
  -- H. payment_transactions (referensi reversal & verifikasi pencatatan manual)
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND COLUMN_NAME = 'manual_verified_flag'
  ) THEN
    ALTER TABLE `payment_transactions` ADD COLUMN `manual_verified_flag` TINYINT(1) NOT NULL DEFAULT 1 AFTER `payment_date`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions' AND COLUMN_NAME = 'reference_payment_id'
  ) THEN
    ALTER TABLE `payment_transactions` ADD COLUMN `reference_payment_id` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `reversal_reason`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_transactions'
      AND CONSTRAINT_NAME = 'fk_payment_ref_parent' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `payment_transactions`
      ADD CONSTRAINT `fk_payment_ref_parent`
      FOREIGN KEY (`reference_payment_id`) REFERENCES `payment_transactions` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
END$$

DELIMITER ;

CALL `sp_migrate_phase5_operational`();

DROP PROCEDURE IF EXISTS `sp_migrate_phase5_operational`;
