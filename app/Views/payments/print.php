<?php
$payment = PrintDocumentHelper::enrichPayment($payment);
$typeLabel = match ($payment['payment_type'] ?? 'general') {
    'advance' => 'Advance Payment',
    'invoice' => 'Invoice Payment',
    default   => 'Payment',
};
$customerAddr = PrintDocumentHelper::formatAddress($payment, 'customer');
?>
<?= partial('partials/print/document-open', ['docTitle' => 'Payment Receipt']); ?>

<div class="erp-doc__grid-2">
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Received From</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer</div>
                    <div class="erp-doc__kv-value"><strong><?= e($payment['customer_name'] ?? '') ?></strong></div>
                </div>
                <?php if (!empty($payment['customer_code'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer Code</div>
                    <div class="erp-doc__kv-value"><?= e($payment['customer_code']) ?></div>
                </div>
                <?php endif; ?>
                <?php if ($customerAddr !== ''): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Address</div>
                    <div class="erp-doc__kv-value"><?= e($customerAddr) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($payment['customer_mobile'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Mobile</div>
                    <div class="erp-doc__kv-value"><?= e($payment['customer_mobile']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">GSTIN</div>
                    <div class="erp-doc__kv-value"><?= e($payment['customer_gst'] ?? '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Receipt Details</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Receipt No</div>
                    <div class="erp-doc__kv-value"><strong><?= e($payment['payment_no']) ?></strong></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Receipt Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($payment['payment_date']) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Payment Type</div>
                    <div class="erp-doc__kv-value"><?= e($typeLabel) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Payment Mode</div>
                    <div class="erp-doc__kv-value"><?= e(ucfirst($payment['payment_mode'] ?? 'cash')) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Reference No</div>
                    <div class="erp-doc__kv-value"><?= e($payment['reference_display'] ?: '—') ?></div>
                </div>
                <?php if (!empty($payment['invoice_no'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Invoice No</div>
                    <div class="erp-doc__kv-value"><?= e($payment['invoice_no']) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($payment['order_no'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Order No</div>
                    <div class="erp-doc__kv-value"><?= e($payment['order_no']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Collected By</div>
                    <div class="erp-doc__kv-value"><?= e($payment['collected_by_name'] ?? '—') ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="erp-doc__amount-box">
    <div class="label">Amount Received</div>
    <div class="value"><?= format_money($payment['amount']) ?></div>
</div>

<table class="erp-doc__items">
    <thead>
        <tr>
            <th>Particulars</th>
            <th class="num" style="width:30%">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><?= e($typeLabel) ?><?= !empty($payment['invoice_no']) ? ' against Invoice ' . e($payment['invoice_no']) : '' ?><?= !empty($payment['order_no']) && empty($payment['invoice_no']) ? ' against Order ' . e($payment['order_no']) : '' ?></td>
            <td class="num"><?= format_money($payment['amount']) ?></td>
        </tr>
        <?php if (!empty($payment['bank_name'])): ?>
        <tr>
            <td>Bank: <?= e($payment['bank_name']) ?><?= !empty($payment['cheque_no']) ? ' · Cheque ' . e($payment['cheque_no']) : '' ?></td>
            <td class="num">—</td>
        </tr>
        <?php endif; ?>
        <?php if (!empty($payment['remarks'])): ?>
        <tr>
            <td>Remarks: <?= e($payment['remarks']) ?></td>
            <td class="num">—</td>
        </tr>
        <?php endif; ?>
    </tbody>
</table>

<?= partial('partials/print/signatures', [
    'leftLabel' => 'Customer Signature',
    'centerLabel' => 'Received By',
    'centerSub' => $payment['collected_by_name'] ?? '',
    'rightLabel' => 'Authorized Signatory',
]); ?>
<?= partial('partials/print/document-close'); ?>
