-- ============================================================================
-- Seed Data Awal — Phase 2
-- Employee Payroll Management System — PT. Putra Bangsa Sejati
-- ============================================================================

USE `payroll_pbs`;

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Divisi Perusahaan
-- ----------------------------------------------------------------------------
INSERT INTO `divisions` (`id`, `code`, `name`, `description`, `is_active`)
VALUES
  (1, 'INTERIOR', 'Divisi Interior', 'Operasional dan pengerjaan proyek Interior PT. Putra Bangsa Sejati', 1),
  (2, 'EKSTERIOR', 'Divisi Eksterior', 'Operasional dan pengerjaan proyek Eksterior PT. Putra Bangsa Sejati', 1)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `description` = VALUES(`description`),
  `is_active` = VALUES(`is_active`);

-- ----------------------------------------------------------------------------
-- 2. Tiga Akun Uji (Password menggunakan Bcrypt Hash, BUKAN teks biasa)
--    Akun uji sementara (untuk lingkungan lokal XAMPP):
--      1. interior_admin  / Interior@2026   (Role: INTERIOR,  Divisi: Interior)
--      2. eksterior_admin / Eksterior@2026  (Role: EKSTERIOR, Divisi: Eksterior)
--      3. direktur_pbs    / Direktur@2026   (Role: DIREKTUR,  Divisi: NULL / Semua)
-- ----------------------------------------------------------------------------
INSERT INTO `users` (`id`, `division_id`, `username`, `email`, `password_hash`, `full_name`, `role`, `is_active`)
VALUES
  (1, 1, 'interior_admin', 'interior@pbs-local.test', '$2b$10$ZMbfBktMyr0IgAfqvRS2PunRi5NowY5vOIHz3.u/ZkF8dhnCzjt7O', 'Pengelola Payroll Interior', 'INTERIOR', 1),
  (2, 2, 'eksterior_admin', 'eksterior@pbs-local.test', '$2b$10$wlr7gCr5bUM3ErUWmsMEjumxmbko/jnDVLzgBQRUJIeVbjR0z9p4.', 'Pengelola Payroll Eksterior', 'EKSTERIOR', 1),
  (3, NULL, 'direktur_pbs', 'direktur@pbs-local.test', '$2b$10$xkIbZN7aGAQcmgjHlMixLOyJlvh6oSTICRzwsjwp74LJ.Y/Is3OK2', 'Direktur PT. Putra Bangsa Sejati', 'DIREKTUR', 1)
ON DUPLICATE KEY UPDATE
  `division_id` = VALUES(`division_id`),
  `email` = VALUES(`email`),
  `password_hash` = VALUES(`password_hash`),
  `full_name` = VALUES(`full_name`),
  `role` = VALUES(`role`),
  `is_active` = VALUES(`is_active`);

-- ----------------------------------------------------------------------------
-- 3. Jenis Komponen Gaji Standar (Sesuai Blueprint Phase 1-4)
--    Catatan: SPD_GANTUNGAN tetap DEDUCTION, SPD_REIMBURSE tetap EARNING.
-- ----------------------------------------------------------------------------
INSERT INTO `salary_component_types` (
  `division_id`, `scope_key`, `code`, `name`, `category`, `component_group`,
  `is_fixed`, `calculation_method`, `description`, `is_system`, `is_active`, `sort_order`, `created_by`
)
VALUES
  (NULL, 'GLOBAL', 'GAJI_POKOK', 'Gaji Pokok', 'EARNING', 'FIXED_EARNING', 1, 'FIXED', 'Komponen dasar tetap bulanan karyawan', 1, 1, 10, 3),
  (NULL, 'GLOBAL', 'KINERJA', 'Tunjangan Kinerja', 'EARNING', 'FIXED_EARNING', 1, 'FIXED', 'Tunjangan kinerja tetap bulanan', 1, 1, 20, 3),
  (NULL, 'GLOBAL', 'TRANSPORT', 'Tunjangan Transport', 'EARNING', 'FIXED_EARNING', 1, 'FIXED', 'Tunjangan transport tetap bulanan', 1, 1, 30, 3),
  (NULL, 'GLOBAL', 'MAKAN', 'Tunjangan Makan', 'EARNING', 'FIXED_EARNING', 1, 'FIXED', 'Tunjangan makan tetap bulanan', 1, 1, 40, 3),
  (NULL, 'GLOBAL', 'INSENTIF', 'Insentif dan Lainnya', 'EARNING', 'VARIABLE_EARNING', 0, 'VARIABLE', 'Insentif atau tambahan pendapatan variabel', 1, 1, 50, 3),
  (NULL, 'GLOBAL', 'LEMBUR', 'Upah Lembur', 'EARNING', 'VARIABLE_EARNING', 0, 'FORMULA', 'Upah lembur berdasarkan jam lembur dan kebijakan lembur', 1, 1, 60, 3),
  (NULL, 'GLOBAL', 'SPD_REIMBURSE', 'Reimburse / Tambahan SPD', 'EARNING', 'VARIABLE_EARNING', 0, 'VARIABLE', 'Tambahan / reimburse SPD yang masuk payroll (SPD terpisah tidak masuk transfer gaji)', 1, 1, 70, 3),
  (NULL, 'GLOBAL', 'POT_ABSEN', 'Potongan Ketidakhadiran', 'DEDUCTION', 'DEDUCTION', 0, 'ATTENDANCE_BASED', 'Potongan ketidakhadiran berdasarkan Gaji Tetap dan pembagi absen', 1, 1, 80, 3),
  (NULL, 'GLOBAL', 'POT_TELAT', 'Potongan Keterlambatan', 'DEDUCTION', 'DEDUCTION', 0, 'ATTENDANCE_BASED', 'Potongan keterlambatan berbasis menit terlambat dan menit kerja periode', 1, 1, 90, 3),
  (NULL, 'GLOBAL', 'BPJS_TK', 'BPJS Ketenagakerjaan', 'DEDUCTION', 'DEDUCTION', 0, 'PERCENTAGE', 'Iuran BPJS Ketenagakerjaan porsi karyawan', 1, 1, 100, 3),
  (NULL, 'GLOBAL', 'BPJS_KES', 'BPJS Kesehatan', 'DEDUCTION', 'DEDUCTION', 0, 'PERCENTAGE', 'Iuran BPJS Kesehatan porsi karyawan', 1, 1, 110, 3),
  (NULL, 'GLOBAL', 'PPH21', 'Potongan PPh21', 'DEDUCTION', 'DEDUCTION', 0, 'FORMULA', 'Potongan PPh21 (perlu validasi kebijakan perusahaan & konsultan pajak)', 1, 1, 115, 3),
  (NULL, 'GLOBAL', 'KASBON', 'Angsuran Kasbon', 'DEDUCTION', 'DEDUCTION', 0, 'LOAN_BASED', 'Potongan angsuran kasbon karyawan (diatur terpusat di modul Kasbon Phase 5)', 1, 1, 120, 3),
  (NULL, 'GLOBAL', 'SPD_GANTUNGAN', 'Penyelesaian / Gantungan SPD', 'DEDUCTION', 'DEDUCTION', 0, 'VARIABLE', 'Potongan penyelesaian / gantungan uang muka SPD', 1, 1, 130, 3)
ON DUPLICATE KEY UPDATE
  `name` = VALUES(`name`),
  `category` = VALUES(`category`),
  `component_group` = VALUES(`component_group`),
  `is_fixed` = VALUES(`is_fixed`),
  `calculation_method` = VALUES(`calculation_method`),
  `description` = VALUES(`description`),
  `sort_order` = VALUES(`sort_order`);

-- ----------------------------------------------------------------------------
-- 4. Kebijakan Awal Payroll (Global Default + Kebijakan Awal Divisi Interior & Eksterior)
--    - late_work_minutes_monthly bernilai NULL dan belum divalidasi (tidak mengunci 12480)
--    - PPh21 bertanda needs_validation = 1
--    - BPJS TK & Kesehatan default nonaktif (0) sampai dikonfigurasi
-- ----------------------------------------------------------------------------
INSERT INTO `payroll_policies` (
  `id`, `division_id`, `policy_name`, `effective_from`, `effective_to`,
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
VALUES
  (
    1, NULL, 'Kebijakan Default Perusahaan 2026', '2026-01-01', NULL,
    8.00, NULL, 0,
    '["KINERJA","TRANSPORT","MAKAN"]', 'Menit kerja bulanan dihitung dinamis dari periode kerja kecuali ditetapkan & divalidasi.',
    26, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]', 0,
    1.5000, 173, 'GAJI_POKOK',
    'NONE', 'NET_PAY_ONLY',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0.00, 0, 'NONE', 1, '{"flat_rate_percent":0,"ter_category_default":"A"}', 1,
    1, 3
  ),
  (
    2, 1, 'Kebijakan Payroll Divisi Interior', '2026-01-01', NULL,
    8.00, NULL, 0,
    '["KINERJA","TRANSPORT","MAKAN"]', 'Menit kerja bulanan dihitung dinamis dari periode kerja kecuali ditetapkan & divalidasi.',
    26, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]', 0,
    1.5000, 173, 'GAJI_POKOK',
    'NONE', 'NET_PAY_ONLY',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0.00, 0, 'NONE', 1, '{"flat_rate_percent":0,"ter_category_default":"A"}', 1,
    1, 1
  ),
  (
    3, 2, 'Kebijakan Payroll Divisi Eksterior', '2026-01-01', NULL,
    8.00, NULL, 0,
    '["KINERJA","TRANSPORT","MAKAN"]', 'Menit kerja bulanan dihitung dinamis dari periode kerja kecuali ditetapkan & divalidasi.',
    26, '["GAJI_POKOK","KINERJA","TRANSPORT","MAKAN"]', 0,
    1.5000, 173, 'GAJI_POKOK',
    'NONE', 'NET_PAY_ONLY',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0, 'FIXED', 0.0000, 0.0000, '["GAJI_POKOK"]',
    0.00, 0, 'NONE', 1, '{"flat_rate_percent":0,"ter_category_default":"A"}', 1,
    1, 2
  )
ON DUPLICATE KEY UPDATE
  `policy_name` = VALUES(`policy_name`),
  `default_work_hours_per_day` = VALUES(`default_work_hours_per_day`),
  `absence_divisor` = VALUES(`absence_divisor`),
  `overtime_multiplier` = VALUES(`overtime_multiplier`),
  `overtime_divisor` = VALUES(`overtime_divisor`),
  `rounding_mode` = VALUES(`rounding_mode`),
  `bpjs_tk_enabled` = VALUES(`bpjs_tk_enabled`),
  `bpjs_kes_enabled` = VALUES(`bpjs_kes_enabled`),
  `is_active` = VALUES(`is_active`);

-- ----------------------------------------------------------------------------
-- 5. Contoh Periode Awal (Dapat Diubah, Menit Kerja Dihitung Dinamis)
--    Oktober 2026: contoh 26 hari kerja x 8.00 jam/hari x 60 = 12480 menit
-- ----------------------------------------------------------------------------
INSERT INTO `payroll_periods` (
  `division_id`, `period_year`, `period_month`, `period_label`,
  `start_date`, `end_date`, `working_days`, `work_hours_per_day`, `total_work_minutes`,
  `status`, `created_by`
)
VALUES
  (1, 2026, 10, 'Oktober 2026 (Interior)', '2026-10-01', '2026-10-31', 26, 8.00, 12480, 'OPEN', 1),
  (2, 2026, 10, 'Oktober 2026 (Eksterior)', '2026-10-01', '2026-10-31', 26, 8.00, 12480, 'OPEN', 2)
ON DUPLICATE KEY UPDATE
  `working_days` = VALUES(`working_days`),
  `work_hours_per_day` = VALUES(`work_hours_per_day`),
  `total_work_minutes` = VALUES(`total_work_minutes`),
  `status` = VALUES(`status`);
