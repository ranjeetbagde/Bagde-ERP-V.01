<?php
/**
 * Outstanding balances — single calculation gateway for all screens and reports.
 */

declare(strict_types=1);

class OutstandingService
{
    private const BALANCE_EPSILON = 0.01;

    /** Total invoice outstanding (all customers). */
    public static function invoiceOutstandingTotal(?int $customerId = null): float
    {
        $sql = 'SELECT COALESCE(SUM(balance_amount), 0) FROM invoices
                WHERE deleted_at IS NULL AND balance_amount > ?';
        $params = [self::BALANCE_EPSILON];

        if ($customerId !== null) {
            $sql .= ' AND customer_id = ?';
            $params[] = $customerId;
        }

        return round((float) Database::fetchColumn($sql, $params), 2);
    }

    /** Sum of positive customer ledger cache (customers.current_balance). */
    public static function customerOutstandingTotal(?int $customerId = null): float
    {
        if ($customerId !== null) {
            $balance = Database::fetchColumn(
                'SELECT current_balance FROM customers WHERE id = ? AND deleted_at IS NULL',
                [$customerId]
            );

            return round(max(0, (float) ($balance ?? 0)), 2);
        }

        return round((float) Database::fetchColumn(
            'SELECT COALESCE(SUM(current_balance), 0) FROM customers
             WHERE deleted_at IS NULL AND current_balance > 0'
        ), 2);
    }

    /** Cached invoice balance_amount for one invoice. */
    public static function invoiceBalance(int $invoiceId): float
    {
        $balance = Database::fetchColumn(
            'SELECT balance_amount FROM invoices WHERE id = ? AND deleted_at IS NULL',
            [$invoiceId]
        );

        return round((float) ($balance ?? 0), 2);
    }

    /** Order outstanding — delegates to invoice when invoiced, else advance-based. */
    public static function orderOutstanding(int $orderId, ?array $order = null): float
    {
        $order ??= Database::fetchOne(
            'SELECT * FROM orders WHERE id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        if (!$order) {
            return 0.0;
        }

        $invoiceBalance = Database::fetchColumn(
            'SELECT SUM(balance_amount) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        if ($invoiceBalance !== null && $invoiceBalance !== false) {
            return round((float) $invoiceBalance, 2);
        }

        if (DeliveryWorkflowService::isPickup($order)) {
            $advance = (float) ($order['amount_received'] ?? 0);

            return round(max(0, (float) $order['net_amount'] - $advance), 2);
        }

        $deliveredAmount = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(amount), 0) FROM trips
             WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
            [$orderId, 'cancelled']
        );
        $advance = (float) ($order['amount_received'] ?? 0);

        return round(max(0, $deliveredAmount - $advance), 2);
    }

    /** Dashboard / accounting KPI bundle. */
    public static function summary(): array
    {
        return [
            'invoice_outstanding'  => self::invoiceOutstandingTotal(),
            'customer_outstanding' => self::customerOutstandingTotal(),
        ];
    }

    /** Customers with positive balance for reports. */
    public static function customersWithBalance(): array
    {
        return Database::fetchAll(
            'SELECT id, name, customer_code, mobile, current_balance
             FROM customers WHERE deleted_at IS NULL AND current_balance > 0
             ORDER BY current_balance DESC'
        );
    }
}
