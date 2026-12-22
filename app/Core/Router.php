<?php
/**
 * Router - Simple MVC URL Router
 */

declare(strict_types=1);

class Router
{
    private array $routes = [];
    private array $middleware = [];

    /** Reserved path segments — must not match dynamic {id} routes */
    private const RESERVED_ID_SEGMENTS = [
        '/invoices/{id}' => ['create', 'legacy', 'store', 'edit'],
        '/orders/{id}'   => ['create', 'store', 'edit'],
        '/trips/{id}'    => ['create', 'store', 'edit'],
        '/labours/{id}'  => ['create', 'store', 'advance', 'payment', 'edit'],
        '/challans/{id}' => ['create', 'store', 'preview', 'generate', 'edit'],
        '/customers/{id}'=> ['create', 'store', 'edit'],
    ];

    /** Register GET route */
    public function get(string $path, string $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    /** Register POST route */
    public function post(string $path, string $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    /** Add route to registry */
    private function addRoute(string $method, string $path, string $handler, array $middleware): void
    {
        $this->routes[] = [
            'method'     => $method,
            'path'       => $this->normalizePath($path),
            'handler'    => $handler,
            'middleware' => $middleware,
        ];
    }

    /** Normalize URL path */
    private function normalizePath(string $path): string
    {
        $path = trim($path, '/');
        return $path === '' ? '/' : '/' . $path;
    }

    /** Resolve path from query param or REQUEST_URI (fallback when rewrite omits ?url=). */
    private function resolveRequestPath(): string
    {
        if (isset($_GET['url']) && is_string($_GET['url']) && $_GET['url'] !== '') {
            return $this->normalizePath($this->extractRouterPath($_GET['url']));
        }

        $uri = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $base = function_exists('app_base_path') ? app_base_path() : '';

        if ($base !== '' && str_starts_with($uri, $base . '/')) {
            $uri = substr($uri, strlen($base));
        } elseif ($base !== '' && $uri === $base) {
            $uri = '';
        }

        if (str_starts_with($uri, '/index.php')) {
            $uri = substr($uri, strlen('/index.php'));
        }

        return $this->normalizePath($uri);
    }

    /** Split path/query when url= was encoded with a query string (legacy redirects). */
    private function extractRouterPath(string $urlParam): string
    {
        if (!str_contains($urlParam, '?')) {
            return $urlParam;
        }

        [$pathPart, $queryPart] = explode('?', $urlParam, 2);
        parse_str($queryPart, $parsed);
        foreach ($parsed as $key => $value) {
            if (!isset($_GET[$key])) {
                $_GET[$key] = is_array($value) ? reset($value) : $value;
                $_REQUEST[$key] = $_GET[$key];
            }
        }

        return $pathPart;
    }

    /** Dispatch request to matching route */
    public function dispatch(): void
    {
        $method = $_SERVER['REQUEST_METHOD'];
        $path = $this->resolveRequestPath();

        LiveTrace::log('Router', 'dispatch_start', [
            'REQUEST_URI' => $_SERVER['REQUEST_URI'] ?? '',
            'method'      => $method,
            'path'        => $path,
            'GET'         => $_GET,
            'POST'        => $_POST,
            'order_id'    => $_GET['order_id'] ?? null,
        ]);

        RequestTrace::log('path_resolved', ['path' => $path, 'method' => $method]);

        foreach ($this->routes as $route) {
            $params = $this->matchRoute($route['path'], $path);
            if ($params !== false && $route['method'] === $method) {
                LiveTrace::log('Router', 'route_matched', [
                    'pattern' => $route['path'],
                    'handler' => $route['handler'],
                    'params'  => $params,
                ]);
                RequestTrace::setRouteMatch($route['path'], $route['handler']);

                // Run middleware
                foreach ($route['middleware'] as $mw) {
                    $this->runMiddleware($mw);
                }

                [$controllerName, $action] = explode('@', $route['handler']);
                $handlerKey = $controllerName . '@' . $action;

                RequestTrace::log('controller_dispatch', [
                    'controller' => $controllerName,
                    'method'     => $action,
                    'params'     => $params,
                ]);

                // Permission check (after auth middleware)
                Auth::requirePermissionForRoute($handlerKey);

                $controller = new $controllerName();

                if (!method_exists($controller, $action)) {
                    $this->notFound();
                    return;
                }

                call_user_func_array([$controller, $action], $params);
                return;
            }
        }

        LiveTrace::log('Router', 'route_not_found', ['path' => $path, 'method' => $method]);
        RequestTrace::log('route_not_found', ['path' => $path, 'method' => $method]);
        $this->notFound();
    }

    /** Match route pattern with parameters */
    private function matchRoute(string $pattern, string $path): array|false
    {
        $patternParts = explode('/', trim($pattern, '/'));
        $pathParts = explode('/', trim($path, '/'));

        if (count($patternParts) !== count($pathParts)) {
            // Check for wildcard routes
            if (strpos($pattern, '{') === false) {
                return false;
            }
        }

        $params = [];
        $regex = preg_replace('/\{(\w+)\}/', '([^/]+)', $pattern);
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $path, $matches)) {
            array_shift($matches);
            if (isset($matches[0]) && (str_contains($matches[0], '?') || str_contains($matches[0], '#'))) {
                return false;
            }
            $reserved = self::RESERVED_ID_SEGMENTS[$pattern] ?? [];
            if ($reserved && isset($matches[0]) && in_array($matches[0], $reserved, true)) {
                return false;
            }
            return $matches;
        }

        return false;
    }

    /** Run middleware by name */
    private function runMiddleware(string $name): void
    {
        match ($name) {
            'auth'  => Auth::requireLogin(),
            'guest' => Auth::requireGuest(),
            'admin' => Auth::requireRole(['admin']),
            default => null,
        };
    }

    /** 404 Not Found */
    private function notFound(): void
    {
        http_response_code(404);
        View::render('errors/404', [], 'guest');
    }
}
