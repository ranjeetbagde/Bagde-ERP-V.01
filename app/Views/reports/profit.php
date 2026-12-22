<?php

$reportTitle = 'Profit Report';
$reportSlug = 'profit';
$reportRoute = 'reports/profit';
$stats = [

    'Invoice Revenue'   => $summary['invoice_revenue'] ?? 0,

    'Payments Received' => $summary['payments_received'] ?? 0,

    'Trip Revenue'      => $summary['trip_revenue'] ?? 0,

    'Trip Expense'      => $summary['trip_expense'] ?? 0,

    'Net Profit'        => $summary['net_profit'] ?? 0,

    'Outstanding'       => $summary['outstanding'] ?? 0,

];

$columns = ['Date', 'Trips', 'Trip Revenue', 'Expense', 'Profit'];

$rows = [];

foreach ($dailyProfit ?? [] as $d) {

    $rows[] = [format_date($d['trip_date']), $d['trips'], $d['income'], $d['expense'], $d['profit']];

}

include __DIR__ . '/_template.php';

