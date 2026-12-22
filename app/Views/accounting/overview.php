<?php /** @var array $summary */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="alert alert-light border mb-3 small">
    <i class="fas fa-info-circle"></i> KPIs below are calculated for the selected period only.
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon orange"><i class="fas fa-file-invoice-dollar"></i></div><div class="stat-info"><h3><?= format_money($summary['invoice_revenue'] ?? 0) ?></h3><p>Invoice Revenue</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($summary['advance_received'] ?? 0) ?></h3><p>Advance Received</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-money-bill-wave"></i></div><div class="stat-info"><h3><?= format_money($summary['invoice_payments'] ?? 0) ?></h3><p>Invoice Payments</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($summary['outstanding'] ?? 0) ?></h3><p>Outstanding</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-users"></i></div><div class="stat-info"><h3><?= format_money($summary['customer_balance'] ?? 0) ?></h3><p>Customer Balance</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-truck"></i></div><div class="stat-info"><h3><?= format_money($summary['operational_trip_value'] ?? 0) ?></h3><p>Trip Value</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-receipt"></i></div><div class="stat-info"><h3><?= format_money($summary['other_expenses'] ?? 0) ?></h3><p>Expenses</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon teal"><i class="fas fa-chart-line"></i></div><div class="stat-info"><h3><?= format_money($summary['net_profit'] ?? 0) ?></h3><p>Profit</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-wallet"></i></div><div class="stat-info"><h3><?= format_money($summary['cash_balance'] ?? 0) ?></h3><p>Cash</p></div></div></div>
    <div class="col-md-4 col-lg-3"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-building-columns"></i></div><div class="stat-info"><h3><?= format_money($summary['bank_balance'] ?? 0) ?></h3><p>Bank</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-gauge-high"></i> Period Summary</h5></div>
    <div class="card-body">
        <div class="row">
            <div class="col-md-6"><strong>Trip Expenses:</strong> <?= format_money($summary['trip_expenses'] ?? 0) ?></div>
            <div class="col-md-6"><strong>Gross Profit:</strong> <?= format_money($summary['gross_profit'] ?? 0) ?></div>
        </div>
    </div>
</div>
