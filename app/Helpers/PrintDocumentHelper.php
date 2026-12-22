<?php
/**
 * Print layout helpers — presentation only; does not alter business calculations.
 */

declare(strict_types=1);

class PrintDocumentHelper
{
    public static function company(): array
    {
        return [
            'name'     => (string) setting('company_name', 'Bagde Enterprises'),
            'tagline'  => (string) setting('company_tagline', ''),
            'address'  => (string) setting('company_address', ''),
            'city'     => (string) setting('company_city', ''),
            'state'    => (string) setting('company_state', ''),
            'pincode'  => (string) setting('company_pincode', ''),
            'phone'    => (string) setting('company_phone', ''),
            'email'    => (string) setting('company_email', ''),
            'website'  => (string) setting('company_website', ''),
            'gstin'    => (string) setting('company_gst', ''),
            'pan'      => (string) setting('company_pan', ''),
            'logo'     => brand_logo_url(true),
        ];
    }

    public static function bankDetails(): array
    {
        return [
            'bank_name'      => (string) setting('company_bank_name', ''),
            'account_name'   => (string) setting('company_account_name', setting('company_name', '')),
            'account_number' => (string) setting('company_account_number', ''),
            'ifsc'           => (string) setting('company_ifsc', ''),
            'branch'         => (string) setting('company_branch', ''),
            'upi'            => (string) setting('company_upi', ''),
        ];
    }

    public static function hasBankDetails(array $bank): bool
    {
        foreach ($bank as $value) {
            if (trim((string) $value) !== '') {
                return true;
            }
        }

        return false;
    }

    public static function invoiceTitle(array $invoice): string
    {
        return ($invoice['invoice_type'] ?? '') === 'tax' ? 'Tax Invoice' : 'Invoice';
    }

    /** Display-only enrichment for invoice print — totals unchanged. */
    public static function enrichInvoice(array $invoice): array
    {
        if (empty($invoice['items']) || !is_array($invoice['items'])) {
            $invoice['items'] = [];
        }

        if (!empty($invoice['customer_id']) && empty($invoice['customer_code'])) {
            $row = Database::fetchOne(
                'SELECT customer_code, name, mobile, address, city, state, pincode, gst_number
                 FROM customers WHERE id = ? AND deleted_at IS NULL',
                [(int) $invoice['customer_id']]
            );
            if ($row) {
                $invoice['customer_code'] = $row['customer_code'];
                $invoice['customer_name'] = $invoice['customer_name'] ?? $row['name'];
                $invoice['customer_mobile'] = $invoice['customer_mobile'] ?? $row['mobile'];
                $invoice['customer_address'] = $invoice['customer_address'] ?? $row['address'];
                $invoice['customer_city'] = $invoice['customer_city'] ?? $row['city'];
                $invoice['customer_state'] = $invoice['customer_state'] ?? $row['state'];
                $invoice['customer_pincode'] = $invoice['customer_pincode'] ?? $row['pincode'];
                $invoice['customer_gst'] = $invoice['customer_gst'] ?? $row['gst_number'];
            }
        }

        $items = $invoice['items'] ?? [];
        $tripNos = [];
        $tripIds = [];
        foreach ($items as $item) {
            if (!empty($item['trip_no'])) {
                $tripNos[] = $item['trip_no'];
            }
            if (!empty($item['trip_id'])) {
                $tripIds[] = (int) $item['trip_id'];
            }
        }
        $invoice['_trip_count'] = count(array_unique($tripIds));
        $invoice['_trip_numbers'] = array_values(array_unique($tripNos));

        $subtotal = (float) ($invoice['subtotal'] ?? 0);
        $totalTax = (float) ($invoice['cgst_amount'] ?? 0)
            + (float) ($invoice['sgst_amount'] ?? 0)
            + (float) ($invoice['igst_amount'] ?? 0);
        $isTax = ($invoice['invoice_type'] ?? '') === 'tax' && $totalTax > 0.001;
        $gstRate = self::invoiceGstRateLabel($invoice);

        $lineRows = [];
        $sr = 1;
        foreach ($items as $item) {
            $amount = (float) ($item['amount'] ?? 0);
            $gstAmount = ($isTax && $subtotal > 0.001)
                ? round($amount / $subtotal * $totalTax, 2)
                : 0.0;
            $lineRows[] = array_merge($item, [
                'sr'            => $sr++,
                'description'   => trim((string) ($item['description'] ?? $item['material_name'] ?? 'Item')),
                'material_name' => (string) ($item['material_name'] ?? '—'),
                'quantity'      => $item['quantity'] ?? 0,
                'unit'          => (string) ($item['unit'] ?? ''),
                'rate'          => (float) ($item['rate'] ?? 0),
                'gst_rate'      => $isTax ? $gstRate : '—',
                'gst_amount'    => $gstAmount,
                'line_total'    => $amount + $gstAmount,
            ]);
        }
        $invoice['_line_rows'] = $lineRows;

        $invoice['_taxable_value'] = max(0, $subtotal - (float) ($invoice['discount'] ?? 0));
        $invoice['_payment_terms'] = (string) setting('invoice_payment_terms', 'Due on Receipt');
        $invoice['_due_date'] = self::dueDate(
            (string) ($invoice['invoice_date'] ?? date('Y-m-d')),
            (int) setting('invoice_due_days', 0)
        );
        $invoice['_place_of_supply'] = $invoice['customer_state'] ?? '';

        if (!empty($invoice['order_id']) && empty($invoice['delivery_type'])) {
            $order = Database::fetchOne(
                'SELECT delivery_type, pickup_date, pickup_time, received_by, pickup_vehicle_no, pickup_remarks
                 FROM orders WHERE id = ?',
                [(int) $invoice['order_id']]
            );
            if ($order) {
                foreach ($order as $k => $v) {
                    if (empty($invoice[$k])) {
                        $invoice[$k] = $v;
                    }
                }
            }
        }

        if (!empty($tripIds) && ($invoice['delivery_type'] ?? 'company_delivery') !== 'customer_pickup') {
            $placeholders = implode(',', array_fill(0, count($tripIds), '?'));
            $trips = Database::fetchAll(
                "SELECT t.trip_no, t.trip_date,
                        COALESCE(v.vehicle_number, t.tractor_number) as vehicle_no,
                        d.name as driver_name
                 FROM trips t
                 LEFT JOIN vehicles v ON v.id = t.vehicle_id
                 LEFT JOIN drivers d ON d.id = t.driver_id
                 WHERE t.id IN ($placeholders)
                 ORDER BY t.trip_date, t.id",
                $tripIds
            );
            $invoice['_delivery_trips'] = $trips;
        }

        return $invoice;
    }

    public static function enrichChallan(array $challan): array
    {
        if (!empty($challan['customer_id']) && empty($challan['customer_code'])) {
            $row = Database::fetchOne(
                'SELECT customer_code, mobile, address, city, state, pincode, gst_number
                 FROM customers WHERE id = ? AND deleted_at IS NULL',
                [(int) $challan['customer_id']]
            );
            if ($row) {
                $challan = array_merge($row, $challan);
            }
        }

        if (!empty($challan['trip_id']) || !empty($challan['trip_no'])) {
            $tripId = (int) ($challan['trip_id'] ?? 0);
            if ($tripId <= 0 && !empty($challan['trip_no'])) {
                $tripId = (int) Database::fetchColumn(
                    'SELECT id FROM trips WHERE trip_no = ? LIMIT 1',
                    [$challan['trip_no']]
                );
            }
            if ($tripId > 0) {
                $trip = Database::fetchOne(
                    'SELECT t.order_id, t.destination, o.order_no, o.delivery_type
                     FROM trips t
                     LEFT JOIN orders o ON o.id = t.order_id
                     WHERE t.id = ?',
                    [$tripId]
                );
                if ($trip) {
                    $challan['order_no'] = $trip['order_no'] ?? '';
                    $challan['delivery_type'] = $trip['delivery_type'] ?? 'company_delivery';
                    if (empty($challan['destination'])) {
                        $challan['destination'] = $trip['destination'] ?? '';
                    }
                }
            }
        }

        $challan['vehicle_no'] = $challan['vehicle_no']
            ?? $challan['trip_vehicle_no']
            ?? $challan['tractor_number']
            ?? '';
        $challan['driver_name'] = $challan['driver_name'] ?? $challan['trip_driver_name'] ?? '';

        return $challan;
    }

    public static function enrichPayment(array $payment): array
    {
        if (!empty($payment['customer_id']) && empty($payment['customer_code'])) {
            $row = Database::fetchOne(
                'SELECT customer_code, mobile, address, city, state, pincode, gst_number
                 FROM customers WHERE id = ? AND deleted_at IS NULL',
                [(int) $payment['customer_id']]
            );
            if ($row) {
                $payment = array_merge($row, $payment);
            }
        }

        if (!empty($payment['created_by']) && empty($payment['collected_by_name'])) {
            $user = Database::fetchOne('SELECT name FROM users WHERE id = ?', [(int) $payment['created_by']]);
            $payment['collected_by_name'] = $user['name'] ?? '';
        }

        $payment['reference_display'] = trim((string) (
            $payment['reference_no']
            ?? $payment['transaction_reference']
            ?? $payment['bank_reference']
            ?? $payment['gateway_reference']
            ?? ''
        ));

        return $payment;
    }

    public static function labourPaymentForPrint(int $id): ?array
    {
        $payment = Database::fetchOne(
            'SELECT lp.*, l.name as labour_name, l.mobile as labour_mobile, l.address as labour_address,
                    u.name as paid_by_name
             FROM labour_payments lp
             JOIN labours l ON l.id = lp.labour_id
             LEFT JOIN users u ON u.id = lp.created_by
             WHERE lp.id = ? AND lp.deleted_at IS NULL AND lp.is_paid = 1',
            [$id]
        );

        return $payment ? self::enrichLabourPayment($payment) : null;
    }

    public static function enrichLabourPayment(array $payment): array
    {
        $labourId = (int) ($payment['labour_id'] ?? 0);
        $weekStart = (string) ($payment['week_start'] ?? '');
        $weekEnd = (string) ($payment['week_end'] ?? '');

        if ($labourId > 0 && $weekStart !== '' && $weekEnd !== '') {
            $payment['trips'] = Database::fetchAll(
                'SELECT t.id as trip_id, t.trip_no, t.trip_date, t.destination, tl.amount, c.name as customer_name
                 FROM trip_labours tl
                 JOIN trips t ON t.id = tl.trip_id
                 JOIN customers c ON c.id = t.customer_id
                 WHERE tl.labour_id = ? AND t.trip_date BETWEEN ? AND ? AND t.deleted_at IS NULL AND t.status != ?
                 ORDER BY t.trip_date, t.id',
                [$labourId, $weekStart, $weekEnd, 'cancelled']
            );
        } else {
            $payment['trips'] = [];
        }

        if (!empty($payment['created_by']) && empty($payment['paid_by_name'])) {
            $user = Database::fetchOne('SELECT name FROM users WHERE id = ?', [(int) $payment['created_by']]);
            $payment['paid_by_name'] = $user['name'] ?? '';
        }

        return $payment;
    }

    /** Toolbar HTML for labour payment receipt screen (hidden when printing). */
    public static function labourReceiptToolbar(array $payment): string
    {
        $id = (int) ($payment['id'] ?? 0);
        $labourId = (int) ($payment['labour_id'] ?? 0);
        $trips = $payment['trips'] ?? [];
        $buttons = [];

        $buttons[] = '<a href="' . e(base_url('labours/' . $labourId)) . '" class="btn btn-outline">Back to Labour</a>';

        if (count($trips) === 1 && !empty($trips[0]['trip_id'])) {
            $buttons[] = '<a href="' . e(base_url('trips/' . $trips[0]['trip_id'])) . '" class="btn btn-outline">Back to Trip</a>';
        } elseif (count($trips) > 1) {
            $buttons[] = '<a href="' . e(base_url('trips')) . '" class="btn btn-outline">View Trips</a>';
        }

        $buttons[] = '<a href="' . e(base_url('labours/payment/' . $id . '/receipt')) . '" class="btn btn-outline">Reprint</a>';
        $buttons[] = '<a href="' . e(base_url('labours/payment/' . $id . '/pdf')) . '" class="btn btn-outline" target="_blank">Download PDF</a>';
        $buttons[] = '<button type="button" class="btn" onclick="window.print()">Print</button>';

        return implode("\n        ", $buttons);
    }

    public static function driverPaymentForPrint(int $id): ?array
    {
        $payment = Database::fetchOne(
            'SELECT dp.*, d.name as driver_name, d.mobile as driver_mobile, d.address as driver_address,
                    d.licence_number, u.name as paid_by_name
             FROM driver_payments dp
             JOIN drivers d ON d.id = dp.driver_id
             LEFT JOIN users u ON u.id = dp.created_by
             WHERE dp.id = ? AND dp.deleted_at IS NULL',
            [$id]
        );

        return $payment ? self::enrichDriverPayment($payment) : null;
    }

    /** Display-only enrichment for driver payment receipt — uses saved payment values only. */
    public static function enrichDriverPayment(array $payment): array
    {
        if (!empty($payment['created_by']) && empty($payment['paid_by_name'])) {
            $user = Database::fetchOne('SELECT name FROM users WHERE id = ?', [(int) $payment['created_by']]);
            $payment['paid_by_name'] = $user['name'] ?? '';
        }

        $payment['reference_display'] = trim((string) ($payment['reference_no'] ?? ''));
        $payment['net_paid'] = round((float) ($payment['amount'] ?? 0), 2);

        $paymentId = (int) ($payment['id'] ?? 0);
        if ($paymentId > 0) {
            $ledger = Database::fetchOne(
                'SELECT reference_no, description FROM driver_ledger
                 WHERE reference_type = ? AND reference_id = ? LIMIT 1',
                ['payment', $paymentId]
            );
            if ($ledger) {
                $payment['ledger_reference'] = $ledger['reference_no'] ?? $payment['payment_no'];
                $payment['ledger_description'] = $ledger['description'] ?? '';
            }
        }

        return $payment;
    }

    /** Toolbar HTML for driver payment receipt (hidden when printing). */
    public static function driverReceiptToolbar(array $payment): string
    {
        $id = (int) ($payment['id'] ?? 0);
        $driverId = (int) ($payment['driver_id'] ?? 0);
        $buttons = [];

        $buttons[] = '<a href="' . e(base_url('drivers/' . $driverId)) . '" class="btn btn-outline">← Back to Driver</a>';
        $buttons[] = '<a href="' . e(base_url('drivers/' . $driverId . '/ledger')) . '" class="btn btn-outline">Driver Ledger</a>';
        $buttons[] = '<a href="' . e(base_url('drivers/payment/' . $id . '/receipt')) . '" class="btn btn-outline">Reprint</a>';
        $buttons[] = '<a href="' . e(base_url('drivers/payment/' . $id . '/pdf')) . '" class="btn btn-outline" target="_blank">Download PDF</a>';
        $buttons[] = '<button type="button" class="btn" onclick="window.print()">Print</button>';

        return implode("\n        ", $buttons);
    }

    public static function paymentForPrint(int $id): ?array
    {
        $payment = Database::fetchOne(
            'SELECT cp.*, c.name as customer_name, c.mobile as customer_mobile, c.address as customer_address,
                    c.city as customer_city, c.state as customer_state, c.pincode as customer_pincode,
                    c.gst_number as customer_gst, c.customer_code,
                    o.order_no, i.invoice_no, i.id as linked_invoice_id,
                    u.name as collected_by_name
             FROM customer_payments cp
             JOIN customers c ON c.id = cp.customer_id
             LEFT JOIN orders o ON o.id = cp.order_id
             LEFT JOIN invoices i ON i.id = cp.invoice_id
             LEFT JOIN users u ON u.id = cp.created_by
             WHERE cp.id = ? AND cp.deleted_at IS NULL',
            [$id]
        );

        return $payment ? self::enrichPayment($payment) : null;
    }

    public static function deliveryTypeLabel(?string $type): string
    {
        return $type === 'customer_pickup' ? 'Customer Pickup' : 'Company Delivery';
    }

    public static function formatAddress(array $entity, string $prefix = 'customer'): string
    {
        $parts = array_filter([
            trim((string) ($entity[$prefix . '_address'] ?? $entity['address'] ?? '')),
            trim((string) ($entity[$prefix . '_city'] ?? $entity['city'] ?? '')),
            trim((string) ($entity[$prefix . '_state'] ?? $entity['state'] ?? '')),
            trim((string) ($entity[$prefix . '_pincode'] ?? $entity['pincode'] ?? '')),
        ]);

        return implode(', ', $parts);
    }

    public static function printVersionLabel(): string
    {
        $v = defined('APP_VERSION') ? (string) APP_VERSION : '1.1';
        if (preg_match('/^(\d+\.\d+)/', $v, $m)) {
            return 'v' . $m[1];
        }

        return 'v' . $v;
    }

    private static function invoiceGstRateLabel(array $invoice): string
    {
        if (($invoice['invoice_type'] ?? '') !== 'tax') {
            return '0%';
        }
        if ((float) ($invoice['igst_amount'] ?? 0) > 0.001) {
            return rtrim(rtrim(number_format((float) setting('igst_rate', 18), 2, '.', ''), '0'), '.') . '%';
        }

        $cgst = (float) setting('cgst_rate', 9);
        $sgst = (float) setting('sgst_rate', 9);

        return rtrim(rtrim(number_format($cgst + $sgst, 2, '.', ''), '0'), '.') . '%';
    }

    private static function dueDate(string $invoiceDate, int $dueDays): string
    {
        if ($dueDays <= 0) {
            return $invoiceDate;
        }

        $ts = strtotime($invoiceDate . ' +' . $dueDays . ' days');

        return $ts ? date('Y-m-d', $ts) : $invoiceDate;
    }
}
