<?php
$reportTitle = 'Labour Report';
$reportSlug = 'labour';
$reportRoute = 'reports/labour';$status = $status ?? 'all';
$columns = ['Labour', 'Mobile', 'Status', 'Trip Earnings', 'Paid', 'Balance'];
$rows = [];
foreach ($labours ?? [] as $l) {
    $rows[] = [
        $l['name'],
        $l['mobile'] ?? '-',
        !empty($l['is_active']) ? 'Active' : 'Inactive',
        $l['trip_earnings'],
        $l['paid'],
        $l['current_balance'],
    ];
}
include __DIR__ . '/_template.php';
