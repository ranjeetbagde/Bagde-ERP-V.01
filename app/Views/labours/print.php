<?php
$payment = PrintDocumentHelper::enrichLabourPayment($payment);
$trips = $payment['trips'] ?? [];
?>
<?= partial('partials/print/document-open', ['docTitle' => 'Labour Payment Receipt']); ?>

<div class="erp-doc__grid-2">
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Labour Details</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Name</div>
                    <div class="erp-doc__kv-value"><strong><?= e($payment['labour_name'] ?? '') ?></strong></div>
                </div>
                <?php if (!empty($payment['labour_mobile'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Mobile</div>
                    <div class="erp-doc__kv-value"><?= e($payment['labour_mobile']) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($payment['labour_address'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Address</div>
                    <div class="erp-doc__kv-value"><?= e($payment['labour_address']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Payment Period</div>
                    <div class="erp-doc__kv-value"><?= format_date($payment['week_start']) ?> — <?= format_date($payment['week_end']) ?></div>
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
                    <div class="erp-doc__kv-label">Payment Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($payment['payment_date']) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Payment Mode</div>
                    <div class="erp-doc__kv-value"><?= e(ucfirst($payment['payment_mode'] ?? 'cash')) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Paid By</div>
                    <div class="erp-doc__kv-value"><?= e($payment['paid_by_name'] ?? '—') ?></div>
                </div>
                <?php if (!empty($payment['remarks'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Remarks</div>
                    <div class="erp-doc__kv-value"><?= e($payment['remarks']) ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="erp-doc__amount-box">
    <div class="label">Net Amount Paid</div>
    <div class="value"><?= format_money($payment['net_payable']) ?></div>
</div>

<?php if (!empty($trips)): ?>
<div class="erp-doc__section-title">Trip Details</div>
<table class="erp-doc__items">
    <thead>
        <tr>
            <th>Trip No</th>
            <th>Date</th>
            <th>Customer</th>
            <th>Site</th>
            <th class="num">Earnings</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($trips as $t): ?>
        <tr>
            <td><?= e($t['trip_no']) ?></td>
            <td><?= format_date($t['trip_date']) ?></td>
            <td><?= e($t['customer_name'] ?? '—') ?></td>
            <td><?= e($t['destination'] ?? '—') ?></td>
            <td class="num"><?= format_money($t['amount']) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
</table>
<?php endif; ?>

<table class="erp-doc__items">
    <thead>
        <tr>
            <th>Particulars</th>
            <th class="num" style="width:30%">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>Trip Earnings (<?= format_date($payment['week_start']) ?> — <?= format_date($payment['week_end']) ?>)</td>
            <td class="num"><?= format_money($payment['trip_earnings']) ?></td>
        </tr>
        <?php if ((float) ($payment['advance_deducted'] ?? 0) > 0): ?>
        <tr>
            <td>Advance Deducted</td>
            <td class="num text-danger">-<?= format_money($payment['advance_deducted']) ?></td>
        </tr>
        <?php endif; ?>
        <?php if ((float) ($payment['other_deduction'] ?? 0) > 0): ?>
        <tr>
            <td>Other Deduction</td>
            <td class="num text-danger">-<?= format_money($payment['other_deduction']) ?></td>
        </tr>
        <?php endif; ?>
        <tr class="erp-doc__total-row">
            <td><strong>Net Paid</strong></td>
            <td class="num"><strong><?= format_money($payment['net_payable']) ?></strong></td>
        </tr>
    </tbody>
</table>

<?= partial('partials/print/signatures', [
    'leftLabel'   => 'Labour Signature',
    'centerLabel' => 'Paid By',
    'centerSub'   => $payment['paid_by_name'] ?? '',
    'rightLabel'  => 'Authorized Signatory',
]); ?>
<?= partial('partials/print/document-close'); ?>
