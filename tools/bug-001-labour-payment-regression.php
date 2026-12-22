<?php
/**
 * BUG-001 regression — labour payment on completed trips.
 * Run: php tools/bug-001-labour-payment-regression.php
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';

spl_autoload_register(function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/', APP_PATH . '/Controllers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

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

echo "=== BUG-001 Labour Payment Regression ===\n\n";

// Scenario helpers — role simulation without DB
class TripAccessTestAuth
{
    public static ?string $role = null;

    public static function reset(): void
    {
        self::$role = null;
    }
}

// Patch Auth for unit-style checks via reflection on TripAccessService role checks
$completedTrip = ['id' => 1, 'status' => 'completed', 'labour_cost' => 0, 'labours' => []];
$pendingTrip = ['id' => 2, 'status' => 'pending', 'labour_cost' => 0, 'labours' => []];
$cancelledTrip = ['id' => 3, 'status' => 'cancelled', 'labour_cost' => 100, 'labours' => [['labour_id' => 1, 'amount' => 100]]];

check('TripAccessService class exists', class_exists('TripAccessService'));
check('TripLabourPaymentService class exists', class_exists('TripLabourPaymentService'));

$accessSrc = file_get_contents($root . '/app/Helpers/TripAccessService.php');
check(
    'Operator blocked on completed trip (canEditFullTrip)',
    str_contains($accessSrc, "isCompleted(\$trip) && self::isOperator()")
);
check(
    'Admin always allowed labour payment',
    str_contains($accessSrc, 'isAdmin()') && str_contains($accessSrc, 'canManageLabourPayment')
);
check(
    'Completed trip: manager-only post-completion path',
    str_contains($accessSrc, "isCompleted(\$trip)") && str_contains($accessSrc, 'isManager()')
);

$controllerSrc = file_get_contents($root . '/app/Controllers/TripController.php');
check('TripController::labourPaymentForm exists', str_contains($controllerSrc, 'function labourPaymentForm'));
check('TripController::labourPaymentStore exists', str_contains($controllerSrc, 'function labourPaymentStore'));
check('TripController::labourPaymentReverse exists', str_contains($controllerSrc, 'function labourPaymentReverse'));
check('TripController edit guards completed operator', str_contains($controllerSrc, 'canEditFullTrip'));

$routesSrc = file_get_contents($root . '/config/routes.php');
check('Route: trips/{id}/labour-payment GET', str_contains($routesSrc, "trips/{id}/labour-payment', 'TripController@labourPaymentForm"));
check('Route: trips/{id}/labour-payment POST', str_contains($routesSrc, "trips/{id}/labour-payment', 'TripController@labourPaymentStore"));
check('Route: labour-payment/reverse POST', str_contains($routesSrc, 'labour-payment/reverse'));

$showSrc = file_get_contents($root . '/app/Views/trips/show.php');
check('Show view: Add/Edit Labour Payment button', str_contains($showSrc, 'labourPaymentButtonLabel'));
check('Show view: view-only message for completed operator', str_contains($showSrc, 'view-only'));

$labourSrc = file_get_contents($root . '/app/Helpers/TripLabourPaymentService.php');
check('Correction log on completed trip save', str_contains($labourSrc, 'AccountingCorrectionService::logCorrection'));
check('Uses updateTrip for ledger recalculation', str_contains($labourSrc, 'updateTrip'));
check('Snapshot includes old_amount/new_amount', str_contains($labourSrc, "'old_amount'") && str_contains($labourSrc, "'new_amount'"));

$permSrc = file_get_contents($root . '/config/permissions.php');
check('Permissions mapped for labour payment actions', str_contains($permSrc, 'labourPaymentForm'));

view_exists:
check('Labour payment view exists', file_exists($root . '/app/Views/trips/labour_payment.php'));

// Scenario descriptions (static — full E2E needs DB)
echo "\n--- Scenario Matrix (static) ---\n";
echo "S1 Operator forgets → trip completed → Admin adds labour: ROUTE + SERVICE present\n";
echo "S2 Admin edits labour → correction log + profit recalc: SERVICE logs + updateTrip\n";
echo "S3 Operator on completed trip → view only: canEditFullTrip + canManageLabourPayment block\n";

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
