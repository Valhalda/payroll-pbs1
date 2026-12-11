-- ============================================================================
-- Migration Phase 3 — Penambahan Kolom Manajemen Data Karyawan
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
--
-- Kompatibel untuk MySQL 8.0+ dan MariaDB 10.4+ (XAMPP Windows).
-- Idempoten: aman dijalankan ulang tanpa menimpa atau menghapus data lama.
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS `sp_migrate_phase3_employees`;

DELIMITER $$

CREATE PROCEDURE `sp_migrate_phase3_employees`()
BEGIN
  -- 1. department
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'department'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `department` VARCHAR(100) NULL DEFAULT NULL AFTER `division_id`;
  END IF;

  -- 2. photo_path
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'photo_path'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `photo_path` VARCHAR(255) NULL DEFAULT NULL AFTER `full_name`;
  END IF;

  -- 3. birth_place
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'birth_place'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `birth_place` VARCHAR(100) NULL DEFAULT NULL AFTER `photo_path`;
  END IF;

  -- 4. birth_date
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'birth_date'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `birth_date` DATE NULL DEFAULT NULL AFTER `birth_place`;
  END IF;

  -- 5. gender
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'gender'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `gender` ENUM('L', 'P') NULL DEFAULT NULL AFTER `birth_date`;
  END IF;

  -- 6. email (opsional NULL, unik jika diisi)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'email'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `email` VARCHAR(120) NULL DEFAULT NULL AFTER `phone`;
  END IF;

  -- 7. npwp
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'npwp'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `npwp` VARCHAR(30) NULL DEFAULT NULL AFTER `email`;
  END IF;

  -- 8. ptkp_status (NULL sampai dikonfirmasi, tidak otomatis TK/0)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'ptkp_status'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `ptkp_status` ENUM('TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3') NULL DEFAULT NULL AFTER `npwp`;
  END IF;

  -- 9. contract_type (NULL untuk data lama, wajib untuk karyawan baru)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'contract_type'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `contract_type` ENUM('PKWT', 'PKWTT') NULL DEFAULT NULL AFTER `position`;
  END IF;

  -- 10. contract_end_date (wajib jika PKWT, boleh NULL jika PKWTT)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'contract_end_date'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `contract_end_date` DATE NULL DEFAULT NULL AFTER `join_date`;
  END IF;

  -- 11. archived_at
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archived_at'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `archived_at` TIMESTAMP NULL DEFAULT NULL AFTER `employment_status`;
  END IF;

  -- 12. archived_by
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND COLUMN_NAME = 'archived_by'
  ) THEN
    ALTER TABLE `employees`
      ADD COLUMN `archived_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `archived_at`;
  END IF;

  -- Unique Index untuk email (NULL diperbolehkan ganda oleh MySQL/MariaDB, non-NULL wajib unik)
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND INDEX_NAME = 'uq_employees_email'
  ) THEN
    ALTER TABLE `employees` ADD UNIQUE KEY `uq_employees_email` (`email`);
  END IF;

  -- Index departemen & jabatan
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND INDEX_NAME = 'idx_employees_dept_pos'
  ) THEN
    ALTER TABLE `employees` ADD KEY `idx_employees_dept_pos` (`department`, `position`);
  END IF;

  -- Index jenis kontrak & status karyawan
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employees' AND INDEX_NAME = 'idx_employees_contract'
  ) THEN
    ALTER TABLE `employees` ADD KEY `idx_employees_contract` (`contract_type`, `employment_status`);
  END IF;

  -- Foreign key archived_by -> users(id) ON DELETE RESTRICT ON UPDATE CASCADE
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'employees'
      AND CONSTRAINT_NAME = 'fk_employees_archived_by'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `employees`
      ADD CONSTRAINT `fk_employees_archived_by`
      FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;
END$$

DELIMITER ;

CALL `sp_migrate_phase3_employees`();

DROP PROCEDURE IF EXISTS `sp_migrate_phase3_employees`;
