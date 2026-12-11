<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Models\DashboardModel;
use App\Models\DivisionModel;
use App\Models\PolicyModel;

final class DashboardController extends Controller
{
    public function index(array $params = []): void
    {
        $authUser = $_SESSION['auth_user'];
        $role = (string)$authUser['role'];

        $dashboardModel = new DashboardModel();
        $policyModel = new PolicyModel();
        $this->notifyIfPhase4MigrationMissing();

        if ($role === 'DIREKTUR') {
            $overview = $dashboardModel->getCompanyOverviewForDirektur();
            $policy = $policyModel->getActivePolicy(null);

            $this->render('dashboard/direktur', [
                'pageTitle' => 'Dashboard Direktur — Perusahaan',
                'activeMenu' => 'dashboard',
                'overview' => $overview,
                'policy' => $policy,
            ]);
            return;
        }

        // INTERIOR atau EKSTERIOR: wajib terikat pada $_REQUEST['_scoped_division_id']
        $scopedDivisionId = (int)($_REQUEST['_scoped_division_id'] ?? 0);
        if ($scopedDivisionId <= 0) {
            $this->abort(403, 'Scope divisi tidak valid.');
        }

        $summary = $dashboardModel->getDivisionSummary($scopedDivisionId);
        $policy = $policyModel->getActivePolicy($scopedDivisionId);

        $viewTemplate = $role === 'INTERIOR' ? 'dashboard/interior' : 'dashboard/eksterior';
        $pageTitle = $role === 'INTERIOR' ? 'Dashboard Divisi Interior' : 'Dashboard Divisi Eksterior';

        $this->render($viewTemplate, [
            'pageTitle' => $pageTitle,
            'activeMenu' => 'dashboard',
            'summary' => $summary,
            'policy' => $policy,
        ]);
    }

    public function divisionOverview(array $params = []): void
    {
        $divisionCode = strtoupper((string)($params['divisionCode'] ?? ''));
        $divisionModel = new DivisionModel();
        $division = $divisionModel->findByCode($divisionCode);

        if (!$division) {
            $this->abort(404, 'Divisi tidak ditemukan.');
        }

        $authUser = $_SESSION['auth_user'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;

        // Perlindungan lapis kedua di controller selain DivisionScopeMiddleware
        if ($authUser['role'] !== 'DIREKTUR' && (int)$division['id'] !== (int)$scopedDivisionId) {
            $this->abort(403, 'Akses lintas divisi ditolak.');
        }

        $dashboardModel = new DashboardModel();
        $policyModel = new PolicyModel();
        $this->notifyIfPhase4MigrationMissing();

        $summary = $dashboardModel->getDivisionSummary((int)$division['id']);
        $policy = $policyModel->getActivePolicy((int)$division['id']);

        $template = $division['code'] === 'INTERIOR' ? 'dashboard/interior' : 'dashboard/eksterior';
        $this->render($template, [
            'pageTitle' => 'Ringkasan ' . $division['name'],
            'activeMenu' => 'division_' . strtolower($division['code']),
            'summary' => $summary,
            'policy' => $policy,
            'viewingDivision' => $division,
        ]);
    }

    private function notifyIfPhase4MigrationMissing(): void
    {
        if (!PolicyModel::hasPhase4Schema() && !isset($_SESSION['_flash']['warning'])) {
            $this->setFlash(
                'warning',
                'Skema database Phase 4 belum diterapkan. Silakan impor file database/migrations/2026_12_phase4_salary_policies.sql melalui phpMyAdmin agar menu Komponen Gaji, Kebijakan Payroll, dan Simulasi dapat digunakan.'
            );
            return;
        }
        if (!PolicyModel::hasPhase5Schema() && !isset($_SESSION['_flash']['warning'])) {
            $this->setFlash(
                'warning',
                'Skema database Phase 5 belum diterapkan. Silakan impor file database/migrations/2026_12_phase5_operational.sql melalui phpMyAdmin agar modul Periode Kerja, Absensi, Lembur, SPD, dan Kasbon dapat digunakan.'
            );
            return;
        }
        if (!PolicyModel::hasPhase6Schema() && !isset($_SESSION['_flash']['warning'])) {
            $this->setFlash(
                'warning',
                'Skema database Phase 6 belum diterapkan. Silakan impor file database/migrations/2026_12_phase6_payroll.sql melalui phpMyAdmin agar modul Proses Payroll, Finalisasi, Pembayaran Gaji, dan Slip Gaji Resmi dapat digunakan.'
            );
        }
    }
}
