<?php
$ts = $ops['trip_stats'] ?? [];
$profileActions = '
    <a href="' . base_url('orders/create?customer_id=' . $customer['id']) . '" class="btn btn-primary btn-sm"><i class="fas fa-file-invoice"></i> Order</a>
    <a href="' . base_url('trips/create?customer_id=' . $customer['id']) . '" class="btn btn-outline-primary btn-sm"><i class="fas fa-truck"></i> Trip</a>
    <a href="' . base_url('payments/create?customer_id=' . $customer['id']) . '" class="btn btn-outline-success btn-sm"><i class="fas fa-money-bill-wave"></i> Payment</a>
    <a href="' . base_url('customers/' . $customer['id'] . '/edit') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-edit"></i></a>
    <a href="' . base_url('customers/' . $customer['id'] . '/ledger') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-book"></i></a>';
?>

<?= ui('page_header', [
    'title' => 'Customer',
    'breadcrumb' => '<a href="' . base_url('customers') . '">Customers</a> / ' . e($customer['customer_code']),
    'actions' => '<a href="' . base_url('customers') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a>',
]) ?>

<?= ui('profile_header', [
    'title' => $customer['name'],
    'subtitle' => e($customer['mobile'] ?? '') . ($customer['city'] ? ' · ' . e($customer['city']) : ''),
    'initial' => strtoupper(substr($customer['name'], 0, 1)),
    'type' => 'customer',
    'tags' => status_badge(!empty($customer['is_active']) ? 'active' : 'inactive') . ' <span class="badge badge-pending">Outstanding ' . format_money($customer['current_balance']) . '</span>',
    'actions' => $profileActions,
]) ?>

<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Outstanding', 'value' => format_money($customer['current_balance']), 'icon' => 'fa-wallet', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Running Orders', 'value' => (string)(int)($ops['running_orders'] ?? 0), 'icon' => 'fa-clipboard-list', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Trips Today', 'value' => (string)(int)($ts['today_trips'] ?? 0), 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Total Trips', 'value' => (string)(int)($ops['completed_trips'] ?? 0), 'icon' => 'fa-route', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Total Revenue', 'value' => format_money($ts['total_revenue'] ?? 0), 'icon' => 'fa-arrow-trend-up', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Profit', 'value' => format_money($ts['total_profit'] ?? 0), 'icon' => 'fa-coins', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Payments Received', 'value' => format_money($ops['payment_total'] ?? 0), 'icon' => 'fa-money-bill-wave', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Credit Limit', 'value' => format_money($customer['credit_limit'] ?? 0), 'icon' => 'fa-credit-card', 'accent' => 'primary']) ?>
</div>

<div class="ui-tabs" data-ui-tabs>
    <ul class="ui-tabs__nav">
        <li class="active"><button type="button" data-tab="tab-details">Details</button></li>
        <li><button type="button" data-tab="tab-orders">Orders</button></li>
        <li><button type="button" data-tab="tab-trips">Trips</button></li>
        <li><button type="button" data-tab="tab-invoices">Invoices</button></li>
        <li><button type="button" data-tab="tab-payments">Payments</button></li>
    </ul>

    <div id="tab-details" class="ui-tabs__panel active">
        <div class="chart-widget">
            <div class="detail-grid">
                <div class="detail-item"><label>Code</label><span><?= e($customer['customer_code']) ?></span></div>
                <div class="detail-item"><label>Mobile</label><span><?= e($customer['mobile'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Email</label><span><?= e($customer['email'] ?? '—') ?></span></div>
                <div class="detail-item"><label>GST</label><span><?= e($customer['gst_number'] ?? '—') ?></span></div>
                <div class="detail-item"><label>City</label><span><?= e($customer['city'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Address</label><span><?= e($customer['address'] ?? '—') ?></span></div>
            </div>
        </div>
    </div>

    <div id="tab-orders" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Order</th><th>Material</th><th>Status</th><th class="text-end">Remaining</th></tr></thead>
                <tbody>
                    <?php if (empty($orders)): ?>
                    <tr><td colspan="4"><?= ui('empty_state', ['title' => 'No orders', 'message' => 'Create the first order for this customer.', 'icon' => 'fa-file-invoice', 'action' => '<a href="' . base_url('orders/create?customer_id=' . $customer['id']) . '" class="btn btn-primary btn-sm">New Order</a>']) ?></td></tr>
                    <?php else: foreach ($orders as $o): ?>
                    <tr>
                        <td><a href="<?= base_url('orders/' . $o['id']) ?>"><?= e($o['order_no']) ?></a></td>
                        <td><?= e($o['material_name']) ?></td>
                        <td><?= status_badge($o['status']) ?></td>
                        <td class="text-end"><?= e($o['trips_remaining']) ?> <?= e($o['unit']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="tab-trips" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Trip</th><th>Date</th><th>Material</th><th>Site</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($ops['active_trips'])): ?>
                    <tr><td colspan="5"><?= ui('empty_state', ['title' => 'No trips', 'message' => 'Trips for this customer will appear here.', 'icon' => 'fa-truck']) ?></td></tr>
                    <?php else: foreach ($ops['active_trips'] as $t): ?>
                    <tr>
                        <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>
                        <td><?= format_date($t['trip_date']) ?></td>
                        <td><?= e($t['material_name']) ?></td>
                        <td><?= e($t['destination'] ?: '—') ?></td>
                        <td class="text-end"><?= format_money($t['amount']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php if (!empty($ops['pending_challans'])): ?>
        <div class="data-table-wrap mt-4">
            <div class="data-table-toolbar"><h6 class="mb-0 text-warning"><i class="fas fa-file-alt me-2"></i>Pending Challans</h6></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($ops['pending_challans'] as $c): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <div><a href="<?= base_url('trips/' . $c['id']) ?>"><?= e($c['trip_no']) ?></a><div class="small text-muted"><?= e($c['material_name']) ?></div></div>
                    <a href="<?= base_url('challans/create?trip_id=' . $c['id']) ?>" class="btn btn-sm btn-outline-primary">Create</a>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>

    <div id="tab-invoices" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Invoice</th><th>Date</th><th class="text-end">Amount</th><th class="text-end">Balance</th></tr></thead>
                <tbody>
                    <?php if (empty($ops['invoices'])): ?>
                    <tr><td colspan="4"><?= ui('empty_state', ['title' => 'No invoices', 'message' => 'Invoices for this customer will appear here.', 'icon' => 'fa-file-invoice-dollar']) ?></td></tr>
                    <?php else: foreach ($ops['invoices'] as $inv): ?>
                    <tr>
                        <td><a href="<?= base_url('invoices/' . $inv['id']) ?>"><?= e($inv['invoice_no']) ?></a></td>
                        <td><?= format_date($inv['invoice_date']) ?></td>
                        <td class="text-end"><?= format_money($inv['total_amount']) ?></td>
                        <td class="text-end"><?= format_money($inv['balance_amount']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="tab-payments" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Date</th><th>Payment No</th><th>Mode</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php if (empty($payments)): ?>
                    <tr><td colspan="4"><?= ui('empty_state', ['title' => 'No payments', 'message' => 'Payment history will appear here.', 'icon' => 'fa-money-bill-wave']) ?></td></tr>
                    <?php else: foreach ($payments as $p): ?>
                    <tr>
                        <td><?= format_date($p['payment_date']) ?></td>
                        <td><a href="<?= base_url('payments/' . $p['id']) ?>"><?= e($p['payment_no']) ?></a></td>
                        <td><?= e(ucfirst($p['payment_mode'])) ?></td>
                        <td class="text-end text-success"><?= format_money($p['amount']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
