<?php
$reportTitle = 'Diesel Report';
$reportSlug = 'diesel';
$reportRoute = 'reports/diesel';$stats = [
    'Purchase (L)' => $summary['purchase_litres'] ?? 0,
    'Purchase (₹)' => $summary['purchase_amount'] ?? 0,
    'Trip Usage (L)' => $summary['trip_litres'] ?? 0,
    'Trip Usage (₹)' => $summary['trip_amount'] ?? 0,
];
$columns = ['Date', 'Purchase Litres', 'Purchase Amount', 'Trip Litres', 'Trip Amount'];
$rows = [];
$purchaseMap = [];
foreach ($purchases ?? [] as $p) {
    $d = $p['purchase_date'];
    $purchaseMap[$d]['litres'] = ($purchaseMap[$d]['litres'] ?? 0) + $p['litres'];
    $purchaseMap[$d]['amount'] = ($purchaseMap[$d]['amount'] ?? 0) + $p['amount'];
}
$tripMap = [];
foreach ($tripUsage ?? [] as $t) {
    $tripMap[$t['trip_date']] = $t;
}
$dates = array_unique(array_merge(array_keys($purchaseMap), array_keys($tripMap)));
sort($dates);
foreach ($dates as $d) {
    $rows[] = [
        format_date($d),
        $purchaseMap[$d]['litres'] ?? 0,
        $purchaseMap[$d]['amount'] ?? 0,
        $tripMap[$d]['litres'] ?? 0,
        $tripMap[$d]['amount'] ?? 0,
    ];
}
include __DIR__ . '/_template.php';
