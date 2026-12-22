<?php

$reportTitle = 'Daily Report';
$reportSlug = 'daily';
$reportRoute = 'reports/daily';
$stats = [

    'Trips'             => $summary['trips'] ?? 0,

    'Invoice Revenue'   => $summary['invoice_revenue'] ?? 0,

    'Payments Received' => $summary['payments_received'] ?? 0,

    'Trip Revenue'      => $summary['trip_revenue'] ?? 0,

    'Trip Expense'      => $summary['expense'] ?? 0,

    'Net Profit'        => $summary['profit'] ?? 0,

    'Outstanding'       => $summary['outstanding'] ?? 0,

];

$columns = ['Trip No', 'Customer', 'Material', 'Qty', 'Rate', 'Amount', 'Expense', 'Profit'];

$rows = [];

foreach ($trips ?? [] as $t) {

    $rows[] = [$t['trip_no'], $t['customer_name'], $t['material_name'], $t['quantity'], $t['rate'], $t['amount'], $t['total_expense'], $t['net_profit']];

}

include __DIR__ . '/_template.php';

