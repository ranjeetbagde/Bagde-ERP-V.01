<div class="print-header">
    <img src="<?= brand_logo_url(true) ?>" alt="Logo">
    <h2><?= e(setting('company_name', 'Bagde ERP')) ?></h2>
    <p><?= e(setting('company_address', '')) ?></p>
    <h4 class="mt-3">Account Statement</h4>
</div>

<div class="mb-3">
    <strong><?= e($customer['name']) ?></strong> (<?= e($customer['customer_code']) ?>)<br>
    <?php if ($customer['mobile']): ?>Mobile: <?= e($customer['mobile']) ?><br><?php endif; ?>
    <?php if ($customer['address']): ?><?= e($customer['address']) ?><br><?php endif; ?>
    <strong>Period:</strong> <?= format_date($from) ?> to <?= format_date($to) ?>
</div>

<table class="print-table">
    <thead>
        <tr>
            <th>Date</th>
            <th>Reference</th>
            <th>Description</th>
            <th class="text-right">Debit</th>
            <th class="text-right">Credit</th>
            <th class="text-right">Balance</th>
        </tr>
    </thead>
    <tbody>
        <?php if (empty($ledger)): ?>
            <tr><td colspan="6" class="text-center">No transactions in this period.</td></tr>
        <?php else: ?>
            <?php foreach ($ledger as $row): ?>
            <tr>
                <td><?= format_date($row['transaction_date']) ?></td>
                <td><?= e($row['reference_no'] ?? '-') ?></td>
                <td><?= e($row['description']) ?></td>
                <td class="text-right"><?= $row['debit'] > 0 ? format_money($row['debit']) : '' ?></td>
                <td class="text-right"><?= $row['credit'] > 0 ? format_money($row['credit']) : '' ?></td>
                <td class="text-right"><?= format_money($row['balance']) ?></td>
            </tr>
            <?php endforeach; ?>
        <?php endif; ?>
    </tbody>
    <tfoot>
        <tr>
            <th colspan="5" class="text-right">Closing Balance</th>
            <th class="text-right"><?= format_money($customer['current_balance']) ?></th>
        </tr>
    </tfoot>
</table>

<div class="signature-area">
    <div class="signature-box">Customer Signature</div>
    <div class="signature-box">Authorized Signatory</div>
</div>

<div class="no-print mt-3 text-center">
    <button onclick="window.print()" class="btn btn-primary"><i class="fas fa-print"></i> Print</button>
</div>
