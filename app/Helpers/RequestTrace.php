<?php
/**
 * Runtime request trace — invoice generation debugging.
 * Logs to storage/logs/invoice-trace.log when enabled.
 */

declare(strict_types=1);

class RequestTrace
{
    private static bool $enabled = false;
    private static array $entries = [];
    private static ?string $matchedRoute = null;
    private static ?string $handler = null;

    public static function enableIfRequested(): void
    {
        self::$enabled = (defined('INVOICE_TRACE') && INVOICE_TRACE)
            || (!empty($_GET['debug_trace']) && $_GET['debug_trace'] === '1')
            || (getenv('INVOICE_TRACE') === '1');
    }

    public static function isEnabled(): bool
    {
        return self::$enabled;
    }

    public static function log(string $event, array $data = []): void
    {
        if (!self::$enabled) {
            return;
        }

        self::$entries[] = [
            'ts'    => date('Y-m-d H:i:s'),
            'event' => $event,
            'data'  => $data,
        ];
    }

    public static function setRouteMatch(string $pattern, string $handler): void
    {
        self::$matchedRoute = $pattern;
        self::$handler = $handler;
        self::log('route_matched', [
            'pattern' => $pattern,
            'handler' => $handler,
            'method'  => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'path'    => $_SERVER['REQUEST_URI'] ?? '',
        ]);
    }

    public static function logRequestContext(): void
    {
        if (!self::$enabled) {
            return;
        }

        self::log('request_start', [
            'request_uri'   => $_SERVER['REQUEST_URI'] ?? '',
            'query_string'  => $_SERVER['QUERY_STRING'] ?? '',
            'get'           => $_GET,
            'order_id'      => $_GET['order_id'] ?? null,
            'url_param'     => $_GET['url'] ?? null,
            'http_method'   => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'referer'       => $_SERVER['HTTP_REFERER'] ?? '',
        ]);
    }

    public static function logRedirect(string $target, string $sourceFile, int $line, string $reason): void
    {
        self::log('redirect', [
            'target'      => $target,
            'source_file' => $sourceFile,
            'line'        => $line,
            'reason'      => $reason,
            'status'      => 302,
        ]);
    }

    public static function flush(int $httpStatus = 200): void
    {
        if (!self::$enabled || self::$entries === []) {
            return;
        }

        $payload = [
            'finished_at'    => date('Y-m-d H:i:s'),
            'http_status'    => $httpStatus,
            'matched_route'  => self::$matchedRoute,
            'handler'        => self::$handler,
            'controller'     => self::$handler,
            'order_id'       => $_GET['order_id'] ?? null,
            'entries'        => self::$entries,
        ];

        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : __DIR__ . '/../../storage/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        file_put_contents(
            $dir . '/invoice-trace.log',
            json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n\n",
            FILE_APPEND
        );

        if (!headers_sent()) {
            header('X-Invoice-Trace: ' . (self::$handler ?? 'none'));
            header('X-Order-Id: ' . (string) ($_GET['order_id'] ?? ''));
        }
    }

    /** @return array<string, mixed> */
    public static function snapshot(): array
    {
        return [
            'matched_route' => self::$matchedRoute,
            'handler'       => self::$handler,
            'order_id'      => $_GET['order_id'] ?? null,
            'entries'       => self::$entries,
        ];
    }
}
