<?php
$reportTitle = 'Trip Report';
$reportSlug = 'trip';
$reportRoute = 'reports/trip';$showCustomerFilter = true;
$columns = ['Trip No', 'Date', 'Customer', 'Material', 'Driver', 'Qty', 'Rate', 'Amount', 'Expense', 'Profit'];
$rows = [];
foreach ($trips ?? [] as $t) {
    $rows[] = [$t['trip_no'], format_date($t['trip_date']), $t['customer_name'], $t['material_name'], $t['driver_name'] ?? '-', $t['quantity'], $t['rate'], $t['amount'], $t['total_expense'], $t['net_profit']];
}
include __DIR__ . '/_template.php';
