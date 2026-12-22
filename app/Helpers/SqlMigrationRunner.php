<?php
/**
 * SQL migration runner — statement-by-statement execution for shared hosting.
 * Compatible with MySQL 5.7, MySQL 8, MariaDB, cPanel PDO (no multi-statement / nextRowset).
 */

declare(strict_types=1);

class SqlMigrationRunner
{
    /** MySQL/MariaDB error codes that are safe to ignore on idempotent migrations. */
    private const SAFE_ERROR_CODES = [
        1050, // Table already exists
        1060, // Duplicate column name
        1061, // Duplicate key name
        1062, // Duplicate entry (INSERT without IGNORE — rare in migrations)
        1091, // Can't DROP; check that column/key exists
    ];

    /**
     * Execute a .sql migration file statement-by-statement.
     *
     * @return list<array{index: int, ok: bool, skipped?: bool, statement: string, message?: string}>
     */
    public static function executeFile(string $filepath): array
    {
        $sql = (string) file_get_contents($filepath);
        if (trim($sql) === '') {
            return [];
        }

        $statements = self::splitStatements($sql);
        $pdo = Database::getInstance();
        $results = [];

        foreach ($statements as $index => $statement) {
            $preview = self::truncate($statement);

            try {
                $pdo->exec($statement);
                $results[] = [
                    'index'     => $index,
                    'ok'        => true,
                    'statement' => $preview,
                ];
            } catch (PDOException $e) {
                $info = $e->errorInfo ?? [];
                $sqlstate = (string) ($info[0] ?? '');
                $driverCode = (int) ($info[1] ?? 0);
                $message = $e->getMessage();

                error_log(sprintf(
                    '[BagdeERP] Migration SQL statement #%d failed SQLSTATE=%s code=%d: %s | SQL: %s',
                    $index,
                    $sqlstate,
                    $driverCode,
                    $message,
                    $preview
                ));

                if (self::isSafeToContinue($sqlstate, $driverCode, $message)) {
                    $results[] = [
                        'index'     => $index,
                        'ok'        => true,
                        'skipped'   => true,
                        'statement' => $preview,
                        'message'   => "[{$sqlstate}/{$driverCode}] {$message}",
                    ];
                    continue;
                }

                throw new RuntimeException(
                    "Statement #{$index} failed [{$sqlstate}/{$driverCode}]: {$message}\nSQL: {$preview}",
                    $driverCode > 0 ? $driverCode : (int) $e->getCode(),
                    $e
                );
            }
        }

        return $results;
    }

    /**
     * Split SQL into executable statements (semicolon delimiter, string-aware).
     *
     * @return list<string>
     */
    public static function splitStatements(string $sql): array
    {
        $sql = self::normalizeLineEndings($sql);
        $sql = self::stripDelimiterDirectives($sql);

        $statements = [];
        $buffer = '';
        $len = strlen($sql);

        $inSingle = false;
        $inDouble = false;
        $inBacktick = false;
        $inLineComment = false;
        $inBlockComment = false;

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            if ($inLineComment) {
                $buffer .= $ch;
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                $buffer .= $ch;
                if ($ch === '*' && $next === '/') {
                    $buffer .= $next;
                    $i++;
                    $inBlockComment = false;
                }
                continue;
            }

            if (!$inSingle && !$inDouble && !$inBacktick) {
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $buffer .= $ch;
                    continue;
                }
                if ($ch === '#') {
                    $inLineComment = true;
                    $buffer .= $ch;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    $inBlockComment = true;
                    $buffer .= $ch;
                    continue;
                }
            }

            if (!$inDouble && !$inBacktick && $ch === "'" && !self::isEscaped($sql, $i)) {
                $inSingle = !$inSingle;
                $buffer .= $ch;
                continue;
            }

            if (!$inSingle && !$inBacktick && $ch === '"' && !self::isEscaped($sql, $i)) {
                $inDouble = !$inDouble;
                $buffer .= $ch;
                continue;
            }

            if (!$inSingle && !$inDouble && $ch === '`') {
                $inBacktick = !$inBacktick;
                $buffer .= $ch;
                continue;
            }

            if ($ch === ';' && !$inSingle && !$inDouble && !$inBacktick) {
                $stmt = trim($buffer);
                if (self::isExecutableStatement($stmt)) {
                    $statements[] = $stmt;
                }
                $buffer = '';
                continue;
            }

            $buffer .= $ch;
        }

        $tail = trim($buffer);
        if (self::isExecutableStatement($tail)) {
            $statements[] = $tail;
        }

        return $statements;
    }

    /** Runtime capability report for compatibility diagnostics. */
    public static function compatibilityReport(): array
    {
        $pdo = Database::getInstance();
        $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $clientVersion = '';
        $serverVersion = '';

        try {
            $clientVersion = (string) $pdo->getAttribute(PDO::ATTR_CLIENT_VERSION);
        } catch (Throwable) {
        }

        try {
            $serverVersion = (string) Database::fetchColumn('SELECT VERSION()');
        } catch (Throwable) {
        }

        return [
            'pdo_driver'                  => $driver,
            'pdo_client_version'          => $clientVersion,
            'mysql_server_version'        => $serverVersion,
            'uses_multi_statement_exec'   => false,
            'uses_pdo_nextRowset'           => false,
            'uses_statement_by_statement'   => true,
            'splitter_supports_delimiter' => true,
            'safe_error_continue_codes'   => self::SAFE_ERROR_CODES,
            'pdo_has_nextRowset_method'   => method_exists(PDO::class, 'nextRowset'),
            'statement_has_nextRowset'    => method_exists(PDOStatement::class, 'nextRowset'),
        ];
    }

    private static function isSafeToContinue(string $sqlstate, int $code, string $message): bool
    {
        if (in_array($code, self::SAFE_ERROR_CODES, true)) {
            return true;
        }

        $lower = strtolower($message);

        return str_contains($lower, 'duplicate column')
            || str_contains($lower, 'already exists')
            || str_contains($lower, 'duplicate key')
            || str_contains($lower, "check that column/key exists");
    }

    private static function isExecutableStatement(string $stmt): bool
    {
        if ($stmt === '') {
            return false;
        }

        foreach (preg_split('/\R/', $stmt) ?: [] as $line) {
            $trim = trim($line);
            if ($trim === '' || str_starts_with($trim, '--')) {
                continue;
            }
            if (str_starts_with($trim, '/*') && str_ends_with($trim, '*/')) {
                continue;
            }

            return true;
        }

        return false;
    }

    private static function stripDelimiterDirectives(string $sql): string
    {
        // DELIMITER is a mysql CLI client command — not sent to the server.
        return preg_replace('/^\s*DELIMITER\s+\S+\s*$/mi', '', $sql) ?? $sql;
    }

    private static function normalizeLineEndings(string $sql): string
    {
        return str_replace(["\r\n", "\r"], "\n", $sql);
    }

    private static function isEscaped(string $sql, int $pos): bool
    {
        $slashes = 0;
        for ($i = $pos - 1; $i >= 0 && $sql[$i] === '\\'; $i--) {
            $slashes++;
        }

        return ($slashes % 2) === 1;
    }

    private static function truncate(string $sql, int $max = 280): string
    {
        $oneLine = preg_replace('/\s+/', ' ', trim($sql)) ?? trim($sql);

        return strlen($oneLine) > $max ? substr($oneLine, 0, $max) . '…' : $oneLine;
    }
}
