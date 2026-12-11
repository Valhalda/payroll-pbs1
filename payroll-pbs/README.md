# Employee Payroll Management System — PT. Putra Bangsa Sejati

Aplikasi manajemen penggajian **PT. Putra Bangsa Sejati** berbasis **PHP Native (MVC Modular)**, **MySQL / MariaDB (PDO Prepared Statements)**, **Bootstrap 5.3**, **Vanilla JavaScript**, **DataTables**, **Dompdf**, dan **PhpSpreadsheet** untuk dijalankan pada **XAMPP Windows**.

## Persyaratan Lingkungan (XAMPP Windows)
- XAMPP dengan PHP `>= 8.1`
- Ekstensi PHP aktif: `pdo_mysql`, `json`, `mbstring`, `fileinfo`, `gd`, `dom`, `xml`, `zip` (diperlukan untuk Dompdf PDF & PhpSpreadsheet Excel; `bcmath` direkomendasikan bila tersedia, dengan fallback aritmetika string presisi tetap bawaan `DecimalHelper`).
- MySQL / MariaDB aktif.
- Apache `mod_rewrite` aktif (default aktif pada XAMPP).
- **Composer** untuk memasang `dompdf/dompdf` (`^3.0`) dan `phpoffice/phpspreadsheet` (`^2.1`).

## Cara Menjalankan di XAMPP Windows

### A. Instalasi Baru (Belum Pernah Import Database Sebelumnya)
1. Ekstrak / salin folder `payroll-pbs` ke `C:\xampp\htdocs\payroll-pbs`.
2. Nyalakan modul **Apache** dan **MySQL** dari XAMPP Control Panel.
3. Jalankan instalasi dependency Composer di `C:\xampp\htdocs\payroll-pbs`:
   ```bat
   cd C:\xampp\htdocs\payroll-pbs
   composer install
   ```
4. Buka **phpMyAdmin** (`http://localhost/phpmyadmin`) atau MySQL CLI, lalu impor secara berurutan:
   - `database/schema.sql` (sudah tersinkronisasi penuh hingga **Phase 6**).
   - `database/seed.sql` (mengisi divisi, 3 akun uji, komponen gaji standar, kebijakan awal, dan contoh periode).

### B. Update Database ke Phase 6 (Database `payroll_pbs` Sudah Ada)
Jika database `payroll_pbs` sudah berisi data dari Phase 2–5, **jangan menghapus atau menginstal ulang database**. Jalankan file migration yang belum diterapkan secara berurutan:
1. Backup database terlebih dahulu (disarankan).
2. Jika berasal dari phase lebih awal, pastikan migration `database/migrations/2026_12_phase3_employees.sql`, `2026_12_phase4_salary_policies.sql`, dan `2026_12_phase5_operational.sql` sudah dijalankan.
3. Jalankan migration **Phase 6**:
   ```bat
   mysql -u root payroll_pbs < C:\xampp\htdocs\payroll-pbs\database\migrations\2026_12_phase6_payroll.sql
   ```
   Atau impor file `database/migrations/2026_12_phase6_payroll.sql` melalui **phpMyAdmin -> pilih database `payroll_pbs` -> Import**.
4. Seluruh migration bersifat **idempoten** (mempertahankan data lama tanpa reset).
5. Pastikan dependency Composer sudah terpasang dengan menjalankan `composer install` di `C:\xampp\htdocs\payroll-pbs`.
6. Pastikan direktori `storage/uploads/spd/`, `storage/payslips/`, `storage/exports/`, dan `storage/logs/` memiliki izin tulis Apache.

### C. Konfigurasi Database & Akses Aplikasi
1. Periksa `.env.example` dan `config/database.php` (atau `config/database.example.php`). Default XAMPP menggunakan host `127.0.0.1`, database `payroll_pbs`, username `root`, dan password kosong.
2. Buka browser dan akses:
   - `http://localhost/payroll-pbs/public/`
3. Jalankan skrip verifikasi CLI di XAMPP Shell (dari folder `C:\xampp\htdocs\payroll-pbs`):
   ```bat
   cd C:\xampp\htdocs\payroll-pbs
   php tests\phase2_verify.php
   php tests\phase3_verify.php
   php tests\phase4_verify.php
   php tests\phase5_verify.php
   php tests\phase6_verify.php
   ```

## Modul Tersedia (Phase 1 s.d. Phase 6)
- **Phase 2:** Autentikasi, Role & Division Scope (`INTERIOR`, `EKSTERIOR`, `DIREKTUR`), CSRF Protection, Security Headers, dan Audit Logs.
- **Phase 3:** Master Data Karyawan, Dokumen/Foto, Status Kontrak (`PKWT`/`PKWTT`), Pengarsipan Non-Destruktif, dan Rekening Bank Karyawan.
- **Phase 4:** Master Komponen Gaji Scoped (`GLOBAL` / `DIV_1` / `DIV_2`), Penetapan & Histori Versi Komponen Gaji Karyawan, Kebijakan Payroll + Histori Append-Only, dan Simulasi Gaji Non-Persisting.
- **Phase 5 (Operasional Payroll):**
  - **Periode Kerja (`/payroll-periods`):** Pembuatan periode, koreksi periode `OPEN` beralasan, validasi kesiapan penutupan (`CLOSED`), penguncian record (`is_locked`), dan pembukaan ulang oleh Direktur.
  - **Absensi Karyawan (`/attendance`):** Pencatatan harian (`HADIR`, `IZIN`, `SAKIT`, `CUTI`, `TIDAK_HADIR`), sinkronisasi rekap `attendance`, koreksi bersnapshot, dan impor atomik `.csv`/`.xlsx`.
  - **Keterlambatan & Ketidakhadiran (`/late-absence`):** Anti-double-counting dengan Absensi Harian & shift, tanpa perhitungan potongan gaji final.
  - **Lembur Karyawan (`/overtime`):** Lembur normal & lintas tengah malam (`is_overnight`), validasi overlap rentang datetime, estimasi referensi kebijakan.
  - **SPD (`/spd`):** `REIMBURSE` & `ADVANCE` (`ADVANCE` wajib `SEPARATE`), pencairan, LPJ/Settlement (`SPD_GANTUNGAN` vs `SPD_REIMBURSE`), pembayaran terpisah & reversal non-destruktif.
  - **Kasbon Karyawan (`/loans`):** Plafon karyawan, jadwal angsuran masa depan, pencairan ke ledger append-only (`loan_ledger`), dan pelunasan manual.
- **Phase 6 (Payroll Processing & Salary Finalization):**
  - **Batch Payroll & Perhitungan Gaji (`/payroll-batches`):**
    - Pembuatan `DRAFT` batch per divisi & periode kerja, prorata tanggal masuk/resign/arsip, pembobotan komponen gaji multi-versi berdasarkan tanggal efektif, serta perhitungan lembur, keterlambatan, ketidakhadiran (1x potong tanpa bonus hadir), BPJS karyawan & perusahaan (non-transfer), PPh 21 dinamis dengan gate validasi, SPD `PAYROLL` vs `SEPARATE`, dan reservasi cicilan kasbon (`loan_installment_reservations`) tanpa mengurangi saldo pinjaman saat `DRAFT`.
    - Workflow berjenjang: `DRAFT` → `SUBMITTED` (kunci record operasional via `locked_by_batch_id` tanpa menyentuh `is_locked` Phase 5) → `REVISION_REQUIRED` (khusus Direktur, hitung ulang revisi baru) → `APPROVED` (khusus Direktur) → `FINALIZED` (wajib periode `CLOSED` & PPh21 tervalidasi; eksekusi atomik `PAYROLL_DEDUCTION` di `loan_ledger` + `FINAL_BATCH_SNAPSHOT` & `EMPLOYEE_SLIP_SNAPSHOT` SHA-256) → `PAID` / `REOPENED` (khusus Direktur dengan `REOPEN_REVERSAL` kasbon atomik dan blokir jika masih ada transfer `COMPLETED`).
  - **Pembayaran Gaji & Rekap Transfer (`/payroll-payments`):**
    - Pencatatan pembayaran transfer bank manual terverifikasi (satuan & massal) dengan `idempotency_key`, transaksi `PAYROLL_TRANSFER`, reversal non-destruktif `PAYROLL_REVERSAL` (`INFLOW`), serta tautan `reference_payment_id` saat pembayaran ulang.
    - Ekspor Rekap Transfer Bank `.xlsx` (`TransferRecapExportService` / PhpSpreadsheet) yang secara ketat hanya memuat nominal transfer gaji (`net_pay`) dan memisahkan SPD `SEPARATE`.
  - **Slip Gaji Resmi & Cetak PDF (`/payslips`):**
    - Tampilan slip gaji dan cetak PDF A4 (`PayrollPdfService` / Dompdf) yang membaca secara eksklusif dari `EMPLOYEE_SLIP_SNAPSHOT` & `FINAL_BATCH_SNAPSHOT` terverifikasi SHA-256.

## Akun Uji Lokal (`database/seed.sql`)

| Role | Divisi | Username | Password Sementara |
| :--- | :--- | :--- | :--- |
| `INTERIOR` | Divisi Interior | `interior_admin` | `Interior@2026` |
| `EKSTERIOR` | Divisi Eksterior | `eksterior_admin` | `Eksterior@2026` |
| `DIREKTUR` | Seluruh Perusahaan | `direktur_pbs` | `Direktur@2026` |

> **Catatan Keamanan:** Seluruh password pada `database/seed.sql` disimpan sebagai hash Bcrypt. Segera ubah password sebelum pemakaian operasional, dan jangan pernah menyertakan `.env`, kredensial database produksi, atau file log ke dalam paket distribusi.
