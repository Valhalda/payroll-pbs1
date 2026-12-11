<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\UserModel;

final class AccountController extends Controller
{
    public function showProfile(array $params = []): void
    {
        $userModel = new UserModel();
        $user = $userModel->findById((int)$_SESSION['auth_user']['id']);
        if (!$user) {
            $this->abort(404, 'Akun tidak ditemukan.');
        }

        $this->render('account/profile', [
            'pageTitle' => 'Profil & Keamanan Akun',
            'activeMenu' => 'profile',
            'user' => $user,
        ]);
    }

    public function updateProfile(array $params = []): void
    {
        $userId = (int)$_SESSION['auth_user']['id'];
        $fullName = SecurityHelper::sanitizeString($_POST['full_name'] ?? '', 120);
        $email = SecurityHelper::sanitizeString($_POST['email'] ?? '', 120);

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->setFlash('error', 'Nama lengkap dan format email harus valid.');
            $this->redirect('/account/profile');
        }

        $userModel = new UserModel();
        if ($userModel->emailExistsForOther($email, $userId)) {
            $this->setFlash('error', 'Email sudah digunakan oleh akun lain.');
            $this->redirect('/account/profile');
        }

        $oldUser = $userModel->findById($userId);
        $userModel->updateProfile($userId, $fullName, $email);

        $_SESSION['auth_user']['full_name'] = $fullName;
        $_SESSION['auth_user']['email'] = $email;

        AuditHelper::log(
            'ACCOUNT_PROFILE_UPDATED',
            'users',
            $userId,
            ['full_name' => $oldUser['full_name'] ?? '', 'email' => $oldUser['email'] ?? ''],
            ['full_name' => $fullName, 'email' => $email]
        );

        $this->setFlash('success', 'Profil akun berhasil diperbarui.');
        $this->redirect('/account/profile');
    }

    public function updatePassword(array $params = []): void
    {
        $userId = (int)$_SESSION['auth_user']['id'];
        $currentPassword = (string)($_POST['current_password'] ?? '');
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || $newPassword === '' || $confirmPassword === '') {
            $this->setFlash('error', 'Seluruh kolom password wajib diisi.');
            $this->redirect('/account/profile');
        }

        if ($newPassword !== $confirmPassword) {
            $this->setFlash('error', 'Konfirmasi password baru tidak cocok.');
            $this->redirect('/account/profile');
        }

        if (strlen($newPassword) < 8) {
            $this->setFlash('error', 'Password baru minimal 8 karakter.');
            $this->redirect('/account/profile');
        }

        $userModel = new UserModel();
        $user = $userModel->findById($userId);

        if (!$user || !password_verify($currentPassword, (string)$user['password_hash'])) {
            AuditHelper::log('PASSWORD_CHANGE_FAILED', 'users', $userId, null, ['reason' => 'invalid_current_password']);
            $this->setFlash('error', 'Password saat ini tidak sesuai.');
            $this->redirect('/account/profile');
        }

        $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
        if ($newHash === false) {
            $this->setFlash('error', 'Gagal memproses enkripsi password.');
            $this->redirect('/account/profile');
        }

        $userModel->updatePasswordHash($userId, $newHash);
        session_regenerate_id(true);

        AuditHelper::log('ACCOUNT_PASSWORD_CHANGED', 'users', $userId, null, ['changed' => true]);

        $this->setFlash('success', 'Password berhasil diperbarui.');
        $this->redirect('/account/profile');
    }
}
