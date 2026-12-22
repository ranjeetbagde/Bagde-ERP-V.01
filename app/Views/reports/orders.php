<?php
$reportTitle = 'Orders Report';
$reportSlug = 'orders';
$reportRoute = 'reports/orders';$stats = [
    'Orders'  => $summary['total_orders'] ?? 0,
    'Amount'  => $summary['total_amount'] ?? 0,
    'Received' => $summary['received'] ?? 0,
    'Balance' => $summary['balance'] ?? 0,
];
$columns = ['Order No', 'Date', 'Customer', 'Material', 'Qty', 'Completed', 'Remaining', 'Net Amount', 'Received', 'Balance', 'Status'];
$rows = [];
foreach ($orders ?? [] as $o) {
    $rows[] = [
        $o['order_no'], format_date($o['order_date']), $o['customer_name'], $o['material_name'],
        $o['quantity'], $o['trips_completed'], $o['trips_remaining'],
        $o['net_amount'], $o['amount_received'], $o['balance_amount'], ucfirst($o['status']),
    ];
}
include __DIR__ . '/_template.php';
