<div class="action-bar">
    <div><a href="<?= base_url('diesel') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <form method="GET" action="<?= base_url('diesel/report') ?>" class="d-flex gap-2 align-items-end">
        <?= report_route_hidden_input('diesel/report') ?>
        <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? date('Y-m-01')) ?>"></div>
        <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? date('Y-m-d')) ?>"></div>
        <button type="submit" class="btn btn-primary btn-sm">Generate</button>
        <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i> Print</button>
    </form>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= e($summary['total_litres'] ?? 0) ?> L</h3><p>Total Litres</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['total_amount'] ?? 0) ?></h3><p>Total Cost</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['avg_rate'] ?? 0) ?></h3><p>Avg Rate/L</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= (int) ($summary['trip_count'] ?? 0) ?></h3><p>Trips Used</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5>Diesel Consumption Report</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Pump</th><th>Litres</th><th>Rate</th><th class="text-end">Amount</th><th>Vehicle</th></tr></thead>
            <tbody>
                <?php if (empty($purchases)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No data for selected period.</td></tr>
                <?php else: foreach ($purchases as $p): ?>
                <tr>
                    <td><?= format_date($p['purchase_date']) ?></td>
                    <td><?= e($p['pump_name'] ?? '-') ?></td>
                    <td><?= e($p['litres']) ?></td>
                    <td><?= format_money($p['rate']) ?></td>
                    <td class="text-end"><?= format_money($p['amount']) ?></td>
                    <td><?= e($p['vehicle_number'] ?? '-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
