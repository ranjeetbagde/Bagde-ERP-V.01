<?php
/**
 * Cash and bank closing balances — single gateway for dashboard and accounting KPIs.
 */

declare(strict_types=1);

class BalanceService
{
    /** Latest active cash book closing balance. */
    public static function cashBalance(?string $asOfDate = null): float
    {
        $filter = LedgerService::cashBankActiveFilter('cash_book');
        $sql = "SELECT balance FROM cash_book WHERE 1=1 {$filter}";
        $params = [];

        if ($asOfDate !== null) {
            $sql .= ' AND transaction_date <= ?';
            $params[] = $asOfDate;
        }

        $sql .= ' ORDER BY transaction_date DESC, id DESC LIMIT 1';

        $balance = Database::fetchColumn($sql, $params);

        if ($balance !== false && $balance !== null) {
            return round((float) $balance, 2);
        }

        return round((float) setting('cash_in_hand', 0), 2);
    }

    /** Latest active bank book closing balance. */
    public static function bankBalance(?string $asOfDate = null): float
    {
        $filter = LedgerService::cashBankActiveFilter('bank_book');
        $sql = "SELECT balance FROM bank_book WHERE 1=1 {$filter}";
        $params = [];

        if ($asOfDate !== null) {
            $sql .= ' AND transaction_date <= ?';
            $params[] = $asOfDate;
        }

        $sql .= ' ORDER BY transaction_date DESC, id DESC LIMIT 1';

        $balance = Database::fetchColumn($sql, $params);

        if ($balance !== false && $balance !== null) {
            return round((float) $balance, 2);
        }

        return round((float) setting('bank_balance', 0), 2);
    }

    /** Cash and bank balances for a date range end. */
    public static function periodBalances(string $to): array
    {
        return [
            'cash_balance' => self::cashBalance($to),
            'bank_balance' => self::bankBalance($to),
        ];
    }
}
