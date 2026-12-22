<?php /** @var array $summary @var array $entries @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="alert alert-light border mb-3 small">
    <i class="fas fa-info-circle"></i> Invoice revenue, payments, and trip value are independent metrics and are never summed together.
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon orange"><i class="fas fa-file-invoice-dollar"></i></div><div class="stat-info"><h3><?= format_money($summary['invoice_revenue'] ?? 0) ?></h3><p>Invoice Revenue</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($summary['advance_received'] ?? 0) ?></h3><p>Advance Received</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-money-bill-wave"></i></div><div class="stat-info"><h3><?= format_money($summary['invoice_payments'] ?? 0) ?></h3><p>Invoice Payments</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($summary['outstanding'] ?? 0) ?></h3><p>Outstanding</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-truck"></i></div><div class="stat-info"><h3><?= format_money($summary['operational_trip_value'] ?? 0) ?></h3><p>Trip Value</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-chart-line"></i></div><div class="stat-info"><h3><?= format_money($summary['gross_profit'] ?? 0) ?></h3><p>Gross Profit</p></div></div></div>
    <div class="col-md-4 col-lg"><div class="stat-card"><div class="stat-icon teal"><i class="fas fa-coins"></i></div><div class="stat-info"><h3><?= format_money($summary['net_profit'] ?? 0) ?></h3><p>Net Profit</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Income Breakdown</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Source</th><th>Reference</th><th>Customer</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['transaction_date']) ?></td>
                    <td><?= e(AccountingService::sourceLabel($e['source'] ?? '')) ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td><?= e($e['customer_name'] ?? '-') ?></td>
                    <td class="text-end"><?= format_money($e['amount']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
