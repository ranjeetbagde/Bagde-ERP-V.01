<?php
/**
 * P0-3 Payment Integrity UI regression — static checks.
 * Run: php tools/p0-payment-integrity-ui-regression.php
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

echo "=== P0-3 Payment Integrity UI Regression ===\n\n";

$routes = file_get_contents($root . '/config/routes.php');
$perms = file_get_contents($root . '/config/permissions.php');
$controller = file_get_contents($root . '/app/Controllers/PaymentIntegrityController.php');
$view = file_get_contents($root . '/app/Views/accounting/payment-integrity.php');
$service = file_get_contents($root . '/app/Helpers/PaymentCorrectionIntegrityService.php');
$nav = file_get_contents($root . '/app/Views/accounting/_nav.php');

check('1. Repair route exists (POST)', str_contains($routes, "post('accounting/payment-integrity/repair'"));
check('2. Index route exists (GET)', str_contains($routes, "get('accounting/payment-integrity'"));
check('3. POST route not GET repair', !preg_match("/get\s*\(\s*'accounting\/payment-integrity\/repair'/", $routes));
check('4. Permission index', str_contains($perms, 'PaymentIntegrityController@index'));
check('5. Permission repair', str_contains($perms, 'PaymentIntegrityController@repair'));
check('6. CSRF check in repair', str_contains($controller, 'validateCsrf()'));
check('7. Confirmation YES check', str_contains($controller, "confirm !== 'YES'") || str_contains($controller, '!== \'YES\''));
check('8. Payment ID validation', str_contains($controller, 'payment_id') && str_contains($controller, 'paymentId <= 0'));
check('9. Reason min length', str_contains($controller, 'mb_strlen($reason) < 10'));
check('10. buildRepairPlan in service', str_contains($service, 'function buildRepairPlan'));
check('11. applyRepair in service', str_contains($service, 'function applyRepair'));
check('12. Uses completePartialPaymentReversal', str_contains($service, 'completePartialPaymentReversal'));
check('13. Schema validation', str_contains($service, 'assertRepairSchema'));
check('14. Error logging on failure', str_contains($controller, 'error_log'));
check('15. Success redirect', str_contains($controller, 'flashRedirect'));
check('16. View uses url() for repair action', str_contains($view, "url('accounting/payment-integrity/repair')"));
check('17. cPanel hidden url on repair form', str_contains($view, 'report_route_hidden_input'));
check('18. CSRF field in repair form', str_contains($view, 'CSRF::field()'));
check('19. payment_id hidden field', str_contains($view, 'name="payment_id"'));
check('20. Nav tab exists', str_contains($nav, 'payment-integrity'));
check('21. Idempotent synced message', str_contains($service, 'already synchronized'));
check('22. Non-payment rejection message', str_contains($service, 'not a repairable payment transaction'));
check('23. No GET repair in view', !str_contains($view, "method=\"GET\" action=\"<?= url('accounting/payment-integrity/repair')"));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
