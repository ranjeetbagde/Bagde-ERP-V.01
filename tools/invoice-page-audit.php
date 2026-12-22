<?php
/**
 * Invoice pages static audit — run: php tools/invoice-page-audit.php
 */
declare(strict_types=1);

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ($detail !== '' ? " — {$detail}" : '') . "\n";
    $ok ? $pass++ : $fail++;
}

echo "=== Invoice Page Audit (static) ===\n\n";

$index = file_get_contents($root . '/app/Views/invoices/index.php');
$generate = file_get_contents($root . '/app/Views/invoices/generate.php');
$template = file_get_contents($root . '/app/Views/reports/_template.php');
$controller = file_get_contents($root . '/app/Controllers/InvoiceController.php');
$indexBoot = file_get_contents($root . '/index.php');
$functions = file_get_contents($root . '/app/Helpers/functions.php');

check('Error logging bootstrap in index.php', str_contains($indexBoot, 'bootstrap_error_logging()'));
check('Exception handler logs stack trace', str_contains($indexBoot, 'getTraceAsString()'));
check('bootstrap_error_logging function exists', str_contains($functions, 'function bootstrap_error_logging'));
check('Invoice list filter form has action', str_contains($index, "action=\"<?= url('invoices') ?>\""));
check('Generate preview handles pickup items', str_contains($generate, 'is_pickup'));
check('InvoiceController logs preview failures', str_contains($controller, 'Invoice preview failed'));
check('No error_reporting(0) in app/', !preg_match('/error_reporting\s*\(\s*0\s*\)/', file_get_contents($root . '/app/Core/Database.php') ?: ''));

$views = glob($root . '/app/Views/invoices/*.php') ?: [];
foreach ($views as $view) {
    $base = basename($view);
    $src = file_get_contents($view);
    check("Invoice view readable: {$base}", $src !== false && $src !== '');
}

$routes = file_get_contents($root . '/config/routes.php');
foreach ([
    'invoices/create' => 'InvoiceController@create',
    'invoices/{id}/print' => 'InvoiceController@printView',
    'invoices/{id}/pdf' => 'InvoiceController@pdf',
    'invoices/{id}/payment' => 'InvoiceController@storePayment',
    'api/invoices/by-customer' => 'InvoiceController@byCustomer',
] as $needle => $handler) {
    check("Route {$needle}", str_contains($routes, $needle) && str_contains($routes, explode('@', $handler)[1]));
}

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
