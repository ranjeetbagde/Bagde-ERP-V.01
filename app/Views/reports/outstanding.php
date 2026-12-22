<?php
$reportTitle = 'Outstanding Report';
$reportSlug = 'outstanding';
$reportRoute = 'reports/outstanding';
$hideDateFilter = true;$stats = [
    'Customer Outstanding'  => $summary['customer_total'] ?? 0,
    'Invoice Outstanding'   => $summary['invoice_outstanding'] ?? 0,
    'Labour Outstanding'    => $summary['labour_total'] ?? 0,
    'Driver Outstanding'    => $summary['driver_total'] ?? 0,
];
$columns = ['Type', 'Name', 'Mobile', 'Balance'];
$rows = [];
foreach ($customers ?? [] as $c) {
    $rows[] = ['Customer', $c['name'], $c['mobile'] ?? '-', $c['current_balance']];
}
foreach ($labours ?? [] as $l) {
    $rows[] = ['Labour', $l['name'], $l['mobile'] ?? '-', $l['current_balance']];
}
foreach ($drivers ?? [] as $d) {
    $rows[] = ['Driver', $d['name'], $d['mobile'] ?? '-', $d['current_balance']];
}
include __DIR__ . '/_template.php';
