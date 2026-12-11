-- ============================================================================
-- Migration Phase 7 — Reporting Performance Composite Indexes
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
--
-- Non-destruktif & Idempoten:
-- - Hanya menambahkan composite indexes baca untuk laporan & analitik Phase 7.
-- - Tidak mengubah/menghapus tabel, kolom, data, atau constraint Phase 1–6.
-- - Kompatibel dengan MySQL 8.0+ dan MariaDB 10.4+ (XAMPP Windows).
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

DROP PROCEDURE IF EXISTS `sp_migrate_phase7_reporting_indexes`;

DELIMITER $$

CREATE PROCEDURE `sp_migrate_phase7_reporting_indexes`()
BEGIN
  -- 1. payroll_periods: filter rentang tahun/bulan & divisi
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payroll_periods'
      AND INDEX_NAME = 'idx_periods_ym_div'
  ) THEN
    ALTER TABLE `payroll_periods`
      ADD KEY `idx_periods_ym_div` (`period_year`, `period_month`, `division_id`);
  END IF;

  -- 2. payroll_batches: filter divisi, status final/non-final, dan status pembayaran
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payroll_batches'
      AND INDEX_NAME = 'idx_batches_div_status_pay'
  ) THEN
    ALTER TABLE `payroll_batches`
      ADD KEY `idx_batches_div_status_pay` (`division_id`, `status`, `payment_status`);
  END IF;

  -- 3. payrolls: histori gaji karyawan lintas periode (hanya revisi aktif)
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payrolls'
      AND INDEX_NAME = 'idx_payrolls_emp_curr_period'
  ) THEN
    ALTER TABLE `payrolls`
      ADD KEY `idx_payrolls_emp_curr_period` (`employee_id`, `is_current`, `payroll_period_id`);
  END IF;

  -- 4. payrolls: agregasi status bayar per batch & revisi aktif
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payrolls'
      AND INDEX_NAME = 'idx_payrolls_batch_curr_pay'
  ) THEN
    ALTER TABLE `payrolls`
      ADD KEY `idx_payrolls_batch_curr_pay` (`batch_id`, `is_current`, `payment_status`);
  END IF;

  -- 5. payroll_items: rekap komponen pendapatan/potongan per kode & kategori
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payroll_items'
      AND INDEX_NAME = 'idx_payroll_items_code_cat'
  ) THEN
    ALTER TABLE `payroll_items`
      ADD KEY `idx_payroll_items_code_cat` (`item_code`, `category`);
  END IF;

  -- 6. payment_transactions: rekonsiliasi arus kas per jenis, status, & tanggal bayar
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payment_transactions'
      AND INDEX_NAME = 'idx_payment_type_stat_date'
  ) THEN
    ALTER TABLE `payment_transactions`
      ADD KEY `idx_payment_type_stat_date` (`payment_type`, `status`, `payment_date`);
  END IF;

  -- 7. payment_transactions: rekap kas keluar/masuk divisi per tanggal & status
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'payment_transactions'
      AND INDEX_NAME = 'idx_payment_div_date_stat'
  ) THEN
    ALTER TABLE `payment_transactions`
      ADD KEY `idx_payment_div_date_stat` (`division_id`, `payment_date`, `status`);
  END IF;

  -- 8. loan_ledger: audit mutasi ledger kasbon berdasarkan tipe & waktu posting
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'loan_ledger'
      AND INDEX_NAME = 'idx_loan_ledger_type_created'
  ) THEN
    ALTER TABLE `loan_ledger`
      ADD KEY `idx_loan_ledger_type_created` (`entry_type`, `created_at`);
  END IF;
END$$

DELIMITER ;

CALL `sp_migrate_phase7_reporting_indexes`();

DROP PROCEDURE IF EXISTS `sp_migrate_phase7_reporting_indexes`;
