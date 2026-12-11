-- ============================================================================
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
-- Phase 2 Database Schema (23 Tables, InnoDB, utf8mb4)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `payroll_pbs`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `payroll_pbs`;

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- ----------------------------------------------------------------------------
-- 1. divisions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `divisions` (
  `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `description` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_divisions_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. users
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NULL,
  `username` VARCHAR(60) NOT NULL,
  `email` VARCHAR(120) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `role` ENUM('INTERIOR', 'EKSTERIOR', 'DIREKTUR') NOT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_division` (`role`, `division_id`),
  CONSTRAINT `fk_users_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. employees
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employees` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `department` VARCHAR(100) NULL DEFAULT NULL,
  `nik` VARCHAR(40) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `photo_path` VARCHAR(255) NULL DEFAULT NULL,
  `birth_place` VARCHAR(100) NULL DEFAULT NULL,
  `birth_date` DATE NULL DEFAULT NULL,
  `gender` ENUM('L', 'P') NULL DEFAULT NULL,
  `position` VARCHAR(100) NOT NULL,
  `contract_type` ENUM('PKWT', 'PKWTT') NULL DEFAULT NULL,
  `join_date` DATE NOT NULL,
  `contract_end_date` DATE NULL DEFAULT NULL,
  `employment_status` ENUM('ACTIVE', 'RESIGNED', 'INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  `archived_at` TIMESTAMP NULL DEFAULT NULL,
  `archived_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `loan_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `bpjs_tk_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `bpjs_kes_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `phone` VARCHAR(30) NULL,
  `email` VARCHAR(120) NULL DEFAULT NULL,
  `npwp` VARCHAR(30) NULL DEFAULT NULL,
  `ptkp_status` ENUM('TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3') NULL DEFAULT NULL,
  `address` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_employees_nik` (`nik`),
  UNIQUE KEY `uq_employees_email` (`email`),
  KEY `idx_employees_division_status` (`division_id`, `employment_status`),
  KEY `idx_employees_dept_pos` (`department`, `position`),
  KEY `idx_employees_contract` (`contract_type`, `employment_status`),
  CONSTRAINT `chk_employees_loan_limit` CHECK (`loan_limit` >= 0),
  CONSTRAINT `fk_employees_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_employees_archived_by`
    FOREIGN KEY (`archived_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. bank_accounts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `bank_accounts` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `bank_name` VARCHAR(80) NOT NULL,
  `account_holder_name` VARCHAR(120) NOT NULL,
  `account_number` VARCHAR(60) NOT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 1,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_bank_accounts_bank_number` (`bank_name`, `account_number`),
  KEY `idx_bank_accounts_employee_primary` (`employee_id`, `is_primary`, `is_active`),
  CONSTRAINT `fk_bank_accounts_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. salary_component_types
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `salary_component_types` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NULL DEFAULT NULL,
  `scope_key` VARCHAR(20) NOT NULL DEFAULT 'GLOBAL',
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(100) NOT NULL,
  `category` ENUM('EARNING', 'DEDUCTION') NOT NULL,
  `component_group` ENUM('FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION') NOT NULL DEFAULT 'VARIABLE_EARNING',
  `is_fixed` TINYINT(1) NOT NULL DEFAULT 0,
  `calculation_method` ENUM('FIXED', 'VARIABLE', 'FORMULA', 'PERCENTAGE', 'ATTENDANCE_BASED', 'LOAN_BASED') NOT NULL DEFAULT 'FIXED',
  `description` TEXT NULL,
  `is_system` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_salary_component_types_scope_code` (`scope_key`, `code`),
  KEY `idx_salary_component_types_category` (`category`, `is_fixed`),
  KEY `idx_salary_component_types_div_active` (`division_id`, `is_active`, `category`, `sort_order`),
  CONSTRAINT `fk_sal_comp_types_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sal_comp_types_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_sal_comp_types_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. employee_salary_components
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employee_salary_components` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `component_type_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_emp_sal_comp_lookup` (`employee_id`, `component_type_id`, `is_active`),
  KEY `idx_emp_sal_comp_dates` (`employee_id`, `component_type_id`, `effective_from`, `effective_to`),
  CONSTRAINT `chk_emp_sal_comp_amount` CHECK (`amount` >= 0),
  CONSTRAINT `fk_emp_sal_comp_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_comp_type`
    FOREIGN KEY (`component_type_id`) REFERENCES `salary_component_types` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_comp_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_emp_sal_comp_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. payroll_policies
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_policies` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NULL DEFAULT NULL,
  `policy_name` VARCHAR(120) NOT NULL,
  `effective_from` DATE NOT NULL,
  `effective_to` DATE NULL DEFAULT NULL,
  `default_work_hours_per_day` DECIMAL(4,2) NOT NULL DEFAULT 8.00,
  `late_work_minutes_monthly` INT UNSIGNED NULL DEFAULT NULL,
  `late_minutes_validated` TINYINT(1) NOT NULL DEFAULT 0,
  `late_base_components` LONGTEXT NULL,
  `late_policy_notes` TEXT NULL,
  `absence_divisor` INT UNSIGNED NOT NULL DEFAULT 26,
  `absence_fixed_components` LONGTEXT NULL,
  `absence_bonus_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `overtime_multiplier` DECIMAL(6,4) NOT NULL DEFAULT 1.5000,
  `overtime_divisor` INT UNSIGNED NOT NULL DEFAULT 173,
  `overtime_base_code` VARCHAR(50) NOT NULL DEFAULT 'GAJI_POKOK',
  `rounding_mode` ENUM('NONE', 'ROUND_1', 'ROUND_100', 'ROUND_1000', 'FLOOR_100', 'CEIL_100') NOT NULL DEFAULT 'NONE',
  `rounding_scope` ENUM('NET_PAY_ONLY', 'PER_ITEM') NOT NULL DEFAULT 'NET_PAY_ONLY',
  `bpjs_tk_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `bpjs_tk_mode` ENUM('FIXED', 'PERCENTAGE') NOT NULL DEFAULT 'FIXED',
  `bpjs_tk_emp_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `bpjs_tk_comp_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `bpjs_tk_base_components` LONGTEXT NULL,
  `bpjs_kes_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `bpjs_kes_mode` ENUM('FIXED', 'PERCENTAGE') NOT NULL DEFAULT 'FIXED',
  `bpjs_kes_emp_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `bpjs_kes_comp_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `bpjs_kes_base_components` LONGTEXT NULL,
  `bpjs_salary_cap_max` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `bpjs_notes` TEXT NULL,
  `pph21_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  `pph21_method` ENUM('NONE', 'TER_PP58_2023', 'PROGRESSIVE_PASAL_17', 'FLAT_PERCENTAGE', 'MANUAL') NOT NULL DEFAULT 'NONE',
  `pph21_use_ptkp` TINYINT(1) NOT NULL DEFAULT 1,
  `pph21_params` LONGTEXT NULL,
  `pph21_needs_validation` TINYINT(1) NOT NULL DEFAULT 1,
  `pph21_validated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `pph21_validated_at` TIMESTAMP NULL DEFAULT NULL,
  `pph21_notes` TEXT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payroll_policies_lookup` (`division_id`, `is_active`, `effective_from`),
  CONSTRAINT `chk_policy_work_hours` CHECK (`default_work_hours_per_day` > 0),
  CONSTRAINT `chk_policy_absence_divisor` CHECK (`absence_divisor` > 0),
  CONSTRAINT `chk_policy_overtime_divisor` CHECK (`overtime_divisor` > 0),
  CONSTRAINT `chk_policy_overtime_mult` CHECK (`overtime_multiplier` > 0),
  CONSTRAINT `chk_policy_bpjs_values` CHECK (`bpjs_tk_emp_value` >= 0 AND `bpjs_tk_comp_value` >= 0 AND `bpjs_kes_emp_value` >= 0 AND `bpjs_kes_comp_value` >= 0 AND `bpjs_salary_cap_max` >= 0),
  CONSTRAINT `fk_payroll_policies_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_policies_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_policies_pph21_val`
    FOREIGN KEY (`pph21_validated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_policies_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. payroll_periods
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_periods` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `period_year` SMALLINT UNSIGNED NOT NULL,
  `period_month` TINYINT UNSIGNED NOT NULL,
  `period_label` VARCHAR(60) NOT NULL DEFAULT '',
  `start_date` DATE NOT NULL,
  `end_date` DATE NOT NULL,
  `cutoff_date` DATE NULL DEFAULT NULL,
  `working_days` INT UNSIGNED NOT NULL,
  `work_hours_per_day` DECIMAL(4,2) NOT NULL DEFAULT 8.00,
  `total_work_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `status` ENUM('OPEN', 'CLOSED') NOT NULL DEFAULT 'OPEN',
  `notes` TEXT NULL,
  `closed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `closed_at` TIMESTAMP NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payroll_periods_div_ym` (`division_id`, `period_year`, `period_month`),
  KEY `idx_payroll_periods_status` (`status`),
  CONSTRAINT `chk_period_month` CHECK (`period_month` BETWEEN 1 AND 12),
  CONSTRAINT `chk_period_working_days` CHECK (`working_days` > 0),
  CONSTRAINT `chk_period_work_hours` CHECK (`work_hours_per_day` > 0),
  CONSTRAINT `chk_period_total_minutes` CHECK (`total_work_minutes` > 0),
  CONSTRAINT `fk_payroll_periods_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_periods_closed_by`
    FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_periods_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_periods_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. payroll_batches
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_batches` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_code` VARCHAR(60) NULL DEFAULT NULL,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `policy_id` BIGINT UNSIGNED NOT NULL,
  `policy_snapshot` LONGTEXT NOT NULL,
  `current_revision_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `status` ENUM('DRAFT', 'SUBMITTED', 'REVISION_REQUIRED', 'APPROVED', 'FINALIZED', 'PAID', 'REOPENED') NOT NULL DEFAULT 'DRAFT',
  `payment_status` ENUM('UNPAID', 'PARTIAL', 'PAID', 'REVERSED') NOT NULL DEFAULT 'UNPAID',
  `total_employees` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_gross` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_deductions` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_net_pay` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_employer_bpjs` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_separate_spd_info` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `submitted_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `submitted_at` TIMESTAMP NULL DEFAULT NULL,
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `finalized_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `finalized_at` TIMESTAMP NULL DEFAULT NULL,
  `paid_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `reopened_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reopened_at` TIMESTAMP NULL DEFAULT NULL,
  `reopen_reason` TEXT NULL,
  `locked_at` TIMESTAMP NULL DEFAULT NULL,
  `locked_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `revision_note` TEXT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payroll_batches_code` (`batch_code`),
  UNIQUE KEY `uq_payroll_batches_period_div` (`payroll_period_id`, `division_id`),
  UNIQUE KEY `uq_payroll_batches_id_rev` (`id`, `current_revision_no`),
  KEY `idx_payroll_batches_status` (`status`, `division_id`),
  CONSTRAINT `chk_batch_revision_no` CHECK (`current_revision_no` >= 1),
  CONSTRAINT `fk_payroll_batches_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_policy`
    FOREIGN KEY (`policy_id`) REFERENCES `payroll_policies` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_submitted_by`
    FOREIGN KEY (`submitted_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_finalized_by`
    FOREIGN KEY (`finalized_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_paid_by`
    FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_reopened_by`
    FOREIGN KEY (`reopened_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_locked_by`
    FOREIGN KEY (`locked_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payroll_batches_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. payrolls (Mendukung banyak revisi per karyawan per batch)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payrolls` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `revision_no` INT UNSIGNED NOT NULL DEFAULT 1,
  `prorate_ratio` DECIMAL(10,8) NOT NULL DEFAULT 1.00000000,
  `active_span_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_period_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `effective_work_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_current` TINYINT(1) NOT NULL DEFAULT 1,
  `base_salary_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `fixed_salary_total` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `gross_income` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_deductions` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `bpjs_tk_employer` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `bpjs_kes_employer` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `separate_spd_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `rounding_adjustment` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `net_pay` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_status` ENUM('UNPAID', 'PAID', 'REVERSED') NOT NULL DEFAULT 'UNPAID',
  `bank_account_snapshot` LONGTEXT NULL,
  `calculation_meta` LONGTEXT NULL,
  `snapshot_hash` CHAR(64) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payrolls_batch_emp_rev` (`batch_id`, `employee_id`, `revision_no`),
  UNIQUE KEY `uq_payrolls_id_rev` (`id`, `revision_no`),
  KEY `idx_payrolls_period_emp` (`payroll_period_id`, `employee_id`),
  KEY `idx_payrolls_div_current` (`division_id`, `is_current`),
  CONSTRAINT `chk_payrolls_revision_no` CHECK (`revision_no` >= 1),
  CONSTRAINT `fk_payrolls_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payrolls_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payrolls_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payrolls_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. payroll_items (Composite FK mengikat ketat ke payroll_id + revision_no)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_items` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_id` BIGINT UNSIGNED NOT NULL,
  `revision_no` INT UNSIGNED NOT NULL,
  `component_type_id` INT UNSIGNED NULL DEFAULT NULL,
  `item_code` VARCHAR(50) NOT NULL,
  `item_name` VARCHAR(120) NOT NULL,
  `category` ENUM('EARNING', 'DEDUCTION') NOT NULL,
  `component_group` ENUM('FIXED_EARNING', 'VARIABLE_EARNING', 'DEDUCTION') NULL DEFAULT NULL,
  `quantity` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `rate` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_prorated` TINYINT(1) NOT NULL DEFAULT 0,
  `source_type` VARCHAR(50) NULL DEFAULT NULL,
  `source_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `formula_note` VARCHAR(255) NULL DEFAULT NULL,
  `sort_order` INT NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_payroll_items_payroll_rev` (`payroll_id`, `revision_no`),
  KEY `idx_payroll_items_source` (`source_type`, `source_id`),
  CONSTRAINT `chk_payroll_items_amount` CHECK (`amount` >= 0),
  CONSTRAINT `fk_payroll_items_payroll_rev`
    FOREIGN KEY (`payroll_id`, `revision_no`) REFERENCES `payrolls` (`id`, `revision_no`)
    ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_payroll_items_component_type`
    FOREIGN KEY (`component_type_id`) REFERENCES `salary_component_types` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. payroll_status_histories (Append-only)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payroll_status_histories` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` BIGINT UNSIGNED NOT NULL,
  `revision_no` INT UNSIGNED NOT NULL,
  `from_status` VARCHAR(30) NULL DEFAULT NULL,
  `to_status` VARCHAR(30) NOT NULL,
  `acted_by` BIGINT UNSIGNED NOT NULL,
  `notes` TEXT NULL,
  `total_employees_snapshot` INT UNSIGNED NOT NULL DEFAULT 0,
  `total_gross_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_deductions_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_net_pay_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `snapshot_hash` CHAR(64) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_status_hist_batch_rev` (`batch_id`, `revision_no`, `created_at`),
  CONSTRAINT `fk_status_hist_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_status_hist_actor`
    FOREIGN KEY (`acted_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. attendance (Rekap per periode — disinkronkan dari attendance_records)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `present_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `sick_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `permission_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `leave_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `absent_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `approved_days` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_attendance_period_emp` (`payroll_period_id`, `employee_id`),
  KEY `idx_attendance_division` (`division_id`),
  CONSTRAINT `fk_attendance_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_attendance_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_attendance_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_attendance_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_attendance_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13b. attendance_records (Sumber Absensi Harian Phase 5)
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
-- 14. late_records
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `late_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `attendance_record_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `late_date` DATE NULL DEFAULT NULL,
  `shift_code` VARCHAR(30) NOT NULL DEFAULT 'REGULER',
  `late_minutes` INT UNSIGNED NOT NULL,
  `total_work_minutes_ref` INT UNSIGNED NOT NULL,
  `allowance_base_ref` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `deduction_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT',
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT NULL,
  `correction_reason` TEXT NULL,
  `notes` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_late_emp_date_shift` (`employee_id`, `late_date`, `shift_code`),
  UNIQUE KEY `uq_late_attendance_rec` (`attendance_record_id`),
  UNIQUE KEY `uq_late_idempotency` (`idempotency_key`),
  KEY `idx_late_records_period_emp` (`payroll_period_id`, `employee_id`),
  KEY `idx_late_records_division` (`division_id`),
  CONSTRAINT `chk_late_work_minutes` CHECK (`total_work_minutes_ref` > 0),
  CONSTRAINT `chk_late_deduction` CHECK (`deduction_amount` >= 0),
  CONSTRAINT `fk_late_records_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_records_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_records_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_attendance_rec`
    FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_locked_batch`
    FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_late_locked_payroll`
    FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_late_records_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_late_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. absence_records
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `absence_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `attendance_record_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `absence_date` DATE NOT NULL,
  `absence_type` ENUM('ALPHA', 'UNPAID_LEAVE', 'SICK_NO_NOTE') NOT NULL DEFAULT 'ALPHA',
  `days_count` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  `fixed_salary_ref` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `divisor_ref` INT UNSIGNED NOT NULL DEFAULT 26,
  `deduction_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT',
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT NULL,
  `correction_reason` TEXT NULL,
  `reason` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_absence_emp_date` (`employee_id`, `absence_date`),
  UNIQUE KEY `uq_absence_attendance_rec` (`attendance_record_id`),
  UNIQUE KEY `uq_absence_idempotency` (`idempotency_key`),
  KEY `idx_absence_period_div` (`payroll_period_id`, `division_id`),
  CONSTRAINT `chk_absence_divisor` CHECK (`divisor_ref` > 0),
  CONSTRAINT `chk_absence_deduction` CHECK (`deduction_amount` >= 0),
  CONSTRAINT `fk_absence_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_attendance_rec`
    FOREIGN KEY (`attendance_record_id`) REFERENCES `attendance_records` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_locked_batch`
    FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_locked_payroll`
    FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_absence_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. overtime_records
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `overtime_records` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `overtime_date` DATE NOT NULL,
  `start_time` TIME NULL DEFAULT NULL,
  `end_time` TIME NULL DEFAULT NULL,
  `is_overnight` TINYINT(1) NOT NULL DEFAULT 0,
  `start_at` DATETIME NULL DEFAULT NULL,
  `end_at` DATETIME NULL DEFAULT NULL,
  `hours` INT UNSIGNED NOT NULL DEFAULT 0,
  `minutes` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `duration_minutes` INT UNSIGNED NOT NULL DEFAULT 0,
  `multiplier_ref` DECIMAL(6,4) NOT NULL DEFAULT 1.5000,
  `divisor_ref` INT UNSIGNED NOT NULL DEFAULT 173,
  `base_salary_ref` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `hourly_rate` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `minute_rate` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `total_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `status` ENUM('DRAFT', 'SUBMITTED', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'DRAFT',
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT NULL,
  `correction_reason` TEXT NULL,
  `description` VARCHAR(255) NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_overtime_idempotency` (`idempotency_key`),
  KEY `idx_overtime_period_emp` (`payroll_period_id`, `employee_id`),
  KEY `idx_overtime_division` (`division_id`),
  KEY `idx_overtime_emp_range` (`employee_id`, `start_at`, `end_at`),
  CONSTRAINT `chk_overtime_minutes` CHECK (`minutes` < 60),
  CONSTRAINT `chk_overtime_duration` CHECK ((`hours` + `minutes`) > 0),
  CONSTRAINT `chk_overtime_divisor` CHECK (`divisor_ref` > 0),
  CONSTRAINT `chk_overtime_amount` CHECK (`total_amount` >= 0),
  CONSTRAINT `fk_overtime_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_locked_batch`
    FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_locked_payroll`
    FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_overtime_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 17. spd_transactions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `spd_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `payroll_period_id` BIGINT UNSIGNED NOT NULL,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `spd_number` VARCHAR(60) NOT NULL,
  `spd_category` ENUM('REIMBURSE', 'ADVANCE') NOT NULL,
  `departure_date` DATE NOT NULL,
  `return_date` DATE NOT NULL,
  `destination` VARCHAR(150) NOT NULL,
  `purpose` TEXT NOT NULL,
  `receipt_path` VARCHAR(255) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `actual_amount` DECIMAL(15,2) NULL DEFAULT NULL,
  `payment_channel` ENUM('PAYROLL', 'SEPARATE') NOT NULL,
  `status` ENUM('DRAFT', 'APPROVED', 'REJECTED', 'DISBURSED', 'SETTLED', 'INCLUDED_IN_PAYROLL', 'PAID_SEPARATELY', 'CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `rejected_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `rejected_at` TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT NULL,
  `disbursed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `disbursed_at` TIMESTAMP NULL DEFAULT NULL,
  `paid_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `cancelled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `cancelled_at` TIMESTAMP NULL DEFAULT NULL,
  `cancel_reason` TEXT NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spd_number` (`spd_number`),
  UNIQUE KEY `uq_spd_idempotency` (`idempotency_key`),
  KEY `idx_spd_period_div_status` (`payroll_period_id`, `division_id`, `status`),
  KEY `idx_spd_locked_payroll` (`locked_by_payroll_id`),
  CONSTRAINT `chk_spd_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_spd_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_locked_payroll`
    FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_locked_batch`
    FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_rejected_by`
    FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_disbursed_by`
    FOREIGN KEY (`disbursed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_paid_by`
    FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_cancelled_by`
    FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 18. spd_settlements (Pertanggungjawaban khusus Uang Muka SPD)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `spd_settlements` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `spd_id` BIGINT UNSIGNED NOT NULL,
  `settlement_number` VARCHAR(60) NULL DEFAULT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `advance_amount` DECIMAL(15,2) NOT NULL,
  `realized_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `variance_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `receipt_path` VARCHAR(255) NULL DEFAULT NULL,
  `settlement_direction` ENUM('EVEN', 'DEDUCT_FROM_EMPLOYEE', 'PAY_TO_EMPLOYEE') NOT NULL DEFAULT 'EVEN',
  `settlement_channel` ENUM('PAYROLL', 'SEPARATE') NULL DEFAULT NULL,
  `cutoff_action` ENUM('NONE', 'DEFER_TO_NEXT_PERIOD', 'DEDUCT_FULL_IN_PAYROLL') NOT NULL DEFAULT 'NONE',
  `settlement_status` ENUM('PENDING_REPORT', 'READY_FOR_SETTLEMENT', 'INCLUDED_IN_PAYROLL', 'SETTLED_SEPARATELY') NOT NULL DEFAULT 'PENDING_REPORT',
  `settlement_date` DATE NULL DEFAULT NULL,
  `decision_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `decision_at` TIMESTAMP NULL DEFAULT NULL,
  `decision_note` TEXT NULL,
  `locked_by_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_by_batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `locked_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_spd_settlements_spd_id` (`spd_id`),
  UNIQUE KEY `uq_spd_settlement_number` (`settlement_number`),
  UNIQUE KEY `uq_spd_settlements_idempotency` (`idempotency_key`),
  KEY `idx_spd_settlements_div_status` (`division_id`, `settlement_status`),
  CONSTRAINT `chk_spd_settle_amounts` CHECK (`advance_amount` > 0 AND `realized_amount` >= 0 AND `variance_amount` >= 0),
  CONSTRAINT `fk_spd_settle_spd`
    FOREIGN KEY (`spd_id`) REFERENCES `spd_transactions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_decision_by`
    FOREIGN KEY (`decision_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_locked_payroll`
    FOREIGN KEY (`locked_by_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_locked_batch`
    FOREIGN KEY (`locked_by_batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_spd_settle_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 19. loans
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loans` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `employee_id` BIGINT UNSIGNED NOT NULL,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `start_payroll_period_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `loan_number` VARCHAR(60) NOT NULL,
  `loan_date` DATE NOT NULL,
  `principal_amount` DECIMAL(15,2) NOT NULL,
  `loan_limit_snapshot` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `tenor_months` INT UNSIGNED NOT NULL,
  `installment_scheme` ENUM('FIXED_AMOUNT', 'PERCENTAGE_SALARY', 'MANUAL') NOT NULL DEFAULT 'FIXED_AMOUNT',
  `installment_value` DECIMAL(15,4) NOT NULL DEFAULT 0.0000,
  `remaining_balance` DECIMAL(15,2) NOT NULL,
  `reason` TEXT NULL,
  `status` ENUM('DRAFT', 'SUBMITTED', 'ACTIVE', 'REJECTED', 'PAID_OFF', 'CANCELLED') NOT NULL DEFAULT 'DRAFT',
  `approval_status` ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
  `disbursement_status` ENUM('PENDING', 'DISBURSED', 'CANCELLED') NOT NULL DEFAULT 'PENDING',
  `approved_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `approved_at` TIMESTAMP NULL DEFAULT NULL,
  `rejected_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `rejected_at` TIMESTAMP NULL DEFAULT NULL,
  `rejection_reason` TEXT NULL,
  `disbursed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `disbursed_at` TIMESTAMP NULL DEFAULT NULL,
  `cancelled_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `cancelled_at` TIMESTAMP NULL DEFAULT NULL,
  `cancel_reason` TEXT NULL,
  `notes` TEXT NULL,
  `idempotency_key` VARCHAR(120) NULL DEFAULT NULL,
  `created_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `updated_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loans_number` (`loan_number`),
  UNIQUE KEY `uq_loans_idempotency` (`idempotency_key`),
  KEY `idx_loans_emp_status` (`employee_id`, `status`),
  KEY `idx_loans_division` (`division_id`),
  CONSTRAINT `chk_loans_principal` CHECK (`principal_amount` > 0 AND `tenor_months` > 0 AND `remaining_balance` >= 0),
  CONSTRAINT `fk_loans_employee`
    FOREIGN KEY (`employee_id`) REFERENCES `employees` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_start_period`
    FOREIGN KEY (`start_payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_approved_by`
    FOREIGN KEY (`approved_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_rejected_by`
    FOREIGN KEY (`rejected_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_disbursed_by`
    FOREIGN KEY (`disbursed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_cancelled_by`
    FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_created_by`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loans_updated_by`
    FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 20. loan_installments
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loan_installments` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_id` BIGINT UNSIGNED NOT NULL,
  `payroll_period_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `due_year` SMALLINT UNSIGNED NULL DEFAULT NULL,
  `due_month` TINYINT UNSIGNED NULL DEFAULT NULL,
  `installment_no` INT UNSIGNED NOT NULL,
  `scheduled_amount` DECIMAL(15,2) NOT NULL,
  `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('SCHEDULED', 'DEDUCTED', 'PAID_MANUAL', 'SKIPPED') NOT NULL DEFAULT 'SCHEDULED',
  `last_payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `paid_at` TIMESTAMP NULL DEFAULT NULL,
  `notes` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loan_inst_no` (`loan_id`, `installment_no`),
  KEY `idx_loan_inst_period_status` (`payroll_period_id`, `status`),
  KEY `idx_loan_inst_due_ym` (`due_year`, `due_month`, `status`),
  CONSTRAINT `chk_loan_inst_amounts` CHECK (`scheduled_amount` > 0 AND `paid_amount` >= 0),
  CONSTRAINT `fk_loan_inst_loan`
    FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_inst_period`
    FOREIGN KEY (`payroll_period_id`) REFERENCES `payroll_periods` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_inst_last_payroll`
    FOREIGN KEY (`last_payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 21. loan_ledger (Append-only, Idempotency Key Unik)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loan_ledger` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `loan_id` BIGINT UNSIGNED NOT NULL,
  `installment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `entry_type` ENUM('DISBURSEMENT', 'PAYROLL_DEDUCTION', 'MANUAL_PAYMENT', 'REOPEN_REVERSAL', 'ADJUSTMENT') NOT NULL,
  `signed_amount` DECIMAL(15,2) NOT NULL,
  `balance_after` DECIMAL(15,2) NOT NULL,
  `idempotency_key` VARCHAR(120) NOT NULL,
  `notes` VARCHAR(255) NULL,
  `created_by` BIGINT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_loan_ledger_idempotency` (`idempotency_key`),
  KEY `idx_loan_ledger_loan_created` (`loan_id`, `created_at`),
  CONSTRAINT `chk_loan_ledger_balance` CHECK (`balance_after` >= 0),
  CONSTRAINT `fk_loan_ledger_loan`
    FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_ledger_installment`
    FOREIGN KEY (`installment_id`) REFERENCES `loan_installments` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_ledger_payroll`
    FOREIGN KEY (`payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_ledger_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_loan_ledger_creator`
    FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 22. payment_transactions (Tidak dihapus fisik; pembatalan wajib REVERSED)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `division_id` TINYINT UNSIGNED NOT NULL,
  `batch_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `batch_revision_no` INT UNSIGNED NULL DEFAULT NULL,
  `payroll_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `spd_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `spd_settlement_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `loan_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `bank_account_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `payment_ref` VARCHAR(80) NOT NULL,
  `idempotency_key` VARCHAR(120) NOT NULL,
  `direction` ENUM('OUTFLOW', 'INFLOW') NOT NULL DEFAULT 'OUTFLOW',
  `is_reversal` TINYINT(1) NOT NULL DEFAULT 0,
  `payment_type` ENUM('PAYROLL_TRANSFER', 'PAYROLL_REVERSAL', 'SPD_REIMBURSE_SEPARATE', 'SPD_ADVANCE_DISBURSEMENT', 'SPD_ADVANCE_REFUND', 'LOAN_DISBURSEMENT', 'LOAN_MANUAL_REPAYMENT') NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL,
  `status` ENUM('COMPLETED', 'REVERSED') NOT NULL DEFAULT 'COMPLETED',
  `payment_date` DATETIME NOT NULL,
  `manual_verified_flag` TINYINT(1) NOT NULL DEFAULT 1,
  `paid_by` BIGINT UNSIGNED NOT NULL,
  `reversed_by` BIGINT UNSIGNED NULL DEFAULT NULL,
  `reversed_at` DATETIME NULL DEFAULT NULL,
  `reversal_reason` TEXT NULL,
  `reference_payment_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `notes` TEXT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_payment_ref` (`payment_ref`),
  UNIQUE KEY `uq_payment_idempotency` (`idempotency_key`),
  KEY `idx_payment_batch_status` (`batch_id`, `status`),
  KEY `idx_payment_div_type` (`division_id`, `payment_type`),
  KEY `idx_payment_payroll_type_status` (`payroll_id`, `payment_type`, `status`),
  CONSTRAINT `chk_payment_amount` CHECK (`amount` > 0),
  CONSTRAINT `fk_payment_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_batch`
    FOREIGN KEY (`batch_id`) REFERENCES `payroll_batches` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_payroll`
    FOREIGN KEY (`payroll_id`) REFERENCES `payrolls` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_spd`
    FOREIGN KEY (`spd_id`) REFERENCES `spd_transactions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_spd_settle`
    FOREIGN KEY (`spd_settlement_id`) REFERENCES `spd_settlements` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_loan`
    FOREIGN KEY (`loan_id`) REFERENCES `loans` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_bank_account`
    FOREIGN KEY (`bank_account_id`) REFERENCES `bank_accounts` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_paid_by`
    FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_reversed_by`
    FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payment_ref_parent`
    FOREIGN KEY (`reference_payment_id`) REFERENCES `payment_transactions` (`id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 23. audit_logs (Append-only)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `division_id` TINYINT UNSIGNED NULL DEFAULT NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(80) NOT NULL,
  `entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
  `old_values` LONGTEXT NULL,
  `new_values` LONGTEXT NULL,
  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_logs_user_created` (`user_id`, `created_at`),
  KEY `idx_audit_logs_entity` (`entity_type`, `entity_id`),
  KEY `idx_audit_logs_action` (`action`),
  CONSTRAINT `fk_audit_logs_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_audit_logs_division`
    FOREIGN KEY (`division_id`) REFERENCES `divisions` (`id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 24. employee_salary_component_histories (Append-only Phase 4)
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
-- 25. payroll_policy_histories (Append-only Phase 4)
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

-- ----------------------------------------------------------------------------
-- 26. operational_change_histories (Append-only Phase 5)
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
-- 27. loan_installment_reservations (Phase 6 — Reservasi Cicilan Kasbon)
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
-- 28. payroll_snapshots (Phase 6 — Append-only Snapshot & Integritas SHA-256)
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
