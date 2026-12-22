<?php /** @var array $entries @var float $totalOutstanding @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-hand-holding-dollar"></i></div><div class="stat-info"><h3><?= format_money($totalOutstanding ?? 0) ?></h3><p>Total Outstanding</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-hand-holding-dollar"></i> Outstanding Invoices</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Invoice</th><th>Customer</th><th class="text-end">Total</th><th class="text-end">Advance</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No outstanding invoices in this period</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['invoice_date']) ?></td>
                    <td><a href="<?= base_url('invoices/' . $e['id']) ?>"><?= e($e['invoice_no']) ?></a></td>
                    <td><?= e($e['customer_name'] ?? '-') ?></td>
                    <td class="text-end"><?= format_money($e['total_amount']) ?></td>
                    <td class="text-end"><?= format_money($e['advance_received'] ?? 0) ?></td>
                    <td class="text-end text-danger fw-semibold"><?= format_money($e['balance_amount']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
