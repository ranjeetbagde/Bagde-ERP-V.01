<?php
/**
 * P0 Customer Repair route regression — static checks for accounting/customer-repair 500 fix.
 * Run: php tools/p0-customer-repair-route-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail;
    if ($ok) {
        echo "[PASS] {$name}\n";
        $pass++;
    } else {
        echo "[FAIL] {$name}" . ($detail !== '' ? " — {$detail}" : '') . "\n";
        $fail++;
    }
}

function projectHas(string $needle): bool
{
    global $root;
    $dirs = [
        $root . '/config',
        $root . '/app/Controllers',
        $root . '/app/Views',
        $root . '/app/Helpers',
        $root . '/tools',
    ];
    foreach ($dirs as $dir) {
        if (!is_dir($dir)) {
            continue;
        }
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir));
        foreach ($it as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $content = file_get_contents($file->getPathname());
            if ($content !== false && str_contains($content, $needle)) {
                return true;
            }
        }
    }
    return false;
}

echo "=== P0 Customer Repair Route Regression ===\n\n";

$routes = file_get_contents($root . '/config/routes.php');
$perms = file_get_contents($root . '/config/permissions.php');
$controller = file_get_contents($root . '/app/Controllers/CustomerAccountingRepairController.php');
$view = file_get_contents($root . '/app/Views/accounting/customer-repair.php');
$service = file_get_contents($root . '/app/Helpers/CustomerAccountingReconciliationService.php');
$nav = file_get_contents($root . '/app/Views/accounting/_nav.php');
$piController = file_get_contents($root . '/app/Controllers/PaymentIntegrityController.php');
$piRoutes = $routes;

check('1. customer-repair GET route exists', str_contains($routes, "get('accounting/customer-repair'"));
check('2. customer-repair POST apply route exists', str_contains($routes, "post('accounting/customer-repair/apply'"));
check('3. Controller file exists', is_file($root . '/app/Controllers/CustomerAccountingRepairController.php'));
check('4. View file exists', is_file($root . '/app/Views/accounting/payment-integrity.php') && is_file($root . '/app/Views/accounting/customer-repair.php'));
check('5. Controller index method exists', str_contains($controller, 'function index()'));
check('6. Controller apply method exists', str_contains($controller, 'function apply()'));
check('7. Permission index mapped', str_contains($perms, 'CustomerAccountingRepairController@index'));
check('8. Permission apply mapped', str_contains($perms, 'CustomerAccountingRepairController@apply'));
check('9. CSRF on apply', str_contains($controller, 'validateCsrf()'));
check('10. Apply is POST-only (no GET apply route)', !preg_match("/get\s*\(\s*'accounting\/customer-repair\/apply'/", $routes));
check('11. No auto-scan on bare GET', str_contains($controller, 'array_key_exists(\'customer_id\', $_GET)'));
check('12. advance_received in invoice SELECT', str_contains($service, 'advance_received FROM invoices'));
check('13. scanAllCustomers skips error analysis', str_contains($service, "isset(\$analysis['error'])"));
check('14. Nav customer-repair link', str_contains($nav, 'accounting/customer-repair'));
check('15. Nav payment-integrity link', str_contains($nav, 'accounting/payment-integrity'));
check('16. Payment Integrity GET route', str_contains($piRoutes, "get('accounting/payment-integrity'"));
check('17. Payment Integrity POST repair route', str_contains($piRoutes, "post('accounting/payment-integrity/repair'"));
check('18. PaymentIntegrityController exists', is_file($root . '/app/Controllers/PaymentIntegrityController.php'));
check('19. PaymentIntegrity repair POST method', str_contains($piController, 'function repair()'));
check('20. View uses url() helper', str_contains($view, "url('accounting/customer-repair')"));
check('21. cPanel hidden input on GET form', str_contains($view, "report_route_hidden_input('accounting/customer-repair')"));
check('22. cPanel hidden input on apply form', str_contains($view, "report_route_hidden_input('accounting/customer-repair/apply')"));
check('23. Error logging in controller index', str_contains($controller, 'CustomerAccountingRepairController@index'));
check('24. Service reconcile class exists', is_file($root . '/app/Helpers/CustomerAccountingReconciliationService.php'));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
