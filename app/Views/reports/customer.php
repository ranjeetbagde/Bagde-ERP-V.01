<?php
$reportTitle = 'Customer Report';
$reportSlug = 'customer';
$reportRoute = 'reports/customer';$showCustomerFilter = false;
$columns = ['Code', 'Customer', 'Trips', 'Amount', 'Profit', 'Balance'];
$rows = [];
foreach ($customers ?? [] as $c) {
    $rows[] = [$c['customer_code'], $c['name'], $c['trip_count'], $c['total_amount'], $c['total_profit'], $c['current_balance']];
}
include __DIR__ . '/_template.php';
