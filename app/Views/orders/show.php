<?php
$p = $progress ?? [];
$b = $billing ?? [];
$fin = $p['financials'] ?? [];
$pct = $p['progress_pct'] ?? 0;
$timeline = $timeline ?? [];
$isPickup = DeliveryWorkflowService::isPickup($order);
$deliveryLabel = DeliveryWorkflowService::deliveryTypeLabel($order);
$workflowStatus = $b['delivery_status'] ?? DeliveryWorkflowService::displayStatus($order, $b);

$headerActions = '<a href="' . base_url('orders') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a>';
if (!$isPickup && $order['status'] === 'running') {
    $headerActions .= ' <a href="' . base_url('trips/create?order_id=' . $order['id']) . '" class="btn btn-primary btn-sm"><i class="fas fa-truck"></i> New Trip</a>';
    $headerActions .= ' <a href="' . base_url('orders/' . $order['id'] . '/edit') . '" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit"></i> Edit</a>';
}
if ($isPickup && $order['status'] === 'running' && can('orders.edit')) {
    $headerActions .= ' <a href="' . base_url('orders/' . $order['id'] . '/pickup') . '" class="btn btn-primary btn-sm"><i class="fas fa-dolly"></i> Pickup Details</a>';
} elseif ($isPickup && DeliveryWorkflowService::hasPickupDetails($order)) {
    $headerActions .= ' <a href="' . base_url('orders/' . $order['id'] . '/pickup') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-dolly"></i> View Pickup</a>';
}
if (!$isPickup && !empty($b['order_challans'])) {
    $headerActions .= ' <a href="' . base_url('challans?order_id=' . $order['id']) . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-file-alt"></i> View Challans</a>';
}
if (!empty($b['invoice'])) {
    $headerActions .= ' <a href="' . base_url('invoices/' . $b['invoice']['id']) . '" class="btn btn-outline-success btn-sm"><i class="fas fa-file-invoice-dollar"></i> View Invoice</a>';
}
if (!empty($b['can_invoice']) && can('invoices.create')) {
    $headerActions .= ' <a href="' . base_url('invoices/create?order_id=' . $order['id']) . '" class="btn btn-outline-success btn-sm"><i class="fas fa-file-invoice-dollar"></i> Preview Invoice</a>';
    $headerActions .= '
    <form method="POST" action="' . url('orders/' . $order['id'] . '/generate-invoice') . '" class="d-inline" onsubmit="return confirm(\'Generate invoice for delivered trips not yet invoiced?\')">
        ' . CSRF::field() . '
        <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</button>
    </form>';
} elseif (!$isPickup && $order['status'] === 'running' && can('orders.edit')) {
    $headerActions .= '
    <form method="POST" action="' . url('orders/' . $order['id'] . '/close') . '" class="d-inline" onsubmit="return confirm(\'Close this order for billing?\')">
        ' . CSRF::field() . '
        <button type="submit" class="btn btn-outline-warning btn-sm"><i class="fas fa-lock"></i> Close Order</button>
    </form>';
}
?>

<?= ui('page_header', [
    'title' => 'Order ' . ($order['order_no']),
    'breadcrumb' => '<a href="' . base_url('orders') . '">Orders</a> / ' . e($order['order_no']),
    'subtitle' => e($order['customer_name']) . ' · ' . e($order['material_name']),
    'actions' => $headerActions,
]) ?>

<?= ui('progress_hero', [
    'title' => $isPickup ? 'Pickup Progress' : 'Delivery Progress',
    'pct' => $pct,
    'badge' => '<span class="badge badge-completed me-1">' . e($deliveryLabel) . '</span> ' . status_badge($order['status']) . ' <span class="badge badge-pending ms-1">' . e($workflowStatus) . '</span>',
    'stats' => $isPickup ? [
        ['label' => 'Ordered', 'value' => e($order['quantity']) . ' ' . e($order['unit'])],
        ['label' => 'Pickup Date', 'value' => !empty($order['pickup_date']) ? format_date($order['pickup_date']) : '—'],
        ['label' => 'Received By', 'value' => e($order['received_by'] ?? '—')],
        ['label' => 'Status', 'value' => e($workflowStatus)],
    ] : [
        ['label' => 'Ordered', 'value' => e($order['quantity']) . ' ' . e($order['unit'])],
        ['label' => 'Delivered', 'value' => e($p['delivered_qty'] ?? 0) . ' ' . e($order['unit']), 'class' => 'text-success'],
        ['label' => 'Remaining', 'value' => e($p['remaining_qty'] ?? 0) . ' ' . e($order['unit']), 'class' => 'text-warning'],
        ['label' => 'Trips', 'value' => (string)(int)($b['trip_count'] ?? 0)],
    ],
]) ?>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-file-invoice"></i> Billing Summary</h5></div>
            <div class="card-body">
                <div class="detail-grid">
                    <div class="detail-item"><label>Delivery Type</label><span><?= e($deliveryLabel) ?></span></div>
                    <?php if ($isPickup): ?>
                    <div class="detail-item"><label>Pickup Date</label><span><?= !empty($order['pickup_date']) ? format_date($order['pickup_date']) : '—' ?></span></div>
                    <div class="detail-item"><label>Pickup Time</label><span><?= !empty($order['pickup_time']) ? e(substr($order['pickup_time'], 0, 5)) : '—' ?></span></div>
                    <div class="detail-item"><label>Received By</label><span><?= e($order['received_by'] ?? '—') ?></span></div>
                    <div class="detail-item"><label>Vehicle</label><span><?= e($order['pickup_vehicle_no'] ?? '—') ?></span></div>
                    <?php else: ?>
                    <div class="detail-item"><label>Ordered</label><span><?= e($order['quantity']) ?> <?= e($order['unit']) ?></span></div>
                    <div class="detail-item"><label>Delivered</label><span class="text-success"><?= e($p['delivered_qty'] ?? 0) ?> <?= e($order['unit']) ?></span></div>
                    <div class="detail-item"><label>Trips</label><span><?= (int)($b['trip_count'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Delivery Challans</label><span><?= (int)($b['challan_count'] ?? 0) ?> generated · <?= (int)($b['challan_remaining'] ?? 0) ?> remaining</span></div>
                    <?php endif; ?>
                    <div class="detail-item"><label>Invoice</label><span><?= e($b['invoice_status'] ?? 'Not Generated') ?></span></div>
                    <div class="detail-item"><label>Advance</label><span><?= format_money($b['advance_received'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Outstanding</label><span class="fw-bold"><?= format_money($b['outstanding'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Payment Status</label><span><?= e($b['payment_status'] ?? '—') ?></span></div>
                </div>
                <?php if (!empty($b['invoices'])): ?>
                <div class="mt-3 small">
                    <strong>Invoices:</strong>
                    <?php foreach ($b['invoices'] as $inv): ?>
                    <a href="<?= base_url('invoices/' . $inv['id']) ?>" class="badge bg-light text-dark border text-decoration-none me-1">
                        <?= e($inv['invoice_no']) ?> · <?= format_money($inv['total_amount']) ?><?= (float) $inv['balance_amount'] > 0.01 ? ' · baki ' . format_money($inv['balance_amount']) : ' · paid' ?>
                    </a>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <?php if (empty($b['can_invoice']) && !empty($b['invoice_message'])): ?>
                <div class="alert alert-info mt-3 mb-0 py-2 small"><i class="fas fa-info-circle"></i> <?= e($b['invoice_message']) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-route"></i> Billing Timeline</h5></div>
            <div class="card-body">
                <?= ui('timeline', ['items' => $timeline]) ?>
            </div>
        </div>
    </div>
</div>

<div class="kpi-grid mb-4">
    <?php if (!$isPickup): ?>
    <?= ui('kpi_card', ['label' => 'Trip Revenue', 'value' => format_money($fin['trip_revenue'] ?? 0), 'icon' => 'fa-rupee-sign', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Trip Expenses', 'value' => format_money($fin['trip_expenses'] ?? 0), 'icon' => 'fa-receipt', 'accent' => 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Net Profit', 'value' => format_money($fin['trip_profit'] ?? 0), 'icon' => 'fa-coins', 'accent' => ($fin['trip_profit'] ?? 0) >= 0 ? 'success' : 'danger']) ?>
    <?php endif; ?>
    <?= ui('kpi_card', ['label' => 'Order Balance', 'value' => format_money($order['balance_amount']), 'icon' => 'fa-wallet', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Outstanding', 'value' => format_money($b['outstanding'] ?? 0), 'icon' => 'fa-hand-holding-usd', 'accent' => 'warning']) ?>
</div>

<div class="ui-tabs" data-ui-tabs>
    <ul class="ui-tabs__nav">
        <li class="active"><button type="button" data-tab="tab-overview">Overview</button></li>
        <?php if (!$isPickup): ?><li><button type="button" data-tab="tab-trips">Trips</button></li><?php endif; ?>
        <?php if ($isPickup): ?><li><button type="button" data-tab="tab-pickup">Pickup</button></li><?php endif; ?>
        <li><button type="button" data-tab="tab-payments">Advances</button></li>
        <li><button type="button" data-tab="tab-details">Details</button></li>
    </ul>

    <div id="tab-overview" class="ui-tabs__panel active">
        <?php if ($isPickup): ?>
        <?= ui('empty_state', [
            'title' => DeliveryWorkflowService::hasPickupDetails($order) ? 'Pickup recorded' : 'Awaiting pickup',
            'message' => DeliveryWorkflowService::hasPickupDetails($order)
                ? 'Customer collected material on ' . format_date($order['pickup_date']) . '.'
                : 'Record pickup details to enable invoice generation. No trips or challans required.',
            'icon' => 'fa-dolly',
            'action' => ($order['status'] === 'running' && can('orders.edit'))
                ? '<a href="' . base_url('orders/' . $order['id'] . '/pickup') . '" class="btn btn-primary btn-sm">Pickup Details</a>'
                : '',
        ]) ?>
        <?php else: ?>
        <div class="data-table-wrap">
            <div class="data-table-toolbar">
                <h6 class="mb-0"><i class="fas fa-route me-2"></i>Recent Trips</h6>
                <?php if ($order['status'] === 'running'): ?>
                <a href="<?= base_url('trips/create?order_id=' . $order['id']) ?>" class="btn btn-sm btn-primary">Dispatch</a>
                <?php endif; ?>
            </div>
            <?php if (empty($trips)): ?>
            <?= ui('empty_state', ['title' => 'No trips yet', 'message' => 'Dispatch the first trip to start delivery.', 'icon' => 'fa-truck', 'action' => '<a href="' . base_url('trips/create?order_id=' . $order['id']) . '" class="btn btn-primary btn-sm">Dispatch Trip</a>']) ?>
            <?php else: ?>
            <table class="data-table">
                <thead><tr><th>Trip</th><th>Date</th><th>Site</th><th>Qty</th><th>Challan</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php foreach (array_slice($trips, 0, 8) as $t): ?>
                    <tr>
                        <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>
                        <td><?= format_date($t['trip_date']) ?></td>
                        <td><small><?= e($t['destination'] ?: '—') ?></small></td>
                        <td><?= e($t['quantity']) ?> <?= e($t['unit']) ?></td>
                        <td><span class="badge <?= !empty($t['challan_generated']) ? 'badge-completed' : 'badge-pending' ?>"><?= !empty($t['challan_generated']) ? 'Generated' : 'Pending' ?></span></td>
                        <td class="text-end"><?= format_money($t['amount']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

    <?php if ($isPickup): ?>
    <div id="tab-pickup" class="ui-tabs__panel">
        <div class="chart-widget">
            <div class="detail-grid">
                <div class="detail-item"><label>Pickup Date</label><span><?= !empty($order['pickup_date']) ? format_date($order['pickup_date']) : '—' ?></span></div>
                <div class="detail-item"><label>Time</label><span><?= !empty($order['pickup_time']) ? e(substr($order['pickup_time'], 0, 5)) : '—' ?></span></div>
                <div class="detail-item"><label>Received By</label><span><?= e($order['received_by'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Vehicle</label><span><?= e($order['pickup_vehicle_no'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Remarks</label><span><?= e($order['pickup_remarks'] ?? '—') ?></span></div>
            </div>
            <?php if ($order['status'] === 'running' && can('orders.edit')): ?>
            <a href="<?= base_url('orders/' . $order['id'] . '/pickup') ?>" class="btn btn-primary btn-sm mt-3">Edit Pickup Details</a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!$isPickup): ?>
    <div id="tab-trips" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <div class="data-table-toolbar">
                <h6 class="mb-0">All Trips</h6>
                <div class="data-table-toolbar__search"><i class="fas fa-search"></i><input type="text" placeholder="Search…" data-table-search="orderTripsTable"></div>
            </div>
            <table class="data-table" id="orderTripsTable">
                <thead><tr><th data-sort>Trip</th><th data-sort>Date</th><th>Site</th><th>Qty</th><th>Challan</th><th data-sort class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($trips)): ?>
                    <tr><td colspan="6"><?= ui('empty_state', ['title' => 'No trips', 'message' => 'No trips dispatched for this order.', 'icon' => 'fa-truck']) ?></td></tr>
                    <?php else: foreach ($trips as $t): ?>
                    <tr>
                        <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>
                        <td><?= format_date($t['trip_date']) ?></td>
                        <td><?= e($t['destination'] ?: '—') ?></td>
                        <td><?= e($t['quantity']) ?> <?= e($t['unit']) ?></td>
                        <td><span class="badge <?= !empty($t['challan_generated']) ? 'badge-completed' : 'badge-pending' ?>"><?= !empty($t['challan_generated']) ? 'Yes' : 'No' ?></span></td>
                        <td class="text-end"><?= format_money($t['amount']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <div id="tab-payments" class="ui-tabs__panel">
        <div class="alert alert-light border mb-3 small">Advance payments recorded at order level. Final payments are collected on the <strong>invoice page</strong> after invoice generation.</div>
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th class="text-end">Advance Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                    <tr><td colspan="2"><?= ui('empty_state', ['title' => 'No advances', 'message' => 'Order advance payments will appear here.', 'icon' => 'fa-money-bill-wave']) ?></td></tr>
                    <?php else: foreach ($payments as $pay): ?>
                    <tr><td><?= format_date($pay['payment_date']) ?></td><td class="text-end text-success"><?= format_money($pay['amount']) ?></td></tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="tab-details" class="ui-tabs__panel">
        <div class="chart-widget">
            <div class="detail-grid">
                <div class="detail-item"><label>Customer</label><span><a href="<?= base_url('customers/' . $order['customer_id']) ?>"><?= e($order['customer_name']) ?></a></span></div>
                <div class="detail-item"><label>Material</label><span><?= e($order['material_name']) ?></span></div>
                <div class="detail-item"><label>Delivery Type</label><span><?= e($deliveryLabel) ?></span></div>
                <div class="detail-item"><label>Workflow Status</label><span><?= e($workflowStatus) ?></span></div>
                <div class="detail-item"><label>Order Date</label><span><?= format_date($order['order_date']) ?></span></div>
                <div class="detail-item"><label>Rate</label><span><?= format_money($order['rate']) ?> / <?= e($order['unit']) ?></span></div>
                <div class="detail-item"><label>Net Amount</label><span><?= format_money($order['net_amount']) ?></span></div>
                <div class="detail-item"><label>Advance Received</label><span><?= format_money($order['amount_received']) ?></span></div>
                <?php if ($isPickup): ?>
                <div class="detail-item"><label>Pickup Date</label><span><?= !empty($order['pickup_date']) ? format_date($order['pickup_date']) : '—' ?></span></div>
                <div class="detail-item"><label>Pickup Time</label><span><?= !empty($order['pickup_time']) ? e(substr($order['pickup_time'], 0, 5)) : '—' ?></span></div>
                <div class="detail-item"><label>Received By</label><span><?= e($order['received_by'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Vehicle Number</label><span><?= e($order['pickup_vehicle_no'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Pickup Remarks</label><span><?= e($order['pickup_remarks'] ?? '—') ?></span></div>
                <?php endif; ?>
            </div>
        </div>
        <?php if ($order['status'] === 'running'): ?>
        <div class="chart-widget mt-4">
            <h6 class="fw-semibold mb-3"><i class="fas fa-plus-circle me-2"></i>Increase Order Quantity</h6>
            <form method="POST" action="<?= base_url('orders/' . $order['id'] . '/increase') ?>" class="row g-3 align-items-end">
                <?= CSRF::field() ?>
                <div class="col-md-4"><label class="form-label">Additional Qty</label><input type="number" step="0.001" name="additional_quantity" class="form-control" required min="0.001"></div>
                <div class="col-md-4"><label class="form-label">Rate (₹)</label><input type="number" step="0.01" name="rate" class="form-control" value="<?= amount_input($order['rate']) ?>" required></div>
                <div class="col-md-4"><button type="submit" class="btn btn-primary w-100">Increase</button></div>
            </form>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($order['status'] === 'running' && can('orders.edit')): ?>
<form method="POST" action="<?= base_url('orders/' . $order['id'] . '/cancel') ?>" class="mt-4" onsubmit="return confirm('Cancel this order?')">
    <?= CSRF::field() ?>
    <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-ban"></i> Cancel Order</button>
</form>
<?php endif; ?>
