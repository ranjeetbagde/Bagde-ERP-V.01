<?php /** @var string $date @var array $summary @var array $entries @var array $trips @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['invoice_revenue'] ?? 0) ?></h3><p>Invoice Revenue</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['payments_received'] ?? 0) ?></h3><p>Payments</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['operational_trip_value'] ?? 0) ?></h3><p>Trip Value</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-info"><h3><?= format_money($summary['net_profit'] ?? 0) ?></h3><p>Profit</p></div></div></div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-calendar-day"></i> Day Book — <?= format_date($date ?? date('Y-m-d')) ?></h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Time</th><th>Type</th><th>Particulars</th><th>Reference</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_datetime($e['created_at'] ?? $e['transaction_date'], 'h:i A') ?></td>
                    <td><?= e(ucfirst($e['type'] ?? $e['reference_type'] ?? '-')) ?></td>
                    <td><?= e($e['particulars'] ?? $e['description'] ?? '-') ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td class="text-end"><?= ($e['debit'] ?? 0) > 0 ? format_money($e['debit']) : '-' ?></td>
                    <td class="text-end"><?= ($e['credit'] ?? 0) > 0 ? format_money($e['credit']) : '-' ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>

<?php if (!empty($trips)): ?>
<div class="card">
    <div class="card-header"><h6 class="mb-0">Operational Trips</h6></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Trip</th><th>Customer</th><th class="text-end">Value</th><th class="text-end">Profit</th></tr></thead>
            <tbody>
                <?php foreach ($trips as $t): ?>
                <tr>
                    <td><?= e($t['trip_no']) ?></td>
                    <td><?= e($t['customer_name']) ?></td>
                    <td class="text-end"><?= format_money($t['amount']) ?></td>
                    <td class="text-end"><?= format_money($t['net_profit']) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
