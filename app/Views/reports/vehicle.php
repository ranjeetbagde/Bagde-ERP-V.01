<?php
$reportTitle = 'Vehicle / Fleet Report';
$reportSlug = 'vehicle';
$reportRoute = 'reports/vehicle';
$columns = ['Vehicle', 'Type', 'Status', 'Trips', 'Running Days', 'Idle Days', 'Revenue', 'Expenses', 'Maint.', 'Net Profit', 'Rev/Day', 'Profit/Day', 'Util %', 'ROI %'];
$rows = [];
foreach ($vehicles ?? [] as $v) {
    $rows[] = [
        $v['vehicle_number'],
        ucfirst($v['vehicle_type']),
        ucfirst(str_replace('_', ' ', $v['live_status'])),
        $v['trip_count'],
        $v['running_days'] ?? 0,
        $v['idle_days'] ?? 0,
        $v['revenue'],
        $v['expenses'],
        $v['maintenance_cost'],
        $v['profit'],
        $v['revenue_per_day'] ?? 0,
        $v['profit_per_day'] ?? 0,
        ($v['utilization_pct'] ?? 0) . '%',
        ($v['roi_pct'] ?? 0) . '%',
    ];
}
include __DIR__ . '/_template.php';
