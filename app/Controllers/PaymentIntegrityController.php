<?php
/**
 * Payment Integrity — audit and repair desynchronized payment transactions.
 */

declare(strict_types=1);

class PaymentIntegrityController extends Controller
{
    /** Audit payment linkage issues (read-only). */
    public function index(): void
    {
        $this->requireAccess('accounting.corrections.view');

        $date = $this->query('date') ?: null;
        $paymentId = (int) ($this->query('payment_id') ?: 0);
        $issues = [];
        $plan = null;
        $schemaOk = true;
        $schemaError = '';

        try {
            PaymentCorrectionIntegrityService::assertRepairSchema();
        } catch (RuntimeException $e) {
            $schemaOk = false;
            $schemaError = $e->getMessage();
        }

        if ($schemaOk) {
            try {
                if ($paymentId > 0) {
                    $issues = PaymentCorrectionIntegrityService::auditPayment($paymentId);
                    $issues = array_map(
                        static fn(array $row): array => array_merge(['payment_id' => $paymentId], $row),
                        $issues
                    );
                    if ($issues !== []) {
                        try {
                            $plan = PaymentCorrectionIntegrityService::buildRepairPlan($paymentId);
                        } catch (RuntimeException $e) {
                            $plan = ['status' => 'manual', 'message' => $e->getMessage()];
                        }
                    }
                } else {
                    $issues = PaymentCorrectionIntegrityService::auditAll($date);
                }
            } catch (Throwable $e) {
                error_log('[BagdeERP] Payment integrity audit: ' . $e->getMessage());
                Session::flash('error', 'Audit failed: ' . $e->getMessage());
            }
        }

        $this->renderPage([
            'pageTitle'   => 'Payment Integrity',
            'issues'      => $issues,
            'plan'        => $plan,
            'paymentId'   => $paymentId,
            'date'        => $date ?? date('Y-m-d'),
            'schemaOk'    => $schemaOk,
            'schemaError' => $schemaError,
            'lockInfo'    => FinancialLockService::lockInfo(),
        ]);
    }

    /** POST — apply unified payment repair for one payment. */
    public function repair(): void
    {
        $this->requireAccess('accounting.corrections.edit');

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request. Please refresh and try again.', 'accounting/payment-integrity');
        }

        $paymentId = (int) ($_POST['payment_id'] ?? 0);
        $confirm = strtoupper(trim((string) ($_POST['confirm'] ?? '')));
        $reason = trim((string) ($_POST['reason'] ?? ''));

        if ($paymentId <= 0) {
            $this->flashRedirect(
                'error',
                'Payment ID is required. Selected record is not a repairable payment transaction.',
                'accounting/payment-integrity'
            );
        }

        if ($confirm !== 'YES') {
            $this->flashRedirect(
                'error',
                'Type YES in the confirmation field to apply repair.',
                'accounting/payment-integrity?payment_id=' . $paymentId
            );
        }

        if (mb_strlen($reason) < 10) {
            $this->flashRedirect(
                'error',
                'Correction reason is required (minimum 10 characters).',
                'accounting/payment-integrity?payment_id=' . $paymentId
            );
        }

        try {
            FinancialLockService::assertUnlocked();
            $result = PaymentCorrectionIntegrityService::applyRepair($paymentId, $reason);

            ActivityLog::log(
                Auth::id(),
                'repair',
                'Payment integrity repair: ' . json_encode($result),
                'customer_payments',
                $paymentId
            );

            $type = ($result['status'] ?? '') === 'synced' ? 'info' : 'success';
            $this->flashRedirect(
                $type,
                $result['message'] ?? 'Repair completed.',
                'accounting/payment-integrity?payment_id=' . $paymentId
            );
        } catch (Throwable $e) {
            error_log('[BagdeERP] Payment integrity repair POST: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            $this->flashRedirect(
                'error',
                'Payment repair failed. No financial data was changed. '
                . 'Please check System Health / application logs. '
                . '(' . $e->getMessage() . ')',
                'accounting/payment-integrity?payment_id=' . $paymentId
            );
        }
    }

    private function requireAccess(string $permission): void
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
        $this->view('accounting/payment-integrity', array_merge($data, [
            'accountPage'  => 'payment-integrity',
            'accountRoute' => 'accounting/payment-integrity',
        ]));
    }
}
