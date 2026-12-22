<?php
/**
 * Customer Accounting Repair — Super Admin preview and targeted repair.
 */

declare(strict_types=1);

class CustomerAccountingRepairController extends Controller
{
    /** Preview affected customers and repair plans (read-only). */
    public function index(): void
    {
        $this->requireRepairPermission();

        $customerId = (int) ($this->query('customer_id') ?: 0);
        $detail = null;
        $affected = [];
        $scanRequested = array_key_exists('customer_id', $_GET);

        try {
            if ($customerId > 0) {
                $detail = CustomerAccountingReconciliationService::analyzeCustomer($customerId);
            } elseif ($scanRequested) {
                $affected = CustomerAccountingReconciliationService::scanAllCustomers();
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] CustomerAccountingRepairController@index: ' . $e->getMessage()
                . ' in ' . $e->getFile() . ':' . $e->getLine());
            error_log($e->getTraceAsString());
            if ($customerId > 0) {
                $detail = ['error' => 'Analysis failed: ' . $e->getMessage(), 'customer_id' => $customerId];
            } else {
                Session::flash('error', 'Customer accounting scan failed: ' . $e->getMessage());
            }
        }

        $customers = Database::fetchAll(
            'SELECT id, name, customer_code, current_balance FROM customers
             WHERE deleted_at IS NULL ORDER BY name'
        );

        $this->renderPage([
            'pageTitle' => 'Customer Accounting Repair',
            'detail'    => $detail,
            'affected'  => $affected,
            'customers' => $customers,
            'customerId'=> $customerId,
            'scanRequested' => $scanRequested,
            'lockInfo'  => FinancialLockService::lockInfo(),
        ]);
    }

    /** Apply repair for one customer (transactional). */
    public function apply(): void
    {
        $this->requireRepairPermission('accounting.corrections.edit');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'accounting/customer-repair');
        }

        $customerId = (int) ($_POST['customer_id'] ?? 0);
        $confirm = strtoupper(trim((string) ($_POST['confirm'] ?? '')));

        if ($customerId <= 0) {
            $this->flashRedirect('error', 'Customer is required.', 'accounting/customer-repair');
        }

        if ($confirm !== 'YES') {
            $this->flashRedirect(
                'error',
                'Type YES in the confirmation field to apply repair.',
                'accounting/customer-repair?customer_id=' . $customerId
            );
        }

        try {
            FinancialLockService::assertUnlocked();
            $result = CustomerAccountingReconciliationService::applyRepair($customerId);
            ActivityLog::log(
                Auth::id(),
                'repair',
                'Customer accounting repair applied: ' . json_encode($result),
                'customers',
                $customerId
            );
            $msg = sprintf(
                'Repair complete. Balance: %s → %s (expected %s).',
                number_format((float) $result['balance_before'], 2),
                number_format((float) $result['balance_after'], 2),
                number_format((float) $result['expected_after'], 2)
            );
            $this->flashRedirect('success', $msg, 'accounting/customer-repair?customer_id=' . $customerId);
        } catch (Exception $e) {
            $this->flashRedirect('error', $e->getMessage(), 'accounting/customer-repair?customer_id=' . $customerId);
        }
    }

    private function requireRepairPermission(string $permission = 'accounting.corrections.view'): void
    {
        Auth::requireLogin();
        Auth::requireRole(['admin']);
        if (!Auth::hasPermission($permission)) {
            http_response_code(403);
            View::render('errors/403', [], 'main');
            exit;
        }
    }

    /** @param array<string, mixed> $data */
    private function renderPage(array $data): void
    {
        $filters = AccountingService::resolveFilters($_GET);

        $this->view('accounting/customer-repair', array_merge($data, [
            'filters'      => $filters,
            'accountPage'  => 'customer-repair',
            'accountRoute' => 'accounting/customer-repair',
            'from'         => $filters['from'],
            'to'           => $filters['to'],
            'search'       => $filters['search'],
        ]));
    }
}
