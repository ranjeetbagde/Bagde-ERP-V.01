<?php /** @var array $entries @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-truck-field"></i> Supplier Ledger</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Supplier</th><th class="text-end">Entries</th><th class="text-end">Total Amount</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="3" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= e($e['supplier_name'] ?? '-') ?></td>
                    <td class="text-end"><?= (int) ($e['entry_count'] ?? 0) ?></td>
                    <td class="text-end"><?= format_money($e['total_amount'] ?? 0) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
