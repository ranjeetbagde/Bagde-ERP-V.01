<?php
$filterContent = '<form method="GET" action="' . base_url('trips') . '" class="d-flex gap-2 flex-wrap align-items-end w-100">
    ' . report_route_hidden_input('trips') . '
    <div class="filter-field"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="' . e($from ?? '') . '"></div>
    <div class="filter-field"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="' . e($to ?? '') . '"></div>
    <div class="filter-field flex-grow-1"><label>Search</label><input type="text" name="search" class="form-control form-control-sm" value="' . e($search ?? '') . '" placeholder="Trip no, customer, vehicle…"></div>
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Apply</button>
</form>';

$thead = '<thead><tr>
    <th data-sort>Trip No</th><th data-sort>Date</th><th data-sort>Customer</th><th>Material</th>
    <th>Route</th><th>Driver</th><th data-sort class="text-end">Amount</th><th data-sort class="text-end">Profit</th><th class="text-end">Actions</th>
</tr></thead>';

ob_start();
if (empty($trips)) {
    echo '<tbody><tr><td colspan="9">' . ui('empty_state', [
        'title' => 'No trips found',
        'message' => 'Adjust filters or dispatch a new trip to get started.',
        'icon' => 'fa-truck',
        'action' => '<a href="' . base_url('trips/create') . '" class="btn btn-primary btn-sm"><i class="fas fa-plus"></i> Dispatch Trip</a>',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($trips as $t) {
        echo '<tr>
            <td><a href="' . base_url('trips/' . $t['id']) . '" class="fw-semibold">' . e($t['trip_no']) . '</a></td>
            <td>' . format_date($t['trip_date']) . '</td>
            <td>' . e($t['customer_name']) . '</td>
            <td>' . e($t['material_name']) . '</td>
            <td><small class="text-muted">' . e($t['source'] ?? '—') . ' → ' . e($t['destination'] ?? '—') . '</small></td>
            <td>' . e($t['driver_name'] ?? '—') . '</td>
            <td class="text-end">' . format_money($t['amount']) . '</td>
            <td class="text-end fw-semibold ' . ($t['net_profit'] >= 0 ? 'text-success' : 'text-danger') . '">' . format_money($t['net_profit']) . '</td>
            <td class="text-end">';
        $rowActions = [['url' => 'trips/' . $t['id'], 'icon' => 'fa-eye', 'title' => 'View']];
        if (TripAccessService::canEditFullTrip($t)) {
            $rowActions[] = ['url' => 'trips/' . $t['id'] . '/edit', 'icon' => 'fa-edit', 'variant' => 'secondary', 'title' => 'Edit'];
        }
        echo Ui::rowActions($rowActions) . '</td>
        </tr>';
    }
    echo '</tbody>';
}
$tbody = ob_get_clean();

$footer = !empty($trips) ? '<span>' . count($trips) . ' trips shown</span><span class="text-muted">Use filters for date range</span>' : '';
?>

<?= ui('page_header', [
    'title' => 'Trips',
    'subtitle' => 'Logistics execution — every delivery run',
    'actions' => '<a href="' . base_url('trips/create') . '" class="btn btn-accent"><i class="fas fa-truck"></i> Dispatch Trip</a>',
]) ?>

<?= ui('filter_bar', ['content' => $filterContent]) ?>

<?= ui('data_table', [
    'title' => 'All Trips',
    'icon' => 'fa-route',
    'tableId' => 'tripsTable',
    'head' => $thead,
    'body' => $tbody,
    'footer' => $footer,
    'toolbar' => '<a href="' . base_url('trips/create') . '" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> New</a>',
]) ?>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'trips') ?>
<?php endif; ?>
