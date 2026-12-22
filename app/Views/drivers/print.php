<?php

$payment = PrintDocumentHelper::enrichDriverPayment($payment);

?>

<?= partial('partials/print/document-open', ['docTitle' => 'Driver Payment Receipt']); ?>



<div class="erp-doc__grid-2">

    <div class="erp-doc__col">

        <div class="erp-doc__box">

            <div class="erp-doc__box-title">Driver Details</div>

            <div class="erp-doc__kv">

                <div class="erp-doc__kv-row">

                    <div class="erp-doc__kv-label">Name</div>

                    <div class="erp-doc__kv-value"><strong><?= e($payment['driver_name'] ?? '') ?></strong></div>

                </div>

                <?php if (!empty($payment['driver_mobile'])): ?>

                <div class="erp-doc__kv-row">

                    <div class="erp-doc__kv-label">Mobile</div>

                    <div class="erp-doc__kv-value"><?= e($payment['driver_mobile']) ?></div>

                </div>

                <?php endif; ?>

                <?php if (!empty($payment['licence_number'])): ?>

                <div class="erp-doc__kv-row">

                    <div class="erp-doc__kv-label">Licence No</div>

                    <div class="erp-doc__kv-value"><?= e($payment['licence_number']) ?></div>

                </div>

                <?php endif; ?>

                <?php if (!empty($payment['driver_address'])): ?>

                <div class="erp-doc__kv-row">

                    <div class="erp-doc__kv-label">Address</div>

                    <div class="erp-doc__kv-value"><?= e($payment['driver_address']) ?></div>

                </div>

                <?php endif; ?>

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

                    <div class="erp-doc__kv-label">Reference</div>

                    <div class="erp-doc__kv-value"><?= e($payment['reference_display'] ?: ($payment['ledger_reference'] ?? '—')) ?></div>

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

    <div class="value"><?= format_money($payment['net_paid']) ?></div>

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

            <td>Driver Payment<?= !empty($payment['ledger_description']) ? ' — ' . e($payment['ledger_description']) : '' ?></td>

            <td class="num"><?= format_money($payment['net_paid']) ?></td>

        </tr>

        <tr class="erp-doc__total-row">

            <td><strong>Net Paid</strong></td>

            <td class="num"><strong><?= format_money($payment['net_paid']) ?></strong></td>

        </tr>

    </tbody>

</table>



<?= partial('partials/print/signatures', [

    'leftLabel'   => 'Driver Signature',

    'centerLabel' => 'Paid By',

    'centerSub'   => $payment['paid_by_name'] ?? '',

    'rightLabel'  => 'Authorized Signatory',

]); ?>

<?= partial('partials/print/document-close'); ?>

