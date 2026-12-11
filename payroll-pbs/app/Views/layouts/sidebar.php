<?php

use App\Core\View;
use App\Helpers\SecurityHelper;

$role = $authUser['role'] ?? '';
$active = $activeMenu ?? '';
?>
<aside class="pbs-sidebar" id="pbsSidebar">
  <div class="pbs-brand">
    <div class="fw-bold fs-6">PT. PUTRA BANGSA SEJATI</div>
    <div class="small text-secondary">Payroll Management System</div>
  </div>

  <div class="flex-grow-1 overflow-auto pb-4">
    <div class="pbs-sidebar-section">Menu Utama</div>
    <nav class="nav flex-column">
      <a class="nav-link <?= $active === 'dashboard' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/dashboard')) ?>">
        <span><i class="bi bi-speedometer2 me-2"></i>Dashboard</span>
      </a>
      <a class="nav-link <?= $active === 'employees' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/employees')) ?>">
        <span><i class="bi bi-person-badge me-2"></i>Data Karyawan</span>
      </a>

      <?php if ($role === 'INTERIOR'): ?>
        <a class="nav-link <?= $active === 'division_interior' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/division/interior/overview')) ?>">
          <span><i class="bi bi-building me-2"></i>Divisi Interior</span>
        </a>
      <?php elseif ($role === 'EKSTERIOR'): ?>
        <a class="nav-link <?= $active === 'division_eksterior' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/division/eksterior/overview')) ?>">
          <span><i class="bi bi-bricks me-2"></i>Divisi Eksterior</span>
        </a>
      <?php elseif ($role === 'DIREKTUR'): ?>
        <a class="nav-link <?= $active === 'division_interior' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/division/interior/overview')) ?>">
          <span><i class="bi bi-building me-2"></i>Pantau Interior</span>
        </a>
        <a class="nav-link <?= $active === 'division_eksterior' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/division/eksterior/overview')) ?>">
          <span><i class="bi bi-bricks me-2"></i>Pantau Eksterior</span>
        </a>
      <?php endif; ?>
    </nav>

    <?php if ($role === 'DIREKTUR'): ?>
      <div class="pbs-sidebar-section">Pengelolaan Direktur</div>
      <nav class="nav flex-column">
        <a class="nav-link <?= $active === 'users' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/direktur/users')) ?>">
          <span><i class="bi bi-people-fill me-2"></i>Akun Pengguna</span>
        </a>
        <a class="nav-link <?= $active === 'audit_logs' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/direktur/audit-logs')) ?>">
          <span><i class="bi bi-journal-text me-2"></i>Audit Log</span>
        </a>
      </nav>
    <?php endif; ?>

    <div class="pbs-sidebar-section">Komponen &amp; Kebijakan (Phase 4)</div>
    <nav class="nav flex-column">
      <a class="nav-link <?= $active === 'salary_components' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/salary-components')) ?>">
        <span><i class="bi bi-list-check me-2"></i>Master Komponen Gaji</span>
      </a>
      <a class="nav-link <?= $active === 'employee_salary_components' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/salary-components/employees')) ?>">
        <span><i class="bi bi-cash-stack me-2"></i>Komponen Karyawan</span>
      </a>
      <a class="nav-link <?= $active === 'policies' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payroll-policies')) ?>">
        <span><i class="bi bi-sliders me-2"></i>Kebijakan Payroll</span>
      </a>
      <a class="nav-link <?= $active === 'payroll_simulation' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payroll-simulation')) ?>">
        <span><i class="bi bi-calculator me-2"></i>Simulasi Komponen</span>
      </a>
    </nav>

    <div class="pbs-sidebar-section">Operasional Payroll (Phase 5)</div>
    <nav class="nav flex-column">
      <a class="nav-link <?= $active === 'periods' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payroll-periods')) ?>">
        <span><i class="bi bi-calendar-range me-2"></i>Periode Kerja</span>
      </a>
      <a class="nav-link <?= $active === 'attendance' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/attendance')) ?>">
        <span><i class="bi bi-calendar-check me-2"></i>Absensi Karyawan</span>
      </a>
      <a class="nav-link <?= $active === 'late_absence' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/late-absence')) ?>">
        <span><i class="bi bi-alarm me-2"></i>Keterlambatan &amp; Absen</span>
      </a>
      <a class="nav-link <?= $active === 'overtime' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/overtime')) ?>">
        <span><i class="bi bi-clock-history me-2"></i>Lembur Karyawan</span>
      </a>
      <a class="nav-link <?= $active === 'spd' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/spd')) ?>">
        <span><i class="bi bi-briefcase me-2"></i>SPD (Perjalanan Dinas)</span>
      </a>
      <a class="nav-link <?= $active === 'loans' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/loans')) ?>">
        <span><i class="bi bi-wallet2 me-2"></i>Kasbon Karyawan</span>
      </a>
    </nav>

    <div class="pbs-sidebar-section">Pemrosesan &amp; Finalisasi Payroll (Phase 6)</div>
    <nav class="nav flex-column">
      <a class="nav-link <?= $active === 'payroll_batches' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payroll-batches')) ?>">
        <span><i class="bi bi-file-earmark-spreadsheet me-2"></i>Proses &amp; Approval Payroll</span>
      </a>
      <a class="nav-link <?= $active === 'payroll_payments' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payroll-payments')) ?>">
        <span><i class="bi bi-bank me-2"></i>Pembayaran Gaji &amp; Excel</span>
      </a>
      <a class="nav-link <?= $active === 'payslips' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/payslips')) ?>">
        <span><i class="bi bi-file-earmark-pdf me-2"></i>Slip Gaji Resmi (PDF)</span>
      </a>
    </nav>

    <div class="pbs-sidebar-section">Akun</div>
    <nav class="nav flex-column">
      <a class="nav-link <?= $active === 'profile' ? 'active' : '' ?>" href="<?= SecurityHelper::e(View::url('/account/profile')) ?>">
        <span><i class="bi bi-shield-lock me-2"></i>Profil &amp; Password</span>
      </a>
    </nav>
  </div>
</aside>
