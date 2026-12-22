<?php /** @var array $entries @var float $total @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($total ?? 0) ?></h3><p>Advance Received</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Advance Payments (Order-linked)</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Payment No</th><th>Customer</th><th>Order</th><th>Mode</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No advance payments in this period</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['payment_date']) ?></td>
                    <td><a href="<?= base_url('payments/' . $e['id']) ?>"><?= e($e['payment_no']) ?></a></td>
                    <td><?= e($e['customer_name'] ?? '-') ?></td>
                    <td><?= e($e['order_no'] ?? '-') ?></td>
                    <td><?= e(ucfirst($e['payment_mode'] ?? '')) ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td class="text-end"><?= format_money($e['amount']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
