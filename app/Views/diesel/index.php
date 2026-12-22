<div class="action-bar">
    <div class="filters">
        <form method="GET" action="<?= base_url('diesel') ?>" class="d-flex gap-2 align-items-end">
            <?= report_route_hidden_input('diesel') ?>
            <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
            <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        </form>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= base_url('diesel/report') ?>" class="btn btn-outline-info btn-sm"><i class="fas fa-chart-bar"></i> Report</a>
        <a href="<?= base_url('diesel/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> Add Purchase</a>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-gas-pump"></i></div><div class="stat-info"><h3><?= format_money($totalAmount ?? 0) ?></h3><p>Total Purchases</p></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-info"><h3><?= e($totalLitres ?? '0') ?> L</h3><p>Total Litres</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-gas-pump"></i> Diesel Purchases</h5></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead><tr><th>Date</th><th>Pump/Supplier</th><th>Litres</th><th>Rate</th><th class="text-end">Amount</th><th>Vehicle</th></tr></thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-5">No diesel purchases.</td></tr>
                <?php else: foreach ($purchases as $p): ?>
                <tr>
                    <td><?= format_date($p['purchase_date']) ?></td>
                    <td><?= e($p['pump_name'] ?? $p['supplier_name'] ?? '-') ?></td>
                    <td><?= e($p['litres']) ?> L</td>
                    <td><?= format_money($p['rate']) ?></td>
                    <td class="text-end"><?= format_money($p['amount']) ?></td>
                    <td><?= e($p['vehicle_number'] ?? '-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && (int) $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'diesel') ?>
<?php endif; ?>

