<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\AuditHelper;
use App\Helpers\SecurityHelper;
use App\Models\AuditLogModel;
use App\Models\PolicyModel;
use App\Models\UserModel;

final class DirekturController extends Controller
{
    public function policies(array $params = []): void
    {
        $this->redirect('/payroll-policies?scope=GLOBAL');
    }

    public function updatePolicy(array $params = []): void
    {
        (new PayrollPolicyController())->update($params);
    }

    public function auditLogs(array $params = []): void
    {
        $actionFilter = SecurityHelper::sanitizeString($_GET['action'] ?? '', 80);
        $auditModel = new AuditLogModel();
        $logs = $auditModel->getLatestLogs(150, $actionFilter !== '' ? $actionFilter : null);
        $actions = $auditModel->getDistinctActions();

        $this->render('direktur/audit_logs', [
            'pageTitle' => 'Audit Log Sistem',
            'activeMenu' => 'audit_logs',
            'logs' => $logs,
            'actions' => $actions,
            'selectedAction' => $actionFilter,
        ]);
    }

    public function users(array $params = []): void
    {
        $userModel = new UserModel();
        $users = $userModel->listAllForDirektur();

        $this->render('direktur/users', [
            'pageTitle' => 'Daftar Akun Pengguna Sistem',
            'activeMenu' => 'users',
            'users' => $users,
        ]);
    }
}
