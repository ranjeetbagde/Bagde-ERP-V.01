<?php
$currentStatus = $status ?? '';
$tabs = [
    ['url' => base_url('orders'), 'label' => 'All', 'active' => $currentStatus === ''],
    ['url' => base_url('orders?status=running'), 'label' => 'Running', 'active' => $currentStatus === 'running'],
    ['url' => base_url('orders?status=completed'), 'label' => 'Completed', 'active' => $currentStatus === 'completed'],
    ['url' => base_url('orders?status=cancelled'), 'label' => 'Cancelled', 'active' => $currentStatus === 'cancelled'],
];

$filterContent = ui('status_tabs', ['tabs' => $tabs]) . '
<form method="GET" action="' . base_url('orders') . '" class="d-flex gap-2 mt-3 flex-wrap">
    ' . report_route_hidden_input('orders') . '
    ' . ($currentStatus ? '<input type="hidden" name="status" value="' . e($currentStatus) . '">' : '') . '
    <input type="text" name="search" class="form-control form-control-sm" placeholder="Search order, customer…" value="' . e($search ?? '') . '">
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Search</button>
</form>';

$thead = '<thead><tr>
    <th data-sort>Order No</th><th data-sort>Date</th><th>Customer</th><th>Material</th>
    <th>Qty</th><th data-sort class="text-end">Net Amount</th><th>Status</th><th class="text-end">Actions</th>
</tr></thead>';

ob_start();
if (empty($orders)) {
    echo '<tbody><tr><td colspan="8">' . ui('empty_state', [
        'title' => 'No orders found',
        'message' => 'Create a customer order to start dispatching trips.',
        'icon' => 'fa-file-invoice',
        'action' => '<a href="' . base_url('orders/create') . '" class="btn btn-primary btn-sm">New Order</a>',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($orders as $o) {
        echo '<tr>
            <td><a href="' . base_url('orders/' . $o['id']) . '" class="fw-semibold">' . e($o['order_no']) . '</a></td>
            <td>' . format_date($o['order_date']) . '</td>
            <td>' . e($o['customer_name'] ?? '—') . '</td>
            <td>' . e($o['material_name'] ?? '—') . '</td>
            <td>' . e($o['quantity']) . ' ' . e($o['unit']) . '</td>
            <td class="text-end">' . format_money($o['net_amount']) . '</td>
            <td>' . status_badge($o['status']) . '</td>
            <td class="text-end">' . Ui::rowActions([
                ['url' => 'orders/' . $o['id'], 'icon' => 'fa-eye', 'title' => 'View'],
                ['url' => 'trips/create?order_id=' . $o['id'], 'icon' => 'fa-truck', 'variant' => 'success', 'title' => 'Dispatch'],
            ]) . '</td>
        </tr>';
    }
    echo '</tbody>';
}
$tbody = ob_get_clean();
?>

<?= ui('page_header', [
    'title' => 'Orders',
    'subtitle' => 'Customer orders & delivery execution tracker',
    'actions' => '<a href="' . base_url('orders/create') . '" class="btn btn-accent"><i class="fas fa-plus"></i> New Order</a>',
]) ?>

<?= ui('filter_bar', ['content' => $filterContent]) ?>

<?= ui('data_table', [
    'title' => 'Orders',
    'icon' => 'fa-clipboard-list',
    'tableId' => 'ordersTable',
    'head' => $thead,
    'body' => $tbody,
    'searchable' => false,
]) ?>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'orders') ?>
<?php endif; ?>
