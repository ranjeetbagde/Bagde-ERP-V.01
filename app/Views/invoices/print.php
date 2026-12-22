<?php
$invoice = PrintDocumentHelper::enrichInvoice($invoice);
$isPickup = ($invoice['delivery_type'] ?? '') === 'customer_pickup';
$billingAddr = PrintDocumentHelper::formatAddress($invoice, 'customer');
$deliveryAddr = $billingAddr;
?>
<?= partial('partials/print/document-open', ['docTitle' => PrintDocumentHelper::invoiceTitle($invoice)]); ?>

<div class="erp-doc__grid-2">
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Bill To</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer</div>
                    <div class="erp-doc__kv-value"><strong><?= e($invoice['customer_name'] ?? '') ?></strong></div>
                </div>
                <?php if (!empty($invoice['customer_code'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer Code</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['customer_code']) ?></div>
                </div>
                <?php endif; ?>
                <?php if ($billingAddr !== ''): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Billing Address</div>
                    <div class="erp-doc__kv-value"><?= e($billingAddr) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($invoice['customer_mobile'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Mobile</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['customer_mobile']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">GSTIN</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['customer_gst'] ?? '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">State</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['customer_state'] ?? '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Place of Supply</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['_place_of_supply'] ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Document Details</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Invoice No</div>
                    <div class="erp-doc__kv-value"><strong><?= e($invoice['invoice_no']) ?></strong></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Invoice Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($invoice['invoice_date']) ?></div>
                </div>
                <?php if (!empty($invoice['order_no'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Order No</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['order_no']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Delivery Type</div>
                    <div class="erp-doc__kv-value"><?= e(PrintDocumentHelper::deliveryTypeLabel($invoice['delivery_type'] ?? null)) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Payment Terms</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['_payment_terms']) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Due Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($invoice['_due_date']) ?></div>
                </div>
                <?php if (($invoice['_trip_count'] ?? 0) > 0): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Trip Count</div>
                    <div class="erp-doc__kv-value"><?= (int) $invoice['_trip_count'] ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<table class="erp-doc__items">
    <thead>
        <tr>
            <th class="center" style="width:4%">Sr.</th>
            <th style="width:24%">Description</th>
            <th style="width:14%">Material</th>
            <th class="num" style="width:8%">Qty</th>
            <th class="center" style="width:7%">Unit</th>
            <th class="num" style="width:10%">Rate</th>
            <th class="center" style="width:7%">GST %</th>
            <th class="num" style="width:10%">GST Amt</th>
            <th class="num" style="width:12%">Total</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($invoice['_line_rows'] ?? [] as $row): ?>
        <tr>
            <td class="center"><?= (int) $row['sr'] ?></td>
            <td><?= e($row['description']) ?></td>
            <td><?= e($row['material_name'] ?? '—') ?></td>
            <td class="num"><?= e($row['quantity']) ?></td>
            <td class="center"><?= e($row['unit'] ?? '') ?></td>
            <td class="num"><?= format_money($row['rate']) ?></td>
            <td class="center"><?= e($row['gst_rate']) ?></td>
            <td class="num"><?= is_numeric($row['gst_amount']) && (float) $row['gst_amount'] > 0 ? format_money($row['gst_amount']) : '—' ?></td>
            <td class="num"><?= format_money($row['line_total']) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<div class="erp-doc__bottom">
    <div class="erp-doc__bottom-left">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Delivery Information</div>
            <?php if ($isPickup): ?>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Pickup Date</div>
                    <div class="erp-doc__kv-value"><?= !empty($invoice['pickup_date']) ? format_date($invoice['pickup_date']) : '—' ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Pickup Time</div>
                    <div class="erp-doc__kv-value"><?= !empty($invoice['pickup_time']) ? e(substr((string) $invoice['pickup_time'], 0, 5)) : '—' ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Received By</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['received_by'] ?? '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Vehicle No</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['pickup_vehicle_no'] ?? '—') ?></div>
                </div>
                <?php if (!empty($invoice['pickup_remarks'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Remarks</div>
                    <div class="erp-doc__kv-value"><?= e($invoice['pickup_remarks']) ?></div>
                </div>
                <?php endif; ?>
            </div>
            <?php elseif (!empty($invoice['_delivery_trips'])): ?>
            <table class="erp-doc__items" style="margin:0">
                <thead>
                    <tr>
                        <th>Trip No</th>
                        <th>Delivery Date</th>
                        <th>Vehicle</th>
                        <th>Driver</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($invoice['_delivery_trips'] as $trip): ?>
                    <tr>
                        <td><?= e($trip['trip_no']) ?></td>
                        <td><?= format_date($trip['trip_date']) ?></td>
                        <td><?= e($trip['vehicle_no'] ?: '—') ?></td>
                        <td><?= e($trip['driver_name'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p style="margin:0;font-size:9.5pt;color:#555;">Company delivery — refer trip / challan records for dispatch details.</p>
            <?php endif; ?>
        </div>
        <?php if (!empty($invoice['remarks'])): ?>
        <p style="margin:8px 0 0;font-size:9pt;"><strong>Remarks:</strong> <?= e($invoice['remarks']) ?></p>
        <?php endif; ?>
    </div>
    <div class="erp-doc__bottom-right">
        <table class="erp-doc__summary">
            <tr><td class="label">Subtotal</td><td class="value"><?= format_money($invoice['subtotal'] ?? 0) ?></td></tr>
            <?php if ((float) ($invoice['discount'] ?? 0) > 0.001): ?>
            <tr><td class="label">Discount</td><td class="value"><?= format_money($invoice['discount']) ?></td></tr>
            <?php endif; ?>
            <tr><td class="label">Taxable Value</td><td class="value"><?= format_money($invoice['_taxable_value']) ?></td></tr>
            <?php if ((float) ($invoice['cgst_amount'] ?? 0) > 0): ?>
            <tr><td class="label">CGST</td><td class="value"><?= format_money($invoice['cgst_amount']) ?></td></tr>
            <?php endif; ?>
            <?php if ((float) ($invoice['sgst_amount'] ?? 0) > 0): ?>
            <tr><td class="label">SGST</td><td class="value"><?= format_money($invoice['sgst_amount']) ?></td></tr>
            <?php endif; ?>
            <?php if ((float) ($invoice['igst_amount'] ?? 0) > 0): ?>
            <tr><td class="label">IGST</td><td class="value"><?= format_money($invoice['igst_amount']) ?></td></tr>
            <?php endif; ?>
            <tr class="grand"><td class="label"><strong>Net Payable</strong></td><td class="value"><strong><?= format_money($invoice['total_amount']) ?></strong></td></tr>
            <?php if ((float) ($invoice['advance_received'] ?? 0) > 0): ?>
            <tr><td class="label">Advance Adjusted</td><td class="value"><?= format_money($invoice['advance_received']) ?></td></tr>
            <?php endif; ?>
            <?php if ((float) ($invoice['amount_received'] ?? 0) > 0): ?>
            <tr><td class="label">Payments Received</td><td class="value"><?= format_money($invoice['amount_received']) ?></td></tr>
            <?php endif; ?>
            <tr><td class="label">Outstanding</td><td class="value"><?= format_money($invoice['balance_amount'] ?? 0) ?></td></tr>
        </table>
    </div>
</div>

<?= partial('partials/print/bank-details', ['bank' => PrintDocumentHelper::bankDetails()]); ?>
<?= partial('partials/print/signatures', [
    'leftLabel' => 'Customer Signature',
    'centerLabel' => 'Prepared By',
    'rightLabel' => 'Authorized Signatory',
]); ?>
<?= partial('partials/print/document-close'); ?>
