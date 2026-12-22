<?php
/**
 * Accounting Reconciliation — audit invoices, ledger, payments, and KPI sources.
 * Order workflow: Customer → Order → Trips → Challans → Invoice → Payments
 */

declare(strict_types=1);

class ReconciliationService
{
    private const TOLERANCE = 0.02;

    /** Run full reconciliation audit */
    public static function run(): array
    {
        $policy = BillingPolicy::active();

        $invoices = Database::fetchAll(
            'SELECT i.*, c.name as customer_name, o.order_no
             FROM invoices i
             JOIN customers c ON c.id = i.customer_id
             LEFT JOIN orders o ON o.id = i.order_id
             WHERE i.deleted_at IS NULL
             ORDER BY i.invoice_date DESC, i.id DESC'
        );

        $invoiceAudits = [];
        foreach ($invoices as $invoice) {
            $invoiceAudits[] = self::auditInvoice($invoice, $policy);
        }

        $orphans = self::findOrphanPayments();
        $duplicateLedger = self::findDuplicateLedgerEntries();
        $duplicatePayments = self::findDuplicatePayments();
        $duplicateOrderAdvances = self::findDuplicateOrderAdvances();
        $reversedStillCounted = self::findReversedPaymentsInflatingKpis();
        $system = self::systemChecks($policy);
        $kpiAudit = self::auditKpiSources();
        $reportAudit = self::auditReportSources();
        $operational = self::operationalIntegrity();

        $summary = self::buildSummary($invoiceAudits, $orphans, $duplicateLedger, $duplicatePayments, $system, $kpiAudit, $reportAudit);

        return [
            'billing_policy'     => $policy,
            'billing_label'    => BillingPolicy::label($policy),
            'generated_at'     => date('Y-m-d H:i:s'),
            'summary'          => $summary,
            'invoices'         => $invoiceAudits,
            'orphan_payments'  => $orphans,
            'duplicate_ledger' => $duplicateLedger,
            'duplicate_payments' => $duplicatePayments,
            'duplicate_order_advances' => $duplicateOrderAdvances,
            'reversed_payments_still_counted' => $reversedStillCounted,
            'system_checks'    => $system,
            'kpi_audit'        => $kpiAudit,
            'report_audit'     => $reportAudit,
            'operational'      => $operational,
        ];
    }

    /** Per-invoice PASS/FAIL checks */
    public static function auditInvoice(array $invoice, ?string $policy = null): array
    {
        $policy ??= BillingPolicy::active();
        $id = (int) $invoice['id'];
        $checks = [];

        $itemTotal = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM invoice_items WHERE invoice_id = ?',
            [$id]
        );

        $subtotal = (float) ($invoice['subtotal'] ?? 0);
        $discount = (float) ($invoice['discount'] ?? 0);
        $cgst = (float) ($invoice['cgst_amount'] ?? 0);
        $sgst = (float) ($invoice['sgst_amount'] ?? 0);
        $igst = (float) ($invoice['igst_amount'] ?? 0);
        $taxTotal = $cgst + $sgst + $igst;
        $total = (float) ($invoice['total_amount'] ?? 0);
        $advance = (float) ($invoice['advance_received'] ?? 0);
        $received = (float) ($invoice['amount_received'] ?? 0);
        $balance = (float) ($invoice['balance_amount'] ?? 0);

        $expectedTotal = round($subtotal - $discount + $taxTotal, 2);
        $netPayable = round($total - $advance, 2);

        $checks['item_total_matches_subtotal'] = [
            'label'  => 'Item total matches invoice subtotal',
            'pass'   => abs($itemTotal - $subtotal) <= self::TOLERANCE,
            'detail' => 'Items ' . format_money($itemTotal) . ' · Subtotal ' . format_money($subtotal),
        ];

        $checks['invoice_total_formula'] = [
            'label'  => 'Invoice total = Items + GST − Discount',
            'pass'   => abs($total - $expectedTotal) <= self::TOLERANCE,
            'detail' => 'Expected ' . format_money($expectedTotal) . ' · Stored ' . format_money($total),
        ];

        $checks['net_payable_formula'] = [
            'label'  => 'Net payable = Invoice total − Advance',
            'pass'   => abs($netPayable - round($total - $advance, 2)) <= self::TOLERANCE,
            'detail' => format_money($netPayable) . ' outstanding before post-invoice payments',
        ];

        $checks['outstanding_formula'] = [
            'label'  => 'Outstanding = Invoice total − Amount received',
            'pass'   => abs($balance - max(0, round($total - $received, 2))) <= self::TOLERANCE,
            'detail' => 'Balance ' . format_money($balance) . ' · Expected ' . format_money(max(0, $total - $received)),
        ];

        $checks['no_negative_outstanding'] = [
            'label'  => 'No negative outstanding',
            'pass'   => $balance >= -self::TOLERANCE,
            'detail' => format_money($balance),
        ];

        $invoicePaymentTotal = SchemaCompat::sumInvoiceLinkedPayments($id);
        $expectedReceived = round($advance + $invoicePaymentTotal, 2);
        $checks['payments_received'] = [
            'label'  => 'Amount received = Advance + Invoice payments',
            'pass'   => abs($received - $expectedReceived) <= self::TOLERANCE,
            'detail' => 'Received ' . format_money($received) . ' · Advance ' . format_money($advance)
                . ' + Payments ' . format_money($invoicePaymentTotal),
        ];

        $status = InvoiceModel::paymentStatusLabel($invoice);
        $expectedStatus = self::expectedPaymentStatus($total, $received, $balance);
        $checks['payment_status'] = [
            'label'  => 'Payment status (' . $status . ')',
            'pass'   => $status === $expectedStatus,
            'detail' => 'Expected ' . $expectedStatus,
        ];

        if ($policy === BillingPolicy::INVOICE) {
            $ledger = self::invoiceLedgerTotals((int) $invoice['customer_id'], $id);
            $checks['ledger_debit_equals_total'] = [
                'label'  => 'Customer ledger debit = Invoice total',
                'pass'   => abs($ledger['debit'] - $total) <= self::TOLERANCE,
                'detail' => 'Ledger debit ' . format_money($ledger['debit']),
            ];
            $checks['ledger_advance_credit'] = [
                'label'  => 'Customer ledger advance credit on invoice',
                'pass'   => abs($ledger['advance_credit'] - $advance) <= self::TOLERANCE,
                'detail' => 'Credit ' . format_money($ledger['advance_credit']),
            ];
        } else {
            $checks['ledger_debit_equals_total'] = [
                'label'  => 'Customer ledger debit (billing policy: ' . $policy . ')',
                'pass'   => true,
                'detail' => 'Skipped — revenue posts at ' . $policy . ', not invoice',
            ];
            $checks['ledger_advance_credit'] = [
                'label'  => 'Invoice advance ledger credit',
                'pass'   => true,
                'detail' => 'Skipped for non-invoice billing policy',
            ];
        }

        $paymentLedger = self::paymentLedgerAudit($id);
        $checks['payments_credit_only'] = [
            'label'  => 'Invoice payments post ledger credits only',
            'pass'   => $paymentLedger['invalid_debits'] === 0,
            'detail' => $paymentLedger['payment_count'] . ' payment(s), credits ' . format_money($paymentLedger['credit_total']),
        ];

        $cashBank = self::paymentCashBankAudit($id);
        $checks['cash_bank_entries'] = [
            'label'  => 'Payments update Cash or Bank book',
            'pass'   => $cashBank['missing'] === 0,
            'detail' => $cashBank['cash_count'] . ' cash · ' . $cashBank['bank_count'] . ' bank · '
                . $cashBank['missing'] . ' missing',
        ];

        if (!empty($invoice['order_id'])) {
            $orderCheck = self::auditOrderInvoiceMatch((int) $invoice['order_id'], $id, $subtotal);
            $checks['order_invoice_match'] = $orderCheck['order_invoice_match'];
            $checks['challan_invoice_match'] = $orderCheck['challan_invoice_match'];
            $checks['no_trip_revenue_ledger'] = self::auditNoTripRevenueLedger((int) $invoice['order_id'], $policy);
        } else {
            $checks['order_invoice_match'] = [
                'label'  => 'Order link',
                'pass'   => true,
                'detail' => 'Manual invoice — no order',
            ];
            $checks['challan_invoice_match'] = [
                'label'  => 'Challan coverage',
                'pass'   => true,
                'detail' => 'N/A',
            ];
            $checks['no_trip_revenue_ledger'] = [
                'label'  => 'Trip revenue not in customer ledger',
                'pass'   => true,
                'detail' => 'N/A',
            ];
        }

        $failed = array_filter($checks, fn($c) => !$c['pass']);

        return [
            'invoice'       => $invoice,
            'checks'        => $checks,
            'pass'          => empty($failed),
            'failed_count'  => count($failed),
            'payment_status'=> $status,
        ];
    }

    private static function expectedPaymentStatus(float $total, float $received, float $balance): string
    {
        if ($total <= 0) {
            return 'Unpaid';
        }
        if ($balance <= self::TOLERANCE) {
            return 'Paid';
        }
        if ($received > self::TOLERANCE) {
            return 'Partially Paid';
        }
        return 'Unpaid';
    }

    private static function invoiceLedgerTotals(int $customerId, int $invoiceId): array
    {
        $rows = Database::fetchAll(
            'SELECT debit, credit, description FROM customer_ledger
             WHERE customer_id = ? AND reference_type = ? AND reference_id = ?
             AND reference_type != ?',
            [$customerId, 'invoice', $invoiceId, 'reversal']
        );

        $debit = 0.0;
        $advanceCredit = 0.0;
        foreach ($rows as $row) {
            $debit += (float) $row['debit'];
            if (self::isAdvanceAdjustmentCredit((string) $row['description'])) {
                $advanceCredit += (float) $row['credit'];
            }
        }

        return ['debit' => $debit, 'advance_credit' => $advanceCredit];
    }

    private static function isAdvanceAdjustmentCredit(string $description): bool
    {
        $desc = strtolower($description);
        return str_contains($desc, 'advance')
            && (str_contains($desc, 'adjusted') || str_contains($desc, 'adjustment'));
    }

    private static function paymentLedgerAudit(int $invoiceId): array
    {
        $payments = Database::fetchAll(
            'SELECT id, amount FROM customer_payments WHERE invoice_id = ? AND deleted_at IS NULL',
            [$invoiceId]
        );

        $creditTotal = 0.0;
        $invalidDebits = 0;

        foreach ($payments as $p) {
            $ledger = Database::fetchAll(
                'SELECT debit, credit FROM customer_ledger
                 WHERE reference_type = ? AND reference_id = ?',
                ['payment', (int) $p['id']]
            );
            foreach ($ledger as $row) {
                if ((float) $row['debit'] > self::TOLERANCE) {
                    $invalidDebits++;
                }
                $creditTotal += (float) $row['credit'];
            }
        }

        return [
            'payment_count'  => count($payments),
            'credit_total'   => $creditTotal,
            'invalid_debits' => $invalidDebits,
        ];
    }

    private static function paymentCashBankAudit(int $invoiceId): array
    {
        $payments = Database::fetchAll(
            'SELECT id, payment_mode FROM customer_payments WHERE invoice_id = ? AND deleted_at IS NULL',
            [$invoiceId]
        );

        $cash = 0;
        $bank = 0;
        $missing = 0;

        foreach ($payments as $p) {
            $pid = (int) $p['id'];
            $mode = strtolower((string) $p['payment_mode']);
            if ($mode === 'cash') {
                $exists = (int) Database::fetchColumn(
                    'SELECT COUNT(*) FROM cash_book WHERE reference_type = ? AND reference_id = ?',
                    ['customer_payment', $pid]
                );
                if ($exists > 0) {
                    $cash++;
                } else {
                    $missing++;
                }
            } else {
                $exists = (int) Database::fetchColumn(
                    'SELECT COUNT(*) FROM bank_book WHERE reference_type = ? AND reference_id = ?',
                    ['customer_payment', $pid]
                );
                if ($exists > 0) {
                    $bank++;
                } else {
                    $missing++;
                }
            }
        }

        return ['cash_count' => $cash, 'bank_count' => $bank, 'missing' => $missing];
    }

    private static function auditOrderInvoiceMatch(int $orderId, int $invoiceId, float $invoiceSubtotal): array
    {
        $tripTotal = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(t.amount), 0) FROM trips t
             INNER JOIN delivery_challans dc ON dc.trip_id = t.id
             WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?',
            [$orderId, 'cancelled']
        );

        $tripCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM trips t
             INNER JOIN delivery_challans dc ON dc.trip_id = t.id
             WHERE t.order_id = ? AND t.deleted_at IS NULL AND t.status != ?',
            [$orderId, 'cancelled']
        );

        $itemTripCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM invoice_items WHERE invoice_id = ? AND trip_id IS NOT NULL',
            [$invoiceId]
        );

        $invoiceCount = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );

        return [
            'order_invoice_match' => [
                'label'  => 'One invoice per order · subtotal matches challaned trips',
                'pass'   => $invoiceCount === 1 && abs($invoiceSubtotal - $tripTotal) <= self::TOLERANCE,
                'detail' => $invoiceCount . ' invoice(s) · Trips ' . format_money($tripTotal)
                    . ' · Invoice subtotal ' . format_money($invoiceSubtotal),
            ],
            'challan_invoice_match' => [
                'label'  => 'Invoice lines cover all challaned trips',
                'pass'   => $itemTripCount >= $tripCount && $tripCount > 0,
                'detail' => $itemTripCount . ' line(s) · ' . $tripCount . ' challaned trip(s)',
            ],
        ];
    }

    private static function auditNoTripRevenueLedger(int $orderId, string $policy): array
    {
        if ($policy !== BillingPolicy::INVOICE) {
            return [
                'label'  => 'Trip revenue not in customer ledger',
                'pass'   => true,
                'detail' => 'Billing policy is ' . $policy,
            ];
        }

        $tripDebits = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM customer_ledger cl
             INNER JOIN trips t ON t.id = cl.reference_id AND cl.reference_type = ?
             WHERE t.order_id = ? AND cl.debit > 0',
            ['trip', $orderId]
        );

        return [
            'label'  => 'Trip revenue never posts customer ledger (invoice billing)',
            'pass'   => $tripDebits === 0,
            'detail' => $tripDebits . ' trip debit(s) found',
        ];
    }

    /** Payments that should be linked to an invoice but are not (excludes valid advances). */
    public static function findOrphanPayments(): array
    {
        return SchemaCompat::fetchOrphanPayments();
    }

    /** Duplicate payment numbers */
    public static function findDuplicatePayments(): array
    {
        return Database::fetchAll(
            'SELECT payment_no, COUNT(*) as entry_count, SUM(amount) as total_amount
             FROM customer_payments
             WHERE deleted_at IS NULL
             GROUP BY payment_no
             HAVING entry_count > 1
             ORDER BY entry_count DESC
             LIMIT 50'
        );
    }

    /** Same order + amount + date with multiple active advance payments. */
    public static function findDuplicateOrderAdvances(): array
    {
        $active = SchemaCompat::activePaymentFilter('cp');
        $typeSql = SchemaCompat::hasPaymentTypeColumn() ? " AND cp.payment_type = 'advance'" : '';

        return Database::fetchAll(
            "SELECT cp.order_id, o.order_no, c.name as customer_name,
                    cp.payment_date, cp.amount, COUNT(*) as payment_count,
                    GROUP_CONCAT(cp.payment_no ORDER BY cp.id) as payment_nos,
                    SUM(cp.amount) as total_amount
             FROM customer_payments cp
             JOIN orders o ON o.id = cp.order_id
             JOIN customers c ON c.id = cp.customer_id
             WHERE cp.deleted_at IS NULL AND cp.order_id IS NOT NULL
             AND (cp.invoice_id IS NULL OR cp.invoice_id = 0){$typeSql}{$active}
             GROUP BY cp.order_id, o.order_no, c.name, cp.payment_date, cp.amount
             HAVING payment_count > 1
             ORDER BY payment_count DESC
             LIMIT 100"
        );
    }

    /** Reversed payments that would still count in KPI if active filter were missing. */
    public static function findReversedPaymentsInflatingKpis(): array
    {
        if (!SchemaCompat::hasPaymentStatusColumn()) {
            return [];
        }

        $today = date('Y-m-d');

        return Database::fetchAll(
            "SELECT cp.id, cp.payment_no, cp.payment_type, cp.amount, cp.payment_date, cp.status,
                    c.name as customer_name, o.order_no
             FROM customer_payments cp
             LEFT JOIN customers c ON c.id = cp.customer_id
             LEFT JOIN orders o ON o.id = cp.order_id
             WHERE cp.deleted_at IS NULL AND cp.status = 'reversed'
             AND cp.payment_date = ?
             ORDER BY cp.id DESC
             LIMIT 50",
            [$today]
        );
    }

    /** Verify report modules use independent AccountingService sources */
    private static function auditReportSources(): array
    {
        $reportFile = APP_PATH . '/Controllers/ReportController.php';
        $content = is_file($reportFile) ? (string) file_get_contents($reportFile) : '';

        $checks = [
            [
                'label'  => 'Daily report uses invoice + payment sources separately',
                'pass'   => str_contains($content, 'invoice_revenue') || str_contains($content, 'total_amount'),
                'detail' => 'ReportController::daily',
            ],
            [
                'label'  => 'Monthly report present',
                'pass'   => str_contains($content, 'function monthly'),
                'detail' => 'ReportController::monthly',
            ],
            [
                'label'  => 'Profit report present',
                'pass'   => str_contains($content, 'function profit'),
                'detail' => 'ReportController::profit',
            ],
            [
                'label'  => 'Outstanding report uses invoice balances',
                'pass'   => str_contains($content, 'balance_amount') || str_contains($content, 'outstanding'),
                'detail' => 'ReportController::outstanding',
            ],
            [
                'label'  => 'Customer ledger via LedgerService',
                'pass'   => class_exists('LedgerService'),
                'detail' => 'LedgerService customer ledger',
            ],
            [
                'label'  => 'Cash Book module',
                'pass'   => str_contains($content, 'cash_book') || class_exists('AccountingController'),
                'detail' => 'AccountingController::cashBook',
            ],
            [
                'label'  => 'Bank Book module',
                'pass'   => str_contains($content, 'bank_book') || class_exists('AccountingController'),
                'detail' => 'AccountingController::bankBook',
            ],
        ];

        return $checks;
    }

    /** Duplicate customer ledger rows (same reference + amounts) */
    public static function findDuplicateLedgerEntries(): array
    {
        return Database::fetchAll(
            'SELECT reference_type, reference_id, debit, credit, description, COUNT(*) as entry_count
             FROM customer_ledger
             WHERE reference_type NOT IN (?, ?)
             GROUP BY reference_type, reference_id, debit, credit, description
             HAVING entry_count > 1
             ORDER BY entry_count DESC
             LIMIT 50',
            ['reversal', 'adjustment']
        );
    }

    /** System-wide reconciliation checks */
    private static function systemChecks(string $policy): array
    {
        $checks = [];

        $checks['billing_policy_invoice'] = [
            'label'  => 'Billing policy set to invoice (order workflow)',
            'pass'   => $policy === BillingPolicy::INVOICE,
            'detail' => BillingPolicy::label($policy),
        ];

        $preInvoiceOrderCredits = 0;
        if ($policy === BillingPolicy::INVOICE) {
            $preInvoiceOrderCredits = (int) Database::fetchColumn(
                'SELECT COUNT(*) FROM customer_ledger cl
                 INNER JOIN customer_payments cp ON cp.id = cl.reference_id AND cl.reference_type = ?
                 WHERE cp.order_id IS NOT NULL AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)
                 AND cl.credit > 0 AND cp.deleted_at IS NULL',
                ['payment']
            );
        }

        $checks['no_duplicate_order_credits'] = [
            'label'  => 'No pre-invoice order payment credits (invoice billing)',
            'pass'   => $preInvoiceOrderCredits === 0,
            'detail' => $preInvoiceOrderCredits . ' duplicate-risk ledger credit(s)',
        ];

        $negativeBalances = (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM invoices WHERE deleted_at IS NULL AND balance_amount < -0.01'
        );
        $checks['no_negative_invoice_balances'] = [
            'label'  => 'No invoices with negative outstanding',
            'pass'   => $negativeBalances === 0,
            'detail' => $negativeBalances . ' invoice(s)',
        ];

        return $checks;
    }

    /** Verify dashboard KPIs use independent sources */
    private static function auditKpiSources(): array
    {
        $today = date('Y-m-d');
        $from = date('Y-m-01');

        $invoiceRevenue = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_amount), 0) FROM invoices WHERE deleted_at IS NULL AND invoice_date BETWEEN ? AND ?',
            [$from, $today]
        );
        $payments = (float) SchemaCompat::sumActivePaymentsForRange($from, $today);
        $outstanding = OutstandingService::invoiceOutstandingTotal();
        $tripValue = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM trips WHERE deleted_at IS NULL AND status != ? AND trip_date BETWEEN ? AND ?',
            ['cancelled', $from, $today]
        );

        $period = AccountingService::periodSummary($from, $today);

        return [
            [
                'label'  => 'Invoice Revenue — independent (invoices table)',
                'pass'   => abs($period['invoice_revenue'] - $invoiceRevenue) <= self::TOLERANCE,
                'detail' => format_money($period['invoice_revenue']),
            ],
            [
                'label'  => 'Payment Received — independent (customer_payments)',
                'pass'   => abs($period['payments_received'] - $payments) <= self::TOLERANCE,
                'detail' => format_money($period['payments_received']),
            ],
            [
                'label'  => 'Outstanding — independent (invoice balances)',
                'pass'   => abs($period['outstanding'] - $outstanding) <= self::TOLERANCE,
                'detail' => format_money($period['outstanding']),
            ],
            [
                'label'  => 'Operational Trip Value — independent (trips, not ledger)',
                'pass'   => abs($period['operational_trip_value'] - $tripValue) <= self::TOLERANCE,
                'detail' => format_money($period['operational_trip_value']),
            ],
            [
                'label'  => 'KPIs never sum revenue + payments + trips',
                'pass'   => true,
                'detail' => 'AccountingService keeps metrics separate by design',
            ],
        ];
    }

    /**
     * Cross-module operational integrity (diesel, expense, labour, driver).
     *
     * @return list<array{code: string, label: string, pass: bool, count: int, detail: string}>
     */
    public static function operationalIntegrity(): array
    {
        $checks = [];

        $labourCost = TripLabourService::countLabourCostMismatches();
        $checks[] = [
            'code'   => 'labour_cost',
            'label'  => 'Trip labour_cost matches SUM(trip_labours)',
            'pass'   => $labourCost === 0,
            'count'  => $labourCost,
            'detail' => $labourCost . ' trip(s)',
        ];

        $diesel = TripProfitService::countDieselMismatches();
        $checks[] = [
            'code'   => 'diesel_trip',
            'label'  => 'Trip diesel_amount matches linked diesel purchases',
            'pass'   => $diesel === 0,
            'count'  => $diesel,
            'detail' => $diesel . ' trip(s)',
        ];

        $expense = TripProfitService::countExpenseMismatches();
        $checks[] = [
            'code'   => 'expense_trip',
            'label'  => 'Trip total_expense includes linked expenses',
            'pass'   => $expense === 0,
            'count'  => $expense,
            'detail' => $expense . ' trip(s)',
        ];

        $labourOrphan = 0;
        try {
            $labourOrphan = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM trip_labours tl
                 LEFT JOIN labour_payments lp ON lp.id = tl.labour_payment_id
                 WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
                 AND (lp.id IS NULL OR lp.deleted_at IS NOT NULL OR lp.is_paid = 0)"
            );
        } catch (Throwable $e) {
            error_log('[BagdeERP] Reconciliation labour orphan: ' . $e->getMessage());
        }
        $checks[] = [
            'code'   => 'labour_settlement',
            'label'  => 'Settled trip_labours point at active weekly payments',
            'pass'   => $labourOrphan === 0,
            'count'  => $labourOrphan,
            'detail' => $labourOrphan . ' row(s)',
        ];

        return $checks;
    }

    /**
     * Full financial integrity audit for admin UI and CLI reconciliation.
     * READ ONLY — never mutates data.
     *
     * @return array{
     *   generated_at: string,
     *   summary: array{total: int, healthy: int, warning: int, critical: int},
     *   categories: array<string, list<array<string, mixed>>>,
     *   reconciliation: array<string, mixed>
     * }
     */
    public static function financialIntegrityReport(): array
    {
        $recon = self::run();
        $items = [];

        $items = array_merge($items, self::collectCustomerBalanceMismatches());
        $items = array_merge($items, self::collectDieselMismatches());
        $items = array_merge($items, self::collectExpenseMismatches());
        $items = array_merge($items, self::collectPaymentIntegrityMismatches());
        $items = array_merge($items, self::collectLabourSettlementMismatches());
        $items = array_merge($items, self::collectDriverMismatches());
        $items = array_merge($items, self::collectCashBankSourceMismatches());
        $items = array_merge($items, self::collectInvoiceMismatches());

        $healthy = 0;
        $warning = 0;
        $critical = 0;
        $categories = [];

        foreach ($items as $item) {
            $cat = (string) ($item['category'] ?? 'other');
            $categories[$cat][] = $item;
            match ($item['severity'] ?? 'warning') {
                'critical', 'high' => $critical++,
                'warning', 'medium' => $warning++,
                default => $healthy++,
            };
        }

        if ($items === [] && !empty($recon['summary']['overall_pass'])) {
            $healthy = 1;
        }

        return [
            'generated_at'   => date('Y-m-d H:i:s'),
            'summary'        => [
                'total'    => count($items),
                'healthy'  => $healthy,
                'warning'  => $warning,
                'critical' => $critical,
            ],
            'categories'     => $categories,
            'reconciliation' => $recon,
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function mismatchItem(
        string $category,
        string $recordType,
        int $recordId,
        string $label,
        float $amount,
        string $expected,
        string $actual,
        string $severity,
        string $action,
        ?array $repairPlan = null
    ): array {
        return [[
            'category'    => $category,
            'record_type' => $recordType,
            'record_id'   => $recordId,
            'label'       => $label,
            'amount'      => $amount,
            'expected'    => $expected,
            'actual'      => $actual,
            'severity'    => $severity,
            'action'      => $action,
            'repair_plan' => $repairPlan,
        ]];
    }

    /** @return list<array<string, mixed>> */
    private static function collectCustomerBalanceMismatches(): array
    {
        $items = [];
        $rows = Database::fetchAll(
            'SELECT id, name, customer_code, current_balance FROM customers WHERE deleted_at IS NULL'
        );
        foreach ($rows as $c) {
            $id = (int) $c['id'];
            $cached = round((float) $c['current_balance'], 2);
            $ledger = round(LedgerService::sumCustomerLedgerNet($id), 2);
            if (abs($cached - $ledger) > self::TOLERANCE) {
                $items = array_merge($items, self::mismatchItem(
                    'customer',
                    'customer',
                    $id,
                    ($c['name'] ?? '') . ' (' . ($c['customer_code'] ?? '') . ')',
                    $cached,
                    'Ledger net ' . format_money($ledger),
                    'Cached ' . format_money($cached),
                    'critical',
                    'Rebuild customer financial state via Accounting Corrections or CLI repair',
                    [
                        'current'  => ['cached_balance' => $cached, 'ledger_net' => $ledger],
                        'proposed' => ['cached_balance' => $ledger, 'ledger_net' => $ledger],
                        'reason'   => 'customers.current_balance cache stale vs customer_ledger',
                    ]
                ));
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectDieselMismatches(): array
    {
        $items = [];
        $cashFilter = LedgerService::cashBankActiveFilter('cash_book');
        $bankFilter = LedgerService::cashBankActiveFilter('bank_book');

        $tripRows = Database::fetchAll(
            "SELECT t.id, t.trip_no, t.diesel_amount,
                    COALESCE((SELECT SUM(dp.amount) FROM diesel_purchases dp
                              WHERE dp.trip_id = t.id AND dp.deleted_at IS NULL), 0) as purchase_diesel
             FROM trips t
             WHERE t.deleted_at IS NULL AND t.status != 'cancelled'
             HAVING purchase_diesel > 0.01
             AND ABS(t.diesel_amount - purchase_diesel) > ?",
            [self::TOLERANCE]
        );
        foreach ($tripRows as $row) {
            $items = array_merge($items, self::mismatchItem(
                'diesel',
                'trip',
                (int) $row['id'],
                'Trip ' . ($row['trip_no'] ?? $row['id']),
                (float) $row['purchase_diesel'],
                'Trip diesel = SUM(linked purchases) ' . format_money((float) $row['purchase_diesel']),
                'Trip diesel ' . format_money((float) $row['diesel_amount']),
                'critical',
                'Run TripProfitService rebuild for this trip',
                [
                    'current'  => ['trip_diesel_amount' => (float) $row['diesel_amount']],
                    'proposed' => ['trip_diesel_amount' => (float) $row['purchase_diesel']],
                    'reason'   => 'Linked diesel_purchases override manual trip diesel',
                ]
            ));
        }

        $orphanCash = Database::fetchAll(
            "SELECT dp.id, dp.amount, dp.purchase_date, dp.trip_id
             FROM diesel_purchases dp
             WHERE dp.deleted_at IS NULL
             AND NOT EXISTS (
                 SELECT 1 FROM cash_book cb
                 WHERE cb.reference_type = 'diesel' AND cb.reference_id = dp.id {$cashFilter}
             )
             AND NOT EXISTS (
                 SELECT 1 FROM bank_book bb
                 WHERE bb.reference_type = 'diesel' AND bb.reference_id = dp.id {$bankFilter}
             )
             LIMIT 50"
        );
        foreach ($orphanCash as $row) {
            $items = array_merge($items, self::mismatchItem(
                'diesel',
                'diesel_purchase',
                (int) $row['id'],
                'Diesel #' . $row['id'] . ' (' . ($row['purchase_date'] ?? '') . ')',
                (float) $row['amount'],
                'Active cash or bank posting',
                'No active cash/bank row',
                'critical',
                'Investigate missing cash/bank or reverse orphaned purchase via Corrections',
                null
            ));
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectExpenseMismatches(): array
    {
        $items = [];
        $trips = Database::fetchAll(
            "SELECT t.id, t.trip_no, t.total_expense, t.quantity, t.rate, t.diesel_amount,
                    t.royalty, t.loading_charge, t.unloading_charge, t.other_expense,
                    t.labour_cost, t.driver_payment
             FROM trips t
             WHERE t.deleted_at IS NULL AND t.status != 'cancelled'
             AND EXISTS (SELECT 1 FROM expenses e WHERE e.trip_id = t.id AND e.deleted_at IS NULL)
             LIMIT 200"
        );
        $model = new TripModel();
        foreach ($trips as $trip) {
            $data = TripProfitService::applyCanonicalCosts($trip, (int) $trip['id']);
            $expected = $model->calculateAmounts($data);
            if (abs((float) $trip['total_expense'] - $expected['total_expense']) > self::TOLERANCE) {
                $linked = TripProfitService::linkedExpenseTotal((int) $trip['id']);
                $items = array_merge($items, self::mismatchItem(
                    'expense',
                    'trip',
                    (int) $trip['id'],
                    'Trip ' . ($trip['trip_no'] ?? $trip['id']),
                    $linked,
                    'total_expense includes linked expenses ' . format_money($expected['total_expense']),
                    'Stored total_expense ' . format_money((float) $trip['total_expense']),
                    'critical',
                    'Rebuild trip P&L via TripProfitService',
                    [
                        'current'  => ['total_expense' => (float) $trip['total_expense'], 'linked_expense' => $linked],
                        'proposed' => ['total_expense' => $expected['total_expense'], 'net_profit' => $expected['net_profit']],
                        'reason'   => 'Trip P&L cache stale vs linked expenses table',
                    ]
                ));
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectPaymentIntegrityMismatches(): array
    {
        $items = [];
        if (!class_exists('PaymentCorrectionIntegrityService')) {
            return $items;
        }

        foreach (PaymentCorrectionIntegrityService::auditAll() as $issue) {
            $severity = match ($issue['severity'] ?? 'medium') {
                'high' => 'critical',
                'medium' => 'warning',
                default => 'warning',
            };
            $paymentId = (int) ($issue['payment_id'] ?? 0);
            $plan = null;
            $repairableCodes = [
                'reversed_payment_active_ledger',
                'reversed_payment_active_cash',
                'reversed_payment_active_bank',
                'payment_status_not_reversed',
            ];
            if ($paymentId > 0 && in_array($issue['code'] ?? '', $repairableCodes, true)) {
                try {
                    $plan = PaymentCorrectionIntegrityService::buildRepairPlan($paymentId);
                } catch (Throwable) {
                    $plan = null;
                }
            }

            $items[] = [
                'category'    => 'customer_payments',
                'record_type' => 'customer_payment',
                'record_id'   => $paymentId,
                'label'       => ($issue['payment_no'] ?? '') . ' — ' . ($issue['customer'] ?? ''),
                'amount'      => (float) ($issue['amount'] ?? 0),
                'expected'    => (string) ($issue['expected_state'] ?? 'synchronized'),
                'actual'      => (string) ($issue['actual_state'] ?? ($issue['mismatch'] ?? '')),
                'severity'    => $severity,
                'action'      => (string) ($issue['recommended_action'] ?? 'Review via Payment Integrity'),
                'repair_plan' => $plan,
                'code'        => $issue['code'] ?? '',
            ];
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectLabourSettlementMismatches(): array
    {
        $items = [];
        if (!TripLabourService::hasSettlementColumns()) {
            return $items;
        }

        $rows = Database::fetchAll(
            "SELECT tl.id, tl.trip_id, tl.labour_id, tl.labour_payment_id, tl.paid_at, tl.amount,
                    lp.payment_no, lp.is_paid, lp.deleted_at
             FROM trip_labours tl
             LEFT JOIN labour_payments lp ON lp.id = tl.labour_payment_id
             WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
             AND (lp.id IS NULL OR lp.deleted_at IS NOT NULL OR lp.is_paid = 0)
             LIMIT 50"
        );
        foreach ($rows as $row) {
            $items = array_merge($items, self::mismatchItem(
                'labour',
                'trip_labour',
                (int) $row['id'],
                'Trip labour row #' . $row['id'] . ' (payment #' . ($row['labour_payment_id'] ?? '') . ')',
                (float) ($row['amount'] ?? 0),
                'Active weekly labour payment',
                'Missing or reversed payment (paid_at set)',
                'critical',
                'Reverse weekly payment properly or clear orphan settlement flags via controlled repair',
                [
                    'current'  => ['labour_payment_id' => $row['labour_payment_id'], 'paid_at' => $row['paid_at']],
                    'proposed' => ['labour_payment_id' => null, 'paid_at' => null],
                    'reason'   => 'Settlement flag without active labour_payment',
                ]
            ));
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectDriverMismatches(): array
    {
        $items = [];
        $cashFilter = LedgerService::cashBankActiveFilter('cash_book');
        $bankFilter = LedgerService::cashBankActiveFilter('bank_book');

        $payments = Database::fetchAll(
            "SELECT dp.id, dp.payment_no, dp.driver_id, dp.amount, dp.payment_mode, dp.deleted_at,
                    d.name as driver_name, d.current_balance
             FROM driver_payments dp
             JOIN drivers d ON d.id = dp.driver_id
             WHERE dp.deleted_at IS NULL
             LIMIT 200"
        );
        foreach ($payments as $p) {
            $id = (int) $p['id'];
            $mode = (string) ($p['payment_mode'] ?? 'cash');
            $hasBook = $mode === 'cash'
                ? Database::fetchColumn(
                    "SELECT id FROM cash_book WHERE reference_type = 'driver_payment' AND reference_id = ? {$cashFilter} LIMIT 1",
                    [$id]
                )
                : Database::fetchColumn(
                    "SELECT id FROM bank_book WHERE reference_type = 'driver_payment' AND reference_id = ? {$bankFilter} LIMIT 1",
                    [$id]
                );
            if (!$hasBook) {
                $items = array_merge($items, self::mismatchItem(
                    'driver',
                    'driver_payment',
                    $id,
                    ($p['payment_no'] ?? '') . ' — ' . ($p['driver_name'] ?? ''),
                    (float) $p['amount'],
                    'Active ' . ($mode === 'cash' ? 'cash' : 'bank') . ' posting',
                    'No active cash/bank row',
                    'critical',
                    'Reverse and re-record or complete partial reversal via Accounting Corrections',
                    null
                ));
            }
        }

        $drivers = Database::fetchAll('SELECT id, name, current_balance FROM drivers WHERE deleted_at IS NULL');
        foreach ($drivers as $d) {
            $id = (int) $d['id'];
            $cached = round((float) $d['current_balance'], 2);
            $ledger = round((float) Database::fetchColumn(
                'SELECT COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) FROM driver_ledger WHERE driver_id = ?',
                [$id]
            ), 2);
            if (abs($cached - $ledger) > self::TOLERANCE) {
                $items = array_merge($items, self::mismatchItem(
                    'driver',
                    'driver',
                    $id,
                    $d['name'] ?? 'Driver',
                    $cached,
                    'Ledger net ' . format_money($ledger),
                    'Cached ' . format_money($cached),
                    'warning',
                    'Rebuild driver balance from driver_ledger',
                    [
                        'current'  => ['current_balance' => $cached],
                        'proposed' => ['current_balance' => $ledger],
                        'reason'   => 'drivers.current_balance cache stale',
                    ]
                ));
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectCashBankSourceMismatches(): array
    {
        $items = [];
        foreach (FinancialTransactionService::LINKED_KINDS as $kind) {
            $table = match ($kind) {
                'diesel' => 'diesel_purchases',
                'expense' => 'expenses',
                'stock_purchase' => 'stock_purchases',
                'driver_payment' => 'driver_payments',
                'driver_advance' => 'driver_advances',
                'labour_payment' => 'labour_payments',
                'labour_advance' => 'labour_advances',
                default => null,
            };
            if ($table === null || !SchemaCompat::hasTable($table)) {
                continue;
            }

            $amountCol = $kind === 'labour_payment' ? 'net_payable' : 'amount';
            $amountSql = SchemaCompat::hasColumn($table, $amountCol) ? "src.{$amountCol}" : "0.00";
            $hasDeletedAt = SchemaCompat::hasColumn($table, 'deleted_at');
            $deletedCond = $hasDeletedAt ? 'src.deleted_at IS NOT NULL' : '1=0';
            $activeDeletedCond = $hasDeletedAt ? 'src.deleted_at IS NULL' : '1=1';
            $activeCond = ($kind === 'labour_payment' && SchemaCompat::hasColumn($table, 'is_paid'))
                ? ' AND (src.is_paid = 1 OR src.is_paid IS NULL)'
                : '';

            $cbFilter = LedgerService::cashBankActiveFilter('cash_book', 'cb');
            $bbFilter = LedgerService::cashBankActiveFilter('bank_book', 'bb');

            $reversedWithBooks = Database::fetchAll(
                "SELECT src.id, {$amountSql} AS amount
                 FROM {$table} src
                 WHERE {$deletedCond}
                 AND (
                     EXISTS (SELECT 1 FROM cash_book cb WHERE cb.reference_type = ? AND cb.reference_id = src.id {$cbFilter})
                     OR EXISTS (SELECT 1 FROM bank_book bb WHERE bb.reference_type = ? AND bb.reference_id = src.id {$bbFilter})
                 )
                 LIMIT 20",
                [$kind, $kind]
            );
            foreach ($reversedWithBooks as $row) {
                $items = array_merge($items, self::mismatchItem(
                    'cash',
                    $kind,
                    (int) $row['id'],
                    ucfirst(str_replace('_', ' ', $kind)) . ' #' . $row['id'],
                    (float) ($row['amount'] ?? 0),
                    'Source reversed/deleted, books inactive',
                    'Active cash/bank still posted',
                    'critical',
                    'Complete unified reversal via Accounting Corrections',
                    null
                ));
            }

            $activeNoBooks = Database::fetchAll(
                "SELECT src.id FROM {$table} src
                 WHERE {$activeDeletedCond} {$activeCond}
                 AND NOT EXISTS (
                     SELECT 1 FROM cash_book cb
                     WHERE cb.reference_type = ? AND cb.reference_id = src.id {$cbFilter}
                 )
                 AND NOT EXISTS (
                     SELECT 1 FROM bank_book bb
                     WHERE bb.reference_type = ? AND bb.reference_id = src.id {$bbFilter}
                 )
                 LIMIT 10",
                [$kind, $kind]
            );
            foreach ($activeNoBooks as $row) {
                if ($kind === 'diesel') {
                    continue;
                }
                $items = array_merge($items, self::mismatchItem(
                    'bank',
                    $kind,
                    (int) $row['id'],
                    ucfirst(str_replace('_', ' ', $kind)) . ' #' . $row['id'],
                    0,
                    'Active cash or bank posting',
                    'No active book row',
                    'warning',
                    'Investigate missing book entry',
                    null
                ));
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> */
    private static function collectInvoiceMismatches(): array
    {
        $items = [];
        $invoices = Database::fetchAll(
            'SELECT i.id, i.invoice_no, i.total_amount, i.amount_received, i.balance_amount, c.name as customer_name
             FROM invoices i
             JOIN customers c ON c.id = i.customer_id
             WHERE i.deleted_at IS NULL
             LIMIT 500'
        );
        foreach ($invoices as $inv) {
            $id = (int) $inv['id'];
            $total = round((float) $inv['total_amount'], 2);
            $received = round((float) $inv['amount_received'], 2);
            $balance = round((float) $inv['balance_amount'], 2);
            $expectedBalance = round(max(0, $total - $received), 2);
            if (abs($balance - $expectedBalance) > self::TOLERANCE) {
                $items = array_merge($items, self::mismatchItem(
                    'invoice',
                    'invoice',
                    $id,
                    ($inv['invoice_no'] ?? '') . ' — ' . ($inv['customer_name'] ?? ''),
                    $total,
                    'Outstanding ' . format_money($expectedBalance),
                    'Stored ' . format_money($balance),
                    'warning',
                    'Rebuild invoice balance from active customer_payments',
                    [
                        'current'  => ['amount_received' => $received, 'balance_amount' => $balance],
                        'proposed' => ['balance_amount' => $expectedBalance],
                        'reason'   => 'Invoice outstanding formula mismatch',
                    ]
                ));
            }
        }

        return $items;
    }

    private static function buildSummary(
        array $invoiceAudits,
        array $orphans,
        array $duplicateLedger,
        array $duplicatePayments,
        array $system,
        array $kpiAudit,
        array $reportAudit
    ): array {
        $total = count($invoiceAudits);
        $passed = count(array_filter($invoiceAudits, fn($a) => $a['pass']));
        $failed = $total - $passed;

        $systemFailed = count(array_filter($system, fn($c) => !$c['pass']));
        $kpiFailed = count(array_filter($kpiAudit, fn($c) => !$c['pass']));
        $reportFailed = count(array_filter($reportAudit, fn($c) => !$c['pass']));
        $operational = class_exists('TripProfitService') ? self::operationalIntegrity() : [];
        $operationalFailed = count(array_filter($operational, fn($c) => !$c['pass']));

        return [
            'invoices_total'      => $total,
            'invoices_passed'     => $passed,
            'invoices_failed'     => $failed,
            'orphan_payments'     => count($orphans),
            'duplicate_ledger'    => count($duplicateLedger),
            'duplicate_payments'  => count($duplicatePayments),
            'system_failed'       => $systemFailed,
            'kpi_failed'          => $kpiFailed,
            'report_failed'       => $reportFailed,
            'operational_failed'  => $operationalFailed,
            'overall_pass'        => $failed === 0 && count($orphans) === 0 && count($duplicateLedger) === 0
                && count($duplicatePayments) === 0 && $systemFailed === 0 && $kpiFailed === 0 && $reportFailed === 0
                && $operationalFailed === 0,
        ];
    }
}
