<?php
/**
 * Schema compatibility — graceful degradation when legacy DB lacks migrated columns.
 */

declare(strict_types=1);

class SchemaCompat
{
    /** @var array<string, bool> */
    private static array $columnCache = [];

    public static function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (!array_key_exists($key, self::$columnCache)) {
            $pdo = Database::getInstance();
            if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
                $cols = Database::fetchAll("PRAGMA table_info({$table})");
                $found = false;
                foreach ($cols as $col) {
                    if (($col['name'] ?? '') === $column) {
                        $found = true;
                        break;
                    }
                }
                self::$columnCache[$key] = $found;
            } else {
                self::$columnCache[$key] = (int) Database::fetchColumn(
                    'SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
                    [$table, $column]
                ) > 0;
            }
        }

        return self::$columnCache[$key];
    }

    public static function hasTable(string $table): bool
    {
        $pdo = Database::getInstance();
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
            return (bool) Database::fetchColumn(
                "SELECT 1 FROM sqlite_master WHERE type='table' AND name = ?",
                [$table]
            );
        }
        return (int) Database::fetchColumn(
            'SELECT COUNT(*) FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        ) > 0;
    }

    public static function forgetColumn(string $table, string $column): void
    {
        unset(self::$columnCache[$table . '.' . $column]);
    }

    public static function isMissingColumnError(Throwable $e): bool
    {
        $msg = $e->getMessage();
        if (str_contains($msg, 'Unknown column') || str_contains($msg, '42S22')) {
            return true;
        }
        if ($e instanceof PDOException) {
            $info = $e->errorInfo ?? [];

            return ($info[0] ?? '') === '42S22' || ($info[1] ?? 0) === 1054;
        }

        return false;
    }

    /**
     * @param list<array{0: string, 1: string}> $requiredColumns
     */
    public static function safeFetchColumn(
        string $sql,
        array $params,
        float|int $default,
        array $requiredColumns
    ): float|int {
        foreach ($requiredColumns as [$table, $column]) {
            if (!self::hasColumn($table, $column)) {
                return $default;
            }
        }

        try {
            $val = Database::fetchColumn($sql, $params);

            return $val !== false && $val !== null ? (float) $val : $default;
        } catch (Throwable $e) {
            if (self::isMissingColumnError($e)) {
                foreach ($requiredColumns as [$table, $column]) {
                    self::$columnCache[$table . '.' . $column] = false;
                }

                return $default;
            }
            throw $e;
        }
    }

    /**
     * @param list<array{0: string, 1: string}> $requiredColumns
     * @return list<array<string, mixed>>
     */
    public static function safeFetchAll(string $sql, array $params, array $requiredColumns): array
    {
        foreach ($requiredColumns as [$table, $column]) {
            if (!self::hasColumn($table, $column)) {
                return [];
            }
        }

        try {
            return Database::fetchAll($sql, $params);
        } catch (Throwable $e) {
            if (self::isMissingColumnError($e)) {
                foreach ($requiredColumns as [$table, $column]) {
                    self::$columnCache[$table . '.' . $column] = false;
                }

                return [];
            }
            throw $e;
        }
    }

    public static function hasPaymentTypeColumn(): bool
    {
        return self::hasColumn('customer_payments', 'payment_type');
    }

    public static function hasPaymentStatusColumn(): bool
    {
        return self::hasColumn('customer_payments', 'status');
    }

    /** SQL fragment: only active (non-reversed) customer payments. */
    public static function activePaymentFilter(string $alias = 'customer_payments'): string
    {
        if (self::hasPaymentStatusColumn()) {
            return " AND {$alias}.status = 'active'";
        }

        return '';
    }

    public static function hasDeliveryTypeColumn(): bool
    {
        return self::hasColumn('orders', 'delivery_type');
    }

    /** Infer payment_type from legacy columns when column absent. */
    public static function inferPaymentType(?int $orderId, ?int $invoiceId): string
    {
        if ($invoiceId) {
            return 'invoice';
        }
        if ($orderId) {
            return 'advance';
        }

        return 'general';
    }

    /** Sum payments by type for a single date (dashboard KPI). */
    public static function sumPaymentsByTypeForDate(string $paymentType, string $date): float
    {
        return self::sumPaymentsByTypeForRange($paymentType, $date, $date);
    }

    /** Sum payments by type for a date range. Returns 0 if payment_type missing (legacy uses order_id/invoice_id). */
    public static function sumPaymentsByTypeForRange(string $paymentType, string $from, string $to): float
    {
        $active = self::activePaymentFilter('customer_payments');

        if (self::hasPaymentTypeColumn()) {
            return (float) self::safeFetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
                 WHERE deleted_at IS NULL AND payment_type = ? AND payment_date BETWEEN ? AND ?{$active}",
                [$paymentType, $from, $to],
                0.0,
                [['customer_payments', 'payment_type']]
            );
        }

        if ($paymentType === 'advance') {
            return (float) self::safeFetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
                 WHERE deleted_at IS NULL AND order_id IS NOT NULL
                 AND (invoice_id IS NULL OR invoice_id = 0)
                 AND payment_date BETWEEN ? AND ?{$active}",
                [$from, $to],
                0.0,
                [['customer_payments', 'order_id']]
            );
        }

        if ($paymentType === 'invoice') {
            return (float) self::safeFetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
                 WHERE deleted_at IS NULL AND invoice_id IS NOT NULL AND invoice_id != 0
                 AND payment_date BETWEEN ? AND ?{$active}",
                [$from, $to],
                0.0,
                [['customer_payments', 'invoice_id']]
            );
        }

        return 0.0;
    }

    /** Sum all active customer payments for a single date (dashboard / reports). */
    public static function sumActivePaymentsForDate(string $date): float
    {
        return self::sumActivePaymentsForRange($date, $date);
    }

    /** Sum all active customer payments for a date range. */
    public static function sumActivePaymentsForRange(string $from, string $to): float
    {
        $active = self::activePaymentFilter('customer_payments');

        return (float) self::safeFetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
             WHERE deleted_at IS NULL AND payment_date BETWEEN ? AND ?{$active}",
            [$from, $to],
            0.0,
            []
        );
    }

    /** Pre-invoice advance total for an order (invoice preview, order balance). */
    public static function sumOrderAdvanceTotal(int $orderId): float
    {
        $active = self::activePaymentFilter('customer_payments');

        if (self::hasPaymentTypeColumn()) {
            return (float) self::safeFetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
                 WHERE order_id = ? AND payment_type = ? AND invoice_id IS NULL AND deleted_at IS NULL{$active}",
                [$orderId, 'advance'],
                0.0,
                [['customer_payments', 'payment_type']]
            );
        }

        return (float) self::safeFetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
             WHERE order_id = ? AND (invoice_id IS NULL OR invoice_id = 0) AND deleted_at IS NULL{$active}",
            [$orderId],
            0.0,
            [['customer_payments', 'order_id']]
        );
    }

    /** Post-invoice payment total linked to an invoice. */
    public static function sumInvoiceLinkedPayments(int $invoiceId): float
    {
        $active = self::activePaymentFilter('customer_payments');

        if (self::hasPaymentTypeColumn()) {
            return (float) self::safeFetchColumn(
                "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
                 WHERE invoice_id = ? AND payment_type IN ('invoice', 'general') AND deleted_at IS NULL{$active}",
                [$invoiceId],
                0.0,
                [['customer_payments', 'payment_type']]
            );
        }

        return (float) self::safeFetchColumn(
            "SELECT COALESCE(SUM(amount), 0) FROM customer_payments
             WHERE invoice_id = ? AND deleted_at IS NULL{$active}",
            [$invoiceId],
            0.0,
            [['customer_payments', 'invoice_id']]
        );
    }

    /** Payments for invoice detail — empty when payment_type column missing (legacy: all invoice_id rows). */
    public static function fetchInvoicePayments(int $invoiceId): array
    {
        if (self::hasPaymentTypeColumn()) {
            return self::safeFetchAll(
                'SELECT cp.* FROM customer_payments cp
                 WHERE cp.invoice_id = ? AND cp.deleted_at IS NULL
                 AND (cp.payment_type = ? OR cp.payment_type IS NULL OR cp.payment_type = ?)'
                . self::activePaymentFilter('cp') . '
                 ORDER BY cp.payment_date DESC, cp.id DESC',
                [$invoiceId, 'invoice', 'general'],
                [['customer_payments', 'payment_type']]
            );
        }

        try {
            return Database::fetchAll(
                'SELECT cp.* FROM customer_payments cp
                 WHERE cp.invoice_id = ? AND cp.deleted_at IS NULL'
                . self::activePaymentFilter('cp') . '
                 ORDER BY cp.payment_date DESC, cp.id DESC',
                [$invoiceId]
            );
        } catch (Throwable $e) {
            return self::isMissingColumnError($e) ? [] : throw $e;
        }
    }

    /** Advance payments list for reports. */
    public static function fetchAdvancePayments(string $from, string $to, string $search = ''): array
    {
        if (self::hasPaymentTypeColumn()) {
            $sql = 'SELECT cp.*, c.name as customer_name, o.order_no
                    FROM customer_payments cp
                    JOIN customers c ON c.id = cp.customer_id
                    LEFT JOIN orders o ON o.id = cp.order_id
                    WHERE cp.deleted_at IS NULL AND cp.payment_type = ?
                    AND cp.payment_date BETWEEN ? AND ?' . self::activePaymentFilter('cp');
            $params = ['advance', $from, $to];
        } else {
            $sql = 'SELECT cp.*, c.name as customer_name, o.order_no
                    FROM customer_payments cp
                    JOIN customers c ON c.id = cp.customer_id
                    LEFT JOIN orders o ON o.id = cp.order_id
                    WHERE cp.deleted_at IS NULL AND cp.order_id IS NOT NULL
                    AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)
                    AND cp.payment_date BETWEEN ? AND ?' . self::activePaymentFilter('cp');
            $params = [$from, $to];
        }

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (cp.payment_no LIKE ? OR c.name LIKE ? OR o.order_no LIKE ? OR cp.reference_no LIKE ?)';
            array_push($params, $term, $term, $term, $term);
        }

        $sql .= ' ORDER BY cp.payment_date DESC, cp.id DESC';

        if (self::hasPaymentTypeColumn()) {
            return self::safeFetchAll($sql, $params, [['customer_payments', 'payment_type']]);
        }

        try {
            return Database::fetchAll($sql, $params);
        } catch (Throwable $e) {
            return self::isMissingColumnError($e) ? [] : throw $e;
        }
    }

    /** Invoice payments list for reports. */
    public static function fetchInvoicePaymentRows(string $from, string $to, string $search = ''): array
    {
        if (self::hasPaymentTypeColumn()) {
            $sql = 'SELECT cp.*, c.name as customer_name, i.invoice_no
                    FROM customer_payments cp
                    JOIN customers c ON c.id = cp.customer_id
                    JOIN invoices i ON i.id = cp.invoice_id
                    WHERE cp.deleted_at IS NULL AND cp.payment_type = ?
                    AND cp.payment_date BETWEEN ? AND ?' . self::activePaymentFilter('cp');
            $params = ['invoice', $from, $to];
        } else {
            $sql = 'SELECT cp.*, c.name as customer_name, i.invoice_no
                    FROM customer_payments cp
                    JOIN customers c ON c.id = cp.customer_id
                    JOIN invoices i ON i.id = cp.invoice_id
                    WHERE cp.deleted_at IS NULL AND cp.invoice_id IS NOT NULL
                    AND cp.payment_date BETWEEN ? AND ?' . self::activePaymentFilter('cp');
            $params = [$from, $to];
        }

        if ($search !== '') {
            $term = '%' . $search . '%';
            $sql .= ' AND (cp.payment_no LIKE ? OR c.name LIKE ? OR i.invoice_no LIKE ? OR cp.reference_no LIKE ?)';
            array_push($params, $term, $term, $term, $term);
        }

        $sql .= ' ORDER BY cp.payment_date DESC, cp.id DESC';

        if (self::hasPaymentTypeColumn()) {
            return self::safeFetchAll($sql, $params, [['customer_payments', 'payment_type']]);
        }

        try {
            return Database::fetchAll($sql, $params);
        } catch (Throwable $e) {
            return self::isMissingColumnError($e) ? [] : throw $e;
        }
    }

    /** Orphan payments — order invoiced but payment not linked to invoice. */
    public static function fetchOrphanPayments(): array
    {
        if (self::hasPaymentTypeColumn()) {
            return self::safeFetchAll(
                "SELECT cp.id, cp.payment_no, cp.amount, cp.payment_date, cp.payment_type,
                        cp.order_id, o.order_no, i.invoice_no, i.id as linked_invoice_id
                 FROM customer_payments cp
                 INNER JOIN orders o ON o.id = cp.order_id
                 INNER JOIN invoices i ON i.order_id = o.id AND i.deleted_at IS NULL
                 WHERE cp.deleted_at IS NULL
                 AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)
                 AND cp.payment_type != 'advance'
                 AND (cp.payment_type IN ('invoice', 'general') OR cp.payment_type IS NULL)
                 ORDER BY cp.payment_date DESC",
                [],
                [['customer_payments', 'payment_type']]
            );
        }

        try {
            return Database::fetchAll(
                "SELECT cp.id, cp.payment_no, cp.amount, cp.payment_date, 'general' as payment_type,
                        cp.order_id, o.order_no, i.invoice_no, i.id as linked_invoice_id
                 FROM customer_payments cp
                 INNER JOIN orders o ON o.id = cp.order_id
                 INNER JOIN invoices i ON i.order_id = o.id AND i.deleted_at IS NULL
                 WHERE cp.deleted_at IS NULL
                 AND (cp.invoice_id IS NULL OR cp.invoice_id = 0)
                 ORDER BY cp.payment_date DESC"
            );
        } catch (Throwable $e) {
            return self::isMissingColumnError($e) ? [] : throw $e;
        }
    }

    /**
     * Customer payments in date range for income report.
     * @return list<array<string, mixed>>
     */
    public static function fetchPaymentsForIncomeReport(string $from, string $to): array
    {
        if (self::hasPaymentTypeColumn()) {
            return self::safeFetchAll(
                'SELECT cp.payment_date, cp.payment_no, cp.amount, cp.payment_mode, cp.payment_type,
                        cp.order_id, cp.invoice_id, c.name as customer_name
                 FROM customer_payments cp JOIN customers c ON c.id = cp.customer_id
                 WHERE cp.deleted_at IS NULL AND cp.payment_date BETWEEN ? AND ?
                 ORDER BY cp.payment_date, cp.id',
                [$from, $to],
                [['customer_payments', 'payment_type']]
            );
        }

        try {
            $rows = Database::fetchAll(
                'SELECT cp.payment_date, cp.payment_no, cp.amount, cp.payment_mode,
                        cp.order_id, cp.invoice_id, c.name as customer_name
                 FROM customer_payments cp JOIN customers c ON c.id = cp.customer_id
                 WHERE cp.deleted_at IS NULL AND cp.payment_date BETWEEN ? AND ?
                 ORDER BY cp.payment_date, cp.id',
                [$from, $to]
            );
            foreach ($rows as &$row) {
                $row['payment_type'] = self::inferPaymentType(
                    isset($row['order_id']) ? (int) $row['order_id'] : null,
                    isset($row['invoice_id']) ? (int) $row['invoice_id'] : null
                );
            }

            return $rows;
        } catch (Throwable $e) {
            return self::isMissingColumnError($e) ? [] : throw $e;
        }
    }
}
