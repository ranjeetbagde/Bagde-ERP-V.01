<?php
/**
 * Customer Model
 */

declare(strict_types=1);

class CustomerModel extends Model
{
    protected string $table = 'customers';

    /** Get customers with search and pagination */
    public function getList(int $page = 1, ?string $search = null): array
    {
        $where = '1=1';
        $params = [];

        if ($search) {
            $where = '(name LIKE ? OR mobile LIKE ? OR customer_code LIKE ?)';
            $params = ["%$search%", "%$search%", "%$search%"];
        }

        return $this->paginate($page, ITEMS_PER_PAGE, $where, $params, 'name ASC');
    }

    /** Create customer with auto code and opening balance ledger */
    public function createCustomer(array $data): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $data['customer_code'] = AutoNumber::next('customer');
            $data['current_balance'] = (float) ($data['opening_balance'] ?? 0);
            if (($data['balance_type'] ?? 'dr') === 'cr') {
                $data['current_balance'] = -$data['current_balance'];
            }

            $id = $this->create($data);

            if ((float) ($data['opening_balance'] ?? 0) > 0) {
                $debit = ($data['balance_type'] ?? 'dr') === 'dr' ? (float) $data['opening_balance'] : 0;
                $credit = ($data['balance_type'] ?? 'dr') === 'cr' ? (float) $data['opening_balance'] : 0;
                LedgerService::addCustomerEntry(
                    $id,
                    date('Y-m-d'),
                    'opening',
                    $id,
                    $data['customer_code'],
                    'Opening Balance',
                    $debit,
                    $credit
                );
            }

            Database::commitIfNeeded($owned);

            return $id;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Get customer ledger entries */
    public function getLedger(int $customerId, ?string $from = null, ?string $to = null): array
    {
        $filter = LedgerService::customerLedgerActiveFilter();
        $sql = "SELECT * FROM customer_ledger WHERE customer_id = ? {$filter}";
        $params = [$customerId];

        if ($from) {
            $sql .= ' AND transaction_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $sql .= ' AND transaction_date <= ?';
            $params[] = $to;
        }

        $sql .= ' ORDER BY transaction_date ASC, id ASC';
        return Database::fetchAll($sql, $params);
    }

    /** Get payment history (active payments only when status column exists). */
    public function getPayments(int $customerId): array
    {
        $active = SchemaCompat::activePaymentFilter('customer_payments');

        return Database::fetchAll(
            "SELECT * FROM customer_payments WHERE customer_id = ? AND deleted_at IS NULL{$active} ORDER BY payment_date DESC",
            [$customerId]
        );
    }

    /** Search customers for autocomplete */
    public function searchCustomers(string $term): array
    {
        return Database::fetchAll(
            'SELECT id, customer_code, name, mobile, current_balance FROM customers
             WHERE deleted_at IS NULL AND is_active = 1
             AND (name LIKE ? OR mobile LIKE ? OR customer_code LIKE ?)
             ORDER BY name LIMIT 20',
            ["%$term%", "%$term%", "%$term%"]
        );
    }
}
