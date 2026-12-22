<?php

$reportTitle = 'Weekly Report';
$reportSlug = 'weekly';
$reportRoute = 'reports/weekly';
$stats = [

    'Trips'             => $summary['trips'] ?? 0,

    'Invoice Revenue'   => $summary['invoice_revenue'] ?? 0,

    'Payments Received' => $summary['payments_received'] ?? 0,

    'Trip Revenue'      => $summary['trip_revenue'] ?? 0,

    'Trip Expense'      => $summary['expense'] ?? 0,

    'Net Profit'        => $summary['profit'] ?? 0,

];

$columns = ['Date', 'Trips', 'Trip Revenue', 'Expense', 'Profit'];

$rows = [];

foreach ($dailyData ?? [] as $d) {

    $rows[] = [format_date($d['trip_date']), $d['trips'], $d['income'], $d['expense'], $d['profit']];

}

include __DIR__ . '/_template.php';

