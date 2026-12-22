<?php

$reportTitle = 'Yearly Report — ' . ($year ?? date('Y'));

$reportSlug = 'yearly';
$reportRoute = 'reports/yearly';
$stats = [

    'Trips'             => $summary['trips'] ?? 0,

    'Invoice Revenue'   => $summary['invoice_revenue'] ?? 0,

    'Payments Received' => $summary['payments_received'] ?? 0,

    'Trip Revenue'      => $summary['trip_revenue'] ?? 0,

    'Net Profit'        => $summary['profit'] ?? 0,

    'Outstanding'       => $summary['outstanding'] ?? 0,

    'Orders'            => $summary['orders'] ?? 0,

];

$columns = ['Month', 'Trips', 'Trip Revenue', 'Expense', 'Profit'];

$rows = [];

foreach ($monthlyData ?? [] as $m) {

    $rows[] = [$m['month'], $m['trips'], $m['income'], $m['expense'], $m['profit']];

}

include __DIR__ . '/_template.php';

