<?php
/**
 * Database Migration Manager — discover, apply, and track SQL migrations.
 */

declare(strict_types=1);

class MigrationService
{
    private const MIGRATIONS_DIR = ROOT_PATH . '/database/migrations';

    /** Bootstrap tracking tables (safe before migration 020 is applied). */
    public static function ensureTables(): void
    {
        Database::query(
            'CREATE TABLE IF NOT EXISTS `migration_history` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `migration_name` VARCHAR(255) NOT NULL,
                `checksum` VARCHAR(64) NOT NULL,
                `applied_at` DATETIME NOT NULL,
                `applied_by` INT UNSIGNED DEFAULT NULL,
                UNIQUE KEY `uk_migration_name` (`migration_name`),
                INDEX `idx_mh_applied` (`applied_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );

        Database::query(
            'CREATE TABLE IF NOT EXISTS `migration_logs` (
                `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                `migration_name` VARCHAR(255) NOT NULL,
                `status` ENUM(\'success\',\'failure\') NOT NULL,
                `message` TEXT,
                `applied_by` INT UNSIGNED DEFAULT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_ml_name` (`migration_name`),
                INDEX `idx_ml_status` (`status`),
                INDEX `idx_ml_date` (`created_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /** Called on every request bootstrap — detects pending migrations. */
    public static function onStartup(): void
    {
        try {
            self::ensureTables();
            MigrationDetector::syncLegacyMigrations();
        } catch (Throwable $e) {
            error_log('[BagdeERP] Migration bootstrap failed: ' . $e->getMessage());
        }
    }

    /** @return list<string> Sorted migration filenames */
    public static function discoverFiles(): array
    {
        if (!is_dir(self::MIGRATIONS_DIR)) {
            return [];
        }

        $files = glob(self::MIGRATIONS_DIR . '/*.sql') ?: [];
        sort($files, SORT_NATURAL);

        return array_map('basename', $files);
    }

    public static function filePath(string $migrationName): string
    {
        $name = basename($migrationName);
        if (!preg_match('/^\d{3}_[\w\-]+\.sql$/', $name)) {
            throw new InvalidArgumentException('Invalid migration filename.');
        }

        $path = self::MIGRATIONS_DIR . '/' . $name;
        if (!is_file($path)) {
            throw new RuntimeException("Migration file not found: {$name}");
        }

        return $path;
    }

    public static function checksum(string $migrationName): string
    {
        return hash_file('sha256', self::filePath($migrationName));
    }

    /** @return array<string, array<string, mixed>> keyed by migration_name */
    public static function getAppliedMap(): array
    {
        self::ensureTables();

        $rows = Database::fetchAll(
            'SELECT * FROM migration_history ORDER BY applied_at ASC, id ASC'
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['migration_name']] = $row;
        }

        return $map;
    }

    /** @return list<array<string, mixed>> */
    public static function getAppliedList(): array
    {
        self::ensureTables();

        return Database::fetchAll(
            'SELECT mh.*, u.name as applied_by_name
             FROM migration_history mh
             LEFT JOIN users u ON u.id = mh.applied_by
             ORDER BY mh.applied_at DESC, mh.id DESC'
        );
    }

    /** @return list<array<string, mixed>> */
    public static function getPendingList(): array
    {
        MigrationDetector::syncLegacyMigrations();

        $applied = self::getAppliedMap();
        $pending = [];

        foreach (self::discoverFiles() as $file) {
            if (!isset($applied[$file])) {
                $pending[] = [
                    'migration_name' => $file,
                    'checksum'       => self::checksum($file),
                    'size'           => filesize(self::filePath($file)),
                ];
            }
        }

        return $pending;
    }

    public static function pendingCount(): int
    {
        return count(self::getPendingList());
    }

    public static function isPending(string $migrationName): bool
    {
        $name = basename($migrationName);
        $applied = self::getAppliedMap();

        return !isset($applied[$name]);
    }

    public static function latestAppliedNumber(): string
    {
        $applied = self::getAppliedList();
        if ($applied === []) {
            return '000';
        }

        $max = 0;
        foreach ($applied as $row) {
            if (preg_match('/^(\d+)_/', (string) $row['migration_name'], $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return str_pad((string) $max, 3, '0', STR_PAD_LEFT);
    }

    /** @return array{success: bool, message: string} */
    public static function apply(string $migrationName, ?int $userId = null): array
    {
        self::ensureTables();
        MigrationDetector::syncLegacyMigrations();

        $name = basename($migrationName);
        if (!self::isPending($name)) {
            return ['success' => false, 'message' => "Migration already applied: {$name}"];
        }

        // Enforce order — only allow oldest pending unless explicitly the next one
        $pending = self::getPendingList();
        if ($pending !== [] && $pending[0]['migration_name'] !== $name) {
            return [
                'success' => false,
                'message' => "Apply pending migrations in order. Next required: {$pending[0]['migration_name']}",
            ];
        }

        $path = self::filePath($name);
        $checksum = hash_file('sha256', $path);

        try {
            $runResults = SqlMigrationRunner::executeFile($path);
            $skipped = count(array_filter($runResults, fn($r) => !empty($r['skipped'])));
            $detail = count($runResults) . ' statement(s) executed';
            if ($skipped > 0) {
                $detail .= ", {$skipped} idempotent skip(s)";
            }

            Database::insert('migration_history', [
                'migration_name' => $name,
                'checksum'       => $checksum,
                'applied_at'     => date('Y-m-d H:i:s'),
                'applied_by'     => $userId,
            ]);

            self::log($name, 'success', 'Migration applied successfully. ' . $detail, $userId);

            if (class_exists('ActivityLog') && $userId) {
                ActivityLog::log($userId, 'update', "Database migration applied: {$name}", 'migrations');
            }

            SchemaCompat::forgetColumn('customer_payments', 'payment_type');
            SchemaCompat::forgetColumn('orders', 'delivery_type');

            return ['success' => true, 'message' => "Applied {$name} successfully."];
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            self::log($name, 'failure', $msg, $userId);
            error_log("[BagdeERP] Migration failed {$name}: {$msg}");

            return ['success' => false, 'message' => $msg];
        }
    }

    /** @return array<string, mixed> PDO / runner compatibility (no unavailable methods called). */
    public static function runnerCompatibility(): array
    {
        return SqlMigrationRunner::compatibilityReport();
    }

    /** @return array<string, mixed> Schema-based migration detection report. */
    public static function detectionReport(): array
    {
        return MigrationDetector::detectionReport();
    }

    /** Register schema-detected migrations into migration_history (legacy installs). */
    public static function syncDetectedMigrations(): array
    {
        return MigrationDetector::syncLegacyMigrations();
    }

    /** @return array{applied: list<string>, failed: list<array{file: string, message: string}>} */
    public static function applyAllPending(?int $userId = null): array
    {
        $applied = [];
        $failed = [];

        while ($pending = self::getPendingList()) {
            $name = $pending[0]['migration_name'];
            $result = self::apply($name, $userId);
            if ($result['success']) {
                $applied[] = $name;
            } else {
                $failed[] = ['file' => $name, 'message' => $result['message']];
                break;
            }
        }

        return ['applied' => $applied, 'failed' => $failed];
    }

    /** @return list<array<string, mixed>> */
    public static function getLogs(int $limit = 100): array
    {
        self::ensureTables();

        return Database::fetchAll(
            'SELECT ml.*, u.name as applied_by_name
             FROM migration_logs ml
             LEFT JOIN users u ON u.id = ml.applied_by
             ORDER BY ml.created_at DESC, ml.id DESC
             LIMIT ?',
            [max(1, min(500, $limit))]
        );
    }

    /** Admin banner data for layout. */
    public static function adminAlert(): array
    {
        if (!class_exists('Auth') || !Auth::check() || Auth::role() !== 'admin') {
            return ['show' => false, 'pending' => [], 'schema_gaps' => []];
        }

        try {
            self::ensureTables();
            $pending = self::getPendingList();
            $schemaGaps = class_exists('SystemHealthService')
                ? SystemHealthService::criticalSchemaGaps()
                : [];

            return [
                'show'        => $pending !== [] || $schemaGaps !== [],
                'pending'     => $pending,
                'schema_gaps' => $schemaGaps,
                'url'         => function_exists('url') ? url('settings/migrations') : 'settings/migrations',
                'health_url'  => function_exists('url') ? url('settings/health') : 'settings/health',
            ];
        } catch (Throwable) {
            return ['show' => false, 'pending' => [], 'schema_gaps' => []];
        }
    }

    private static function log(string $name, string $status, string $message, ?int $userId): void
    {
        Database::insert('migration_logs', [
            'migration_name' => $name,
            'status'         => $status,
            'message'        => $message,
            'applied_by'     => $userId,
            'created_at'     => date('Y-m-d H:i:s'),
        ]);
    }
}
