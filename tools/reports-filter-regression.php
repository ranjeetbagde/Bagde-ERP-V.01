<?php
/**
 * Reports filter routing regression — run: php tools/reports-filter-regression.php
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

echo "=== Reports Filter Regression (static) ===\n\n";

$template = file_get_contents($root . '/app/Views/reports/_template.php');
check('Report template form has explicit action', str_contains($template, "action=\"' . e(\$formAction) . '\""));
check('Report template uses url() for report route', str_contains($template, '$formAction = url($reportRoute)'));
check('Report template has cPanel hidden url fallback', str_contains($template, 'report_route_hidden_input'));
check('Report template has daily date filter', str_contains($template, 'name="date"'));
check('Report template has weekly filters', str_contains($template, 'week_start') && str_contains($template, 'week_end'));
check('Report template has monthly filter', str_contains($template, 'name="month"'));
check('Report template has yearly filter', str_contains($template, 'name="year"'));
check('Empty state says No records found', str_contains($template, 'No records found'));
check('Export uses report_filter_query', str_contains($template, 'report_filter_query'));

$delivery = file_get_contents($root . '/app/Views/reports/delivery_workflow.php');
check('Delivery workflow form has url() action', str_contains($delivery, 'action="<?= url($route) ?>"'));
check('Delivery workflow has hidden url fallback', str_contains($delivery, 'report_route_hidden_input'));
check('Delivery workflow Generate button', str_contains($delivery, 'Generate'));

$index = file_get_contents($root . '/app/Views/reports/index.php');
check('Reports index expense -> reports/expense', !str_contains($index, 'accounting/expenses'));
check('Reports index profit card uses reports route', !preg_match("/'profit'.*'accounting'/", $index));
check('Reports index reconciliation -> reports/reconciliation', str_contains($index, 'reports/reconciliation'));

$reportViews = glob($root . '/app/Views/reports/*.php') ?: [];
foreach ($reportViews as $file) {
    $base = basename($file);
    if (in_array($base, ['_template.php', 'index.php', 'delivery_workflow.php'], true)) {
        continue;
    }
    $src = file_get_contents($file);
    check("{$base} declares reportRoute", str_contains($src, '$reportRoute = '));
}

$functions = file_get_contents($root . '/app/Helpers/functions.php');
check('report_route_hidden_input helper', str_contains($functions, 'function report_route_hidden_input'));
check('reports_context_route helper', str_contains($functions, 'function reports_context_route'));

$accountFilter = file_get_contents($root . '/app/Views/accounting/_filter-bar.php');
check('Accounting filter form uses url() action', str_contains($accountFilter, 'action="<?= url($route) ?>"'));
check('Accounting filter hidden url fallback', str_contains($accountFilter, 'report_route_hidden_input'));

$controller = file_get_contents($root . '/app/Core/Controller.php');
check('Controller reports context safety net', str_contains($controller, 'isReportsContext()'));
check('Controller uses reports_context_route()', str_contains($controller, 'reports_context_route()'));

$js = file_get_contents($root . '/public/assets/js/app.js');
check('Global search stays on reports page', str_contains($js, 'isReportsPage()') && str_contains($js, 'getReportsPageRoute()'));
check('Reports search preserves filter params', str_contains($js, 'week_start'));

$reportController = file_get_contents($root . '/app/Controllers/ReportController.php');
check('ReportController has no dashboard redirect', !preg_match('/redirect\s*\(\s*[\'"]dashboard/', $reportController));

echo "\n=== Results: {$pass} passed, {$fail} failed ===\n";
exit($fail > 0 ? 1 : 0);
