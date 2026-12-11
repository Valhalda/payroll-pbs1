<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\View;
use App\Helpers\AuditHelper;

final class RoleMiddleware
{
    public function handle(array $params = [], array $allowedRoles = []): void
    {
        $authUser = $_SESSION['auth_user'] ?? null;
        $userRole = $authUser['role'] ?? '';

        if (!in_array($userRole, $allowedRoles, true)) {
            AuditHelper::log('UNAUTHORIZED_ROLE_ACCESS', 'security', null, null, [
                'required_roles' => $allowedRoles,
                'actual_role' => $userRole,
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);

            http_response_code(403);
            View::render('errors/403', [
                'pageTitle' => 'Akses Ditolak (403)',
                'errorMessage' => 'Role Anda tidak memiliki kewenangan untuk mengakses halaman atau tindakan ini.',
                'authUser' => $authUser,
            ], 'layouts/main');
            exit;
        }
    }
}
