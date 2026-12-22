<?php
/**
 * Base Controller
 */

declare(strict_types=1);

class Controller
{
    /** Render a view with layout */
    protected function view(string $view, array $data = [], string $layout = 'main'): void
    {
        View::render($view, $data, $layout);
    }

    /** Return JSON response */
    protected function json(mixed $data, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    /** Redirect to an application route (front-controller safe). */
    protected function redirect(string $url, string $reason = ''): void
    {
        if ($url === 'dashboard' && $this->isAccountingContext()) {
            $url = 'accounting';
        }
        if ($url === 'dashboard' && $this->isReportsContext()) {
            $url = reports_context_route();
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        $caller = $trace[1] ?? $trace[0] ?? [];
        $class = $caller['class'] ?? static::class;
        $method = $caller['function'] ?? 'redirect';
        $line = (int) ($caller['line'] ?? 0);

        LiveTrace::logRedirect($class, $method, $line, $url, $reason);
        RequestTrace::logRedirect($url, (string) ($caller['file'] ?? __FILE__), $line, $reason !== '' ? $reason : $method . '()');
        RequestTrace::flush(302);

        if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
            header('Location: ' . $url);
            exit;
        }

        header('Location: ' . url($url));
        exit;
    }

    /** Get POST input with sanitization */
    protected function input(string $key, mixed $default = null): mixed
    {
        return isset($_POST[$key]) ? $this->sanitize($_POST[$key]) : $default;
    }

    /** Get GET input with sanitization */
    protected function query(string $key, mixed $default = null): mixed
    {
        return isset($_GET[$key]) ? $this->sanitize($_GET[$key]) : $default;
    }

    /** Sanitize input against XSS */
    protected function sanitize(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([$this, 'sanitize'], $value);
        }
        return htmlspecialchars(trim((string) $value), ENT_QUOTES, 'UTF-8');
    }

    /** Validate CSRF token */
    protected function validateCsrf(): bool
    {
        $token = $_POST[CSRF_TOKEN_NAME] ?? '';
        return CSRF::validate($token);
    }

    /** Flash message and redirect */
    protected function flashRedirect(string $type, string $message, string $url): void
    {
        Session::flash($type, $message);
        $this->redirect($url, 'flashRedirect:' . $type . ' — ' . $message);
    }

    /** Check permission for current user */
    protected function authorize(string $permission): void
    {
        if (!Auth::hasPermission($permission)) {
            http_response_code(403);
            $this->view('errors/403', [], 'main');
            exit;
        }
    }

    /** Handle file upload */
    protected function uploadFile(array $file, string $subdir = ''): ?string
    {
        if ($file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
            return null;
        }

        if ($file['size'] > MAX_UPLOAD_SIZE) {
            return null;
        }

        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ALLOWED_EXTENSIONS, true)) {
            return null;
        }

        $dir = UPLOAD_PATH . ($subdir ? '/' . trim($subdir, '/') : '');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $filename = uniqid('doc_', true) . '.' . $ext;
        $dest = $dir . '/' . $filename;

        if (move_uploaded_file($file['tmp_name'], $dest)) {
            return ($subdir ? $subdir . '/' : '') . $filename;
        }

        return null;
    }

    /** Whether the current or referring request is inside Accounting. */
    protected function isAccountingContext(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');

        foreach ([$uri, $referer] as $target) {
            if ($target === '') {
                continue;
            }
            if (str_contains($target, '/accounting') || str_contains($target, 'url=accounting')) {
                return true;
            }
        }

        return static::class === AccountingController::class;
    }

    /** Whether the current or referring request is inside Reports. */
    protected function isReportsContext(): bool
    {
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '');
        $referer = (string) ($_SERVER['HTTP_REFERER'] ?? '');
        $urlParam = (string) ($_GET['url'] ?? '');

        foreach ([$uri, $referer, $urlParam] as $target) {
            if ($target === '') {
                continue;
            }
            if (str_contains($target, '/reports') || str_contains($target, 'url=reports')) {
                return true;
            }
        }

        foreach (['date', 'week_start', 'week_end', 'month', 'year'] as $param) {
            if (isset($_GET[$param]) && str_contains($referer, 'reports')) {
                return true;
            }
        }

        return static::class === ReportController::class;
    }
}
