<?php
/**
 * Database - PDO Singleton with prepared statements
 */

declare(strict_types=1);

class Database
{
    private static ?PDO $instance = null;

    /** Get PDO connection instance */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true,
            ];
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
        }
        return self::$instance;
    }

    /** Set or reset PDO connection instance (used for testing and lifecycle management) */
    public static function setInstance(?PDO $pdo): void
    {
        self::$instance = $pdo;
    }

    /** Execute a prepared query and return statement */
    public static function query(string $sql, array $params = []): PDOStatement
    {
        $pdo = self::getInstance();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            $sql = preg_replace('/\s+FOR\s+UPDATE\s*$/i', '', $sql);
            $sql = preg_replace('/DATE_SUB\(\s*(?:NOW\(\)|CURDATE\(\))\s*,\s*INTERVAL\s+(\d+)\s+([A-Za-z]+)\s*\)/i', "datetime('now', '-\\1 \\2s')", $sql);
        }
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Fetch all rows */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** Fetch single row */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return $row ?: null;
    }

    /** Fetch single column value */
    public static function fetchColumn(string $sql, array $params = [], int $column = 0): mixed
    {
        return self::query($sql, $params)->fetchColumn($column);
    }

    /** Round money fields to 2 decimals so 250 never becomes 249.9 */
    private static function roundMoney(array $data): array
    {
        foreach ($data as $k => $v) {
            if (is_numeric($v) && preg_match('/(amount|balance|total|rate|price|debit|credit|receipt|payment|deposit|withdrawal|advance|discount|tax|cgst|sgst|igst|outstanding|paid|due)/i', (string) $k)) {
                $data[$k] = number_format(round((float) $v, 2), 2, '.', '');
            }
        }
        return $data;
    }

    /** Insert and return last insert ID */
    public static function insert(string $table, array $data): int
    {
        $data = self::roundMoney($data);
        $columns = implode(', ', array_map(fn($k) => "`$k`", array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        $sql = "INSERT INTO `$table` ($columns) VALUES ($placeholders)";
        self::query($sql, array_values($data));
        return (int) self::getInstance()->lastInsertId();
    }

    /** Update rows and return affected count */
    public static function update(string $table, array $data, string $where, array $whereParams = []): int
    {
        $data = self::roundMoney($data);
        $set = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
        $sql = "UPDATE `$table` SET $set WHERE $where";
        $stmt = self::query($sql, array_merge(array_values($data), $whereParams));
        return $stmt->rowCount();
    }

    /** Soft delete - set deleted_at timestamp */
    public static function softDelete(string $table, int $id): int
    {
        return self::update($table, ['deleted_at' => date('Y-m-d H:i:s')], 'id = ?', [$id]);
    }

    /** Begin transaction */
    public static function beginTransaction(): bool
    {
        return self::getInstance()->beginTransaction();
    }

    /** Begin only when not already inside a transaction; returns true if this scope owns it */
    public static function beginTransactionIfNeeded(): bool
    {
        if (self::inTransaction()) {
            return false;
        }
        self::beginTransaction();
        return true;
    }

    /** Commit transaction */
    public static function commit(): bool
    {
        return self::getInstance()->commit();
    }

    /** Commit only when this scope started the transaction */
    public static function commitIfNeeded(bool $owned): bool
    {
        if ($owned && self::inTransaction()) {
            return self::commit();
        }
        return true;
    }

    /** Rollback transaction */
    public static function rollback(): bool
    {
        return self::getInstance()->rollBack();
    }

    /** Rollback only when this scope started the transaction */
    public static function rollbackIfNeeded(bool $owned): bool
    {
        if ($owned && self::inTransaction()) {
            return self::rollback();
        }
        return true;
    }

    /** Check if inside transaction */
    public static function inTransaction(): bool
    {
        return self::getInstance()->inTransaction();
    }
}
