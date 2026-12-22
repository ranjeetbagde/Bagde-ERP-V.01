<?php
/**
 * Accounting Correction Controller — Super Admin ledger corrections only.
 */

declare(strict_types=1);

class AccountingCorrectionController extends Controller
{
    /** Browse ledger entries for correction */
    public function index(): void
    {
        $this->requireCorrectionPermission('accounting.corrections.view');

        $filters = AccountingService::resolveFilters($_GET);
        $ledgerType = (string) ($this->query('ledger_type') ?? '');
        $status = (string) ($this->query('status') ?? '');

        $entries = AccountingCorrectionService::listEntries(
            $filters['from'],
            $filters['to'],
            $ledgerType,
            $filters['search'],
            $status
        );
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $this->renderPage('index', [
            'pageTitle'  => 'Ledger Corrections',
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
            'ledgerType' => $ledgerType,
            'status'     => $status,
            'lockInfo'   => FinancialLockService::lockInfo(),
        ]);
    }

    /** Ledger entry detail + correction history */
    public function show(string $type, string $id): void
    {
        $this->requireCorrectionPermission('accounting.corrections.view');

        $entry = AccountingCorrectionService::getEntry($type, (int) $id);
        if (!$entry) {
            $this->flashRedirect('error', 'Ledger entry not found.', 'accounting/corrections');
        }

        $this->renderPage('show', [
            'pageTitle' => 'Ledger Entry #' . $id,
            'entry'     => $entry,
            'history'   => AccountingCorrectionService::correctionHistory($type, (int) $id),
            'canReverse' => AccountingCorrectionService::canReverse($entry),
            'canEdit'    => AccountingCorrectionService::canEdit($entry),
            'canDelete'  => AccountingCorrectionService::canDelete($entry),
            'lockInfo'   => FinancialLockService::lockInfo(),
        ]);
    }

    /** Edit ledger entry form */
    public function edit(string $type, string $id): void
    {
        $this->requireCorrectionPermission('accounting.corrections.edit');

        $entry = AccountingCorrectionService::getEntry($type, (int) $id);
        if (!$entry) {
            $this->flashRedirect('error', 'Ledger entry not found.', 'accounting/corrections');
        }
        if (!AccountingCorrectionService::canEdit($entry)) {
            $this->flashRedirect('error', 'This entry cannot be edited.', 'accounting/corrections/' . $type . '/' . $id);
        }

        $this->renderPage('edit', [
            'pageTitle' => 'Edit Ledger Entry #' . $id,
            'entry'     => $entry,
        ]);
    }

    /** Save ledger edit */
    public function update(string $type, string $id): void
    {
        $this->requireCorrectionPermission('accounting.corrections.edit');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'accounting/corrections/' . $type . '/' . $id . '/edit');
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));

        $owned = Database::beginTransactionIfNeeded();
        try {
            AccountingCorrectionService::editEntry($type, (int) $id, $_POST, $reason);
            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'update', "Corrected ledger $type #$id", 'accounting', (int) $id);
            $this->flashRedirect('success', 'Ledger entry corrected successfully.', 'accounting/corrections/' . $type . '/' . $id);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', $e->getMessage(), 'accounting/corrections/' . $type . '/' . $id . '/edit');
        }
    }

    /** Reverse ledger entry */
    public function reverse(string $type, string $id): void
    {
        $this->requireCorrectionPermission('accounting.corrections.reverse');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'accounting/corrections/' . $type . '/' . $id);
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));

        $owned = Database::beginTransactionIfNeeded();
        try {
            AccountingCorrectionService::reverseEntry($type, (int) $id, $reason);
            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'update', "Reversed ledger $type #$id", 'accounting', (int) $id);
            $this->flashRedirect('success', 'Reversal entry created. Original entry preserved.', 'accounting/corrections/' . $type . '/' . $id);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', $e->getMessage(), 'accounting/corrections/' . $type . '/' . $id);
        }
    }

    /** Delete orphan ledger entry */
    public function delete(string $type, string $id): void
    {
        $this->requireCorrectionPermission('accounting.corrections.delete');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'accounting/corrections/' . $type . '/' . $id);
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));

        $owned = Database::beginTransactionIfNeeded();
        try {
            AccountingCorrectionService::deleteEntry($type, (int) $id, $reason);
            Database::commitIfNeeded($owned);
            ActivityLog::log(Auth::id(), 'delete', "Deleted orphan ledger $type #$id", 'accounting', (int) $id);
            $this->flashRedirect('success', 'Orphan ledger entry removed.', 'accounting/corrections');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', $e->getMessage(), 'accounting/corrections/' . $type . '/' . $id);
        }
    }

    /** Correction audit report */
    public function report(): void
    {
        $this->requireCorrectionPermission('accounting.corrections.view');

        $filters = AccountingService::resolveFilters($_GET);
        $action = (string) ($this->query('action') ?? '');
        $userId = (int) ($this->query('user_id') ?? 0);

        $entries = AccountingCorrectionService::correctionReport(
            $filters['from'],
            $filters['to'],
            $filters['search'],
            $action,
            $userId ?: null
        );
        $pagination = AccountingService::paginate($entries, $filters['page'], $filters['per_page']);

        $users = Database::fetchAll(
            'SELECT id, name FROM users WHERE role = ? AND is_active = 1 ORDER BY name',
            ['admin']
        );

        $this->renderPage('report', [
            'pageTitle'  => 'Correction Report',
            'entries'    => $pagination['items'],
            'pagination' => $pagination,
            'action'     => $action,
            'userId'     => $userId,
            'users'      => $users,
        ]);
    }

    /** Export correction report CSV */
    public function exportReport(): void
    {
        $this->requireCorrectionPermission('accounting.corrections.view');

        $filters = AccountingService::resolveFilters($_GET);
        $action = (string) ($this->query('action') ?? '');
        $userId = (int) ($this->query('user_id') ?? 0);

        $entries = AccountingCorrectionService::correctionReport(
            $filters['from'],
            $filters['to'],
            $filters['search'],
            $action,
            $userId ?: null
        );

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="accounting-corrections-' . $filters['from'] . '-to-' . $filters['to'] . '.csv"');

        $out = fopen('php://output', 'w');
        fputcsv($out, ['Date', 'Ledger Type', 'Ledger ID', 'Party', 'Action', 'Reason', 'Performed By', 'Old Amount', 'New Amount', 'Status']);
        foreach ($entries as $row) {
            fputcsv($out, [
                $row['performed_at'],
                $row['ledger_type'],
                $row['ledger_id'],
                $row['party_name'] ?? '',
                $row['action'],
                $row['reason'],
                $row['user_name'] ?? '',
                $row['old_amount'] ?? '',
                $row['new_amount'] ?? '',
                $row['status_label'] ?? '',
            ]);
        }
        fclose($out);
        exit;
    }

    /** Financial lock management */
    public function lock(): void
    {
        $this->requireCorrectionPermission('accounting.corrections.edit');
        Auth::requireRole(['admin']);

        $this->renderPage('lock', [
            'pageTitle' => 'Financial Lock',
            'lockInfo'  => FinancialLockService::lockInfo(),
        ]);
    }

    /** Apply financial lock / unlock */
    public function lockStore(): void
    {
        $this->requireCorrectionPermission('accounting.corrections.edit');
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'accounting/corrections/lock');
        }

        $reason = trim((string) ($_POST['reason'] ?? ''));
        $action = (string) ($_POST['lock_action'] ?? '');

        try {
            if ($action === 'lock') {
                FinancialLockService::lock($reason, Auth::id());
                $this->flashRedirect('success', 'Accounting period locked.', 'accounting/corrections/lock');
            } elseif ($action === 'unlock') {
                FinancialLockService::unlock($reason, Auth::id());
                $this->flashRedirect('success', 'Accounting period unlocked.', 'accounting/corrections/lock');
            } else {
                throw new RuntimeException('Invalid lock action.');
            }
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'accounting/corrections/lock');
        }
    }

    private function requireCorrectionPermission(string $permission): void
    {
        Auth::requireLogin();
        Auth::requireRole(['admin']);
        if (!Auth::hasPermission($permission)) {
            http_response_code(403);
            View::render('errors/403', [], 'main');
            exit;
        }
    }

    private function renderPage(string $view, array $data): void
    {
        $filters = AccountingService::resolveFilters($_GET);

        $this->view('accounting/corrections/' . $view, array_merge($data, [
            'filters'      => $filters,
            'accountPage'  => 'corrections-' . $view,
            'accountRoute' => 'accounting/corrections' . ($view === 'report' ? '/report' : ($view === 'lock' ? '/lock' : '')),
            'from'         => $filters['from'],
            'to'           => $filters['to'],
            'search'       => $filters['search'],
            'period'       => $filters['period'],
            'page'         => $filters['page'],
        ]));
    }
}
