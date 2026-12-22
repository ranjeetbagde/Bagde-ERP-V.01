<?php
$reportTitle = 'Driver Report';
$reportSlug = 'driver';
$reportRoute = 'reports/driver';$columns = ['Driver', 'Mobile', 'Trips', 'Trip Payments', 'Paid', 'Balance'];
$rows = [];
foreach ($drivers ?? [] as $d) {
    $rows[] = [$d['name'], $d['mobile'] ?? '-', $d['trip_count'], $d['trip_payments'], $d['paid'], $d['current_balance']];
}
include __DIR__ . '/_template.php';
