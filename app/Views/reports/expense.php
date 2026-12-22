<?php
$reportTitle = 'Expense Report';
$reportSlug = 'expense';
$reportRoute = 'reports/expense';$stats = ['Total Expenses' => array_sum(array_column($expenses ?? [], 'amount'))];
$columns = ['Date', 'Category', 'Description', 'Mode', 'Amount'];
$rows = [];
foreach ($expenses ?? [] as $e) {
    $rows[] = [format_date($e['expense_date']), $e['category_name'], $e['description'], ucfirst($e['payment_mode']), $e['amount']];
}
include __DIR__ . '/_template.php';
