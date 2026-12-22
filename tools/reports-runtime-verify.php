<?php
/**
 * Reports runtime verification — authenticated HTTP session (mirrors browser Generate).
 *
 * Usage (on server or machine with PHP + network):
 *   set BAGDE_BASE_URL=https://erp.bagdeenterprises.in
 *   set BAGDE_TEST_EMAIL=your@email.com
 *   set BAGDE_TEST_PASSWORD=yourpassword
 *   php tools/reports-runtime-verify.php
 *
 * Exit 0 only when every report PASSes.
 */
declare(strict_types=1);

$baseUrl = rtrim(getenv('BAGDE_BASE_URL') ?: 'https://erp.bagdeenterprises.in', '/');
$email = getenv('BAGDE_TEST_EMAIL') ?: '';
$password = getenv('BAGDE_TEST_PASSWORD') ?: '';
$cookieJar = sys_get_temp_dir() . '/bagde_reports_runtime_' . md5($baseUrl) . '.txt';

if ($email === '' || $password === '') {
    fwrite(STDERR, "ERROR: Set BAGDE_TEST_EMAIL and BAGDE_TEST_PASSWORD environment variables.\n");
    exit(2);
}

/** @return array{status:int, headers:array<string,string>, body:string, effective_url:string, redirect_chain:list<string>} */
function httpRequest(string $method, string $url, ?string $postBody = null, ?string $cookieFile = null, array $headers = []): array
{
    $ch = curl_init($url);
    $responseHeaders = [];
    $redirectChain = [];

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 10,
        CURLOPT_HEADER         => false,
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_HEADERFUNCTION => static function ($curl, string $header) use (&$responseHeaders, &$redirectChain): int {
            if (preg_match('/^HTTP\/[\d.]+\s+(\d+)/', $header, $m)) {
                $responseHeaders['status'] = (int) $m[1];
            }
            if (stripos($header, 'Location:') === 0) {
                $redirectChain[] = trim(substr($header, 9));
            }
            return strlen($header);
        },
    ]);

    if ($cookieFile) {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }

    if ($postBody !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $postBody);
    }

    $body = (string) curl_exec($ch);
    $effective = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [
        'status'         => $status,
        'headers'        => $responseHeaders,
        'body'           => $body,
        'effective_url'  => $effective,
        'redirect_chain' => $redirectChain,
    ];
}

function extractCsrf(string $html): string
{
    return preg_match('/name="_csrf_token"\s+value="([^"]+)"/', $html, $m) ? $m[1] : '';
}

function extractFormAction(string $html): string
{
    if (preg_match('/<form[^>]+method="GET"[^>]+action="([^"]+)"/i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES);
    }
    if (preg_match('/<form[^>]+action="([^"]+)"[^>]+method="GET"/i', $html, $m)) {
        return html_entity_decode($m[1], ENT_QUOTES);
    }

    return '';
}

function urlHasRoute(string $url, string $route): bool
{
    $route = ltrim($route, '/');
    if (str_contains($url, 'url=' . rawurlencode($route)) || str_contains($url, 'url=' . $route)) {
        return true;
    }
    if (str_contains($url, '/' . $route)) {
        return true;
    }

    return false;
}

function isDashboardUrl(string $url): bool
{
    return (bool) preg_match('#(?:url=|/)dashboard(?:[/?&#]|$)#i', $url);
}

function pageTitle(string $html): string
{
    return preg_match('/<title>([^<]+)<\/title>/i', $html, $m) ? trim($m[1]) : '';
}

function buildSubmitUrl(string $baseUrl, string $route, array $params): string
{
    $query = array_merge(['url' => $route], $params);

    return rtrim($baseUrl, '/') . '/index.php?' . http_build_query($query);
}

$reports = [
    'Daily' => [
        'route'       => 'reports/daily',
        'controller'  => 'ReportController@daily',
        'params'      => ['date' => '2026-01-15'],
        'title_match' => 'Daily Report',
    ],
    'Weekly' => [
        'route'       => 'reports/weekly',
        'controller'  => 'ReportController@weekly',
        'params'      => ['week_start' => '2026-01-06', 'week_end' => '2026-01-12'],
        'title_match' => 'Weekly Report',
    ],
    'Monthly' => [
        'route'       => 'reports/monthly',
        'controller'  => 'ReportController@monthly',
        'params'      => ['month' => '2026-01'],
        'title_match' => 'Monthly Report',
    ],
    'Yearly' => [
        'route'       => 'reports/yearly',
        'controller'  => 'ReportController@yearly',
        'params'      => ['year' => '2025'],
        'title_match' => 'Yearly Report',
    ],
    'Customer' => [
        'route'       => 'reports/customer',
        'controller'  => 'ReportController@customer',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        'title_match' => 'Customer Report',
    ],
    'Trip' => [
        'route'       => 'reports/trip',
        'controller'  => 'ReportController@trip',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        'title_match' => 'Trip Report',
    ],
    'Expense' => [
        'route'       => 'reports/expense',
        'controller'  => 'ReportController@expense',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        'title_match' => 'Expense Report',
    ],
    'Profit' => [
        'route'       => 'reports/profit',
        'controller'  => 'ReportController@profit',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31'],
        'title_match' => 'Profit Report',
    ],
    'Outstanding' => [
        'route'       => 'reports/outstanding',
        'controller'  => 'ReportController@outstanding',
        'params'      => [],
        'title_match' => 'Outstanding Report',
    ],
    'Delivery Workflow' => [
        'route'       => 'reports/company-delivery',
        'controller'  => 'ReportController@companyDeliveryOrders',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31', 'period' => 'custom'],
        'title_match' => 'Company Delivery',
    ],
    'Reconciliation' => [
        'route'       => 'reports/reconciliation',
        'controller'  => 'AccountingController@reconciliation',
        'params'      => ['from' => '2026-01-01', 'to' => '2026-01-31', 'period' => 'custom'],
        'title_match' => 'Reconciliation',
    ],
];

@unlink($cookieJar);

echo "=== Reports Runtime Verification ===\n";
echo "Base URL: {$baseUrl}\n\n";

$loginPage = httpRequest('GET', $baseUrl . '/index.php?url=login', null, $cookieJar);
$csrf = extractCsrf($loginPage['body']);
if ($csrf === '') {
    echo "FAIL Login page — CSRF token not found (HTTP {$loginPage['status']})\n";
    exit(1);
}

$postBody = http_build_query([
    '_csrf_token' => $csrf,
    'email'       => $email,
    'password'    => $password,
]);
$loginResult = httpRequest('POST', $baseUrl . '/index.php?url=login', $postBody, $cookieJar);

if (str_contains($loginResult['body'], 'Invalid email or password') || str_contains(pageTitle($loginResult['body']), 'Login')) {
    echo "FAIL Authentication — invalid credentials or login did not succeed.\n";
    echo "Final URL: {$loginResult['effective_url']}\n";
    exit(1);
}

echo "PASS Authentication — session established.\n";
echo "Post-login URL: {$loginResult['effective_url']}\n\n";

$pass = 0;
$fail = 0;
$results = [];

foreach ($reports as $name => $cfg) {
    $route = $cfg['route'];
    $beforeUrl = $baseUrl . '/index.php?url=' . rawurlencode($route);
    $initial = httpRequest('GET', $beforeUrl, null, $cookieJar);

    $formAction = extractFormAction($initial['body']);
    $hasHiddenUrl = str_contains($initial['body'], 'name="url" value="' . $route . '"')
        || str_contains($initial['body'], "name=\"url\" value=\"{$route}\"");

    if ($formAction === '') {
        $formAction = $beforeUrl;
    }

    $submitParams = $cfg['params'];
    $submitUrl = buildSubmitUrl($baseUrl, $route, $submitParams);
    $after = httpRequest('GET', $submitUrl, null, $cookieJar);

    $title = pageTitle($after['body']);
    $routeOk = urlHasRoute($after['effective_url'], $route);
    $dashboardHit = isDashboardUrl($after['effective_url']) || str_contains($title, 'Dashboard');
    $titleOk = stripos($title, $cfg['title_match']) !== false;
    $ok = $after['status'] === 200 && $routeOk && !$dashboardHit && $titleOk;

    $results[] = [
        'name'            => $name,
        'pass'            => $ok,
        'before_url'      => $beforeUrl,
        'submit_url'      => $submitUrl,
        'after_url'       => $after['effective_url'],
        'route'           => $route,
        'controller'      => $cfg['controller'],
        'http_status'     => $after['status'],
        'redirect_chain'  => $after['redirect_chain'],
        'form_action'     => $formAction,
        'hidden_url'      => $hasHiddenUrl,
        'final_title'     => $title,
        'dashboard_hit'   => $dashboardHit,
    ];

    echo str_repeat('-', 72) . "\n";
    echo ($ok ? 'PASS' : 'FAIL') . " {$name}\n";
    echo "  Route:           {$route}\n";
    echo "  Controller:      {$cfg['controller']}\n";
    echo "  URL before:      {$beforeUrl}\n";
    echo "  Form action:     {$formAction}\n";
    echo "  Submit URL:      {$submitUrl}\n";
    echo "  URL after:       {$after['effective_url']}\n";
    echo "  HTTP status:     {$after['status']}\n";
    echo "  Redirect chain:  " . ($after['redirect_chain'] === [] ? '(none)' : implode(' → ', $after['redirect_chain'])) . "\n";
    echo "  Final title:     {$title}\n";
    echo "  Dashboard hit:   " . ($dashboardHit ? 'YES' : 'no') . "\n";

    $ok ? $pass++ : $fail++;
}

echo str_repeat('-', 72) . "\n";
echo "\nSummary: {$pass} passed, {$fail} failed, " . count($reports) . " total\n";

$reportPath = dirname(__DIR__) . '/docs/REPORTS_RUNTIME_VERIFICATION_REPORT.md';
file_put_contents($reportPath, buildMarkdownReport($baseUrl, $results, $pass, $fail));
echo "Report written: {$reportPath}\n";

exit($fail > 0 ? 1 : 0);

/** @param list<array<string, mixed>> $results */
function buildMarkdownReport(string $baseUrl, array $results, int $pass, int $fail): string
{
    $lines = [
        '# Reports Runtime Verification Report',
        '',
        '**Generated:** ' . date('Y-m-d H:i:s'),
        '**Base URL:** ' . $baseUrl,
        '**Method:** Authenticated HTTP session (Generate submit simulation)',
        '',
        '## Summary',
        '',
        '| Passed | Failed | Total |',
        '|--------|--------|-------|',
        '| ' . $pass . ' | ' . $fail . ' | ' . count($results) . ' |',
        '',
        '## Results',
        '',
        '| Report | Result | HTTP | Final URL | Dashboard? | Title |',
        '|--------|--------|------|-----------|------------|-------|',
    ];

    foreach ($results as $r) {
        $lines[] = sprintf(
            '| %s | %s | %d | `%s` | %s | %s |',
            $r['name'],
            $r['pass'] ? 'PASS' : 'FAIL',
            $r['http_status'],
            $r['after_url'],
            $r['dashboard_hit'] ? 'YES' : 'no',
            $r['final_title']
        );
    }

    $lines[] = '';
    $lines[] = '## Detail';
    $lines[] = '';

    foreach ($results as $r) {
        $lines[] = '### ' . $r['name'] . ' — ' . ($r['pass'] ? 'PASS' : 'FAIL');
        $lines[] = '';
        $lines[] = '- **Route:** `' . $r['route'] . '`';
        $lines[] = '- **Controller:** `' . $r['controller'] . '`';
        $lines[] = '- **URL before:** `' . $r['before_url'] . '`';
        $lines[] = '- **Form action:** `' . $r['form_action'] . '`';
        $lines[] = '- **Submit URL:** `' . $r['submit_url'] . '`';
        $lines[] = '- **URL after:** `' . $r['after_url'] . '`';
        $lines[] = '- **HTTP status:** ' . $r['http_status'];
        $lines[] = '- **Redirect chain:** ' . ($r['redirect_chain'] === [] ? '(none)' : implode(' → ', $r['redirect_chain']));
        $lines[] = '- **Hidden url field:** ' . ($r['hidden_url'] ? 'yes' : 'no');
        $lines[] = '- **Final title:** ' . $r['final_title'];
        $lines[] = '';
    }

    return implode("\n", $lines) . "\n";
}
