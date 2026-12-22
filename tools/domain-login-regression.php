<?php
/**
 * Login redirect / domain regression — static + simulated request checks.
 * Run: php tools/domain-login-regression.php
 * Optional live probe: php tools/domain-login-regression.php --live
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$pass = 0;
$fail = 0;
$live = in_array('--live', $argv ?? [], true);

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

/** Bootstrap helpers with a synthetic legacy production config. */
function bootstrap_legacy_erp_request(): void
{
    $_SERVER['HTTP_HOST'] = 'erp.bagdeenterprises.in';
    $_SERVER['HTTPS'] = 'on';
    $_SERVER['REQUEST_URI'] = '/dashboard';
    $_SERVER['SCRIPT_NAME'] = '/index.php';

    if (!defined('APP_URL')) {
        define('APP_URL', 'https://bagdeenterprises.in');
    }
    if (!defined('APP_BASE_PATH')) {
        define('APP_BASE_PATH', '');
    }
    if (!defined('APP_TRUSTED_HOSTS')) {
        define('APP_TRUSTED_HOSTS', 'erp.bagdeenterprises.in');
    }
    if (!defined('USE_PRETTY_URLS')) {
        define('USE_PRETTY_URLS', true);
    }

    require_once dirname(__DIR__) . '/app/Helpers/functions.php';
}

echo "=== Domain Login Redirect Regression ===\n\n";

$functions = file_get_contents($root . '/app/Helpers/functions.php');
$auth = file_get_contents($root . '/app/Core/Auth.php');
$authController = file_get_contents($root . '/app/Controllers/AuthController.php');
$prodExample = file_get_contents($root . '/config/config.production.example.php');

// Architecture
check('app_effective_host() exists', str_contains($functions, 'function app_effective_host'));
check('app_trusted_hosts() exists', str_contains($functions, 'function app_trusted_hosts'));
check('app_route_from_request_uri() exists', str_contains($functions, 'function app_route_from_request_uri'));
check('app_url() uses app_effective_host()', str_contains($functions, 'app_effective_host()'));

// Auth never emits absolute redirect URLs
check('resolveRedirectTarget delegates to app_route_from_request_uri', str_contains($auth, 'app_route_from_request_uri'));
check('AuthController login does not header() absolute URLs', !preg_match('/str_starts_with\(\$target,\s*[\'"]http/', $authController));
check('requireGuest always uses url() helper', str_contains($auth, "header('Location: ' . url(\$target))"));

// Production template
check('APP_TRUSTED_HOSTS in production example', str_contains($prodExample, "define('APP_TRUSTED_HOSTS'"));
check('Production APP_URL is erp subdomain', str_contains($prodExample, "define('APP_URL', 'https://erp.bagdeenterprises.in')"));

// Simulated legacy config: APP_URL apex, request on erp subdomain
bootstrap_legacy_erp_request();

$appUrl = app_url();
check('Legacy APP_URL + erp host → app_url() uses erp subdomain', str_starts_with($appUrl, 'https://erp.bagdeenterprises.in'), $appUrl);

$loginUrl = url('login');
check("url('login') stays on erp subdomain", str_starts_with($loginUrl, 'https://erp.bagdeenterprises.in/'), $loginUrl);

$dashboardUrl = url('dashboard');
check("url('dashboard') stays on erp subdomain", str_starts_with($dashboardUrl, 'https://erp.bagdeenterprises.in/'), $dashboardUrl);

$reportsUrl = url('reports/daily');
check("url('reports/daily') stays on erp subdomain", str_starts_with($reportsUrl, 'https://erp.bagdeenterprises.in/'), $reportsUrl);

check('app_route_from_request_uri empty → dashboard', app_route_from_request_uri('') === 'dashboard');
check('app_route_from_request_uri /dashboard → dashboard', app_route_from_request_uri('/dashboard') === 'dashboard');
check(
    'app_route_from_request_uri index.php?url=reports/daily',
    app_route_from_request_uri('/index.php?url=reports/daily') === 'reports/daily'
);
check(
    'Cross-host absolute redirect blocked',
    app_route_from_request_uri('https://bagdeenterprises.in/dashboard') === 'dashboard'
);
check(
    'Same-host absolute redirect → relative route',
    app_route_from_request_uri('https://erp.bagdeenterprises.in/invoices/create') === 'invoices/create'
);

// Auth class needs autoload stub for resolveRedirectTarget
spl_autoload_register(static function (string $class): void {
    if ($class === 'Auth') {
        require_once dirname(__DIR__) . '/app/Core/Auth.php';
    }
});

check('Auth::resolveRedirectTarget /dashboard → dashboard', Auth::resolveRedirectTarget('/dashboard') === 'dashboard');
check(
    'Auth::resolveRedirectTarget blocks apex absolute URL',
    Auth::resolveRedirectTarget('https://bagdeenterprises.in/dashboard') === 'dashboard'
);

if ($live) {
    echo "\n--- Live HTTP probe (login page meta only; no credentials) ---\n";
    $base = 'https://erp.bagdeenterprises.in';
    $ctx = stream_context_create(['http' => ['timeout' => 20, 'follow_location' => 1]]);
    $html = @file_get_contents($base . '/login', false, $ctx);
    if ($html === false) {
        check('Live GET /login', false, 'Could not fetch production login page');
    } else {
        check('Live GET /login', true);
        if (preg_match('/name="base-url"\s+content="([^"]+)"/', $html, $m)) {
            $meta = $m[1];
            check('Live base-url meta is erp subdomain', str_starts_with($meta, 'https://erp.bagdeenterprises.in'), $meta);
            check('Live base-url meta is NOT apex domain', !str_starts_with($meta, 'https://bagdeenterprises.in/') && $meta !== 'https://bagdeenterprises.in', $meta);
        } else {
            check('Live base-url meta present', false);
        }
        if (preg_match('/<form[^>]+action="([^"]+)"/', $html, $m)) {
            $action = $m[1];
            check('Live login form action is erp subdomain', str_contains($action, 'erp.bagdeenterprises.in'), $action);
            check('Live login form action is NOT apex-only', !preg_match('#https://bagdeenterprises\.in(?:/|$)#', $action), $action);
        } else {
            check('Live login form action present', false);
        }
    }
} else {
    echo "\nNote: Run with --live after deploy to verify production HTML meta tags.\n";
}

echo "\n--- Result: {$pass} passed, {$fail} failed ---\n";
exit($fail > 0 ? 1 : 0);
