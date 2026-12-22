<?php

$reportTitle = 'Monthly Report — ' . ($month ?? date('Y-m'));

$reportSlug = 'monthly';
$reportRoute = 'reports/monthly';
$stats = [

    'Trips'             => $summary['trips'] ?? 0,

    'Invoice Revenue'   => $summary['invoice_revenue'] ?? 0,

    'Payments Received' => $summary['payments_received'] ?? 0,

    'Trip Revenue'      => $summary['trip_revenue'] ?? 0,

    'Net Profit'        => $summary['profit'] ?? 0,

    'Outstanding'       => $summary['outstanding'] ?? 0,

    'Orders'            => $summary['orders'] ?? 0,

];

$columns = ['Date', 'Trips', 'Trip Revenue', 'Profit'];

$rows = [];

foreach ($dailyData ?? [] as $d) {

    $rows[] = [format_date($d['trip_date']), $d['trips'], $d['income'], $d['profit']];

}

include __DIR__ . '/_template.php';

