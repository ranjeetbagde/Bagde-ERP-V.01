<?php
/**
 * Invoice Model
 */

declare(strict_types=1);

class InvoiceModel extends Model
{
    protected string $table = 'invoices';

    /** Get invoice with items and customer details */
    public function getDetails(int $id): ?array
    {
        $invoice = Database::fetchOne(
            'SELECT i.*, c.name as customer_name, c.mobile as customer_mobile, c.address as customer_address,
                    c.city as customer_city, c.state as customer_state, c.pincode as customer_pincode,
                    c.gst_number as customer_gst, o.order_no, o.delivery_type, o.pickup_date, o.pickup_time,
                    o.received_by, o.pickup_vehicle_no, o.pickup_remarks
             FROM invoices i
             JOIN customers c ON c.id = i.customer_id
             LEFT JOIN orders o ON o.id = i.order_id
             WHERE i.id = ? AND i.deleted_at IS NULL',
            [$id]
        );

        if (!$invoice) {
            return null;
        }

        $invoice['items'] = Database::fetchAll(
            'SELECT ii.*, m.name as material_name, t.trip_no
             FROM invoice_items ii
             JOIN materials m ON m.id = ii.material_id
             LEFT JOIN trips t ON t.id = ii.trip_id
             WHERE ii.invoice_id = ?
             ORDER BY ii.id',
            [$id]
        );

        return $invoice;
    }

    /** Parse POST items into normalized line items */
    public function parseItemsFromPost(array $post): array
    {
        $items = [];

        // Unified format: items[N][field]
        if (!empty($post['items']) && is_array($post['items'])) {
            foreach ($post['items'] as $row) {
                if (empty($row['description']) && empty($row['trip_id'])) {
                    continue;
                }
                $qty = (float) ($row['quantity'] ?? 1);
                $rate = (float) ($row['rate'] ?? 0);
                $materialId = (int) ($row['material_id'] ?? 0);
                $tripId = (int) ($row['trip_id'] ?? 0) ?: null;

                if ($tripId && !$materialId) {
                    $trip = Database::fetchOne('SELECT material_id, quantity, rate, unit FROM trips WHERE id = ?', [$tripId]);
                    if ($trip) {
                        $materialId = (int) $trip['material_id'];
                        if ($qty <= 0) {
                            $qty = (float) $trip['quantity'];
                        }
                        if ($rate <= 0) {
                            $rate = (float) $trip['rate'];
                        }
                        if (empty($row['unit'])) {
                            $row['unit'] = $trip['unit'];
                        }
                    }
                }

                if (!$materialId) {
                    continue;
                }

                $amount = (float) ($row['amount'] ?? 0) ?: ($qty * $rate);
                $items[] = [
                    'trip_id'     => $tripId,
                    'material_id' => $materialId,
                    'description' => trim($row['description'] ?? ''),
                    'quantity'    => $qty,
                    'unit'        => $row['unit'] ?? 'trip',
                    'rate'        => $rate,
                    'amount'      => $amount,
                ];
            }
            return $items;
        }

        // Legacy parallel arrays
        $tripIds = $post['trip_ids'] ?? [];
        $descriptions = $post['descriptions'] ?? [];
        $quantities = $post['quantities'] ?? [];
        $units = $post['units'] ?? [];
        $rates = $post['rates'] ?? [];
        $materialIds = $post['material_ids'] ?? [];

        foreach ($tripIds as $i => $tripId) {
            $tripId = (int) $tripId;
            if (!$tripId && empty($descriptions[$i])) {
                continue;
            }
            $qty = (float) ($quantities[$i] ?? 1);
            $rate = (float) ($rates[$i] ?? 0);
            $materialId = (int) ($materialIds[$i] ?? 0);

            if ($tripId && !$materialId) {
                $trip = Database::fetchOne('SELECT material_id, quantity, rate, unit FROM trips WHERE id = ?', [$tripId]);
                if ($trip) {
                    $materialId = (int) $trip['material_id'];
                }
            }
            if (!$materialId) {
                continue;
            }

            $items[] = [
                'trip_id'     => $tripId ?: null,
                'material_id' => $materialId,
                'description' => trim($descriptions[$i] ?? ''),
                'quantity'    => $qty,
                'unit'        => $units[$i] ?? 'trip',
                'rate'        => $rate,
                'amount'      => $qty * $rate,
            ];
        }

        return $items;
    }

    /** Calculate tax amounts */
    public function calculateTax(float $taxableAmount, string $invoiceType, bool $isInterState): array
    {
        $cgstRate = (float) setting('cgst_rate', 9);
        $sgstRate = (float) setting('sgst_rate', 9);
        $igstRate = (float) setting('igst_rate', 18);

        $cgst = $sgst = $igst = 0.0;
        if ($invoiceType === 'tax') {
            if ($isInterState) {
                $igst = round($taxableAmount * $igstRate / 100, 2);
            } else {
                $cgst = round($taxableAmount * $cgstRate / 100, 2);
                $sgst = round($taxableAmount * $sgstRate / 100, 2);
            }
        }

        return [
            'cgst_amount' => $cgst,
            'sgst_amount' => $sgst,
            'igst_amount' => $igst,
            'total_amount' => $taxableAmount + $cgst + $sgst + $igst,
        ];
    }

    /** Create invoice with items and ledger posting */
    public function createInvoice(array $header, array $items): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            // Partial invoicing: an order may have many invoices, but a trip
            // must never be billed twice.
            foreach ($items as $item) {
                if (empty($item['trip_id'])) {
                    continue;
                }
                $already = Database::fetchColumn(
                    'SELECT ii.invoice_id FROM invoice_items ii
                     JOIN invoices i ON i.id = ii.invoice_id AND i.deleted_at IS NULL
                     WHERE ii.trip_id = ? LIMIT 1',
                    [(int) $item['trip_id']]
                );
                if ($already) {
                    throw new RuntimeException('One of these trips is already invoiced. Refresh and try again.');
                }
            }

            $invoiceNo = AutoNumber::next('invoice');

            $invoiceId = Database::insert('invoices', [
                'invoice_no'       => $invoiceNo,
                'invoice_type'     => $header['invoice_type'],
                'invoice_date'     => $header['invoice_date'],
                'customer_id'      => $header['customer_id'],
                'order_id'         => $header['order_id'],
                'subtotal'         => $header['subtotal'],
                'discount'         => $header['discount'],
                'cgst_amount'      => $header['cgst_amount'],
                'sgst_amount'      => $header['sgst_amount'],
                'igst_amount'      => $header['igst_amount'],
                'total_amount'     => $header['total_amount'],
                'advance_received' => $header['advance_received'],
                'amount_received'  => $header['advance_received'],
                'balance_amount'   => $header['balance_amount'],
                'remarks'          => $header['remarks'],
                'created_by'       => Auth::id(),
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            $this->saveItems($invoiceId, $items);
            $this->postLedger($invoiceId, $invoiceNo, $header);
            PaymentService::syncInvoiceBalance($invoiceId);

            Database::commitIfNeeded($owned);
            return $invoiceId;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    /** Update invoice — reverse old ledger, replace items, re-post */
    public function updateInvoice(int $invoiceId, array $header, array $items): void
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $existing = $this->getDetails($invoiceId);
            if (!$existing) {
                throw new RuntimeException('Invoice not found.');
            }

            // Unmark trips from old items
            foreach ($existing['items'] as $oldItem) {
                if (!empty($oldItem['trip_id'])) {
                    Database::update('trips', ['invoice_generated' => 0], 'id = ?', [(int) $oldItem['trip_id']]);
                }
            }

            if (BillingPolicy::billOnInvoice()) {
                LedgerService::reverseCustomerEntries('invoice', $invoiceId, date('Y-m-d'), 'Invoice edited');
            }

            Database::query('DELETE FROM invoice_items WHERE invoice_id = ?', [$invoiceId]);

            Database::update('invoices', [
                'invoice_type'     => $header['invoice_type'],
                'invoice_date'     => $header['invoice_date'],
                'customer_id'      => $header['customer_id'],
                'order_id'         => $header['order_id'],
                'subtotal'         => $header['subtotal'],
                'discount'         => $header['discount'],
                'cgst_amount'      => $header['cgst_amount'],
                'sgst_amount'      => $header['sgst_amount'],
                'igst_amount'      => $header['igst_amount'],
                'total_amount'     => $header['total_amount'],
                'advance_received' => $header['advance_received'],
                'remarks'          => $header['remarks'],
                'updated_at'       => date('Y-m-d H:i:s'),
            ], 'id = ?', [$invoiceId]);

            $this->saveItems($invoiceId, $items);
            $this->postLedger($invoiceId, $existing['invoice_no'], $header);

            PaymentService::syncInvoiceBalance($invoiceId);

            Database::commitIfNeeded($owned);
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    private function saveItems(int $invoiceId, array $items): void
    {
        foreach ($items as $item) {
            Database::insert('invoice_items', [
                'invoice_id'  => $invoiceId,
                'trip_id'     => $item['trip_id'],
                'material_id' => $item['material_id'],
                'description' => $item['description'] ?: 'Material supply',
                'quantity'    => $item['quantity'],
                'unit'        => $item['unit'],
                'rate'        => $item['rate'],
                'amount'      => $item['amount'],
            ]);

            if (!empty($item['trip_id'])) {
                Database::update('trips', ['invoice_generated' => 1], 'id = ?', [(int) $item['trip_id']]);
            }
        }
    }

    private function postLedger(int $invoiceId, string $invoiceNo, array $header): void
    {
        if (!BillingPolicy::billOnInvoice()) {
            return;
        }

        $customerId = (int) $header['customer_id'];
        $date = $header['invoice_date'];
        $orderId = (int) ($header['order_id'] ?? 0);

        if ($orderId > 0) {
            CustomerAccountingReconciliationService::supersedeOrderReceivableBeforeInvoice(
                $orderId,
                $date,
                $invoiceNo
            );
        }

        CustomerAccountingReconciliationService::supersedeTripReceivablesBeforeInvoice(
            $invoiceId,
            $date,
            $invoiceNo
        );

        $total = (float) $header['total_amount'];
        $advance = (float) $header['advance_received'];

        if ($total > 0) {
            LedgerService::addCustomerEntry(
                $customerId, $date, 'invoice', $invoiceId, $invoiceNo,
                "Invoice $invoiceNo", $total, 0
            );
        }

        if ($advance > 0) {
            // Check if advance payment was already credited to customer_ledger as a payment
            $alreadyPostedInLedger = false;
            $filter = LedgerService::customerLedgerActiveFilter('cl');
            if ($orderId > 0) {
                $alreadyPostedInLedger = (bool) Database::fetchColumn(
                    "SELECT 1 FROM customer_ledger cl
                     JOIN customer_payments cp ON cp.id = cl.reference_id AND cp.deleted_at IS NULL
                     WHERE cl.customer_id = ? AND cl.reference_type = 'payment'
                       AND cp.order_id = ? AND cl.credit > 0 {$filter}
                     LIMIT 1",
                    [$customerId, $orderId]
                );
            }
            if (!$alreadyPostedInLedger) {
                $alreadyPostedInLedger = (bool) Database::fetchColumn(
                    "SELECT 1 FROM customer_ledger cl
                     JOIN customer_payments cp ON cp.id = cl.reference_id AND cp.deleted_at IS NULL
                     WHERE cl.customer_id = ? AND cl.reference_type = 'payment'
                       AND cp.invoice_id = ? AND cl.credit > 0 {$filter}
                     LIMIT 1",
                    [$customerId, $invoiceId]
                );
            }

            if (!$alreadyPostedInLedger) {
                LedgerService::addCustomerEntry(
                    $customerId, $date, 'invoice', $invoiceId, $invoiceNo,
                    "Advance Received Against Order adjusted on $invoiceNo", 0, $advance
                );
            }
        }
    }

    /** Payment status label for invoice display */
    public static function paymentStatusLabel(array $invoice): string
    {
        $balance = round((float) ($invoice['balance_amount'] ?? 0), 2);
        $advance = round((float) ($invoice['advance_received'] ?? 0), 2);
        $received = round((float) ($invoice['amount_received'] ?? 0), 2);
        $total = round((float) ($invoice['total_amount'] ?? 0), 2);

        if ($total > 0.01 && $balance <= 0.01) {
            return 'Paid';
        }
        if (($received > 0.01 || $advance > 0.01 || ($total - $balance) > 0.01) && $balance > 0.01) {
            return 'Partially Paid';
        }
        return 'Unpaid';
    }

    /** Create one final invoice from all challaned trips on an order */
    public function createFromOrder(int $orderId): int
    {
        $owned = Database::beginTransactionIfNeeded();
        try {
            $orderModel = new OrderModel();
            $order = Database::fetchOne(
                'SELECT * FROM orders WHERE id = ? AND deleted_at IS NULL FOR UPDATE',
                [$orderId]
            );
            if (!$order) {
                throw new RuntimeException('Order not found.');
            }
            if (!$orderModel->canGenerateInvoice($orderId, $order)) {
                $msg = $orderModel->invoiceEligibilityMessage($orderId, $order);
                throw new RuntimeException($msg !== '' ? $msg : 'Invoice can be generated only after order completion.');
            }

            $invoiceId = DeliveryWorkflowService::isPickup($order)
                ? $this->createFromPickupOrder($orderId, $order)
                : $this->createFromOrderTrips($orderId, $order);

            Database::commitIfNeeded($owned);
            return $invoiceId;
        } catch (Exception $e) {
            Database::rollbackIfNeeded($owned);
            throw $e;
        }
    }

    private function createFromOrderTrips(int $orderId, array $order): int
    {
        $orderModel = new OrderModel();
        $trips = $orderModel->getInvoiceableTrips($orderId);
        if (empty($trips)) {
            throw new RuntimeException('No delivery challans found for this order.');
        }

        $customer = Database::fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $order['customer_id']]);
        $invoiceType = !empty($customer['gst_number']) ? 'tax' : 'non_gst';
        $companyState = strtolower(trim((string) setting('company_state', '')));
        $customerState = strtolower(trim((string) ($customer['state'] ?? '')));
        $isInterState = $invoiceType === 'tax'
            && $companyState !== ''
            && $customerState !== ''
            && $companyState !== $customerState;

        $items = [];
        foreach ($trips as $trip) {
            $desc = 'Trip ' . $trip['trip_no'];
            if (!empty($trip['challan_no'])) {
                $desc .= ' / Challan ' . $trip['challan_no'];
            }
            if (!empty($trip['destination'])) {
                $desc .= ' — ' . $trip['destination'];
            }
            $items[] = [
                'trip_id'     => (int) $trip['id'],
                'material_id' => (int) $trip['material_id'],
                'description' => $desc,
                'quantity'    => (float) $trip['quantity'],
                'unit'        => $trip['unit'],
                'rate'        => (float) $trip['rate'],
                'amount'      => (float) $trip['amount'],
            ];
        }

        $subtotal = array_sum(array_column($items, 'amount'));
        // Discount and advance are order-level: only the part not already
        // used on earlier (partial) invoices applies to this one.
        $usedDiscount = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(discount),0) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        $discount = min($subtotal, max(0.0, (float) ($order['discount_amount'] ?? 0) - $usedDiscount));
        $taxable = max(0, $subtotal - $discount);
        $tax = $this->calculateTax($taxable, $invoiceType, $isInterState);
        $advanceTotal = class_exists('PaymentService')
            ? PaymentService::orderAdvanceTotal($orderId)
            : (float) $order['amount_received'];
        $usedAdvance = (float) Database::fetchColumn(
            'SELECT COALESCE(SUM(total_amount),0) FROM invoices WHERE order_id = ? AND deleted_at IS NULL',
            [$orderId]
        );
        $advance = min(max(0.0, $advanceTotal - $usedAdvance), (float) $tax['total_amount']);

        $isFinal = (float) ($order['quantity'] ?? 0) <= 0
            || count($orderModel->getInvoiceableTrips($orderId)) <= count($trips)
               && (float) Database::fetchColumn(
                   'SELECT COALESCE(SUM(quantity),0) FROM trips WHERE order_id = ? AND deleted_at IS NULL AND status != ?',
                   [$orderId, 'cancelled']
               ) >= (float) $order['quantity'] - 0.001;

        $header = [
            'customer_id'      => (int) $order['customer_id'],
            'order_id'         => $orderId,
            'invoice_date'     => date('Y-m-d'),
            'invoice_type'     => $invoiceType,
            'discount'         => $discount,
            'advance_received' => $advance,
            'remarks'          => ($isFinal ? 'Final invoice' : 'Partial invoice') . ' for order ' . $order['order_no'],
            'subtotal'         => $subtotal,
            'cgst_amount'      => $tax['cgst_amount'],
            'sgst_amount'      => $tax['sgst_amount'],
            'igst_amount'      => $tax['igst_amount'],
            'total_amount'     => $tax['total_amount'],
            'balance_amount'   => max(0, $tax['total_amount'] - $advance),
        ];

        $invoiceId = $this->createInvoice($header, $items);

        PaymentService::syncOrderBalance($orderId);

        PaymentService::syncInvoiceBalance($invoiceId);

        return $invoiceId;
    }

    private static function isDuplicateOrderInvoiceError(Exception $e): bool
    {
        $msg = strtolower($e->getMessage());
        return str_contains($msg, 'duplicate')
            || str_contains($msg, 'unique')
            || str_contains($msg, '1062');
    }

    /** Create invoice from customer pickup order — no trips/challans */
    public function createFromPickupOrder(int $orderId, array $order): int
    {
        if ((new OrderModel())->getOrderInvoice($orderId)) {
            throw new RuntimeException('Invoice already exists for this pickup order.');
        }
        $customer = Database::fetchOne('SELECT * FROM customers WHERE id = ?', [(int) $order['customer_id']]);
        if (!$customer) {
            throw new RuntimeException('Customer not found.');
        }

        $material = Database::fetchOne('SELECT name FROM materials WHERE id = ?', [(int) $order['material_id']]);
        $invoiceType = !empty($customer['gst_number']) ? 'tax' : 'non_gst';
        $companyState = strtolower(trim((string) setting('company_state', '')));
        $customerState = strtolower(trim((string) ($customer['state'] ?? '')));
        $isInterState = $invoiceType === 'tax'
            && $companyState !== ''
            && $customerState !== ''
            && $companyState !== $customerState;

        $qty = (float) $order['quantity'];
        $rate = (float) $order['rate'];
        $amount = round($qty * $rate, 2);
        $desc = ($material['name'] ?? 'Material') . ' — Customer Pickup';
        if (!empty($order['pickup_date'])) {
            $desc .= ' (' . format_date($order['pickup_date']) . ')';
        }

        $items = [[
            'trip_id'     => null,
            'material_id' => (int) $order['material_id'],
            'description' => $desc,
            'quantity'    => $qty,
            'unit'        => $order['unit'],
            'rate'        => $rate,
            'amount'      => $amount,
        ]];

        $discount = (float) ($order['discount_amount'] ?? 0);
        $taxable = max(0, $amount - $discount);
        $tax = $this->calculateTax($taxable, $invoiceType, $isInterState);
        $advance = min((float) $order['amount_received'], (float) $tax['total_amount']);
        if (class_exists('PaymentService')) {
            $advanceTotal = PaymentService::orderAdvanceTotal($orderId);
            if ($advanceTotal > 0) {
                $advance = min($advanceTotal, (float) $tax['total_amount']);
            }
        }

        $header = [
            'customer_id'      => (int) $order['customer_id'],
            'order_id'         => $orderId,
            'invoice_date'     => date('Y-m-d'),
            'invoice_type'     => $invoiceType,
            'discount'         => $discount,
            'advance_received' => $advance,
            'remarks'          => 'Customer pickup invoice for order ' . $order['order_no'],
            'subtotal'         => $amount,
            'cgst_amount'      => $tax['cgst_amount'],
            'sgst_amount'      => $tax['sgst_amount'],
            'igst_amount'      => $tax['igst_amount'],
            'total_amount'     => $tax['total_amount'],
            'balance_amount'   => max(0, $tax['total_amount'] - $advance),
        ];

        $invoiceId = $this->createInvoice($header, $items);

        PaymentService::syncOrderBalance($orderId);

        PaymentService::syncInvoiceBalance($invoiceId);

        return $invoiceId;
    }

    /** Payments linked to an invoice */
    public function getPayments(int $invoiceId): array
    {
        return SchemaCompat::fetchInvoicePayments($invoiceId);
    }
}
