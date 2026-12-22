<?php
/**
 * Global Helper Functions
 */

declare(strict_types=1);

/** Whether the current request is HTTPS (direct or via reverse proxy). */
function request_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }

    return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Detect URL base path when the app runs in a subfolder (e.g. /erp) or at domain root. */
function app_base_path(): string
{
    static $path = null;
    if ($path !== null) {
        return $path;
    }

    if (defined('APP_BASE_PATH') && APP_BASE_PATH !== '') {
        $path = rtrim(str_replace('\\', '/', (string) APP_BASE_PATH), '/');
        return $path;
    }

    $requestRaw = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $requestHost = app_normalize_host($requestRaw);
    $isLocalhost = in_array($requestHost, ['localhost', '127.0.0.1', '::1'], true);

    // Prefer path from APP_URL on production (cPanel), but on localhost allow auto-detect
    if (!$isLocalhost && defined('APP_URL') && APP_URL !== '') {
        $urlPath = parse_url(APP_URL, PHP_URL_PATH);
        if (is_string($urlPath) && $urlPath !== '' && $urlPath !== '/') {
            $path = rtrim(str_replace('\\', '/', $urlPath), '/');
            return $path;
        }
    }

    $script = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
    $dir = str_replace('\\', '/', dirname($script));

    if ($dir === '/' || $dir === '.' || $dir === '') {
        $path = '';
    } else {
        $path = rtrim($dir, '/');
    }

    return $path;
}

/** Lowercase hostname without port (for trusted-host comparisons). */
function app_normalize_host(string $host): string
{
    $host = strtolower(trim($host));
    if (str_contains($host, ':')) {
        $host = explode(':', $host, 2)[0];
    }

    return $host;
}

/** Hostnames permitted to serve this ERP installation. */
function app_trusted_hosts(): array
{
    static $hosts = null;
    if ($hosts !== null) {
        return $hosts;
    }

    $hosts = [];

    if (defined('APP_TRUSTED_HOSTS') && is_string(APP_TRUSTED_HOSTS) && APP_TRUSTED_HOSTS !== '') {
        foreach (explode(',', APP_TRUSTED_HOSTS) as $part) {
            $part = app_normalize_host($part);
            if ($part !== '') {
                $hosts[] = $part;
            }
        }
    }

    if (defined('APP_URL') && APP_URL !== '') {
        $configured = parse_url(APP_URL, PHP_URL_HOST);
        if (is_string($configured) && $configured !== '') {
            $hosts[] = app_normalize_host($configured);
        }
    }

    // Always trust local loopback hosts for localhost development
    $hosts[] = 'localhost';
    $hosts[] = '127.0.0.1';
    $hosts[] = '::1';

    return $hosts = array_values(array_unique($hosts));
}

/**
 * Host for url(), redirects, and asset links.
 * Prefers the current request host when it is trusted; supports legacy APP_URL on apex domain
 * while the ERP is served from erp.* subdomain.
 */
function app_effective_host(): string
{
    $requestRaw = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $requestHost = app_normalize_host($requestRaw);

    if ($requestHost !== '' && in_array($requestHost, app_trusted_hosts(), true)) {
        return $requestRaw !== '' ? $requestRaw : $requestHost;
    }

    if (defined('APP_URL') && APP_URL !== '') {
        $configured = parse_url(APP_URL, PHP_URL_HOST);
        if (is_string($configured) && $configured !== '') {
            $configuredHost = app_normalize_host($configured);
            // Legacy migration: APP_URL still apex domain, request on erp.* subdomain
            if (
                $requestHost !== ''
                && str_starts_with($requestHost, 'erp.')
                && $configuredHost === substr($requestHost, 4)
            ) {
                return $requestRaw;
            }

            return $configured;
        }
    }

    return $requestRaw !== '' ? $requestRaw : 'localhost';
}

/** Convert REQUEST_URI or ?redirect= value to an in-app route (never an absolute URL). */
function app_route_from_request_uri(string $uri): string
{
    $uri = trim($uri);
    if ($uri === '') {
        return 'dashboard';
    }

    if (str_starts_with($uri, 'http://') || str_starts_with($uri, 'https://')) {
        $appHost = app_normalize_host((string) parse_url(app_url(), PHP_URL_HOST));
        $targetHost = app_normalize_host((string) parse_url($uri, PHP_URL_HOST));
        if ($targetHost !== $appHost) {
            return 'dashboard';
        }
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $query = parse_url($uri, PHP_URL_QUERY);
        $uri = $path . ($query !== null && $query !== '' ? '?' . $query : '');
    }

    $path = $uri;
    $query = '';
    if (str_contains($uri, '?')) {
        [$path, $query] = explode('?', $uri, 2);
    }

    $path = parse_url($path, PHP_URL_PATH) ?? $path;
    $base = app_base_path();
    if ($base !== '' && str_starts_with($path, $base . '/')) {
        $path = substr($path, strlen($base));
    } elseif ($base !== '' && $path === $base) {
        $path = '/';
    }

    if (str_starts_with($path, '/index.php')) {
        parse_str($query, $params);
        if (!empty($params['url']) && is_string($params['url'])) {
            $route = ltrim($params['url'], '/');
            unset($params['url']);
            $remaining = http_build_query($params);
            return $route . ($remaining !== '' ? '?' . $remaining : '');
        }
        $path = substr($path, strlen('/index.php'));
        $path = ltrim($path, '/');
    } else {
        $path = ltrim($path, '/');
    }

    if ($path === '') {
        return 'dashboard';
    }

    if ($query !== '' && !str_contains($path, '?')) {
        $path .= '?' . $query;
    }

    return $path;
}

/** Resolve application URL (scheme + host + subfolder path). */
function app_url(): string
{
    static $resolved = null;
    if ($resolved !== null) {
        return $resolved;
    }

    $basePath = app_base_path();
    $https = request_is_https();
    $scheme = $https ? 'https' : 'http';

    if (defined('APP_URL') && APP_URL !== '') {
        $parts = parse_url(APP_URL);
        if (!$https && isset($parts['scheme'])) {
            $scheme = $parts['scheme'];
        }
        $host = app_effective_host();
        $port = '';
        $configuredPort = $parts['port'] ?? null;
        if ($configuredPort !== null && !str_contains($host, ':')) {
            $port = ':' . $configuredPort;
        }
        $resolved = rtrim($scheme . '://' . $host . $port . $basePath, '/');
        return $resolved;
    }

    $host = app_effective_host();
    $resolved = rtrim($scheme . '://' . $host . $basePath, '/');
    return $resolved;
}

/** Cookie path scoped to the application subfolder. */
function app_cookie_path(): string
{
    $base = app_base_path();
    return $base !== '' ? $base . '/' : '/';
}

/** Pretty URL for application routes; auto-falls back to index.php?url= on cPanel. */
function base_url(string $path = ''): string
{
    if ($path === '') {
        return app_url();
    }

    $path = ltrim($path, '/');

    // Static files live outside the router — never send through index.php
    if (preg_match('#^(public/|assets/|uploads/)#', $path)) {
        return app_url() . '/' . $path;
    }

    return route_url($path);
}

/** Whether mod_rewrite pretty URLs are active (set false on cPanel when only index.php?url= works). */
function use_pretty_urls(): bool
{
    if (defined('USE_PRETTY_URLS')) {
        return (bool) USE_PRETTY_URLS;
    }
    return false;
}

/**
 * Route URL — pretty path when rewrites work, otherwise index.php?url= (cPanel-safe).
 * Supports query strings: invoices/create?order_id=5
 */
function route_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $query = '';

    if (str_contains($path, '?')) {
        [$path, $query] = explode('?', $path, 2);
    }

    $path = trim($path, '/');

    if (use_pretty_urls()) {
        $url = $path === '' ? app_url() : app_url() . '/' . $path;
    } else {
        $entry = app_url() . '/index.php';
        $url = $path === '' ? $entry : $entry . '?url=' . rawurlencode($path);
    }

    if ($query !== '') {
        $url .= str_contains($url, '?') ? '&' . $query : '?' . $query;
    }

    return $url;
}

/** Alias for route_url — use for form actions, redirects, and POST targets. */
function url(string $path = ''): string
{
    return route_url($path);
}

/** Alias for route_url. */
function route(string $path = ''): string
{
    return route_url($path);
}

/** Hidden router field for GET forms on index.php?url= hosts (cPanel / shared hosting). */
function report_route_hidden_input(string $route): string
{
    if (use_pretty_urls()) {
        return '';
    }

    $route = ltrim($route, '/');

    return '<input type="hidden" name="url" value="' . htmlspecialchars($route, ENT_QUOTES, 'UTF-8') . '">';
}

/** Build export/pagination query for report filters (never includes router url param). */
function report_filter_query(array $params): string
{
    unset($params['url']);

    return http_build_query(array_filter(
        $params,
        static fn(mixed $v): bool => $v !== null && $v !== ''
    ));
}

/** Resolve active reports/* route from the current or referring request. */
function reports_context_route(): string
{
    $urlParam = (string) ($_GET['url'] ?? '');
    if (str_starts_with($urlParam, 'reports/')) {
        return explode('?', $urlParam, 2)[0];
    }

    $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
    if (preg_match('#/reports/([a-z0-9\-]+)#i', $uri, $m)) {
        return 'reports/' . $m[1];
    }

    $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
    if (preg_match('#(?:[?&]url=reports/([a-z0-9\-]+)|/reports/([a-z0-9\-]+))#i', $referer, $m)) {
        return 'reports/' . ($m[1] ?: $m[2]);
    }

    return 'reports';
}

/** Enable full PHP error logging to storage/logs (production-safe: never displays to browser unless DEBUG). */
function bootstrap_error_logging(): void
{
    if (!defined('STORAGE_PATH')) {
        return;
    }

    $enabled = !defined('LOG_PHP_ERRORS') || LOG_PHP_ERRORS;
    if (!$enabled) {
        return;
    }

    $logDir = STORAGE_PATH . '/logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    error_reporting(E_ALL);
    ini_set('log_errors', '1');
    ini_set('error_log', $logDir . '/php-errors.log');
    ini_set('display_errors', (defined('DEBUG') && DEBUG) ? '1' : '0');
    ini_set('display_startup_errors', (defined('DEBUG') && DEBUG) ? '1' : '0');
}

/** Web-accessible asset directory (physical path under docroot). */
function asset_web_root(): string
{
    return trim(defined('ASSET_WEB_ROOT') ? (string) ASSET_WEB_ROOT : 'public/assets', '/');
}

/** Web-accessible upload directory (physical path under docroot). */
function upload_web_root(): string
{
    return trim(defined('UPLOAD_WEB_ROOT') ? (string) UPLOAD_WEB_ROOT : 'public/uploads', '/');
}

/** Public asset URL — direct public/assets path (never through front controller). */
function asset_url(string $path = ''): string
{
    $root = asset_web_root();
    $path = ltrim($path, '/');
    $base = app_url();
    return $path === '' ? $base . '/' . $root : $base . '/' . $root . '/' . $path;
}

/** Alias for asset_url(). */
function asset(string $path = ''): string
{
    return asset_url($path);
}

/** Public upload URL — direct public/uploads path (never through front controller). */
function upload_url(string $path): string
{
    $root = upload_web_root();
    return app_url() . '/' . $root . '/' . ltrim($path, '/');
}

/** Global redirect helper (same logic as Controller::redirect). */
function redirect_to(string $path): void
{
    header('Location: ' . (str_starts_with($path, 'http') ? $path : url($path)));
    exit;
}

/** Company logo URL — settings upload or bundled default (SVG on screen, PNG for print/PDF) */
function brand_logo_url(bool $forPrint = false): string
{
    $logo = setting('company_logo');
    if ($logo) {
        return upload_url($logo);
    }

    return $forPrint
        ? asset_url('images/logo.png')
        : asset_url('images/logo.svg');
}

/** Retina PNG srcset for the bundled default logo */
function brand_logo_srcset(): ?string
{
    if (setting('company_logo')) {
        return null;
    }

    return sprintf(
        '%s 1x, %s 2x, %s 4x',
        asset_url('images/logo.png'),
        asset_url('images/logo@2x.png'),
        asset_url('images/logo@4x.png')
    );
}

/** Format currency (Indian Rupee) */
function format_money(float|int|string|null $amount, bool $symbol = true): string
{
    $val = (float) ($amount ?? 0);
    $isNeg = $val < -0.0001;
    $formatted = number_format(abs($val), 2, '.', ',');
    if (str_ends_with($formatted, '.00')) {
        $formatted = substr($formatted, 0, -3);
    }
    if ($symbol) {
        return ($isNeg ? '-₹' : '₹') . $formatted;
    }
    return ($isNeg ? '-' : '') . $formatted;
}

/** Amount for input fields: no trailing .0/.00, paise kept */
function amount_input(float|int|string|null $amount): string
{
    $val = round((float) ($amount ?? 0), 2);
    if (abs($val - round($val)) < 0.0001) {
        return (string) (int) round($val);
    }
    return rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.');
}

/** Format date for display */
function format_date(?string $date, string $format = 'd M Y'): string
{
    if (!$date) {
        return '-';
    }
    return date($format, strtotime($date));
}

/** Format datetime for display */
function format_datetime(?string $datetime, string $format = 'd M Y h:i A'): string
{
    if (!$datetime) {
        return '-';
    }
    return date($format, strtotime($datetime));
}

/** Get setting value from database */
function setting(string $key, mixed $default = null): mixed
{
    static $settings = null;
    if ($settings === null) {
        try {
            $rows = Database::fetchAll('SELECT setting_key, setting_value FROM settings');
            $settings = [];
            foreach ($rows as $row) {
                $settings[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Exception $e) {
            $settings = [];
        }
    }
    return $settings[$key] ?? $default;
}

/** Check if current user has a permission (for views) */
function can(string $permission): bool
{
    return Auth::hasPermission($permission);
}

/** Get current financial year */
function current_financial_year(): string
{
    $month = (int) date('n');
    $year = (int) date('Y');
    if ($month < FY_START_MONTH) {
        return ($year - 1) . '-' . $year;
    }
    return $year . '-' . ($year + 1);
}

/** Get financial year start date */
function fy_start_date(?string $fy = null): string
{
    if (!$fy) {
        $fy = current_financial_year();
    }
    [$startYear] = explode('-', $fy);
    return $startYear . '-' . str_pad((string) FY_START_MONTH, 2, '0', STR_PAD_LEFT) . '-01';
}

/** Get financial year end date */
function fy_end_date(?string $fy = null): string
{
    if (!$fy) {
        $fy = current_financial_year();
    }
    [, $endYear] = explode('-', $fy);
    $endMonth = FY_START_MONTH - 1;
    if ($endMonth === 0) {
        $endMonth = 12;
    }
    return $endYear . '-' . str_pad((string) $endMonth, 2, '0', STR_PAD_LEFT) . '-' . date('t', strtotime("$endYear-$endMonth-01"));
}

/** Labour active/inactive badge */
function labour_is_active(int|string|bool|null $value): bool
{
    return (int) $value === 1;
}

function labour_status_badge(int|string|bool|null $isActive): string
{
    if (labour_is_active($isActive)) {
        return '<span class="badge badge-active">Active</span>';
    }
    return '<span class="badge badge-inactive">Inactive</span>';
}

/** Parse labour status from form input */
function labour_status_to_active(string $status): int
{
    return strtolower(trim($status)) === 'inactive' ? 0 : 1;
}

/** Status badge HTML */
function status_badge(string $status): string
{
    $classes = [
        'running'   => 'badge-running',
        'completed' => 'badge-completed',
        'cancelled' => 'badge-cancelled',
        'pending'   => 'badge-pending',
        'unpaid'    => 'badge-pending',
        'paid'      => 'badge-paid',
        'partial'   => 'badge-partial',
        'active'    => 'badge-active',
        'inactive'  => 'badge-inactive',
        'available' => 'badge-active',
        'on_trip'   => 'badge-running',
        'maintenance' => 'badge-partial',
        'breakdown' => 'badge-cancelled',
        'inactive'  => 'badge-inactive',
        'sold'      => 'badge-default',
    ];
    $labels = [
        'on_trip' => 'On Trip',
        'maintenance' => 'Under Maintenance',
        'unpaid' => 'Unpaid',
    ];
    $class = $classes[strtolower($status)] ?? 'badge-default';
    $label = $labels[strtolower($status)] ?? ucfirst(str_replace('_', ' ', $status));
    return '<span class="badge ' . $class . '">' . e($label) . '</span>';
}

/** Document alert level badge (green/yellow/orange/red) */
function doc_alert_badge(string $level): string
{
    $map = [
        'green'  => 'bg-success',
        'yellow' => 'bg-warning text-dark',
        'orange' => 'bg-orange text-dark',
        'red'    => 'bg-danger',
    ];
    $labels = ['green' => 'OK', 'yellow' => '15–30 days', 'orange' => '7–15 days', 'red' => 'Expired'];
    $class = $map[$level] ?? 'bg-secondary';
    if ($level === 'orange' && !str_contains($class, 'bg-orange')) {
        $class = 'bg-warning text-dark';
    }
    return '<span class="badge ' . $class . '">' . e($labels[$level] ?? ucfirst($level)) . '</span>';
}

/** Truncate text */
function truncate(string $text, int $length = 50): string
{
    return strlen($text) > $length ? substr($text, 0, $length) . '...' : $text;
}

/** Old input helper for forms */
function old(string $key, mixed $default = ''): mixed
{
    return $_POST[$key] ?? $_GET[$key] ?? $default;
}

/** Check if current route matches (works with index.php?url= and pretty URLs) */
function is_active_route(string $route): bool
{
    $current = '';
    if (isset($_GET['url']) && is_string($_GET['url'])) {
        $current = trim($_GET['url'], '/');
    } elseif (function_exists('app_base_path')) {
        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $base = app_base_path();
        if ($base !== '' && str_starts_with($uri, $base . '/')) {
            $uri = substr($uri, strlen($base));
        }
        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }
        $current = trim($uri, '/');
    }

    $route = trim($route, '/');
    return $current === $route || str_starts_with($current, $route . '/');
}

/** Generate pagination HTML with automatic query string preservation */
function pagination(int $currentPage, int $totalPages, string $baseUrl = ''): string
{
    if ($totalPages <= 1) {
        return '';
    }

    $path = $baseUrl;
    $existingParams = [];

    if (str_contains($baseUrl, '?')) {
        [$path, $queryStr] = explode('?', $baseUrl, 2);
        parse_str($queryStr, $existingParams);
    } else {
        $existingParams = $_GET;
        unset($existingParams['url']);
    }

    $buildPageUrl = static function (int $page) use ($path, $existingParams): string {
        $params = array_merge($existingParams, ['page' => $page]);
        $cleanParams = [];
        foreach ($params as $k => $v) {
            if ($v !== null && $v !== '') {
                $cleanParams[$k] = $v;
            }
        }
        $query = http_build_query($cleanParams);
        $target = $path . ($query !== '' ? '?' . $query : '');
        return base_url($target);
    };

    $html = '<nav class="pagination-nav"><ul class="pagination">';

    if ($currentPage > 1) {
        $html .= '<li><a href="' . e($buildPageUrl($currentPage - 1)) . '">&laquo;</a></li>';
    }

    $start = max(1, $currentPage - 2);
    $end = min($totalPages, $currentPage + 2);

    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $currentPage ? ' class="active"' : '';
        $html .= '<li' . $active . '><a href="' . e($buildPageUrl($i)) . '">' . $i . '</a></li>';
    }

    if ($currentPage < $totalPages) {
        $html .= '<li><a href="' . e($buildPageUrl($currentPage + 1)) . '">&raquo;</a></li>';
    }

    $html .= '</ul></nav>';
    return $html;
}

/** Sanitize output */
function e(?string $value): string
{
    return View::e($value);
}

/** Render UI component partial — requires Ui helper */
function ui(string $component, array $data = []): string
{
    if (!class_exists('Ui')) {
        require_once APP_PATH . '/Helpers/Ui.php';
    }
    return Ui::render($component, $data);
}

/** Render any view partial */
function partial(string $view, array $data = []): string
{
    return View::partial($view, $data);
}

/** Debug dump (development only) */
function dd(mixed ...$vars): void
{
    echo '<pre>';
    foreach ($vars as $var) {
        var_dump($var);
    }
    echo '</pre>';
    exit;
}
