<?php
/**
 * Temporary live controller trace — invoice generation debugging.
 * Writes to PHP error_log and storage/logs/live-invoice-debug.log
 */

declare(strict_types=1);

class LiveTrace
{
    private const LOG_FILE = 'live-invoice-debug.log';

    /** Enable for all requests until invoice bug is resolved. */
    public static function enabled(): bool
    {
        if (defined('INVOICE_LIVE_TRACE') && !INVOICE_LIVE_TRACE) {
            return false;
        }
        return true;
    }

    public static function log(string $context, string $message, array $data = []): void
    {
        if (!self::enabled()) {
            return;
        }

        $line = sprintf(
            '[BagdeERP LiveTrace] [%s] %s %s',
            $context,
            $message,
            $data !== [] ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : ''
        );
        error_log($line);
        self::appendFile($line);
    }

    public static function logRedirect(string $sourceClass, string $sourceMethod, int $line, string $target, string $reason = ''): void
    {
        if (!self::enabled()) {
            return;
        }

        $bt = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        error_log('[BagdeERP LiveTrace] REDIRECT from ' . $sourceClass . '::' . $sourceMethod . '() line ' . $line . ' -> ' . $target);
        error_log('[BagdeERP LiveTrace] REDIRECT reason: ' . ($reason !== '' ? $reason : '(none)'));
        error_log('[BagdeERP LiveTrace] GET ' . print_r($_GET, true));
        error_log('[BagdeERP LiveTrace] POST ' . print_r($_POST, true));
        error_log('[BagdeERP LiveTrace] backtrace ' . print_r($bt, true));

        if (!headers_sent()) {
            header('X-Live-Trace-Redirect: ' . $sourceClass . '::' . $sourceMethod . ':' . $line . ' -> ' . $target);
            header('X-Live-Trace-Reason: ' . ($reason !== '' ? $reason : 'redirect'));
        }

        self::appendFile(json_encode([
            'ts'     => date('Y-m-d H:i:s'),
            'event'  => 'redirect',
            'class'  => $sourceClass,
            'method' => $sourceMethod,
            'line'   => $line,
            'target' => $target,
            'reason' => $reason,
            'get'    => $_GET,
            'post'   => $_POST,
            'uri'    => $_SERVER['REQUEST_URI'] ?? '',
            'bt'     => array_slice($bt, 0, 8),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    private static function appendFile(string $line): void
    {
        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : __DIR__ . '/../../storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        @file_put_contents($dir . '/' . self::LOG_FILE, $line . "\n", FILE_APPEND);
    }
}
