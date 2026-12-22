<?php
/**
 * Backup Controller
 */

declare(strict_types=1);

class BackupController extends Controller
{
    private string $backupDir;

    public function __construct()
    {
        $this->backupDir = STORAGE_PATH . '/backups';
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
    }

    /** List backups */
    public function index(): void
    {
        Auth::requireRole(['admin']);

        $backups = [];
        $files = glob($this->backupDir . '/*.sql') ?: [];

        foreach ($files as $file) {
            $backups[] = [
                'filename' => basename($file),
                'size'     => filesize($file),
                'created'  => date('Y-m-d H:i:s', filemtime($file)),
            ];
        }

        usort($backups, fn($a, $b) => strcmp($b['created'], $a['created']));

        $this->view('backup/index', [
            'pageTitle' => 'Database Backup',
            'backups'   => $backups,
            'mysqldump' => $this->isMysqldumpAvailable(),
        ]);
    }

    /** Create backup */
    public function create(): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'backup');
        }

        $filename = 'backup_' . DB_NAME . '_' . date('Y-m-d_His') . '.sql';
        $filepath = $this->backupDir . '/' . $filename;

        try {
            if ($this->isMysqldumpAvailable()) {
                $this->createMysqldumpBackup($filepath);
            } else {
                $this->createPhpBackup($filepath);
            }

            ActivityLog::log(Auth::id(), 'create', "Database backup created: $filename", 'backup');
            $this->flashRedirect('success', 'Backup created successfully.', 'backup');
        } catch (Exception $e) {
            $this->flashRedirect('error', 'Backup failed: ' . $e->getMessage(), 'backup');
        }
    }

    /** Download backup file */
    public function download(string $file): void
    {
        Auth::requireRole(['admin']);

        $filename = basename($file);
        if (!preg_match('/^backup_[a-zA-Z0-9_\-]+\.sql$/', $filename)) {
            http_response_code(400);
            exit('Invalid file.');
        }

        $filepath = $this->backupDir . '/' . $filename;
        if (!file_exists($filepath)) {
            http_response_code(404);
            exit('File not found.');
        }

        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($filepath));
        readfile($filepath);
        ActivityLog::log(Auth::id(), 'download', "Downloaded backup: $filename", 'backup');
        exit;
    }

    /** Restore from backup */
    public function restore(): void
    {
        Auth::requireRole(['admin']);

        if (!$this->validateCsrf()) {
            $this->flashRedirect('error', 'Invalid request.', 'backup');
        }

        $filename = basename($_POST['backup_file'] ?? '');
        if (!preg_match('/^backup_[a-zA-Z0-9_\-]+\.sql$/', $filename)) {
            $this->flashRedirect('error', 'Invalid backup file.', 'backup');
        }

        $filepath = $this->backupDir . '/' . $filename;
        if (!file_exists($filepath)) {
            $this->flashRedirect('error', 'Backup file not found.', 'backup');
        }

        $owned = false;
        try {
            $sql = file_get_contents($filepath);
            if ($sql === false) {
                throw new RuntimeException('Could not read backup file.');
            }

            $owned = Database::beginTransactionIfNeeded();

            $pdo = Database::getInstance();
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

            $statements = $this->splitSqlStatements($sql);
            foreach ($statements as $statement) {
                $statement = trim($statement);
                if ($statement !== '' && !str_starts_with($statement, '--')) {
                    $pdo->exec($statement);
                }
            }

            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
            Database::commitIfNeeded($owned);

            ActivityLog::log(Auth::id(), 'restore', "Database restored from: $filename", 'backup');
            $this->flashRedirect('success', 'Database restored successfully.', 'backup');
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            $this->flashRedirect('error', 'Restore failed: ' . $e->getMessage(), 'backup');
        }
    }

    /** Check if mysqldump is available */
    private function isMysqldumpAvailable(): bool
    {
        if (!function_exists('exec')) {
            return false;
        }

        $output = [];
        $returnCode = 1;
        @exec('mysqldump --version 2>&1', $output, $returnCode);

        return $returnCode === 0;
    }

    /** Create backup using mysqldump */
    private function createMysqldumpBackup(string $filepath): void
    {
        $host = escapeshellarg(DB_HOST);
        $user = escapeshellarg(DB_USER);
        $passPart = DB_PASS !== '' ? '-p' . escapeshellarg(DB_PASS) : '';
        $db = escapeshellarg(DB_NAME);
        $file = escapeshellarg($filepath);

        $command = "mysqldump -h $host -u $user $passPart $db > $file 2>&1";
        $output = [];
        $returnCode = 1;
        exec($command, $output, $returnCode);

        if ($returnCode !== 0 || !file_exists($filepath) || filesize($filepath) === 0) {
            if (file_exists($filepath)) {
                unlink($filepath);
            }
            throw new RuntimeException('mysqldump failed: ' . implode("\n", $output));
        }
    }

    /** Create backup using PHP */
    private function createPhpBackup(string $filepath): void
    {
        $handle = fopen($filepath, 'w');
        if (!$handle) {
            throw new RuntimeException('Could not create backup file.');
        }

        fwrite($handle, "-- Bagde ERP Database Backup\n");
        fwrite($handle, "-- Generated: " . date('Y-m-d H:i:s') . "\n");
        fwrite($handle, "-- Database: " . DB_NAME . "\n\n");
        fwrite($handle, "SET NAMES utf8mb4;\n");
        fwrite($handle, "SET FOREIGN_KEY_CHECKS = 0;\n\n");

        $tables = Database::fetchAll('SHOW TABLES');
        $tableKey = 'Tables_in_' . DB_NAME;

        foreach ($tables as $tableRow) {
            $table = $tableRow[$tableKey];

            $createTable = Database::fetchOne("SHOW CREATE TABLE `$table`");
            fwrite($handle, "DROP TABLE IF EXISTS `$table`;\n");
            fwrite($handle, $createTable['Create Table'] . ";\n\n");

            $rows = Database::fetchAll("SELECT * FROM `$table`");
            if (!empty($rows)) {
                $columns = array_keys($rows[0]);
                $columnList = implode(', ', array_map(fn($c) => "`$c`", $columns));

                foreach ($rows as $row) {
                    $values = array_map(function ($val) {
                        if ($val === null) {
                            return 'NULL';
                        }
                        return Database::getInstance()->quote((string) $val);
                    }, array_values($row));

                    fwrite($handle, "INSERT INTO `$table` ($columnList) VALUES (" . implode(', ', $values) . ");\n");
                }
                fwrite($handle, "\n");
            }
        }

        fwrite($handle, "SET FOREIGN_KEY_CHECKS = 1;\n");
        fclose($handle);
    }

    /** Split SQL file into individual statements */
    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inString = false;
        $stringChar = '';
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];

            if (!$inString && ($char === '"' || $char === "'")) {
                $inString = true;
                $stringChar = $char;
            } elseif ($inString && $char === $stringChar && ($i === 0 || $sql[$i - 1] !== '\\')) {
                $inString = false;
            }

            if (!$inString && $char === ';') {
                $statements[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }

        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return $statements;
    }
}
