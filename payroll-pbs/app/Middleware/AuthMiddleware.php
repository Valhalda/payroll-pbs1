<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\View;
use App\Helpers\AuditHelper;

final class AuthMiddleware
{
    public function handle(array $params = [], array $args = []): void
    {
        if (empty($_SESSION['auth_user']) || empty($_SESSION['auth_user']['id'])) {
            $_SESSION['_flash']['warning'] = 'Silakan login terlebih dahulu untuk mengakses sistem.';
            header('Location: ' . View::url('/login'));
            exit;
        }

        $appConfig = require BASE_PATH . '/config/app.php';
        $idleTimeout = (int)($appConfig['session']['idle_timeout'] ?? 1800);
        $lastActivity = (int)($_SESSION['last_activity'] ?? time());

        if ((time() - $lastActivity) > $idleTimeout) {
            $userId = (int)$_SESSION['auth_user']['id'];
            $divId = isset($_SESSION['auth_user']['division_id']) ? (int)$_SESSION['auth_user']['division_id'] : null;
            AuditHelper::log('SESSION_EXPIRED', 'users', $userId, null, ['reason' => 'Idle timeout'], $userId, $divId);

            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $cookieParams = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $cookieParams['path'], $cookieParams['domain'], $cookieParams['secure'], $cookieParams['httponly']);
            }
            session_destroy();
            session_start();
            $_SESSION['_flash']['warning'] = 'Sesi Anda telah berakhir karena tidak ada aktivitas. Silakan login kembali.';
            header('Location: ' . View::url('/login'));
            exit;
        }

        $_SESSION['last_activity'] = time();
    }
}
