<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\View;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;

final class CsrfMiddleware
{
    public function handle(array $params = [], array $args = []): void
    {
        if (strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            return;
        }

        $submittedToken = $_POST['_csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
        if (!SecurityHelper::verifyCsrfToken(is_string($submittedToken) ? $submittedToken : null)) {
            AuditHelper::log('CSRF_VALIDATION_FAILED', 'security', null, null, [
                'uri' => $_SERVER['REQUEST_URI'] ?? '',
            ]);

            http_response_code(403);
            View::render('errors/403', [
                'pageTitle' => 'Permintaan Ditolak (403)',
                'errorMessage' => 'Token keamanan (CSRF) tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.',
                'authUser' => $_SESSION['auth_user'] ?? null,
            ], isset($_SESSION['auth_user']) ? 'layouts/main' : 'layouts/auth');
            exit;
        }
    }
}
