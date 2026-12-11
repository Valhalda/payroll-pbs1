-- ============================================================================
-- Migration Phase 4 — Master Komponen Gaji, Komponen Karyawan & Kebijakan Payroll
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
--
-- Kompatibel untuk MySQL 8.0+ dan MariaDB 10.4+ (XAMPP Windows).
-- Idempoten: aman dijalankan ulang tanpa menimpa atau menghapus data Phase 1-3.
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS `sp_migrate_phase4_salary_policies`;

DELIMITER $$

CREATE PROCEDURE `sp_migrate_phase4_salary_policies`()
BEGIN
  DECLARE v_dir_id BIGINT UNSIGNED DEFAULT NULL;
  DECLARE v_int_id BIGINT UNSIGNED DEFAULT NULL;
  DECLARE v_eks_id BIGINT UNSIGNED DEFAULT NULL;

  SELECT `id` INTO v_dir_id FROM `users` WHERE `role` = 'DIREKTUR' ORDER BY `id` ASC LIMIT 1;
  IF v_dir_id IS NULL THEN
    SELECT `id` INTO v_dir_id FROM `users` ORDER BY `id` ASC LIMIT 1;
  END IF;
  SELECT `id` INTO v_int_id FROM `users` WHERE `role` = 'INTERIOR' ORDER BY `id` ASC LIMIT 1;
  SELECT `id` INTO v_eks_id FROM `users` WHERE `role` = 'EKSTERIOR' ORDER BY `id` ASC LIMIT 1;
  IF v_int_id IS NULL THEN SET v_int_id = v_dir_id; END IF;
  IF v_eks_id IS NULL THEN SET v_eks_id = v_dir_id; END IF;

  -- --------------------------------------------------------------------------
  -- 1. Ekstensi tabel salary_component_types (Modul A)
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'division_id'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `division_id` TINYINT UNSIGNED NULL DEFAULT NULL AFTER `id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'scope_key'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `scope_key` VARCHAR(20) NOT NULL DEFAULT 'GLOBAL' AFTER `division_id`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'component_group'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `component_group` ENUM('FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION') NOT NULL DEFAULT 'VARIABLE_EARNING' AFTER `category`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'calculation_method'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `calculation_method` ENUM('FIXED', 'VARIABLE', 'FORMULA', 'PERCENTAGE', 'ATTENDANCE_BASED', 'LOAN_BASED') NOT NULL DEFAULT 'FIXED' AFTER `is_fixed`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'description'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `description` TEXT NULL AFTER `calculation_method`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'is_active'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `is_active` TINYINT(1) NOT NULL DEFAULT 1 AFTER `is_system`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `notes` TEXT NULL AFTER `sort_order`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'created_by'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `created_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  -- Sinkronisasi scope_key untuk baris yang sudah ada
  UPDATE `salary_component_types`
  SET `scope_key` = CASE
    WHEN `division_id` IS NULL THEN 'GLOBAL'
    ELSE CONCAT('DIV_', `division_id`)
  END
  WHERE `scope_key` = '' OR (`division_id` IS NOT NULL AND `scope_key` = 'GLOBAL');

  -- Ganti unique index lama (code) dengan unique index scoped (scope_key, code)
  -- agar komponen global dan komponen khusus divisi tidak bentrok
  IF EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND INDEX_NAME = 'uq_salary_component_types_code'
  ) THEN
    ALTER TABLE `salary_component_types` DROP INDEX `uq_salary_component_types_code`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND INDEX_NAME = 'uq_salary_component_types_scope_code'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD UNIQUE KEY `uq_salary_component_types_scope_code` (`scope_key`, `code`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types' AND INDEX_NAME = 'idx_salary_component_types_div_active'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD KEY `idx_salary_component_types_div_active` (`division_id`, `is_active`, `category`, `sort_order`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types'
      AND CONSTRAINT_NAME = 'fk_sal_comp_types_division' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD CONSTRAINT `fk_sal_comp_types_division`
      FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types'
      AND CONSTRAINT_NAME = 'fk_sal_comp_types_created_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD CONSTRAINT `fk_sal_comp_types_created_by`
      FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_component_types'
      AND CONSTRAINT_NAME = 'fk_sal_comp_types_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `salary_component_types`
      ADD CONSTRAINT `fk_sal_comp_types_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- Backfill component_group & calculation_method komponen sistem Phase 2 (SPD_GANTUNGAN tetap DEDUCTION, SPD_REIMBURSE tetap EARNING)
  UPDATE `salary_component_types`
  SET `component_group` = 'FIXED_EARNING', `calculation_method` = 'FIXED'
  WHERE `code` IN ('GAJI_POKOK', 'KINERJA', 'TRANSPORT', 'MAKAN') AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'VARIABLE_EARNING', `calculation_method` = 'VARIABLE'
  WHERE `code` IN ('INSENTIF', 'SPD_REIMBURSE') AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'VARIABLE_EARNING', `calculation_method` = 'FORMULA'
  WHERE `code` = 'LEMBUR' AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'DEDUCTION', `calculation_method` = 'ATTENDANCE_BASED'
  WHERE `code` IN ('POT_ABSEN', 'POT_TELAT') AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'DEDUCTION', `calculation_method` = 'PERCENTAGE'
  WHERE `code` IN ('BPJS_TK', 'BPJS_KES') AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'DEDUCTION', `calculation_method` = 'LOAN_BASED'
  WHERE `code` = 'KASBON' AND `division_id` IS NULL;

  UPDATE `salary_component_types`
  SET `component_group` = 'DEDUCTION', `calculation_method` = 'VARIABLE'
  WHERE `code` = 'SPD_GANTUNGAN' AND `division_id` IS NULL;

  -- Tambahkan komponen sistem PPH21 jika belum ada
  INSERT INTO `salary_component_types` (
    `division_id`, `scope_key`, `code`, `name`, `category`, `component_group`,
    `is_fixed`, `calculation_method`, `description`, `is_system`, `is_active`, `sort_order`, `created_by`
  )
  SELECT NULL, 'GLOBAL', 'PPH21', 'Potongan PPh21', 'DEDUCTION', 'DEDUCTION',
         0, 'FORMULA', 'Potongan pajak penghasilan PPh21 (perlu validasi kebijakan perusahaan & konsultan pajak)',
         1, 1, 115, v_dir_id
  FROM DUAL
  WHERE NOT EXISTS (
    SELECT 1 FROM `salary_component_types` WHERE `scope_key` = 'GLOBAL' AND `code` = 'PPH21'
  );

  -- --------------------------------------------------------------------------
  -- 2. Ekstensi employee_salary_components + tabel histori append-only (Modul B)
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD COLUMN `notes` TEXT NULL AFTER `is_active`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components' AND COLUMN_NAME = 'created_by'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD COLUMN `created_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components' AND INDEX_NAME = 'idx_emp_sal_comp_dates'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD KEY `idx_emp_sal_comp_dates` (`employee_id`, `component_type_id`, `effective_from`, `effective_to`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components'
      AND CONSTRAINT_NAME = 'fk_emp_sal_comp_created_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD CONSTRAINT `fk_emp_sal_comp_created_by`
      FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'employee_salary_components'
      AND CONSTRAINT_NAME = 'fk_emp_sal_comp_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `employee_salary_components`
      ADD CONSTRAINT `fk_emp_sal_comp_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- --------------------------------------------------------------------------
  -- 3. Ekstensi payroll_policies (Modul C)
  --    Catatan: late_work_minutes_monthly bernilai NULL default dan harus
  --    dikonfigurasi serta divalidasi secara eksplisit (tidak dikunci 12480).
  -- --------------------------------------------------------------------------
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'late_work_minutes_monthly'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `late_work_minutes_monthly` INT UNSIGNED NULL DEFAULT NULL AFTER `default_work_hours_per_day`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'late_minutes_validated'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `late_minutes_validated` TINYINT(1) NOT NULL DEFAULT 0 AFTER `late_work_minutes_monthly`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'late_base_components'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `late_base_components` LONGTEXT NULL AFTER `late_minutes_validated`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'late_policy_notes'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `late_policy_notes` TEXT NULL AFTER `late_base_components`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'absence_fixed_components'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `absence_fixed_components` LONGTEXT NULL AFTER `absence_divisor`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'absence_bonus_enabled'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `absence_bonus_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `absence_fixed_components`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'bpjs_tk_base_components'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `bpjs_tk_base_components` LONGTEXT NULL AFTER `bpjs_tk_comp_value`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'bpjs_kes_base_components'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `bpjs_kes_base_components` LONGTEXT NULL AFTER `bpjs_kes_comp_value`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'bpjs_notes'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `bpjs_notes` TEXT NULL AFTER `bpjs_salary_cap_max`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_enabled'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_enabled` TINYINT(1) NOT NULL DEFAULT 0 AFTER `bpjs_notes`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_method'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_method` ENUM('NONE', 'TER_PP58_2023', 'PROGRESSIVE_PASAL_17', 'FLAT_PERCENTAGE', 'MANUAL') NOT NULL DEFAULT 'NONE' AFTER `pph21_enabled`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_use_ptkp'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_use_ptkp` TINYINT(1) NOT NULL DEFAULT 1 AFTER `pph21_method`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_params'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_params` LONGTEXT NULL AFTER `pph21_use_ptkp`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_needs_validation'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_needs_validation` TINYINT(1) NOT NULL DEFAULT 1 AFTER `pph21_params`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_validated_by'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_validated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `pph21_needs_validation`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_validated_at'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_validated_at` TIMESTAMP NULL DEFAULT NULL AFTER `pph21_validated_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'pph21_notes'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `pph21_notes` TEXT NULL AFTER `pph21_validated_at`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'notes'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `notes` TEXT NULL AFTER `is_active`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies' AND COLUMN_NAME = 'updated_by'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD COLUMN `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL AFTER `created_by`;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies'
      AND CONSTRAINT_NAME = 'fk_payroll_policies_pph21_val' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD CONSTRAINT `fk_payroll_policies_pph21_val`
      FOREIGN KEY (`pph21_validated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payroll_policies'
      AND CONSTRAINT_NAME = 'fk_payroll_policies_updated_by' AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    ALTER TABLE `payroll_policies`
      ADD CONSTRAINT `fk_payroll_policies_updated_by`
      FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
      ON DELETE RESTRICT ON UPDATE CASCADE;
  END IF;

  -- Backfill konfigurasi JSON default untuk kebijakan yang sudah ada bila masih NULL
  UPDATE `payroll_policies`
  SET
    `late_base_components` = COALESCE(`late_base_components`, '["KINERJA","TRANSPORT","MAKAN"]'),
    `absence_fixed_components` = COALESCE(`absence_fixed_components`, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]'),
    `absence_bonus_enabled` = 0,
    `bpjs_tk_base_components` = COALESCE(`bpjs_tk_base_components`, '["GAJI_POKOK"]'),
    `bpjs_kes_base_components` = COALESCE(`bpjs_kes_base_components`, '["GAJI_POKOK"]'),
    `pph21_params` = COALESCE(`pph21_params`, '{"flat_rate_percent":0,"ter_category_default":"A"}')
  WHERE `late_base_components` IS NULL
     OR `absence_fixed_components` IS NULL
     OR `bpjs_tk_base_components` IS NULL
     OR `bpjs_kes_base_components` IS NULL
     OR `pph21_params` IS NULL;

  -- Seed kebijakan awal per divisi (INTERIOR & EKSTERIOR) agar tiap divisi independen
  INSERT INTO `payroll_policies` (
    `division_id`, `policy_name`, `effective_from`, `effective_to`,
    `default_work_hours_per_day`, `late_work_minutes_monthly`, `late_minutes_validated`,
    `late_base_components`, `late_policy_notes`,
    `absence_divisor`, `absence_fixed_components`, `absence_bonus_enabled`,
    `overtime_multiplier`, `overtime_divisor`, `overtime_base_code`,
    `rounding_mode`, `rounding_scope`,
    `bpjs_tk_enabled`, `bpjs_tk_mode`, `bpjs_tk_emp_value`, `bpjs_tk_comp_value`, `bpjs_tk_base_components`,
    `bpjs_kes_enabled`, `bpjs_kes_mode`, `bpjs_kes_emp_value`, `bpjs_kes_comp_value`, `bpjs_kes_base_components`,
    `bpjs_salary_cap_max`, `pph21_enabled`, `pph21_method`, `pph21_use_ptkp`, `pph21_params`, `pph21_needs_validation`,
    `is_active`, `created_by`
  )
  SELECT
    1, 'Kebijakan Payroll Divisi Interior', '2026-01-01', NULL,
    8.00, NULL, 0,
    '["KINERJA","TRANSPORT","MAKAN"]', 'Menit kerja bulanan mengacu pada parameter periode dinamis kecuali ditetapkan & divalidasi.',
    26, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]', 0,
    1.5000, 173, 'GAJI_POKOK',
    'NONE', 'NET_PAY_ONLY',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0.00, 0, 'NONE', 1, '{"flat_rate_percent":0,"ter_category_default":"A"}', 1,
    1, v_int_id
  FROM DUAL
  WHERE NOT EXISTS (
    SELECT 1 FROM `payroll_policies` WHERE `division_id` = 1 AND `is_active` = 1
  );

  INSERT INTO `payroll_policies` (
    `division_id`, `policy_name`, `effective_from`, `effective_to`,
    `default_work_hours_per_day`, `late_work_minutes_monthly`, `late_minutes_validated`,
    `late_base_components`, `late_policy_notes`,
    `absence_divisor`, `absence_fixed_components`, `absence_bonus_enabled`,
    `overtime_multiplier`, `overtime_divisor`, `overtime_base_code`,
    `rounding_mode`, `rounding_scope`,
    `bpjs_tk_enabled`, `bpjs_tk_mode`, `bpjs_tk_emp_value`, `bpjs_tk_comp_value`, `bpjs_tk_base_components`,
    `bpjs_kes_enabled`, `bpjs_kes_mode`, `bpjs_kes_emp_value`, `bpjs_kes_comp_value`, `bpjs_kes_base_components`,
    `bpjs_salary_cap_max`, `pph21_enabled`, `pph21_method`, `pph21_use_ptkp`, `pph21_params`, `pph21_needs_validation`,
    `is_active`, `created_by`
  )
  SELECT
    2, 'Kebijakan Payroll Divisi Eksterior', '2026-01-01', NULL,
    8.00, NULL, 0,
    '["KINERJA","TRANSPORT","MAKAN"]', 'Menit kerja bulanan mengacu pada parameter periode dinamis kecuali ditetapkan & divalidasi.',
    26, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]', 0,
    1.5000, 173, 'GAJI_POKOK',
    'NONE', 'NET_PAY_ONLY',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0.00, 0, 'NONE', 1, '{"flat_rate_percent":0,"ter_category_default":"A"}', 1,
    1, v_eks_id
  FROM DUAL
  WHERE NOT EXISTS (
    SELECT 1 FROM `payroll_policies` WHERE `division_id` = 2 AND `is_active` = 1
  );
END$$

DELIMITER ;

CALL `sp_migrate_phase4_salary_policies`();

DROP PROCEDURE IF EXISTS `sp_migrate_phase4_salary_policies`;

-- ----------------------------------------------------------------------------
-- 4. Tabel baru append-only: employee_salary_component_histories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employee_salary_component_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_salary_component_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `component_type_id` INT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `action_type` ENUM('CREATED', 'UPDATED', 'DEACTIVATED') NOT NULL,
  `old_amount` DECIMAL(15,2) NULL DEFAULT NULL,
  `new_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL DEFAULT NULL,
  `reason` TEXT NULL,
  `acted_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_emp_sal_hist_emp` (`employee_id`, `component_type_id`, `created_at`),
  KEY `idx_emp_sal_hist_div` (`division_id`, `created_at`),
  CONSTRAINT `fk_emp_sal_hist_comp`
    FOREIGN KEY (`employee_salary_component_id`) REFERENCES `employee_salary_components` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_hist_emp`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_hist_type`
    FOREIGN KEY (`component_type_id`) REFERENCES `salary_component_types` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_hist_div`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_hist_actor`
    FOREIGN KEY (`acted_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Tabel baru append-only: payroll_policy_histories
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_policy_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `policy_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NULL DEFAULT NULL,
  `version_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `old_snapshot` LONGTEXT NULL,
  `new_snapshot` LONGTEXT NOT NULL,
  `change_reason` TEXT NULL,
  `changed_by` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_policy_hist_policy` (`policy_id`, `version_no`, `created_at`),
  KEY `idx_policy_hist_div` (`division_id`, `created_at`),
  CONSTRAINT `fk_policy_hist_policy`
    FOREIGN KEY (`policy_id`) REFERENCES `payroll_policies` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_policy_hist_div`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_policy_hist_actor`
    FOREIGN KEY (`changed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
