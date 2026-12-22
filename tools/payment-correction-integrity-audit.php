<?php
/**
 * Payment Correction Integrity Audit — READ ONLY.
 *
 * php tools/payment-correction-integrity-audit.php
 * php tools/payment-correction-integrity-audit.php --date=2026-07-29
 * php tools/payment-correction-integrity-audit.php --payment-id=42
 * php tools/payment-correction-integrity-audit.php --json
 */

declare(strict_types=1);

$root = dirname(__DIR__);
define('ROOT_PATH', $root);
define('APP_PATH', $root . '/app');
define('CONFIG_PATH', $root . '/config');

if (!file_exists(CONFIG_PATH . '/config.php')) {
    fwrite(STDERR, "ERROR: config/config.php not found.\n");
    exit(2);
}

require CONFIG_PATH . '/config.php';
require APP_PATH . '/Helpers/functions.php';
spl_autoload_register(static function (string $class): void {
    foreach ([APP_PATH . '/Core/', APP_PATH . '/Models/', APP_PATH . '/Helpers/', APP_PATH . '/Controllers/'] as $dir) {
        $path = $dir . $class . '.php';
        if (file_exists($path)) {
            require_once $path;
            return;
        }
    }
});

$opts = ['date' => null, 'payment_id' => null, 'json' => false];
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--date=')) {
        $opts['date'] = substr($arg, 7);
    } elseif (str_starts_with($arg, '--payment-id=')) {
        $opts['payment_id'] = (int) substr($arg, 13);
    } elseif ($arg === '--json') {
        $opts['json'] = true;
    }
}

echo "=== Payment Correction Integrity Audit (READ ONLY) ===\n\n";

if ($opts['payment_id']) {
    $rows = PaymentCorrectionIntegrityService::auditPayment($opts['payment_id']);
    $rows = array_map(static fn(array $r) => array_merge(['payment_id' => $opts['payment_id']], $r), $rows);
} else {
    $rows = PaymentCorrectionIntegrityService::auditAll($opts['date']);
}

if ($opts['json']) {
    echo json_encode(['issues' => $rows, 'count' => count($rows)], JSON_PRETTY_PRINT) . "\n";
    exit(count($rows) > 0 ? 1 : 0);
}

if ($rows === []) {
    echo "No integrity issues found.\n";
    exit(0);
}

printf("%-18s %-14s %-10s %8s %-6s %-12s %-10s %-10s %-10s %-28s %s\n",
    'Customer', 'Payment No', 'Type', 'Amount', 'Mode', 'Pay Status', 'Ledger', 'Cash', 'Bank', 'Mismatch', 'Action');
echo str_repeat('-', 150) . "\n";

foreach ($rows as $r) {
    printf("%-18s %-14s %-10s %8.2f %-6s %-12s %-10s %-10s %-10s %-28s %s\n",
        mb_substr((string) ($r['customer'] ?? '—'), 0, 18),
        $r['payment_no'] ?? '—',
        $r['payment_type'] ?? '—',
        (float) ($r['amount'] ?? 0),
        $r['mode'] ?? '—',
        $r['payment_status'] ?? '—',
        $r['ledger_status'] ?? '—',
        $r['cash_status'] ?? '—',
        $r['bank_status'] ?? '—',
        $r['mismatch'] ?? '—',
        $r['recommended_action'] ?? '—'
    );
}

echo "\nTotal issues: " . count($rows) . "\n";
exit(1);
