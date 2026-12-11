<?php

declare(strict_types=1);

namespace App\Helpers;

final class FormatHelper
{
    public static function rupiah(float|int|string $amount): string
    {
        if (is_float($amount)) {
            $str = sprintf('%.2F', $amount);
            return DecimalHelper::formatRupiah($str, 2);
        }
        return DecimalHelper::formatRupiah($amount, 2);
    }

    public static function roleLabel(string $role): string
    {
        return match ($role) {
            'INTERIOR' => 'Pengelola Interior',
            'EKSTERIOR' => 'Pengelola Eksterior',
            'DIREKTUR' => 'Direktur',
            default => $role,
        };
    }

    public static function roleBadgeClass(string $role): string
    {
        return match ($role) {
            'INTERIOR' => 'bg-primary',
            'EKSTERIOR' => 'bg-info text-dark',
            'DIREKTUR' => 'bg-dark',
            default => 'bg-secondary',
        };
    }

    public static function batchStatusBadgeClass(string $status): string
    {
        return match ($status) {
            'DRAFT' => 'bg-secondary',
            'SUBMITTED' => 'bg-primary',
            'REVISION_REQUIRED' => 'bg-warning text-dark',
            'APPROVED' => 'bg-info text-dark',
            'FINALIZED' => 'bg-success',
            'PAID' => 'bg-success-subtle text-success border border-success',
            'REOPENED' => 'bg-danger',
            default => 'bg-light text-dark',
        };
    }

    public static function batchStatusLabel(string $status): string
    {
        return match ($status) {
            'DRAFT' => 'Draft Perhitungan',
            'SUBMITTED' => 'Diajukan ke Direktur',
            'REVISION_REQUIRED' => 'Perlu Revisi',
            'APPROVED' => 'Disetujui Direktur',
            'FINALIZED' => 'Final (Terkunci)',
            'PAID' => 'Sudah Dibayar',
            'REOPENED' => 'Dibuka Kembali',
            default => $status,
        };
    }

    public static function paymentStatusBadgeClass(string $status): string
    {
        return match (strtoupper($status)) {
            'PAID', 'COMPLETED' => 'bg-success',
            'PARTIAL' => 'bg-warning text-dark',
            'REVERSED' => 'bg-danger',
            'UNPAID' => 'bg-secondary',
            default => 'bg-light text-dark',
        };
    }

    public static function paymentStatusLabel(string $status): string
    {
        return match (strtoupper($status)) {
            'UNPAID' => 'Belum Dibayar',
            'PARTIAL' => 'Dibayar Sebagian',
            'PAID' => 'Lunas Dibayar',
            'COMPLETED' => 'Transfer Tercatat',
            'REVERSED' => 'Dibatalkan / Reversal',
            default => $status,
        };
    }

    public static function dateTimeId(?string $datetime): string
    {
        if ($datetime === null || $datetime === '') {
            return '-';
        }
        $ts = strtotime($datetime);
        if ($ts === false) {
            return $datetime;
        }
        return date('d/m/Y H:i', $ts) . ' WIB';
    }

    public static function dateId(?string $date): string
    {
        if ($date === null || $date === '') {
            return '-';
        }
        $ts = strtotime($date);
        if ($ts === false) {
            return $date;
        }
        return date('d/m/Y', $ts);
    }

    public static function employeeStatusBadgeClass(string $status): string
    {
        return match ($status) {
            'ACTIVE' => 'bg-success',
            'INACTIVE' => 'bg-secondary',
            'RESIGNED' => 'bg-warning text-dark',
            default => 'bg-light text-dark',
        };
    }

    public static function employeeStatusLabel(string $status): string
    {
        return match ($status) {
            'ACTIVE' => 'Aktif',
            'INACTIVE' => 'Nonaktif / Arsip',
            'RESIGNED' => 'Resign / Arsip',
            default => $status,
        };
    }

    public static function operationalStatusBadgeClass(string $status): string
    {
        return match (strtoupper($status)) {
            'OPEN', 'APPROVED', 'ACTIVE', 'SETTLED', 'SETTLED_SEPARATELY', 'PAID_SEPARATELY', 'PAID_OFF', 'COMPLETED', 'DISBURSED', 'PAID_MANUAL', 'DEDUCTED', 'HADIR' => 'bg-success',
            'SUBMITTED', 'PENDING', 'PENDING_REPORT', 'READY_FOR_SETTLEMENT', 'INCLUDED_IN_PAYROLL', 'SCHEDULED', 'IZIN' => 'bg-primary',
            'SAKIT', 'CUTI', 'SKIPPED' => 'bg-info text-dark',
            'DRAFT' => 'bg-secondary',
            'REJECTED', 'CANCELLED', 'REVERSED', 'CLOSED', 'TIDAK_HADIR', 'ALPHA', 'UNPAID_LEAVE', 'SICK_NO_NOTE' => 'bg-danger',
            default => 'bg-light text-dark border',
        };
    }

    public static function operationalStatusLabel(string $status): string
    {
        return match (strtoupper($status)) {
            'OPEN' => 'Terbuka (OPEN)',
            'CLOSED' => 'Ditutup (CLOSED)',
            'DRAFT' => 'Draft',
            'SUBMITTED' => 'Diajukan',
            'APPROVED' => 'Disetujui',
            'REJECTED' => 'Ditolak',
            'PENDING' => 'Menunggu',
            'DISBURSED' => 'Sudah Dicairkan',
            'PENDING_REPORT' => 'Menunggu LPJ',
            'READY_FOR_SETTLEMENT' => 'Siap Penyelesaian',
            'SETTLED' => 'Selesai (Impas)',
            'INCLUDED_IN_PAYROLL' => 'Masuk Antrean Payroll (P6)',
            'PAID_SEPARATELY' => 'Dibayar Terpisah',
            'SETTLED_SEPARATELY' => 'Diselesaikan Terpisah',
            'CANCELLED' => 'Dibatalkan',
            'ACTIVE' => 'Aktif',
            'PAID_OFF' => 'Lunas',
            'SCHEDULED' => 'Terjadwal',
            'PAID_MANUAL' => 'Dibayar Manual',
            'DEDUCTED' => 'Dipangkas Payroll',
            'SKIPPED' => 'Ditunda',
            'COMPLETED' => 'Tercatat Selesai',
            'REVERSED' => 'Dibatalkan / Reversal',
            'HADIR' => 'Hadir',
            'IZIN' => 'Izin',
            'SAKIT' => 'Sakit',
            'CUTI' => 'Cuti',
            'TIDAK_HADIR' => 'Tidak Hadir',
            default => $status,
        };
    }

    public static function monthNameId(int $month): string
    {
        $names = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        return $names[$month] ?? ('Bulan-' . $month);
    }

    public static function periodLabel(int $year, int $month): string
    {
        return self::monthNameId($month) . ' ' . $year;
    }

    public static function minutesToHoursLabel(int $totalMinutes): string
    {
        $totalMinutes = max(0, $totalMinutes);
        $hours = intdiv($totalMinutes, 60);
        $minutes = $totalMinutes % 60;
        return $hours . ' jam ' . $minutes . ' menit';
    }
}
