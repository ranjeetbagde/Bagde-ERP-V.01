<?php

$reportTitle = $reportTitle ?? 'Report';
$reportSlug = $reportSlug ?? 'daily';
/** @var string Explicit form action route e.g. reports/daily */
$reportRoute = $reportRoute ?? ('reports/' . $reportSlug);
$hideDateFilter = !empty($hideDateFilter);
$formAction = url($reportRoute);
$colCount = count($columns ?? ['Date', 'Description', 'Amount']);

$filterContent = '<form method="GET" action="' . e($formAction) . '" class="d-flex gap-2 align-items-end flex-wrap w-100">';
$filterContent .= report_route_hidden_input($reportRoute);

if (!$hideDateFilter) {
    if ($reportSlug === 'daily') {
        $filterContent .= '<div class="filter-field"><label>Date</label><input type="date" name="date" class="form-control form-control-sm" value="' . e($date ?? date('Y-m-d')) . '"></div>';
    } elseif ($reportSlug === 'weekly') {
        $filterContent .= '<div class="filter-field"><label>Week Start</label><input type="date" name="week_start" class="form-control form-control-sm" value="' . e($weekStart ?? date('Y-m-d', strtotime('monday this week'))) . '"></div>';
        $filterContent .= '<div class="filter-field"><label>Week End</label><input type="date" name="week_end" class="form-control form-control-sm" value="' . e($weekEnd ?? date('Y-m-d', strtotime('sunday this week'))) . '"></div>';
    } elseif ($reportSlug === 'monthly') {
        $filterContent .= '<div class="filter-field"><label>Month</label><input type="month" name="month" class="form-control form-control-sm" value="' . e($month ?? date('Y-m')) . '"></div>';
    } elseif ($reportSlug === 'yearly') {
        $filterContent .= '<div class="filter-field"><label>Year</label><input type="number" name="year" min="2000" max="2100" class="form-control form-control-sm" value="' . e((string) ($year ?? date('Y'))) . '"></div>';
    } else {
        $filterContent .= '<div class="filter-field"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="' . e($from ?? date('Y-m-01')) . '"></div>';
        $filterContent .= '<div class="filter-field"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="' . e($to ?? date('Y-m-d')) . '"></div>';
    }
}

if (!empty($showCustomerFilter)) {
    $filterContent .= '<div class="filter-field"><label>Customer</label><select name="customer_id" class="form-select form-select-sm"><option value="">All</option>';
    foreach ($customers ?? [] as $c) {
        $filterContent .= '<option value="' . $c['id'] . '"' . ((int) ($customerId ?? 0) === (int) $c['id'] ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    $filterContent .= '</select></div>';
}

if ($reportSlug === 'labour') {
    $labourStatus = $status ?? 'all';
    $filterContent .= '<div class="filter-field"><label>Status</label><select name="status" class="form-select form-select-sm">';
    foreach (['all' => 'All', 'active' => 'Active', 'inactive' => 'Inactive'] as $val => $label) {
        $filterContent .= '<option value="' . $val . '"' . ($labourStatus === $val ? ' selected' : '') . '>' . $label . '</option>';
    }
    $filterContent .= '</select></div>';
}

if ($reportSlug === 'orders' && !empty($status)) {
    $filterContent .= '<input type="hidden" name="status" value="' . e((string) $status) . '">';
}

$exportQuery = match ($reportSlug) {
    'daily' => report_filter_query(['date' => $date ?? date('Y-m-d')]),
    'weekly' => report_filter_query([
        'week_start' => $weekStart ?? date('Y-m-d', strtotime('monday this week')),
        'week_end'   => $weekEnd ?? date('Y-m-d', strtotime('sunday this week')),
    ]),
    'monthly' => report_filter_query(['month' => $month ?? date('Y-m')]),
    'yearly' => report_filter_query(['year' => $year ?? date('Y')]),
    'labour' => report_filter_query([
        'from'   => $from ?? date('Y-m-01'),
        'to'     => $to ?? date('Y-m-d'),
        'status' => ($status ?? 'all') !== 'all' ? ($status ?? null) : null,
    ]),
    'trip' => report_filter_query([
        'from'        => $from ?? date('Y-m-01'),
        'to'          => $to ?? date('Y-m-d'),
        'customer_id' => !empty($customerId) ? (int) $customerId : null,
    ]),
    'orders' => report_filter_query([
        'from'   => $from ?? date('Y-m-01'),
        'to'     => $to ?? date('Y-m-d'),
        'status' => $status ?? null,
    ]),
    'outstanding' => '',
    default => report_filter_query([
        'from' => $from ?? date('Y-m-01'),
        'to'   => $to ?? date('Y-m-d'),
    ]),
};

$filterContent .= '<button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-chart-bar"></i> Generate</button>';

if (can('reports.export')) {
    $exportHref = url('reports/export/' . $reportSlug . ($exportQuery !== '' ? '?' . $exportQuery : ''));
    $filterContent .= '<a href="' . e($exportHref) . '" class="btn btn-outline-success btn-sm"><i class="fas fa-download"></i> Export</a>';
}

$filterContent .= '<button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i></button>';
$filterContent .= '</form>';

$actions = '<a href="' . url('reports') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> All Reports</a>';
?>

<?= ui('page_header', [
    'title' => $reportTitle,
    'subtitle' => 'Analytics & export',
    'actions' => $actions,
]) ?>

<?= ui('filter_bar', ['content' => $filterContent]) ?>

<?php if (!empty($stats)): ?>
<div class="kpi-grid mb-4">
    <?php foreach ($stats as $label => $value): ?>
    <?= ui('kpi_card', [
        'label' => $label,
        'value' => is_numeric($value) ? (str_contains(strtolower($label), 'count') || str_contains(strtolower($label), 'trips') ? (string) (int) $value : format_money($value)) : e((string) $value),
        'icon' => 'fa-chart-pie',
        'accent' => str_contains(strtolower($label), 'profit') ? 'success' : (str_contains(strtolower($label), 'expense') || str_contains(strtolower($label), 'cost') ? 'danger' : 'primary'),
    ]) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php
$thead = '<thead><tr>';
foreach ($columns ?? ['Date', 'Description', 'Amount'] as $col) {
    $thead .= '<th data-sort>' . e($col) . '</th>';
}
$thead .= '</tr></thead>';

ob_start();
if (empty($rows)) {
    echo '<tbody><tr><td colspan="' . $colCount . '">' . ui('empty_state', [
        'title' => 'No records found',
        'message' => 'No records match the selected filters.',
        'icon' => 'fa-chart-bar',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $colIdx => $cell) {
            $colName = strtolower(trim((string) ($columns[$colIdx] ?? '')));
            $isNonMoneyCol = in_array($colName, ['mobile', 'phone', 'trips', 'trip count', 'year', 'qty', 'quantity', 'count', 'days', 'status', 'id', 'no', 'number', 'trucks'], true)
                || str_contains($colName, 'mobile')
                || str_contains($colName, 'phone')
                || str_contains($colName, 'count')
                || str_contains($colName, 'trips')
                || (is_string($cell) && preg_match('/^[6-9]\d{9}$/', trim($cell)));

            $formatted = (!$isNonMoneyCol && is_numeric($cell) && abs((float) $cell) >= 0.01 && !is_int($cell) && !ctype_digit((string) $cell))
                ? format_money($cell)
                : e((string) $cell);
            echo '<td>' . $formatted . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody>';
    if (!empty($totals)) {
        echo '<tfoot><tr class="fw-bold">';
        foreach ($totals as $colIdx => $t) {
            $colName = strtolower(trim((string) ($columns[$colIdx] ?? '')));
            $isNonMoneyCol = in_array($colName, ['mobile', 'phone', 'trips', 'trip count', 'year', 'qty', 'quantity', 'count', 'days', 'status', 'id', 'no', 'number', 'trucks'], true)
                || str_contains($colName, 'mobile')
                || str_contains($colName, 'phone')
                || str_contains($colName, 'count')
                || str_contains($colName, 'trips');

            $formatted = (!$isNonMoneyCol && is_numeric($t) && !is_int($t) && !ctype_digit((string) $t))
                ? format_money($t)
                : e((string) $t);
            echo '<td>' . $formatted . '</td>';
        }
        echo '</tr></tfoot>';
    }
}
$tbody = ob_get_clean();
?>

<?= ui('data_table', [
    'title' => $reportTitle,
    'icon' => 'fa-table',
    'tableId' => 'reportTable',
    'head' => $thead,
    'body' => $tbody,
]) ?>

<?php if (!empty($chartData)): ?>
<div class="chart-widget mt-4">
    <div class="chart-widget__header"><h6 class="chart-widget__title">Visual Summary</h6></div>
    <canvas id="reportChart" height="80"></canvas>
</div>
<?php
$pageScripts = '<script>
document.addEventListener("DOMContentLoaded",function(){
    const primary="#0B3B8C", orange="#F59E0B";
    new Chart(document.getElementById("reportChart"),{
        type:"bar",
        data:' . json_encode($chartData) . ',
        options:{
            responsive:true,
            plugins:{legend:{display:false},tooltip:{backgroundColor:"#0F172A",padding:12,cornerRadius:8}},
            scales:{y:{beginAtZero:true,grid:{color:"#E2E8F0"}},x:{grid:{display:false}}}
        }
    });
});
</script>';
endif;
?>
