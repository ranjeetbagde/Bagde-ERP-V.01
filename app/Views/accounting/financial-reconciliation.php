<?php
/** @var array|null $report */
/** @var bool $auditRan */
/** @var array|null $detailItem */
/** @var string $detailKey */

$summary = $report['summary'] ?? null;
$categories = $report['categories'] ?? [];
$flashError = Session::getFlash('error');

$categoryLabels = [
    'customer'           => 'Customer / Outstanding',
    'customer_payments'  => 'Customer Payments',
    'invoice'            => 'Invoices',
    'diesel'             => 'Diesel',
    'expense'            => 'Expenses / Trip P&L',
    'labour'             => 'Labour Settlement',
    'driver'             => 'Driver',
    'cash'               => 'Cash Book',
    'bank'               => 'Bank Book',
];
?>

<?= ui('page_header', [
    'title' => 'Financial Integrity Audit',
    'breadcrumb' => '<a href="' . base_url('accounting') . '">Accounting</a> / Integrity Audit',
]) ?>

<?php include __DIR__ . '/_nav.php'; ?>

<?php if ($flashError): ?>
<div class="alert alert-danger"><?= e($flashError) ?></div>
<?php endif; ?>

<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    This page is <strong>read-only</strong>. It never modifies financial data automatically.
    Run an audit first, review mismatches, then use Accounting Corrections or approved CLI repair tools if needed.
</div>

<div class="card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <form method="GET" action="<?= url('accounting/financial-reconciliation') ?>" class="m-0">
            <?= report_route_hidden_input('accounting/financial-reconciliation') ?>
            <input type="hidden" name="run" value="1">
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-play"></i> Run Audit
            </button>
        </form>
        <?php if ($auditRan && $report): ?>
        <span class="text-muted small">Generated <?= e($report['generated_at'] ?? '') ?></span>
        <?php endif; ?>
    </div>
</div>

<?php if (!$auditRan): ?>
<div class="alert alert-secondary">Click <strong>Run Audit</strong> to scan the database. No audit has been run yet.</div>
<?php elseif ($summary): ?>

<?php
$critical = (int) ($summary['critical'] ?? 0);
$warning = (int) ($summary['warning'] ?? 0);
$total = (int) ($summary['total'] ?? 0);
$healthy = max(0, $total === 0 ? 1 : 0);
?>

<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="fas fa-list"></i></div>
            <div class="stat-info"><h3><?= $total ?></h3><p>Total Issues</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon green"><i class="fas fa-check"></i></div>
            <div class="stat-info"><h3><?= $total === 0 ? 'OK' : $healthy ?></h3><p>Healthy</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon orange"><i class="fas fa-exclamation"></i></div>
            <div class="stat-info"><h3><?= $warning ?></h3><p>Warning</p></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="stat-card">
            <div class="stat-icon red"><i class="fas fa-times"></i></div>
            <div class="stat-info"><h3><?= $critical ?></h3><p>Critical</p></div>
        </div>
    </div>
</div>

<?php if ($total === 0): ?>
<div class="alert alert-success"><i class="fas fa-check-circle"></i> No integrity mismatches detected in this audit pass.</div>
<?php endif; ?>

<?php if ($detailItem): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning-subtle"><strong>Repair Plan (read-only)</strong></div>
    <div class="card-body">
        <p><strong><?= e($detailItem['label'] ?? '') ?></strong></p>
        <p class="mb-1"><span class="text-muted">Expected:</span> <?= e($detailItem['expected'] ?? '') ?></p>
        <p class="mb-3"><span class="text-muted">Actual:</span> <?= e($detailItem['actual'] ?? '') ?></p>
        <?php if (!empty($detailItem['repair_plan'])): ?>
        <h6>Proposed repair</h6>
        <pre class="bg-light p-3 small mb-0"><?= e(json_encode($detailItem['repair_plan'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre>
        <?php else: ?>
        <p class="text-muted mb-0"><?= e($detailItem['action'] ?? '') ?></p>
        <?php endif; ?>
        <a href="<?= url('accounting/financial-reconciliation?run=1') ?>" class="btn btn-sm btn-outline-secondary mt-3">Back to audit</a>
    </div>
</div>
<?php endif; ?>

<?php foreach ($categories as $catKey => $items): ?>
<div class="card mb-3">
    <div class="card-header">
        <strong><?= e($categoryLabels[$catKey] ?? ucfirst(str_replace('_', ' ', $catKey))) ?></strong>
        <span class="badge bg-secondary ms-2"><?= count($items) ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead>
                <tr>
                    <th>Record</th>
                    <th class="text-end">Amount</th>
                    <th>Expected</th>
                    <th>Actual</th>
                    <th>Severity</th>
                    <th>Action</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item):
                    $itemKey = ($item['category'] ?? '') . ':' . ($item['record_type'] ?? '') . ':' . ($item['record_id'] ?? 0);
                    $sev = (string) ($item['severity'] ?? 'warning');
                    $badge = match ($sev) {
                        'critical', 'high' => 'danger',
                        default => 'warning',
                    };
                ?>
                <tr>
                    <td><?= e($item['label'] ?? '') ?></td>
                    <td class="text-end"><?= format_money((float) ($item['amount'] ?? 0)) ?></td>
                    <td class="small"><?= e($item['expected'] ?? '') ?></td>
                    <td class="small"><?= e($item['actual'] ?? '') ?></td>
                    <td><span class="badge bg-<?= $badge ?>"><?= e(strtoupper($sev)) ?></span></td>
                    <td class="small"><?= e($item['action'] ?? '') ?></td>
                    <td>
                        <a href="<?= url('accounting/financial-reconciliation?run=1&detail=' . urlencode($itemKey)) ?>" class="btn btn-sm btn-outline-primary">View Plan</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<?php endif; ?>
