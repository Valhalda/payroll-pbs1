<?php

declare(strict_types=1);

namespace App\Helpers;

final class UploadHelper
{
    public const MAX_PHOTO_BYTES = 2097152; // 2 MB
    public const MAX_RECEIPT_BYTES = 3145728; // 3 MB

    private const ALLOWED_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    private const ALLOWED_RECEIPT_MIME_MAP = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public static function employeePhotoDir(): string
    {
        return BASE_PATH . '/storage/uploads/employees';
    }

    public static function spdReceiptDir(): string
    {
        return BASE_PATH . '/storage/uploads/spd';
    }

    /**
     * @return array{filename: ?string, error: ?string}
     */
    public static function uploadEmployeePhoto(array $file): array
    {
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode === UPLOAD_ERR_NO_FILE) {
            return ['filename' => null, 'error' => null];
        }

        if ($errCode !== UPLOAD_ERR_OK) {
            return ['filename' => null, 'error' => 'Upload foto gagal (kode error: ' . $errCode . ').'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['filename' => null, 'error' => 'Berkas upload tidak valid.'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_PHOTO_BYTES) {
            return ['filename' => null, 'error' => 'Ukuran foto maksimal 2 MB.'];
        }

        // Validasi MIME asli berbasis isi berkas menggunakan finfo
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return ['filename' => null, 'error' => 'Gagal memeriksa tipe berkas (finfo tidak tersedia).'];
        }
        $detectedMime = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!is_string($detectedMime) || !isset(self::ALLOWED_MIME_MAP[$detectedMime])) {
            return ['filename' => null, 'error' => 'Format foto harus JPG, JPEG, PNG, atau WEBP yang sah.'];
        }

        // Verifikasi tambahan struktur gambar
        $imageInfo = @getimagesize($tmpPath);
        if ($imageInfo === false) {
            return ['filename' => null, 'error' => 'File yang diunggah bukan gambar valid.'];
        }

        $ext = self::ALLOWED_MIME_MAP[$detectedMime];
        $randomName = 'emp_' . bin2hex(random_bytes(16)) . '.' . $ext;

        $targetDir = self::employeePhotoDir();
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $destPath = $targetDir . '/' . $randomName;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['filename' => null, 'error' => 'Gagal menyimpan foto karyawan ke storage.'];
        }

        @chmod($destPath, 0644);
        return ['filename' => $randomName, 'error' => null];
    }

    public static function deleteEmployeePhotoIfExists(?string $filename): void
    {
        if ($filename === null || $filename === '') {
            return;
        }
        $safeName = basename($filename);
        if (!preg_match('/^emp_[a-f0-9]{32}\.(jpg|png|webp)$/', $safeName)) {
            return;
        }
        $fullPath = self::employeePhotoDir() . '/' . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    public static function resolveSafePhotoPath(?string $filename): ?array
    {
        if ($filename === null || $filename === '') {
            return null;
        }
        $safeName = basename($filename);
        if (!preg_match('/^emp_[a-f0-9]{32}\.(jpg|png|webp)$/', $safeName)) {
            return null;
        }
        $fullPath = self::employeePhotoDir() . '/' . $safeName;
        if (!is_file($fullPath)) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? finfo_file($finfo, $fullPath) : 'application/octet-stream';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (!is_string($mime) || !isset(self::ALLOWED_MIME_MAP[$mime])) {
            return null;
        }

        return ['path' => $fullPath, 'mime' => $mime];
    }

    /**
     * @return array{filename: ?string, error: ?string}
     */
    public static function uploadSpdReceipt(array $file): array
    {
        $errCode = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($errCode === UPLOAD_ERR_NO_FILE) {
            return ['filename' => null, 'error' => null];
        }

        if ($errCode !== UPLOAD_ERR_OK) {
            return ['filename' => null, 'error' => 'Upload bukti/nota SPD gagal (kode error: ' . $errCode . ').'];
        }

        $tmpPath = (string)($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_uploaded_file($tmpPath)) {
            return ['filename' => null, 'error' => 'Berkas bukti/nota SPD tidak valid.'];
        }

        $size = (int)($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_RECEIPT_BYTES) {
            return ['filename' => null, 'error' => 'Ukuran bukti/nota SPD maksimal 3 MB.'];
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            return ['filename' => null, 'error' => 'Gagal memeriksa tipe berkas (finfo tidak tersedia).'];
        }
        $detectedMime = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        if (!is_string($detectedMime) || !isset(self::ALLOWED_RECEIPT_MIME_MAP[$detectedMime])) {
            return ['filename' => null, 'error' => 'Format bukti SPD harus JPG, JPEG, PNG, WEBP, atau PDF yang sah.'];
        }

        if (str_starts_with($detectedMime, 'image/') && @getimagesize($tmpPath) === false) {
            return ['filename' => null, 'error' => 'File gambar bukti SPD tidak valid.'];
        }

        if ($detectedMime === 'application/pdf') {
            $header = @file_get_contents($tmpPath, false, null, 0, 5);
            if ($header !== '%PDF-') {
                return ['filename' => null, 'error' => 'File PDF bukti SPD tidak valid.'];
            }
        }

        $ext = self::ALLOWED_RECEIPT_MIME_MAP[$detectedMime];
        $randomName = 'spd_' . bin2hex(random_bytes(16)) . '.' . $ext;

        $targetDir = self::spdReceiptDir();
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }

        $destPath = $targetDir . '/' . $randomName;
        if (!move_uploaded_file($tmpPath, $destPath)) {
            return ['filename' => null, 'error' => 'Gagal menyimpan bukti/nota SPD ke storage.'];
        }

        @chmod($destPath, 0644);
        return ['filename' => $randomName, 'error' => null];
    }

    public static function deleteSpdReceiptIfExists(?string $filename): void
    {
        if ($filename === null || $filename === '') {
            return;
        }
        $safeName = basename($filename);
        if (!preg_match('/^spd_[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $safeName)) {
            return;
        }
        $fullPath = self::spdReceiptDir() . '/' . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    public static function resolveSafeSpdReceiptPath(?string $filename): ?array
    {
        if ($filename === null || $filename === '') {
            return null;
        }
        $safeName = basename($filename);
        if (!preg_match('/^spd_[a-f0-9]{32}\.(jpg|png|webp|pdf)$/', $safeName)) {
            return null;
        }
        $fullPath = self::spdReceiptDir() . '/' . $safeName;
        if (!is_file($fullPath)) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo !== false ? finfo_file($finfo, $fullPath) : 'application/octet-stream';
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if (!is_string($mime) || !isset(self::ALLOWED_RECEIPT_MIME_MAP[$mime])) {
            return null;
        }

        return ['path' => $fullPath, 'mime' => $mime, 'filename' => $safeName];
    }
}
