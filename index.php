<?php
/**
 * Bagde ERP - Front Controller
 * Building Material & Transport Management System
 */

declare(strict_types=1);

define('ROOT_PATH', __DIR__);
define('APP_PATH', ROOT_PATH . '/app');
define('CONFIG_PATH', ROOT_PATH . '/config');
define('STORAGE_PATH', ROOT_PATH . '/storage');
define('PUBLIC_PATH', ROOT_PATH . '/public');
define('UPLOAD_PATH', PUBLIC_PATH . '/uploads');

spl_autoload_register(function (string $class): void {
    $paths = [
        APP_PATH . '/Core/' . $class . '.php',
        APP_PATH . '/Controllers/' . $class . '.php',
        APP_PATH . '/Models/' . $class . '.php',
        APP_PATH . '/Helpers/' . $class . '.php',
    ];
    foreach ($paths as $path) {
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

if (!file_exists(CONFIG_PATH . '/installed.lock')) {
    $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    if ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '') {
        $scriptDir = '';
    }
    header('Location: ' . $scriptDir . '/install/install.php');
    exit;
}

require_once CONFIG_PATH . '/config.php';
require_once APP_PATH . '/Helpers/functions.php';

bootstrap_error_logging();

if (!defined('INVOICE_LIVE_TRACE')) {
    define('INVOICE_LIVE_TRACE', true);
}

set_exception_handler(static function (Throwable $e): void {
    $logLine = '[BagdeERP] Uncaught ' . get_class($e) . ': ' . $e->getMessage()
        . ' in ' . $e->getFile() . ':' . $e->getLine();
    error_log($logLine);
    error_log($e->getTraceAsString());

    if (!headers_sent()) {
        http_response_code(500);
    }
    $message = (defined('DEBUG') && DEBUG)
        ? $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')'
        : 'An unexpected error occurred. Please try again.';
    if (class_exists('View')) {
        View::render('errors/500', [
            'pageTitle' => 'Server Error',
            'message'   => $message,
        ], 'main');
    } else {
        echo $message;
    }
    exit;
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    error_log("[BagdeERP] PHP {$severity} {$message} in {$file}:{$line}");
    return false;
});

Session::start();

MigrationService::onStartup();

RequestTrace::enableIfRequested();
RequestTrace::logRequestContext();

$router = new Router();
require_once CONFIG_PATH . '/routes.php';
$router->dispatch();

RequestTrace::flush(http_response_code() ?: 200);
