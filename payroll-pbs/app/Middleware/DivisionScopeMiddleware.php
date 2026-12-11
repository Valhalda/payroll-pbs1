<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\View;
use App\Helpers\AuditHelper;

final class DivisionScopeMiddleware
{
    public function handle(array $params = [], array $args = []): void
    {
        $authUser = $_SESSION['auth_user'] ?? null;
        if (!$authUser) {
            return;
        }

        $role = (string)($authUser['role'] ?? '');

        // DIREKTUR memiliki akses penuh ke seluruh divisi perusahaan
        if ($role === 'DIREKTUR') {
            $_REQUEST['_scoped_division_id'] = null;
            return;
        }

        $userDivisionId = isset($authUser['division_id']) ? (int)$authUser['division_id'] : 0;
        $userDivisionCode = strtoupper((string)($authUser['division_code'] ?? ''));

        if ($userDivisionId <= 0 || $userDivisionCode === '') {
            AuditHelper::log('INVALID_DIVISION_SESSION', 'security', (int)$authUser['id'], null, [
                'role' => $role,
            ]);
            http_response_code(403);
            View::render('errors/403', [
                'pageTitle' => 'Konfigurasi Divisi Tidak Valid',
                'errorMessage' => 'Akun Anda belum terikat pada divisi yang sah.',
                'authUser' => $authUser,
            ], 'layouts/main');
            exit;
        }

        // Cek upaya akses lintas divisi melalui route parameter {divisionCode}
        if (isset($params['divisionCode'])) {
            $requestedCode = strtoupper((string)$params['divisionCode']);
            if ($requestedCode !== $userDivisionCode) {
                $this->denyCrossDivision($authUser, [
                    'requested_division_code' => $requestedCode,
                    'allowed_division_code' => $userDivisionCode,
                    'uri' => $_SERVER['REQUEST_URI'] ?? '',
                ]);
            }
        }

        // Cek upaya manipulasi query/form parameter division_id atau division_code
        $requestedDivId = $_POST['division_id'] ?? $_GET['division_id'] ?? null;
        if ($requestedDivId !== null && $requestedDivId !== '' && (int)$requestedDivId !== $userDivisionId) {
            $this->denyCrossDivision($authUser, [
                'requested_division_id' => (int)$requestedDivId,
                'allowed_division_id' => $userDivisionId,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }

        $requestedDivCodeParam = $_POST['division_code'] ?? $_GET['division_code'] ?? null;
        if ($requestedDivCodeParam !== null && $requestedDivCodeParam !== '' && strtoupper((string)$requestedDivCodeParam) !== $userDivisionCode) {
            $this->denyCrossDivision($authUser, [
                'requested_division_code' => strtoupper((string)$requestedDivCodeParam),
                'allowed_division_code' => $userDivisionCode,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);
        }

        // Paksa scope divisi di backend untuk seluruh controller/model
        $_REQUEST['_scoped_division_id'] = $userDivisionId;
    }

    private function denyCrossDivision(array $authUser, array $context): void
    {
        AuditHelper::log('CROSS_DIVISION_ACCESS_DENIED', 'divisions', (int)($authUser['division_id'] ?? 0), null, $context);

        http_response_code(403);
        View::render('errors/403', [
            'pageTitle' => 'Akses Lintas Divisi Ditolak (403)',
            'errorMessage' => 'Akses ditolak. Akun Anda hanya berwenang mengakses dan mengelola data Divisi ' . ($authUser['division_name'] ?? $authUser['role']) . '.',
            'authUser' => $authUser,
        ], 'layouts/main');
        exit;
    }
}
