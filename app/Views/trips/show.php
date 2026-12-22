<?php
$ctx = $context ?? [];
$timeline = $ctx['timeline'] ?? [];
$hasChallan = !empty($ctx['challan']);
$actions = '';
if (($trip['status'] ?? '') === 'pending') {
    $actions .= '
    <form method="POST" action="' . url('trips/' . $trip['id'] . '/complete') . '" class="d-inline" onsubmit="return confirm(\'Mark this trip as completed?\')">
        ' . CSRF::field() . '
        <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-check"></i> Complete</button>
    </form>';
}
if (TripAccessService::canManageLabourPayment($trip)) {
    $labourLabel = TripAccessService::labourPaymentButtonLabel($trip);
    $actions .= ' <a href="' . base_url('trips/' . $trip['id'] . '/labour-payment') . '" class="btn btn-warning btn-sm"><i class="fas fa-hard-hat"></i> ' . e($labourLabel) . '</a>';
}
if (!$hasChallan) {
    $actions .= ' <a href="' . base_url('challans/preview/' . $trip['id']) . '" class="btn btn-primary btn-sm"><i class="fas fa-file-alt"></i> Generate Delivery Challan</a>';
} else {
    $actions .= ' <a href="' . base_url('challans/' . $ctx['challan']['id']) . '" class="btn btn-outline-primary btn-sm"><i class="fas fa-eye"></i> View Challan</a>';
    $actions .= ' <a href="' . base_url('challans/' . $ctx['challan']['id'] . '/print') . '" class="btn btn-outline-secondary btn-sm" target="_blank"><i class="fas fa-print"></i> Print Challan</a>';
}
if (TripAccessService::canEditFullTrip($trip)) {
    $actions = '<a href="' . base_url('trips/' . $trip['id'] . '/edit') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-edit"></i> Edit</a> ' . $actions;
}
?>

<?= ui('page_header', [
    'title' => 'Trip ' . ($trip['trip_no']),
    'breadcrumb' => '<a href="' . base_url('trips') . '">Trips</a> / ' . e($trip['trip_no']),
    'subtitle' => format_date($trip['trip_date']) . ' · ' . e($trip['customer_name']),
    'actions' => '<a href="' . base_url('trips') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a> ' . $actions,
]) ?>

<?= ui('hero_card', [
    'status' => status_badge($trip['status'] ?? 'completed'),
    'items' => [
        'Trip No' => e($trip['trip_no']),
        'Vehicle' => !empty($trip['fleet_id'])
            ? '<a href="' . base_url('vehicles/' . $trip['fleet_id']) . '">' . e($trip['fleet_number'] ?: $trip['tractor_number']) . '</a>'
            : e($trip['tractor_number'] ?? '—'),
        'Driver' => e($trip['driver_name'] ?? '—'),
        'Material' => e($trip['material_name']),
        'Customer' => '<a href="' . base_url('customers/' . $trip['customer_id']) . '">' . e($trip['customer_name']) . '</a>',
        'Site' => e($trip['destination'] ?? '—'),
        'Quantity' => e($trip['quantity']) . ' ' . e($trip['unit']),
        'Revenue' => format_money($trip['amount']),
    ],
]) ?>

<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Trip Revenue', 'value' => format_money($trip['amount']), 'icon' => 'fa-rupee-sign', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Total Expense', 'value' => format_money($trip['total_expense']), 'icon' => 'fa-minus-circle', 'accent' => 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Net Profit', 'value' => format_money($trip['net_profit']), 'icon' => 'fa-coins', 'accent' => $trip['net_profit'] >= 0 ? 'success' : 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Rate', 'value' => format_money($trip['rate']) . '/' . e($trip['unit']), 'icon' => 'fa-tag', 'accent' => 'primary']) ?>
</div>

<div class="ui-tabs" data-ui-tabs>
    <ul class="ui-tabs__nav">
        <li class="active"><button type="button" data-tab="tab-overview">Overview</button></li>
        <li><button type="button" data-tab="tab-expenses">Expenses</button></li>
        <li><button type="button" data-tab="tab-documents">Challan</button></li>
        <li><button type="button" data-tab="tab-history">History</button></li>
        <li><button type="button" data-tab="tab-profit">Profit Analysis</button></li>
    </ul>

    <div id="tab-overview" class="ui-tabs__panel active">
        <div class="row g-4">
            <div class="col-lg-8">
                <div class="chart-widget mb-4">
                    <div class="chart-widget__header"><h6 class="chart-widget__title">Execution Timeline</h6></div>
                    <?= ui('timeline', ['items' => $timeline]) ?>
                </div>
                <div class="chart-widget">
                    <div class="chart-widget__header"><h6 class="chart-widget__title">Trip Details</h6></div>
                    <div class="detail-grid">
                        <div class="detail-item"><label>Source</label><span><?= e($trip['source'] ?? '—') ?></span></div>
                        <?php if (!empty($trip['order_no'])): ?>
                        <div class="detail-item"><label>Order</label><span><a href="<?= base_url('orders/' . $trip['order_id']) ?>"><?= e($trip['order_no']) ?></a></span></div>
                        <?php endif; ?>
                        <div class="detail-item"><label>Delivery Site</label><span><?= e($trip['destination'] ?? '—') ?></span></div>
                        <?php if (!empty($trip['remarks'])): ?>
                        <div class="detail-item"><label>Remarks</label><span><?= e($trip['remarks']) ?></span></div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="chart-widget">
                    <div class="chart-widget__header"><h6 class="chart-widget__title">Delivery Challan</h6></div>
                    <?php if (!empty($ctx['challan'])): ?>
                    <p class="mb-2"><strong><?= e($ctx['challan']['challan_no']) ?></strong></p>
                    <div class="d-flex gap-2">
                        <a href="<?= base_url('challans/' . $ctx['challan']['id']) ?>" class="btn btn-sm btn-outline-primary">View</a>
                        <a href="<?= base_url('challans/' . $ctx['challan']['id'] . '/print') ?>" class="btn btn-sm btn-outline-secondary" target="_blank">Print</a>
                    </div>
                    <?php else: ?>
                    <p class="text-muted mb-3">Challan not generated yet.</p>
                    <a href="<?= base_url('challans/preview/' . $trip['id']) ?>" class="btn btn-sm btn-primary">Generate Delivery Challan</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div id="tab-expenses" class="ui-tabs__panel">
        <?php if (TripAccessService::canManageLabourPayment($trip)): ?>
        <div class="mb-3">
            <a href="<?= base_url('trips/' . $trip['id'] . '/labour-payment') ?>" class="btn btn-sm btn-warning">
                <i class="fas fa-hard-hat"></i> <?= e(TripAccessService::labourPaymentButtonLabel($trip)) ?>
            </a>
        </div>
        <?php elseif (TripAccessService::isCompleted($trip)): ?>
        <div class="alert alert-light border mb-3"><i class="fas fa-lock"></i> Labour payment is view-only — trip completed.</div>
        <?php endif; ?>
        <?php if (!empty($trip['labours'])): ?>
        <div class="data-table-wrap mb-4">
            <div class="data-table-toolbar"><h6 class="mb-0"><i class="fas fa-hard-hat me-2"></i>Labour Assignment</h6></div>
            <table class="data-table">
                <thead><tr><th>Labour</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($trip['labours'] as $l): ?>
                    <tr><td><a href="<?= base_url('labours/' . $l['labour_id']) ?>"><?= e($l['labour_name']) ?></a></td><td class="text-end"><?= format_money($l['amount']) ?></td></tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
        <?php if (!empty($ctx['diesel_purchases'])): ?>
        <div class="data-table-wrap">
            <div class="data-table-toolbar"><h6 class="mb-0"><i class="fas fa-gas-pump me-2"></i>Diesel Purchases</h6></div>
            <table class="data-table">
                <thead><tr><th>Date</th><th>Pump</th><th>Litres</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($ctx['diesel_purchases'] as $d): ?>
                    <tr>
                        <td><?= format_date($d['purchase_date']) ?></td>
                        <td><?= e($d['pump_name'] ?: '—') ?></td>
                        <td><?= e($d['litres']) ?> L</td>
                        <td class="text-end"><?= format_money($d['amount']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php else: ?>
        <?= ui('empty_state', ['title' => 'No linked diesel', 'message' => 'Diesel purchases linked to this trip will appear here.', 'icon' => 'fa-gas-pump']) ?>
        <?php endif; ?>
    </div>

    <div id="tab-documents" class="ui-tabs__panel">
        <div class="chart-widget">
            <h6 class="fw-semibold mb-3">Delivery Challan</h6>
            <?php if (!empty($ctx['challan'])): ?>
            <p class="mb-2"><strong><?= e($ctx['challan']['challan_no']) ?></strong> · <?= format_date($ctx['challan']['challan_date']) ?></p>
            <div class="d-flex gap-2">
                <a href="<?= base_url('challans/' . $ctx['challan']['id']) ?>" class="btn btn-sm btn-outline-primary">View Challan</a>
                <a href="<?= base_url('challans/' . $ctx['challan']['id'] . '/print') ?>" class="btn btn-sm btn-outline-secondary" target="_blank">Print</a>
            </div>
            <?php else: ?>
            <p class="text-muted mb-3">Generate delivery challan from trip data — no manual entry required.</p>
            <a href="<?= base_url('challans/preview/' . $trip['id']) ?>" class="btn btn-sm btn-primary"><i class="fas fa-file-alt"></i> Generate Delivery Challan</a>
            <?php endif; ?>
        </div>
    </div>

    <div id="tab-history" class="ui-tabs__panel">
        <?= ui('timeline', ['items' => $timeline]) ?>
    </div>

    <div id="tab-profit" class="ui-tabs__panel">
        <div class="chart-widget">
            <table class="table table-sm mb-0">
                <tr><td>Trip Amount</td><td class="text-end fw-bold"><?= format_money($trip['amount']) ?></td></tr>
                <tr class="text-muted"><td colspan="2"><strong>Expenses</strong></td></tr>
                <tr><td>Diesel (<?= e($trip['diesel_litres']) ?> L)</td><td class="text-end text-danger">-<?= format_money($trip['diesel_amount']) ?></td></tr>
                <tr><td>Royalty</td><td class="text-end text-danger">-<?= format_money($trip['royalty']) ?></td></tr>
                <tr><td>Loading</td><td class="text-end text-danger">-<?= format_money($trip['loading_charge']) ?></td></tr>
                <tr><td>Unloading</td><td class="text-end text-danger">-<?= format_money($trip['unloading_charge']) ?></td></tr>
                <tr><td>Other</td><td class="text-end text-danger">-<?= format_money($trip['other_expense']) ?></td></tr>
                <tr><td>Labour</td><td class="text-end text-danger">-<?= format_money($trip['labour_cost']) ?></td></tr>
                <tr><td>Driver</td><td class="text-end text-danger">-<?= format_money($trip['driver_payment']) ?></td></tr>
                <tr class="table-light"><td><strong>Total Expense</strong></td><td class="text-end text-danger fw-bold">-<?= format_money($trip['total_expense']) ?></td></tr>
                <tr><td><strong>Net Profit</strong></td><td class="text-end fw-bold fs-5 <?= $trip['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= format_money($trip['net_profit']) ?></td></tr>
            </table>
        </div>
    </div>
</div>

<?php if (can('trips.delete')): ?>
<div class="mt-4">
    <form method="POST" action="<?= url('trips/' . $trip['id'] . '/delete') ?>" onsubmit="return confirm('Cancel this trip? All ledger entries will be reversed.')">
        <?= CSRF::field() ?>
        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-ban"></i> Cancel Trip</button>
    </form>
</div>
<?php endif; ?>
