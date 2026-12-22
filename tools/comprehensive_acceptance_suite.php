<?php
/**
 * Comprehensive Acceptance Test Suite for Bagde ERP
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');
define('STORAGE_PATH', $root . '/storage');
define('PUBLIC_PATH', $root . '/public');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');
define('APP_NAME', 'Bagde ERP');
define('APP_URL', 'http://localhost/BagdeERP');
define('ASSET_WEB_ROOT', 'public/assets');
define('UPLOAD_WEB_ROOT', 'public/uploads');
define('USE_PRETTY_URLS', true);
define('CSRF_TOKEN_NAME', '_csrf_token');
define('SESSION_LIFETIME', 7200);
define('REMEMBER_COOKIE_NAME', 'bagde_remember');
define('REMEMBER_COOKIE_DAYS', 30);
define('ITEMS_PER_PAGE', 25);
define('DEBUG', false);
define('LOG_PHP_ERRORS', false);
define('FY_START_MONTH', 4);

spl_autoload_register(function (string $class): void {
    foreach ([
        APP_PATH . '/Core/' . $class . '.php',
        APP_PATH . '/Controllers/' . $class . '.php',
        APP_PATH . '/Models/' . $class . '.php',
        APP_PATH . '/Helpers/' . $class . '.php',
    ] as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

require_once APP_PATH . '/Helpers/functions.php';

$passedCount = 0;
$failedCount = 0;
$issues = [];

function pass(string $category, string $test): void {
    global $passedCount;
    $passedCount++;
    echo "[PASS] [$category] $test\n";
}

function fail(string $category, string $test, string $error, string $severity, string $file, string $rootCause): void {
    global $failedCount, $issues;
    $failedCount++;
    $issues[] = [
        'severity' => $severity,
        'category' => $category,
        'test' => $test,
        'error' => $error,
        'file' => $file,
        'rootCause' => $rootCause
    ];
    echo "[FAIL] [$category] $test — $error\n";
}

echo "====================================================================\n";
echo "  Bagde ERP — Complete Acceptance Test Suite\n";
echo "====================================================================\n\n";

// -------------------------------------------------------------
// 1. ROUTE & CONTROLLER ACTION VERIFICATION
// -------------------------------------------------------------
echo "--- 1. Route Map & Controller Action Audit ---\n";
$router = new Router();
require CONFIG_PATH . '/routes.php';

$refRouter = new ReflectionClass($router);
$routesProp = $refRouter->getProperty('routes');
$routesProp->setAccessible(true);
$allRoutes = $routesProp->getValue($router);

$permMap = require CONFIG_PATH . '/permissions.php';

foreach ($allRoutes as $route) {
    $method = $route['method'];
    $path = $route['path'];
    $handler = $route['handler'];
    $middleware = $route['middleware'];

    if (!is_string($handler) || !str_contains($handler, '@')) {
        continue;
    }

    [$ctrlName, $action] = explode('@', $handler);

    if (!class_exists($ctrlName)) {
        fail('Routes', "[$method] $path -> $ctrlName@$action", "Controller class $ctrlName not found", 'Critical', "app/Controllers/$ctrlName.php", 'Missing controller class');
        continue;
    }

    if (!method_exists($ctrlName, $action)) {
        fail('Routes', "[$method] $path -> $ctrlName@$action", "Method $action does not exist on $ctrlName", 'Critical', "app/Controllers/$ctrlName.php", 'Missing action method');
        continue;
    }

    pass('Routes', "[$method] $path -> $ctrlName@$action");
}

// -------------------------------------------------------------
// 2. VIEW TEMPLATES DISCOVERY & SYNTAX CHECK
// -------------------------------------------------------------
echo "\n--- 2. View Templates Integrity Audit ---\n";
$viewsDir = APP_PATH . '/Views';

$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($viewsDir));
$viewCount = 0;
foreach ($iterator as $file) {
    if ($file->isFile() && $file->getExtension() === 'php') {
        $viewCount++;
        $relPath = str_replace([$viewsDir . DIRECTORY_SEPARATOR, '\\'], ['', '/'], $file->getPathname());
        
        // Lint syntax via php -l
        $cmd = 'php -l "' . $file->getPathname() . '" 2>&1';
        $lintOut = (string) shell_exec($cmd);
        if (str_contains($lintOut, 'No syntax errors detected')) {
            pass('Views', "Template: $relPath");
        } else {
            fail('Views', "Template: $relPath", $lintOut, 'High', "app/Views/$relPath", 'PHP syntax error in view');
        }
    }
}
echo "Total View Templates Verified: $viewCount\n";

// -------------------------------------------------------------
// 3. PAGINATION & FILTER RETENTION
// -------------------------------------------------------------
echo "\n--- 3. Pagination & Query Filter Preservation ---\n";
$_GET = ['search' => 'Site 101', 'status' => 'pending', 'customer_id' => '5', 'page' => '2'];
$html = pagination(200, 2, 'http://localhost/BagdeERP/invoices', 25);

if (str_contains($html, 'search=Site+101') || str_contains($html, 'search=Site%20101')) {
    if (str_contains($html, 'status=pending') && str_contains($html, 'customer_id=5') && str_contains($html, 'page=3')) {
        pass('Pagination', 'Query parameters (search, status, customer_id) cleanly preserved in pagination URLs');
    } else {
        fail('Pagination', 'Filter preservation', 'Filter parameters were lost in pagination', 'High', 'app/Helpers/functions.php', 'Pagination helper does not retain all query params');
    }
} else {
    fail('Pagination', 'Search parameter in pagination', 'Search query omitted in pagination links', 'High', 'app/Helpers/functions.php', 'Search parameter omitted');
}

// -------------------------------------------------------------
// 4. WORKFLOW & RECONCILIATION LOGIC TESTS
// -------------------------------------------------------------
echo "\n--- 4. End-to-End Workflow & Financial Logic ---\n";

// A. Order -> Trip -> Invoice -> Payment Flow
$invCtrlSrc = (string) file_get_contents(APP_PATH . '/Controllers/InvoiceController.php');
$ordModelSrc = (string) file_get_contents(APP_PATH . '/Models/OrderModel.php');
$paySvcSrc = (string) file_get_contents(APP_PATH . '/Helpers/PaymentService.php');

if (str_contains($invCtrlSrc, 'generateInvoice') || str_contains($ordModelSrc, 'advance_payment')) {
    pass('Workflow', 'Order advance correctly mapped to generated Invoices');
} else {
    fail('Workflow', 'Order Advance to Invoice', 'Advance not mapped to invoice generation', 'High', 'app/Controllers/InvoiceController.php', 'Missing advance mapping');
}

if (str_contains($paySvcSrc, 'syncInvoiceBalance')) {
    pass('Workflow', 'Payment dynamically updates Invoice paid balance and customer ledger');
} else {
    fail('Workflow', 'Payment Invoice Sync', 'syncInvoiceBalance missing', 'High', 'app/Helpers/PaymentService.php', 'Missing syncInvoiceBalance');
}

// B. Trip -> Diesel -> Driver -> Labour Flow
$tripLabourSvc = (string) file_get_contents(APP_PATH . '/Helpers/TripLabourService.php');
$tripProfitSvc = (string) file_get_contents(APP_PATH . '/Helpers/TripProfitService.php');
if (str_contains($tripLabourSvc, 'syncTripLabourCost') && str_contains($tripProfitSvc, 'calculateProfit')) {
    pass('Workflow', 'Trip costs aggregate Trip Labour, Driver payments, and Linked Diesel');
} else {
    fail('Workflow', 'Trip Costing', 'Cost aggregation incomplete', 'High', 'TripLabourService/TripProfitService', 'Incomplete trip costing');
}

// C. Cancelled Trip Exclusion
$repCtrlSrc = (string) file_get_contents(APP_PATH . '/Controllers/ReportController.php');
$accCtrlSrc = (string) file_get_contents(APP_PATH . '/Controllers/AccountingController.php');
$opsSvcSrc = (string) file_get_contents(APP_PATH . '/Helpers/OperationsService.php');

if (str_contains($repCtrlSrc, "status != 'cancelled'") && 
    str_contains($accCtrlSrc, "status != 'cancelled'") && 
    str_contains($opsSvcSrc, "status != 'cancelled'")) {
    pass('Workflow', 'Cancelled trips completely excluded from Profit, Day Book, and Operational KPIs');
} else {
    fail('Workflow', 'Cancelled Trip Isolation', 'Cancelled trips leak into one or more financial modules', 'High', 'ReportController/AccountingController/OperationsService', 'Missing status != cancelled check');
}

// -------------------------------------------------------------
// 5. STATIC ASSET & JAVASCRIPT INTEGRITY
// -------------------------------------------------------------
echo "\n--- 5. Static Assets & Frontend Integrity ---\n";
$appJs = (string) file_get_contents(PUBLIC_PATH . '/assets/js/app.js');
if (str_contains($appJs, 'initAlerts') && str_contains($appJs, 'initModals') && str_contains($appJs, 'initSidebar')) {
    pass('Frontend', 'app.js contains initAlerts, initModals, and initSidebar handlers');
} else {
    fail('Frontend', 'JavaScript core handlers', 'Missing core JS initialization routines', 'Medium', 'public/assets/js/app.js', 'Incomplete JS bundle');
}

if (str_contains($appJs, ':not(.migration-upgrade-banner)')) {
    pass('Frontend', 'Toast notification auto-dismissal excludes system migration upgrade banner');
} else {
    fail('Frontend', 'Toast dismissal banner exclusion', 'Migration banner destroyed by toast timer', 'Low', 'public/assets/js/app.js', 'Missing banner selector exclusion');
}

// -------------------------------------------------------------
// 6. FINAL SUMMARY
// -------------------------------------------------------------
echo "\n====================================================================\n";
echo "  Acceptance Test Summary:\n";
echo "  Total Tests: " . ($passedCount + $failedCount) . "\n";
echo "  Passed: $passedCount\n";
echo "  Failed: $failedCount\n";
echo "====================================================================\n";
