<?php
/**
 * Domain migration regression — static checks (no live domain test).
 * Run: php tools/domain-migration-regression.php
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

echo "=== Domain Migration Regression ===\n\n";

$functions = file_get_contents($root . '/app/Helpers/functions.php');
$session = file_get_contents($root . '/app/Core/Session.php');
$auth = file_get_contents($root . '/app/Core/Auth.php');
$sample = file_get_contents($root . '/config/config.sample.php');
$prodExample = file_get_contents($root . '/config/config.production.example.php');
$htaccess = file_get_contents($root . '/app/../.htaccess');
$mainLayout = file_get_contents($root . '/app/Views/layouts/main.php');
$appJs = file_get_contents($root . '/public/assets/js/app.js');
$branding = file_get_contents($root . '/app/Helpers/Branding.php');

// Canonical URL architecture
check('request_is_https() helper exists', str_contains($functions, 'function request_is_https'));
check('app_url() uses APP_URL when defined', str_contains($functions, "defined('APP_URL')"));
check('Session uses request_is_https()', str_contains($session, 'request_is_https()'));
check('Auth remember cookie uses request_is_https()', str_contains($auth, 'request_is_https()'));

// Production config template
check('config.production.example.php exists', is_file($root . '/config/config.production.example.php'));
check('Production APP_URL is erp subdomain', str_contains($prodExample, "define('APP_URL', 'https://erp.bagdeenterprises.in')"));
check('Production APP_BASE_PATH empty', str_contains($prodExample, "define('APP_BASE_PATH', '')"));
check('DEVELOPER_WEBSITE remains company site', str_contains($prodExample, "define('DEVELOPER_WEBSITE', 'https://bagdeenterprises.in')"));

// Sample config documents subdomain
check('config.sample mentions erp subdomain', str_contains($sample, 'erp.bagdeenterprises.in'));

// Session cookie — no wildcard domain in set_cookie_params
$sessionSetsDomain = (bool) preg_match("/session_set_cookie_params\s*\([^)]*'domain'\s*=>/s", $session);
check('Session cookie has no domain wildcard', !$sessionSetsDomain);

// Open redirect protection
check('Auth validates redirect via app_route_from_request_uri', str_contains($auth, 'app_route_from_request_uri'));

// Layout meta tags for AJAX
check('main layout exposes base-url meta', str_contains($mainLayout, 'meta name="base-url"'));
check('main layout exposes route-entry meta', str_contains($mainLayout, 'meta name="route-entry"'));
check('main layout exposes csrf-token meta', str_contains($mainLayout, 'meta name="csrf-token"'));

// JS uses meta, not hardcoded domain
check('app.js reads BASE_URL from meta', str_contains($appJs, "meta[name=\"base-url\"]"));
check('app.js has no hardcoded bagdeenterprises.in', !str_contains($appJs, 'bagdeenterprises.in'));

// HTTPS redirect in htaccess
check('.htaccess forces HTTPS', str_contains($htaccess, 'RewriteRule ^ https://%{HTTP_HOST}'));

// Company website fallback unchanged
check('Branding DEVELOPER_WEBSITE fallback is company site', str_contains($branding, "'https://bagdeenterprises.in'"));

// Audit docs
check('DOMAIN_MIGRATION_AUDIT.md exists', is_file($root . '/docs/DOMAIN_MIGRATION_AUDIT.md'));
check('DOMAIN_MIGRATION_FINAL_AUDIT.md exists', is_file($root . '/docs/DOMAIN_MIGRATION_FINAL_AUDIT.md'));

echo "\n--- Result: {$pass} passed, {$fail} failed ---\n";
echo "Note: Live production verification requires deploying to https://erp.bagdeenterprises.in\n";
exit($fail > 0 ? 1 : 0);
