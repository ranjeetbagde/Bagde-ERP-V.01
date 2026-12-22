<?php
/** @var array $orders @var array $summary @var array $filters @var bool $showPickupCols */
$reportTitle = $reportTitle ?? 'Delivery Report';
$reportSlug = $reportSlug ?? 'company-delivery';
$filters = $filters ?? DeliveryWorkflowService::resolveReportFilters($_GET);
$period = $filters['period'] ?? 'this_month';
$from = $filters['from'] ?? date('Y-m-01');
$to = $filters['to'] ?? date('Y-m-d');
$showPickupCols = $showPickupCols ?? false;
$route = 'reports/' . $reportSlug;
$exportQuery = report_filter_query(['from' => $from, 'to' => $to, 'period' => 'custom']);

$presets = [
    'today'          => 'Today',
    'yesterday'      => 'Yesterday',
    'this_week'      => 'This Week',
    'this_month'     => 'This Month',
    'financial_year' => 'Financial Year',
    'custom'         => 'Custom Date',
];
$baseQuery = static function (string $preset) use ($route): string {
    return url($route . '?' . http_build_query(['period' => $preset, 'page' => 1]));
};

$columns = $showPickupCols
    ? ['Order No', 'Order Date', 'Customer', 'Material', 'Qty', 'Net Amount', 'Pickup Date', 'Time', 'Received By', 'Vehicle', 'Status']
    : ['Order No', 'Date', 'Customer', 'Material', 'Qty', 'Net Amount', 'Received', 'Balance', 'Status'];

$rows = [];
foreach ($orders ?? [] as $o) {
    $status = DeliveryWorkflowService::reportStatus($o);
    if ($showPickupCols) {
        $rows[] = [
            $o['order_no'],
            format_date($o['order_date']),
            $o['customer_name'],
            $o['material_name'],
            $o['quantity'] . ' ' . ($o['unit'] ?? ''),
            $o['net_amount'],
            !empty($o['pickup_date']) ? format_date($o['pickup_date']) : '—',
            !empty($o['pickup_time']) ? substr((string) $o['pickup_time'], 0, 5) : '—',
            $o['received_by'] ?? '—',
            $o['pickup_vehicle_no'] ?? '—',
            $status,
        ];
    } else {
        $rows[] = [
            $o['order_no'],
            format_date($o['order_date']),
            $o['customer_name'],
            $o['material_name'],
            $o['quantity'] . ' ' . ($o['unit'] ?? ''),
            $o['net_amount'],
            $o['amount_received'],
            $o['balance_amount'],
            $status,
        ];
    }
}

$actions = '<a href="' . url('reports') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> All Reports</a>';
?>

<?= ui('page_header', [
    'title' => $reportTitle,
    'subtitle' => 'Delivery workflow analytics & export',
    'actions' => $actions,
]) ?>

<div class="card mb-3">
    <div class="card-body py-3">
        <div class="d-flex flex-wrap gap-1 mb-3">
            <?php foreach ($presets as $key => $label): ?>
            <a href="<?= e($baseQuery($key)) ?>"
               class="btn btn-sm <?= $period === $key ? 'btn-primary' : 'btn-outline-primary' ?>">
                <?= e($label) ?>
            </a>
            <?php endforeach; ?>
        </div>
        <form method="GET" action="<?= url($route) ?>" class="row g-2 align-items-end">
            <?= report_route_hidden_input($route) ?>
            <div class="col-md-2">
                <label class="form-label small mb-0">From</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">To</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
            </div>
            <input type="hidden" name="period" value="custom">
            <div class="col-md-auto d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Generate</button>
                <?php if (can('reports.export')): ?>
                <a href="<?= url('reports/export/' . $reportSlug . ($exportQuery !== '' ? '?' . $exportQuery : '')) ?>"
                   class="btn btn-outline-success btn-sm"><i class="fas fa-download"></i> CSV</a>
                <?php endif; ?>
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i> Print</button>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($summary)): ?>
<div class="kpi-grid mb-4">
    <?php foreach ($summary as $label => $value): ?>
    <?= ui('kpi_card', [
        'label' => $label,
        'value' => is_numeric($value) && !str_contains(strtolower($label), 'orders')
            ? format_money($value)
            : (string) (int) $value,
        'icon' => 'fa-truck',
        'accent' => 'primary',
    ]) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$colCount = count($columns);
$thead = '<thead><tr>';
foreach ($columns as $col) {
    $thead .= '<th data-sort>' . e($col) . '</th>';
}
$thead .= '</tr></thead>';

ob_start();
if (empty($rows)) {
    echo '<tbody><tr><td colspan="' . $colCount . '">' . ui('empty_state', [
        'title' => 'No records found',
        'message' => 'No records match the selected filters.',
        'icon' => 'fa-truck',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $cell) {
            echo '<td>' . (is_numeric($cell) && abs((float) $cell) >= 0.01 && !is_int($cell) ? format_money($cell) : e((string) $cell)) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody>';
}
$tbody = ob_get_clean();
?>

<?= ui('data_table', [
    'title' => $reportTitle,
    'icon' => 'fa-table',
    'tableId' => 'deliveryReportTable',
    'head' => $thead,
    'body' => $tbody,
]) ?>
