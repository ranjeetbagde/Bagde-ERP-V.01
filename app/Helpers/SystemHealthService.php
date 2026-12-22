<?php
/**
 * System Health — environment, schema, migration, and financial integrity checks.
 */

declare(strict_types=1);

class SystemHealthService
{
    /** Critical columns that cause HTTP 500 when missing. */
    private const CRITICAL_COLUMNS = [
        ['orders', 'delivery_type', 'Order create / delivery workflow', '019'],
        ['orders', 'pickup_date', 'Pickup workflow', '014'],
        ['customer_payments', 'payment_type', 'Dashboard / Invoice / Payments', '012'],
        ['customer_payments', 'invoice_id', 'Invoice payment linking', '006'],
        ['customer_payments', 'status', 'Payment reversal / correction rebuild', '021'],
        ['trip_labours', 'labour_payment_id', 'Weekly labour settlement tracking', '022'],
    ];

    /** @return list<array{table: string, column: string, label: string, migration: string}> */
    public static function criticalSchemaGaps(): array
    {
        $gaps = [];
        foreach (self::CRITICAL_COLUMNS as [$table, $column, $label, $migration]) {
            if (!SchemaCompat::hasColumn($table, $column)) {
                $gaps[] = [
                    'table'     => $table,
                    'column'    => $column,
                    'label'     => $label,
                    'migration' => $migration,
                ];
            }
        }

        return $gaps;
    }

    /** Financial integrity checks — repair suggestions only, no auto-fix. */
    public static function financialIntegrityChecks(): array
    {
        $checks = [];

        if (!SchemaCompat::hasPaymentStatusColumn()) {
            $checks[] = [
                'level'   => 'high',
                'code'    => 'migration_021_missing',
                'message' => 'customer_payments.status column missing — reversed payments may be counted in invoice totals.',
                'repair'  => 'Apply migration 021_accounting_payment_status.sql via Settings → Migrations.',
            ];
        }

        if (!TripLabourService::hasSettlementColumns()) {
            $checks[] = [
                'level'   => 'high',
                'code'    => 'migration_022_missing',
                'message' => 'trip_labours settlement columns missing — weekly labour can double-pay.',
                'repair'  => 'Apply migration 022_trip_labour_settlement.sql via Settings → Migrations.',
            ];
        }

        try {
            $labourMismatch = TripLabourService::countLabourCostMismatches();
            if ($labourMismatch > 0) {
                $checks[] = [
                    'level'   => 'high',
                    'code'    => 'labour_cost_mismatch',
                    'message' => "{$labourMismatch} trip(s) have trips.labour_cost ≠ SUM(trip_labours.amount).",
                    'repair'  => 'Re-save affected trips via Labour Payment form to recalculate from trip_labours.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health labour mismatch check: ' . $e->getMessage());
        }

        try {
            $invoiceOutstanding = OutstandingService::invoiceOutstandingTotal();
            $customerOutstanding = OutstandingService::customerOutstandingTotal();
            if (abs($invoiceOutstanding - $customerOutstanding) > 1000 && $invoiceOutstanding > 0 && $customerOutstanding > 0) {
                $checks[] = [
                    'level'   => 'medium',
                    'code'    => 'outstanding_divergence',
                    'message' => sprintf(
                        'Invoice outstanding (₹%s) differs significantly from customer balance total (₹%s).',
                        number_format($invoiceOutstanding, 2),
                        number_format($customerOutstanding, 2)
                    ),
                    'repair'  => 'Run Accounting → Reconciliation and apply corrections if ledger rows are wrong.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health outstanding check: ' . $e->getMessage());
        }

        try {
            if (class_exists('ReconciliationService')) {
                $recon = ReconciliationService::run();
                if (empty($recon['summary']['overall_pass'])) {
                    $checks[] = [
                        'level'   => 'medium',
                        'code'    => 'reconciliation_failures',
                        'message' => sprintf(
                            'Reconciliation found %d invoice failure(s), %d orphan payment(s).',
                            (int) ($recon['summary']['invoices_failed'] ?? 0),
                            count($recon['orphan_payments'] ?? [])
                        ),
                        'repair'  => 'Review Accounting → Reconciliation report and apply corrections.',
                    ];
                }

                $duplicateAdvances = count($recon['duplicate_order_advances'] ?? []);
                if ($duplicateAdvances > 0) {
                    $checks[] = [
                        'level'   => 'high',
                        'code'    => 'duplicate_order_advances',
                        'message' => "{$duplicateAdvances} order(s) have duplicate active advance payments (same amount/date).",
                        'repair'  => 'Run php tools/advance-accounting-forensic-audit.php and reverse duplicate via Accounting Corrections.',
                    ];
                }

                $reversedStillActive = count($recon['reversed_payments_still_counted'] ?? []);
                if ($reversedStillActive > 0) {
                    $checks[] = [
                        'level'   => 'high',
                        'code'    => 'reversed_payments_kpi_mismatch',
                        'message' => "{$reversedStillActive} reversed payment(s) would inflate KPI totals if status filter missing.",
                        'repair'  => 'Ensure migration 021 applied and SchemaCompat::activePaymentFilter used in dashboard queries.',
                    ];
                }
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health reconciliation check: ' . $e->getMessage());
        }

        try {
            $orphanPayments = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM customer_payments cp
                 LEFT JOIN customer_ledger cl ON cl.reference_type = 'payment' AND cl.reference_id = cp.id
                 WHERE cp.deleted_at IS NULL AND cp.payment_type IN ('advance', 'invoice')
                 AND cl.id IS NULL"
            );
            if ($orphanPayments > 0 && BillingPolicy::billOnOrder()) {
                $checks[] = [
                    'level'   => 'medium',
                    'code'    => 'payment_without_ledger',
                    'message' => "{$orphanPayments} customer payment(s) have no matching customer ledger row.",
                    'repair'  => 'Review via advance-accounting-forensic-audit.php; rebuild customer financial state if needed.',
                ];
            }
        } catch (Throwable $e) {
            // payment_type column may be absent on legacy DB
        }

        try {
            $integrityIssues = PaymentCorrectionIntegrityService::countIntegrityIssues();
            if ($integrityIssues > 0) {
                $checks[] = [
                    'level'   => 'high',
                    'code'    => 'payment_correction_integrity',
                    'message' => "{$integrityIssues} payment correction linkage issue(s) detected.",
                    'repair'  => 'Run php tools/payment-correction-integrity-audit.php then repair with --dry-run.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health payment integrity check: ' . $e->getMessage());
        }

        try {
            $dieselMismatch = TripProfitService::countDieselMismatches();
            if ($dieselMismatch > 0) {
                $checks[] = [
                    'level'   => 'high',
                    'code'    => 'diesel_trip_mismatch',
                    'message' => "{$dieselMismatch} trip(s) have trips.diesel_amount ≠ SUM(linked diesel_purchases).",
                    'repair'  => 'Run php tools/full-financial-repair.php --dry-run then --apply --confirm=YES to rebuild trip P&L caches.',
                ];
            }
            $expenseMismatch = TripProfitService::countExpenseMismatches();
            if ($expenseMismatch > 0) {
                $checks[] = [
                    'level'   => 'high',
                    'code'    => 'expense_trip_mismatch',
                    'message' => "{$expenseMismatch} trip(s) omit linked expenses from total_expense/net_profit.",
                    'repair'  => 'Run php tools/full-financial-repair.php --dry-run then --apply --confirm=YES.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health diesel/expense check: ' . $e->getMessage());
        }

        try {
            $labourPaidOrphan = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM trip_labours tl
                 LEFT JOIN labour_payments lp ON lp.id = tl.labour_payment_id
                 WHERE tl.labour_payment_id IS NOT NULL AND tl.labour_payment_id > 0
                 AND (lp.id IS NULL OR lp.deleted_at IS NOT NULL OR lp.is_paid = 0)"
            );
            if ($labourPaidOrphan > 0) {
                $checks[] = [
                    'level'   => 'high',
                    'code'    => 'labour_settlement_mismatch',
                    'message' => "{$labourPaidOrphan} trip labour row(s) marked paid without an active weekly payment.",
                    'repair'  => 'Reverse leftover settlement via Accounting Corrections or run full-financial-repair.php.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health labour settlement check: ' . $e->getMessage());
        }

        try {
            $cashFilter = LedgerService::cashBankActiveFilter('cash_book');
            $bankFilter = LedgerService::cashBankActiveFilter('bank_book');
            $dieselCashOrphan = (int) Database::fetchColumn(
                "SELECT COUNT(*) FROM diesel_purchases dp
                 WHERE dp.deleted_at IS NULL
                 AND NOT EXISTS (
                     SELECT 1 FROM cash_book cb
                     WHERE cb.reference_type = 'diesel' AND cb.reference_id = dp.id {$cashFilter}
                 )
                 AND NOT EXISTS (
                     SELECT 1 FROM bank_book bb
                     WHERE bb.reference_type = 'diesel' AND bb.reference_id = dp.id {$bankFilter}
                 )"
            );
            if ($dieselCashOrphan > 0) {
                $checks[] = [
                    'level'   => 'medium',
                    'code'    => 'diesel_without_cash_bank',
                    'message' => "{$dieselCashOrphan} active diesel purchase(s) have no active cash/bank posting.",
                    'repair'  => 'Review Accounting → Corrections; do not re-enter diesel without reversing the source first.',
                ];
            }
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health diesel cash check: ' . $e->getMessage());
        }

        return $checks;
    }

    public static function report(): array
    {
        $pending = [];
        $appliedCount = 0;
        $latestApplied = '000';
        $codeMigration = Branding::migrationVersion();

        try {
            MigrationService::ensureTables();
            $pending = MigrationService::getPendingList();
            $appliedCount = count(MigrationService::getAppliedList());
            $latestApplied = MigrationService::latestAppliedNumber();
        } catch (Throwable $e) {
            error_log('[BagdeERP] Health migration check: ' . $e->getMessage());
        }

        $backupDir = STORAGE_PATH . '/backups';
        $backupFiles = is_dir($backupDir) ? (glob($backupDir . '/*.sql') ?: []) : [];
        $lastBackup = null;
        if ($backupFiles !== []) {
            usort($backupFiles, fn($a, $b) => filemtime($b) <=> filemtime($a));
            $lastBackup = date('Y-m-d H:i:s', filemtime($backupFiles[0]));
        }

        $storageWritable = is_writable(STORAGE_PATH);
        $logsWritable = is_dir(STORAGE_PATH . '/logs') && is_writable(STORAGE_PATH . '/logs');
        $backupsWritable = is_dir($backupDir) ? is_writable($backupDir) : @mkdir($backupDir, 0755, true);

        $schemaGaps = self::criticalSchemaGaps();
        $financialChecks = self::financialIntegrityChecks();
        $hasCriticalFinancial = array_filter(
            $financialChecks,
            static fn(array $c): bool => in_array($c['level'], ['critical', 'high'], true)
        );
        $overallOk = $pending === [] && $schemaGaps === [] && $storageWritable && $hasCriticalFinancial === [];

        return [
            'overall_ok'              => $overallOk,
            'app_version'             => Branding::versionLabel(true),
            'app_version_number'      => Branding::versionNumber(),
            'app_build'               => Branding::buildNumber(),
            'database_version'        => Branding::databaseVersion(),
            'code_migration_version'  => $codeMigration,
            'applied_migration_version' => $latestApplied,
            'migrations_applied_count'=> $appliedCount,
            'pending_migrations'      => $pending,
            'pending_count'           => count($pending),
            'php_version'             => PHP_VERSION,
            'server_software'         => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'storage_writable'        => $storageWritable,
            'logs_writable'           => $logsWritable,
            'backups_writable'        => (bool) $backupsWritable,
            'backup_count'            => count($backupFiles),
            'last_backup_at'          => $lastBackup,
            'schema_gaps'             => $schemaGaps,
            'schema_ok'               => $schemaGaps === [],
            'financial_checks'        => $financialChecks,
            'financial_ok'            => $hasCriticalFinancial === [],
            'extensions'              => [
                'pdo_mysql' => extension_loaded('pdo_mysql'),
                'mbstring'  => extension_loaded('mbstring'),
                'json'      => extension_loaded('json'),
            ],
        ];
    }
}
