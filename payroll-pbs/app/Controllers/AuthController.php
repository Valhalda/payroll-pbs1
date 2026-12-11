<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\RateLimiterHelper;
use App\Helpers\SecurityHelper;
use App\Models\UserModel;

final class AuthController extends Controller
{
    public function showLogin(array $params = []): void
    {
        if (!empty($_SESSION['auth_user']['id'])) {
            $this->redirect('/dashboard');
        }

        $appConfig = require BASE_PATH . '/config/app.php';
        $this->render('auth/login', [
            'pageTitle' => 'Login — ' . $appConfig['app_short_name'],
            'appConfig' => $appConfig,
        ], 'layouts/auth');
    }

    public function login(array $params = []): void
    {
        if (!empty($_SESSION['auth_user']['id'])) {
            $this->redirect('/dashboard');
        }

        $appConfig = require BASE_PATH . '/config/app.php';
        $maxAttempts = (int)($appConfig['security']['max_login_attempts'] ?? 5);
        $lockoutSeconds = (int)($appConfig['security']['lockout_seconds'] ?? 300);

        $username = SecurityHelper::sanitizeString($_POST['username'] ?? '', 60);
        $password = (string)($_POST['password'] ?? '');
        $ip = SecurityHelper::clientIp();

        if ($username === '' || $password === '') {
            $this->setFlash('error', 'Username dan password wajib diisi.');
            $this->redirect('/login');
        }

        $remainingLock = RateLimiterHelper::checkLockout($ip, $username, $maxAttempts, $lockoutSeconds);
        if ($remainingLock > 0) {
            AuditHelper::log('LOGIN_RATE_LIMITED', 'users', null, null, [
                'username' => $username,
                'retry_after_seconds' => $remainingLock,
            ]);
            $this->setFlash('error', 'Terlalu banyak percobaan login gagal. Coba lagi dalam ' . $remainingLock . ' detik.');
            $this->redirect('/login');
        }

        $userModel = new UserModel();
        $user = $userModel->findByUsername($username);

        if (!$user || (int)$user['is_active'] !== 1 || !password_verify($password, (string)$user['password_hash'])) {
            RateLimiterHelper::recordFailure($ip, $username, $maxAttempts, $lockoutSeconds);
            AuditHelper::log(
                'LOGIN_FAILED',
                'users',
                $user ? (int)$user['id'] : null,
                null,
                ['username' => $username, 'reason' => $user ? ((int)$user['is_active'] !== 1 ? 'inactive_user' : 'invalid_password') : 'user_not_found'],
                $user ? (int)$user['id'] : null,
                $user && $user['division_id'] !== null ? (int)$user['division_id'] : null
            );

            $this->setFlash('error', 'Username atau password tidak valid.');
            $this->redirect('/login');
        }

        // Valid login: hapus counter brute-force & perbarui hash jika perlu
        RateLimiterHelper::clear($ip, $username);

        if (password_needs_rehash((string)$user['password_hash'], PASSWORD_BCRYPT)) {
            $newHash = password_hash($password, PASSWORD_BCRYPT);
            if ($newHash !== false) {
                $userModel->updatePasswordHash((int)$user['id'], $newHash);
            }
        }

        // Regenerasi Session ID untuk mencegah Session Fixation
        session_regenerate_id(true);
        SecurityHelper::rotateCsrfToken();

        $_SESSION['auth_user'] = [
            'id' => (int)$user['id'],
            'username' => (string)$user['username'],
            'email' => (string)$user['email'],
            'full_name' => (string)$user['full_name'],
            'role' => (string)$user['role'],
            'division_id' => $user['division_id'] !== null ? (int)$user['division_id'] : null,
            'division_code' => $user['division_code'] !== null ? (string)$user['division_code'] : null,
            'division_name' => $user['division_name'] !== null ? (string)$user['division_name'] : null,
        ];
        $_SESSION['last_activity'] = time();

        $userModel->updateLastLogin((int)$user['id']);

        AuditHelper::log(
            'LOGIN_SUCCESS',
            'users',
            (int)$user['id'],
            null,
            ['username' => $user['username'], 'role' => $user['role']]
        );

        $this->setFlash('success', 'Selamat datang, ' . $user['full_name'] . '.');
        $this->redirect('/dashboard');
    }

    public function logout(array $params = []): void
    {
        $authUser = $_SESSION['auth_user'] ?? null;
        if ($authUser) {
            AuditHelper::log(
                'LOGOUT',
                'users',
                (int)$authUser['id'],
                null,
                ['username' => $authUser['username'], 'role' => $authUser['role']],
                (int)$authUser['id'],
                $authUser['division_id'] !== null ? (int)$authUser['division_id'] : null
            );
        }

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $cookieParams = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $cookieParams['path'],
                $cookieParams['domain'],
                $cookieParams['secure'],
                $cookieParams['httponly']
            );
        }
        session_destroy();

        session_start();
        session_regenerate_id(true);
        $this->setFlash('success', 'Anda telah keluar dari sistem dengan aman.');
        $this->redirect('/login');
    }
}
