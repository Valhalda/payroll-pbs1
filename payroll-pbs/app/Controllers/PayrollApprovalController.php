<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Helpers\SecurityHelper;
use App\Models\PolicyModel;
use App\Services\PayrollApprovalService;
use Throwable;

final class PayrollApprovalController extends Controller
{
    public function submit(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $scopedDivisionId = $_REQUEST['_scoped_division_id'] ?? null;
        $scopedDivisionId = $scopedDivisionId !== null ? (int)$scopedDivisionId : null;

        $batchId = (int)($params['id'] ?? 0);
        $notes = SecurityHelper::sanitizeString((string)($_POST['notes'] ?? ''), 500);

        try {
            $service = new PayrollApprovalService();
            $service->submitBatch($batchId, $scopedDivisionId, $userId, $notes);
            $this->setFlash('success', 'Batch payroll berhasil diajukan (SUBMITTED) untuk review & persetujuan Direktur.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    public function approve(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $role = (string)$authUser['role'];

        if ($role !== 'DIREKTUR') {
            $this->abort(403, 'Hanya Direktur yang berwenang menyetujui batch payroll.');
        }

        $batchId = (int)($params['id'] ?? 0);
        $notes = SecurityHelper::sanitizeString((string)($_POST['notes'] ?? ''), 500);

        try {
            $service = new PayrollApprovalService();
            $service->approveBatch($batchId, $userId, $role, $notes);
            $this->setFlash('success', 'Batch payroll disetujui (APPROVED). Siap difinalisasi setelah periode kerja berstatus CLOSED.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    public function requestRevision(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $role = (string)$authUser['role'];

        if ($role !== 'DIREKTUR') {
            $this->abort(403, 'Hanya Direktur yang berwenang meminta revisi batch payroll.');
        }

        $batchId = (int)($params['id'] ?? 0);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $service = new PayrollApprovalService();
            $service->requestRevision($batchId, $userId, $role, $reason);
            $this->setFlash('warning', 'Batch payroll dikembalikan untuk revisi (REVISION_REQUIRED). Reservasi cicilan & lock revisi lama telah dilepas.');
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    public function finalize(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $role = (string)$authUser['role'];

        if ($role !== 'DIREKTUR') {
            $this->abort(403, 'Hanya Direktur yang berwenang memfinalisasi batch payroll.');
        }

        $batchId = (int)($params['id'] ?? 0);
        $notes = SecurityHelper::sanitizeString((string)($_POST['notes'] ?? ''), 500);

        try {
            $service = new PayrollApprovalService();
            $res = $service->finalizeBatch($batchId, $userId, $role, $notes);
            $loanCount = count($res['applied_loans'] ?? []);
            $this->setFlash(
                'success',
                'Batch payroll resmi difinalisasi (FINALIZED). Snapshot SHA-256 dibuat dan '
                . $loanCount . ' potongan kasbon dicatat ke buku besar secara atomik.'
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    public function reopen(array $params = []): void
    {
        $this->ensurePhase6Migrated();
        $authUser = $_SESSION['auth_user'];
        $userId = (int)$authUser['id'];
        $role = (string)$authUser['role'];

        if ($role !== 'DIREKTUR') {
            $this->abort(403, 'Hanya Direktur yang berwenang membuka kembali batch yang sudah difinalisasi.');
        }

        $batchId = (int)($params['id'] ?? 0);
        $reason = SecurityHelper::sanitizeString((string)($_POST['reason'] ?? ''), 500);

        try {
            $service = new PayrollApprovalService();
            $res = $service->reopenBatch($batchId, $userId, $role, $reason);
            $revCount = count($res['reversed_loans'] ?? []);
            $this->setFlash(
                'warning',
                'Batch payroll dibuka kembali (REOPENED). ' . $revCount
                . ' potongan kasbon dibalikkan via jurnal REOPEN_REVERSAL dan lock operasional batch dilepas.'
            );
        } catch (Throwable $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('/payroll-batches/' . $batchId);
    }

    private function ensurePhase6Migrated(): void
    {
        if (!PolicyModel::hasPhase6Schema()) {
            $this->setFlash('error', 'Database Phase 6 belum dimigrasi.');
            $this->redirect('/dashboard');
        }
    }
}
