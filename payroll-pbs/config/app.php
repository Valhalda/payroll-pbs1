<?php

declare(strict_types=1);

return [
    'app_name' => 'Payroll System — PT. Putra Bangsa Sejati',
    'app_short_name' => 'PBS Payroll',
    'app_env' => 'local',
    'debug' => false,
    'timezone' => 'Asia/Jakarta',
    // Sesuaikan jika diakses lewat subfolder XAMPP, misal '/payroll-pbs/public'
    'base_url' => '/payroll-pbs/public',
    'session' => [
        'name' => 'PBS_PAYROLL_SESSID',
        'lifetime' => 7200, // 2 jam
        'idle_timeout' => 1800, // 30 menit tidak aktif
        'secure' => false, // Set true jika memakai HTTPS
        'httponly' => true,
        'samesite' => 'Lax',
    ],
    'security' => [
        'max_login_attempts' => 5,
        'lockout_seconds' => 300, // 5 menit
        'csrf_token_name' => '_csrf_token',
    ],
    'roles' => [
        'INTERIOR' => 'INTERIOR',
        'EKSTERIOR' => 'EKSTERIOR',
        'DIREKTUR' => 'DIREKTUR',
    ],
];
