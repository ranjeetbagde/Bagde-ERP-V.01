<?php
/** @var list<array<string, mixed>> $issues */
/** @var array<string, mixed>|null $plan */
/** @var int $paymentId */
/** @var string $date */
/** @var bool $schemaOk */
/** @var string $schemaError */
/** @var array<string, mixed>|null $lockInfo */

$flashError = Session::getFlash('error');
$flashSuccess = Session::getFlash('success');
$flashInfo = Session::getFlash('info');
?>

<?= ui('page_header', [
    'title' => 'Payment Integrity',
    'breadcrumb' => '<a href="' . base_url('accounting') . '">Accounting</a> / Payment Integrity',
]) ?>

<?php include __DIR__ . '/_nav.php'; ?>

<?php if ($flashError): ?>
<div class="alert alert-danger"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($flashSuccess): ?>
<div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>
<?php if ($flashInfo): ?>
<div class="alert alert-info"><?= e($flashInfo) ?></div>
<?php endif; ?>

<?php if (!$schemaOk): ?>
<div class="alert alert-danger">
    <strong>Required schema missing.</strong> <?= e($schemaError) ?>
</div>
<?php endif; ?>

<?php if (!empty($lockInfo['locked'])): ?>
<div class="alert alert-warning">
    <i class="fas fa-lock"></i> Financial period is locked. Unlock before applying repairs.
</div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header"><strong>Audit</strong></div>
    <div class="card-body">
        <form method="GET" action="<?= url('accounting/payment-integrity') ?>" class="row g-2 align-items-end">
            <?= report_route_hidden_input('accounting/payment-integrity') ?>
            <div class="col-md-3">
                <label class="form-label">Date (optional)</label>
                <input type="date" name="date" class="form-control" value="<?= e($date) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label">Payment ID (optional)</label>
                <input type="number" name="payment_id" class="form-control" min="1"
                       value="<?= $paymentId > 0 ? $paymentId : '' ?>" placeholder="customer_payments.id">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">Run Audit</button>
            </div>
        </form>
        <p class="text-muted small mt-2 mb-0">
            Audits linkage between customer payments, ledger, cash/bank, and order payments.
            Repair uses unified payment reversal — one action synchronizes all linked records.
        </p>
    </div>
</div>

<?php if ($plan && ($plan['status'] ?? '') === 'repairable'): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning-subtle">
        <strong>Repair Plan — <?= e($plan['payment_no'] ?? '') ?></strong>
        (Payment ID <?= (int) ($plan['payment_id'] ?? 0) ?>)
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-4">
                <div class="text-muted small">Amount / Mode</div>
                <div><?= format_money($plan['amount'] ?? 0) ?> · <?= e($plan['payment_mode'] ?? 'cash') ?></div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Current state</div>
                <div><code><?= e(json_encode($plan['current'] ?? [], JSON_UNESCAPED_UNICODE)) ?></code></div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small">Proposed</div>
                <div><?= e($plan['proposed'] ?? '') ?></div>
            </div>
        </div>
        <?php if (!empty($plan['steps'])): ?>
        <ul class="mb-3">
            <?php foreach ($plan['steps'] as $step): ?>
            <li><?= e($step['description'] ?? $step['code'] ?? '') ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php if ($schemaOk && can('accounting.corrections.edit') && empty($lockInfo['locked'])): ?>
        <form method="POST" action="<?= url('accounting/payment-integrity/repair') ?>" class="border rounded p-3 bg-light"
              onsubmit="return confirm('Apply unified payment repair for <?= e($plan['payment_no'] ?? '') ?>?');">
            <?= CSRF::field() ?>
            <?= report_route_hidden_input('accounting/payment-integrity/repair') ?>
            <input type="hidden" name="payment_id" value="<?= (int) ($plan['payment_id'] ?? 0) ?>">
            <div class="mb-2">
                <label class="form-label">Reason (min 10 characters)</label>
                <textarea name="reason" class="form-control" rows="2" required minlength="10"
                          placeholder="e.g. Complete partial reversal — sync cash/ledger with reversed payment"></textarea>
            </div>
            <div class="mb-3">
                <label class="form-label">Confirmation — type <strong>YES</strong> to apply</label>
                <input type="text" name="confirm" class="form-control" autocomplete="off" required
                       placeholder="YES">
            </div>
            <button type="submit" class="btn btn-warning">
                <i class="fas fa-wrench"></i> Apply Repair
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php elseif ($plan && ($plan['status'] ?? '') === 'manual'): ?>
<div class="alert alert-secondary"><?= e($plan['message'] ?? 'Manual review required.') ?></div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <strong>Integrity Issues</strong>
        <span class="badge bg-<?= count($issues) > 0 ? 'warning text-dark' : 'success' ?>">
            <?= count($issues) ?> issue(s)
        </span>
    </div>
    <div class="card-body p-0">
        <?php if ($issues === []): ?>
        <div class="p-4 text-muted">No issues found<?= $paymentId > 0 ? ' for this payment' : '' ?>.</div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Payment</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Ledger</th>
                        <th>Cash</th>
                        <th>Bank</th>
                        <th>Issue</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($issues as $row): ?>
                    <tr>
                        <td><?= e($row['customer'] ?? '—') ?></td>
                        <td>
                            <a href="<?= url('payments/' . (int) ($row['payment_id'] ?? 0)) ?>">
                                <?= e($row['payment_no'] ?? '—') ?>
                            </a>
                        </td>
                        <td><?= format_money($row['amount'] ?? 0) ?></td>
                        <td><span class="badge bg-secondary"><?= e($row['payment_status'] ?? '—') ?></span></td>
                        <td><?= e($row['ledger_status'] ?? '—') ?></td>
                        <td><?= e($row['cash_status'] ?? '—') ?></td>
                        <td><?= e($row['bank_status'] ?? '—') ?></td>
                        <td><span class="badge bg-<?= ($row['severity'] ?? '') === 'high' ? 'danger' : 'warning text-dark' ?>">
                            <?= e($row['mismatch'] ?? $row['code'] ?? '—') ?>
                        </span></td>
                        <td>
                            <?php if (!empty($row['payment_id'])): ?>
                            <a href="<?= url('accounting/payment-integrity?payment_id=' . (int) $row['payment_id']) ?>"
                               class="btn btn-sm btn-outline-primary">Repair</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
