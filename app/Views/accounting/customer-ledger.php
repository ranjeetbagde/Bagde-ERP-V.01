<?php /** @var array $entries @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-users"></i> Customer Ledger</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Customer</th><th>Reference</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['transaction_date']) ?></td>
                    <td><?= e($e['customer_name'] ?? '-') ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td><?= e($e['description'] ?? '-') ?></td>
                    <td class="text-end"><?= ($e['debit'] ?? 0) > 0 ? format_money($e['debit']) : '-' ?></td>
                    <td class="text-end"><?= ($e['credit'] ?? 0) > 0 ? format_money($e['credit']) : '-' ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
