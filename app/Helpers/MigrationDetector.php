<?php
/**
 * Detects manually applied migrations by comparing migration_history with INFORMATION_SCHEMA.
 */

declare(strict_types=1);

class MigrationDetector
{
    /** @var array<string, true>|null */
    private static ?array $tables = null;

    /** @var array<string, true>|null */
    private static ?array $columns = null;

    /** @var array<string, true>|null */
    private static ?array $indexes = null;

    /** @var array<string, true>|null */
    private static ?array $foreignKeys = null;

    /**
     * Register migrations whose schema (or data markers) already exist in the database.
     *
     * @return list<string> Newly registered migration filenames
     */
    public static function syncLegacyMigrations(): array
    {
        MigrationService::ensureTables();

        $registered = [];
        $applied = MigrationService::getAppliedMap();

        foreach (MigrationService::discoverFiles() as $name) {
            if (isset($applied[$name])) {
                continue;
            }

            if (!self::isMigrationSatisfied($name, $applied, $registered)) {
                continue;
            }

            try {
                $checksum = MigrationService::checksum($name);
                Database::insert('migration_history', [
                    'migration_name' => $name,
                    'checksum'       => $checksum,
                    'applied_at'     => date('Y-m-d H:i:s'),
                    'applied_by'     => null,
                ]);

                Database::insert('migration_logs', [
                    'migration_name' => $name,
                    'status'         => 'success',
                    'message'        => 'Auto-detected: schema already reflects this migration (legacy/phpMyAdmin install).',
                    'applied_by'     => null,
                    'created_at'     => date('Y-m-d H:i:s'),
                ]);

                $registered[] = $name;
                $applied[$name] = true;
            } catch (Throwable $e) {
                error_log("[BagdeERP] Migration auto-detect failed for {$name}: " . $e->getMessage());
            }
        }

        if ($registered !== []) {
            SchemaCompat::forgetColumn('customer_payments', 'payment_type');
            SchemaCompat::forgetColumn('orders', 'delivery_type');
        }

        return $registered;
    }

    /**
     * Full detection report for admin diagnostics.
     *
     * @return array<string, mixed>
     */
    public static function detectionReport(): array
    {
        MigrationService::ensureTables();
        self::loadSchemaCache();

        $applied = MigrationService::getAppliedMap();
        $migrations = [];

        foreach (MigrationService::discoverFiles() as $name) {
            $manifest = self::manifest($name);
            $evaluation = self::evaluate($name, $manifest, $applied, []);
            $migrations[$name] = [
                'in_history'      => isset($applied[$name]),
                'detected'        => $evaluation['satisfied'],
                'data_only'       => !empty($manifest['data_only']),
                'missing'         => $evaluation['missing'],
                'matched'         => $evaluation['matched'],
                'pending_reason'  => $evaluation['satisfied']
                    ? null
                    : self::summarizeMissing($evaluation['missing']),
            ];
        }

        $pending = array_values(array_filter(
            array_keys($migrations),
            static fn(string $n): bool => !$migrations[$n]['in_history'] && !$migrations[$n]['detected']
        ));

        return [
            'generated_at'     => date('Y-m-d H:i:s'),
            'database'         => (string) Database::fetchColumn('SELECT DATABASE()'),
            'server_version'   => (string) Database::fetchColumn('SELECT VERSION()'),
            'history_count'    => count($applied),
            'file_count'       => count(MigrationService::discoverFiles()),
            'detected_count'   => count(array_filter($migrations, static fn(array $m): bool => $m['detected'])),
            'pending_count'    => count($pending),
            'pending'          => $pending,
            'migrations'       => $migrations,
            'schema_snapshot'  => [
                'tables'  => count(self::$tables ?? []),
                'columns' => count(self::$columns ?? []),
                'indexes' => count(self::$indexes ?? []),
                'foreign_keys' => count(self::$foreignKeys ?? []),
            ],
        ];
    }

    public static function isMigrationSatisfied(
        string $migrationName,
        array $appliedMap = [],
        array $alsoDetected = []
    ): bool {
        self::loadSchemaCache();

        return self::evaluate(
            $migrationName,
            self::manifest($migrationName),
            $appliedMap,
            $alsoDetected
        )['satisfied'];
    }

    /** @return array{satisfied: bool, matched: list<string>, missing: list<string>} */
    private static function evaluate(
        string $migrationName,
        array $manifest,
        array $appliedMap,
        array $alsoDetected
    ): array {
        $matched = [];
        $missing = [];

        if (!empty($manifest['skip_detect'])) {
            return ['satisfied' => false, 'matched' => [], 'missing' => ['detection disabled']];
        }

        foreach ($manifest['requires_satisfied'] ?? [] as $required) {
            if (isset($appliedMap[$required]) || in_array($required, $alsoDetected, true)) {
                $matched[] = "requires:{$required}";
                continue;
            }
            if (self::isMigrationSatisfied($required, $appliedMap, $alsoDetected)) {
                $matched[] = "requires:{$required}";
                continue;
            }
            $missing[] = "requires:{$required}";
        }

        foreach ($manifest['tables'] ?? [] as $table) {
            if (self::hasTable($table)) {
                $matched[] = "table:{$table}";
            } else {
                $missing[] = "table:{$table}";
            }
        }

        foreach ($manifest['columns'] ?? [] as $col) {
            $table = (string) ($col['table'] ?? '');
            $column = (string) ($col['column'] ?? '');
            if ($table !== '' && $column !== '' && self::hasColumn($table, $column)) {
                $matched[] = "column:{$table}.{$column}";
            } else {
                $missing[] = "column:{$table}.{$column}";
            }
        }

        foreach ($manifest['indexes'] ?? [] as $idx) {
            $table = (string) ($idx['table'] ?? '');
            $name = (string) ($idx['name'] ?? '');
            if ($table !== '' && $name !== '' && self::hasIndex($table, $name)) {
                $matched[] = "index:{$table}.{$name}";
            } else {
                $missing[] = "index:{$table}.{$name}";
            }
        }

        foreach ($manifest['foreign_keys'] ?? [] as $fk) {
            $table = (string) ($fk['table'] ?? '');
            $name = (string) ($fk['name'] ?? '');
            if ($table !== '' && $name !== '' && self::hasForeignKey($table, $name)) {
                $matched[] = "fk:{$table}.{$name}";
            } else {
                $missing[] = "fk:{$table}.{$name}";
            }
        }

        foreach ($manifest['markers'] ?? [] as $marker) {
            $type = (string) ($marker['type'] ?? '');
            $ok = match ($type) {
                'setting' => self::hasSetting((string) ($marker['key'] ?? '')),
                'permission' => self::hasRolePermission(
                    (string) ($marker['role'] ?? ''),
                    (string) ($marker['permission'] ?? '')
                ),
                'enum_contains' => self::columnTypeContains(
                    (string) ($marker['table'] ?? ''),
                    (string) ($marker['column'] ?? ''),
                    (string) ($marker['value'] ?? '')
                ),
                'column_populated' => self::isColumnPopulated(
                    (string) ($marker['table'] ?? ''),
                    (string) ($marker['column'] ?? '')
                ),
                default => false,
            };

            $label = $type . ':' . json_encode($marker, JSON_UNESCAPED_UNICODE);
            if ($ok) {
                $matched[] = $label;
            } else {
                $missing[] = $label;
            }
        }

        return [
            'satisfied' => $missing === [],
            'matched'   => $matched,
            'missing'   => $missing,
        ];
    }

    /** @return array<string, mixed> */
    private static function manifest(string $migrationName): array
    {
        static $manifests = null;
        if ($manifests === null) {
            $manifests = self::manifests();
        }

        return $manifests[$migrationName] ?? ['skip_detect' => true];
    }

    /** @return array<string, array<string, mixed>> */
    private static function manifests(): array
    {
        return [
            '001_production_fixes.sql' => [
                'markers' => [
                    ['type' => 'setting', 'key' => 'billing_policy'],
                    ['type' => 'enum_contains', 'table' => 'users', 'column' => 'role', 'value' => 'manager'],
                ],
            ],

            '002_vehicles.sql' => [
                'tables' => ['vehicles', 'vehicle_maintenance'],
                'columns' => [
                    ['table' => 'trips', 'column' => 'vehicle_id'],
                    ['table' => 'diesel_purchases', 'column' => 'vehicle_id'],
                ],
                'indexes' => [
                    ['table' => 'vehicles', 'name' => 'uk_vehicles_number'],
                ],
            ],

            '003_fleet_production.sql' => [
                'tables' => ['vehicle_driver_assignments', 'vehicle_events'],
                'columns' => [
                    ['table' => 'vehicles', 'column' => 'current_odometer'],
                    ['table' => 'vehicles', 'column' => 'lifecycle_status'],
                ],
            ],

            '004_labour_status.sql' => [
                'columns' => [
                    ['table' => 'labours', 'column' => 'is_active'],
                ],
                'indexes' => [
                    ['table' => 'labours', 'name' => 'idx_labours_active'],
                ],
            ],

            '005_operator_v1_permissions.sql' => [
                'data_only' => true,
                'markers' => [
                    ['type' => 'permission', 'role' => 'operator', 'permission' => 'payments.create'],
                ],
            ],

            '006_order_billing_workflow.sql' => [
                'columns' => [
                    ['table' => 'customer_payments', 'column' => 'invoice_id'],
                ],
                'indexes' => [
                    ['table' => 'customer_payments', 'name' => 'idx_cp_invoice'],
                ],
            ],

            '007_apply_pending_migrations.sql' => [
                'columns' => [
                    ['table' => 'customer_payments', 'column' => 'invoice_id'],
                ],
                'indexes' => [
                    ['table' => 'customer_payments', 'name' => 'idx_cp_invoice'],
                ],
            ],

            '008_documents_permissions.sql' => [
                'data_only' => true,
                'markers' => [
                    ['type' => 'permission', 'role' => 'manager', 'permission' => 'documents.upload'],
                ],
            ],

            '009_developer_branding.sql' => [
                'data_only' => true,
                'markers' => [
                    ['type' => 'setting', 'key' => 'show_erp_footer_on_print'],
                ],
            ],

            '010_rc_production_fixes.sql' => [
                'columns' => [
                    ['table' => 'orders', 'column' => 'labour_charge_per_unit'],
                ],
            ],

            '011_accounting_phase0.sql' => [
                'columns' => [
                    ['table' => 'customer_payments', 'column' => 'payment_type'],
                    ['table' => 'customer_payments', 'column' => 'transaction_reference'],
                    ['table' => 'customer_payments', 'column' => 'bank_reference'],
                    ['table' => 'customer_payments', 'column' => 'gateway_reference'],
                ],
            ],

            '012_apply_accounting_phase0.sql' => [
                'columns' => [
                    ['table' => 'customer_payments', 'column' => 'payment_type'],
                    ['table' => 'customer_payments', 'column' => 'transaction_reference'],
                    ['table' => 'customer_payments', 'column' => 'bank_reference'],
                    ['table' => 'customer_payments', 'column' => 'gateway_reference'],
                ],
            ],

            '013_accounting_corrections.sql' => [
                'tables' => ['accounting_corrections'],
                'columns' => [
                    ['table' => 'customer_ledger', 'column' => 'status'],
                    ['table' => 'cash_book', 'column' => 'status'],
                    ['table' => 'bank_book', 'column' => 'status'],
                ],
                'indexes' => [
                    ['table' => 'accounting_corrections', 'name' => 'idx_ac_ledger'],
                ],
            ],

            '014_delivery_workflow.sql' => [
                'columns' => [
                    ['table' => 'orders', 'column' => 'delivery_type'],
                    ['table' => 'orders', 'column' => 'pickup_date'],
                    ['table' => 'orders', 'column' => 'pickup_time'],
                    ['table' => 'orders', 'column' => 'received_by'],
                ],
            ],

            '015_p0_accounting_fixes.sql' => [
                'columns' => [
                    ['table' => 'invoices', 'column' => 'active_order_key'],
                ],
            ],

            '016_upgrade_legacy_database.sql' => [
                'tables' => ['vehicles', 'vehicle_maintenance', 'vehicle_driver_assignments', 'vehicle_events', 'accounting_corrections'],
                'columns' => [
                    ['table' => 'labours', 'column' => 'is_active'],
                    ['table' => 'orders', 'column' => 'labour_charge_per_unit'],
                    ['table' => 'orders', 'column' => 'delivery_type'],
                    ['table' => 'customer_payments', 'column' => 'invoice_id'],
                    ['table' => 'customer_payments', 'column' => 'payment_type'],
                    ['table' => 'customer_payments', 'column' => 'transaction_reference'],
                    ['table' => 'customer_ledger', 'column' => 'status'],
                    ['table' => 'invoices', 'column' => 'active_order_key'],
                ],
                'indexes' => [
                    ['table' => 'customer_payments', 'name' => 'idx_cp_type'],
                ],
            ],

            '017_data_backfill_legacy.sql' => [
                'data_only' => true,
                'requires_satisfied' => ['016_upgrade_legacy_database.sql'],
                'markers' => [
                    ['type' => 'column_populated', 'table' => 'customer_payments', 'column' => 'payment_type'],
                ],
            ],

            '018_payment_type_hotfix.sql' => [
                'columns' => [
                    ['table' => 'customer_payments', 'column' => 'invoice_id'],
                    ['table' => 'customer_payments', 'column' => 'payment_type'],
                ],
                'indexes' => [
                    ['table' => 'customer_payments', 'name' => 'idx_cp_type'],
                ],
            ],

            '019_production_schema_hotfix.sql' => [
                'columns' => [
                    ['table' => 'orders', 'column' => 'delivery_type'],
                    ['table' => 'customer_payments', 'column' => 'payment_type'],
                ],
                'indexes' => [
                    ['table' => 'customer_payments', 'name' => 'idx_cp_invoice'],
                ],
            ],

            '020_migration_manager.sql' => [
                'tables' => ['migration_history', 'migration_logs'],
                'indexes' => [
                    ['table' => 'migration_history', 'name' => 'uk_migration_name'],
                ],
            ],
        ];
    }

    private static function loadSchemaCache(): void
    {
        if (self::$tables !== null) {
            return;
        }

        self::$tables = [];
        self::$columns = [];
        self::$indexes = [];
        self::$foreignKeys = [];

        foreach (Database::fetchAll(
            'SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()'
        ) as $row) {
            self::$tables[(string) $row['TABLE_NAME']] = true;
        }

        foreach (Database::fetchAll(
            'SELECT TABLE_NAME, COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()'
        ) as $row) {
            self::$columns[(string) $row['TABLE_NAME'] . '.' . (string) $row['COLUMN_NAME']] = true;
        }

        foreach (Database::fetchAll(
            'SELECT TABLE_NAME, INDEX_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() GROUP BY TABLE_NAME, INDEX_NAME'
        ) as $row) {
            self::$indexes[(string) $row['TABLE_NAME'] . '.' . (string) $row['INDEX_NAME']] = true;
        }

        foreach (Database::fetchAll(
            'SELECT TABLE_NAME, CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS
             WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_TYPE = \'FOREIGN KEY\''
        ) as $row) {
            self::$foreignKeys[(string) $row['TABLE_NAME'] . '.' . (string) $row['CONSTRAINT_NAME']] = true;
        }
    }

    private static function hasTable(string $table): bool
    {
        return isset(self::$tables[$table]);
    }

    private static function hasColumn(string $table, string $column): bool
    {
        return isset(self::$columns[$table . '.' . $column]);
    }

    private static function hasIndex(string $table, string $indexName): bool
    {
        return isset(self::$indexes[$table . '.' . $indexName]);
    }

    private static function hasForeignKey(string $table, string $constraintName): bool
    {
        return isset(self::$foreignKeys[$table . '.' . $constraintName]);
    }

    private static function hasSetting(string $key): bool
    {
        if (!self::hasTable('settings') || $key === '') {
            return false;
        }

        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM settings WHERE setting_key = ?',
            [$key]
        ) > 0;
    }

    private static function hasRolePermission(string $role, string $permission): bool
    {
        if (!self::hasTable('role_permissions') || $role === '' || $permission === '') {
            return false;
        }

        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM role_permissions WHERE role = ? AND permission = ?',
            [$role, $permission]
        ) > 0;
    }

    private static function columnTypeContains(string $table, string $column, string $needle): bool
    {
        if (!self::hasColumn($table, $column) || $needle === '') {
            return false;
        }

        $type = Database::fetchColumn(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return is_string($type) && stripos($type, $needle) !== false;
    }

    private static function isColumnPopulated(string $table, string $column): bool
    {
        if (!self::hasColumn($table, $column)) {
            return false;
        }

        $total = (int) Database::fetchColumn("SELECT COUNT(*) FROM `{$table}`");
        if ($total === 0) {
            return true;
        }

        return (int) Database::fetchColumn(
            "SELECT COUNT(*) FROM `{$table}` WHERE `{$column}` IS NOT NULL AND `{$column}` != ''"
        ) > 0;
    }

    /** @param list<string> $missing */
    private static function summarizeMissing(array $missing): string
    {
        if ($missing === []) {
            return '';
        }

        $parts = array_slice($missing, 0, 4);

        return implode(', ', $parts) . (count($missing) > 4 ? '…' : '');
    }
}
