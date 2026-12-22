<?php
/** @var array|null $detail */
/** @var list<array<string, mixed>> $affected */
/** @var list<array<string, mixed>> $customers */
/** @var int $customerId */
/** @var array<string, mixed>|null $lockInfo */

$flashError = Session::getFlash('error');
$flashSuccess = Session::getFlash('success');
?>

<?= ui('page_header', [
    'title' => 'Customer Accounting Repair',
    'breadcrumb' => '<a href="' . base_url('accounting') . '">Accounting</a> / Repair',
]) ?>

<?php include __DIR__ . '/_nav.php'; ?>

<?php if ($flashError): ?>
<div class="alert alert-danger"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if ($flashSuccess): ?>
<div class="alert alert-success"><?= e($flashSuccess) ?></div>
<?php endif; ?>

<?php if (!empty($lockInfo['locked'])): ?>
<div class="alert alert-warning">
    <i class="fas fa-lock"></i> Financial period is locked. Unlock before applying repairs.
</div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-body">
        <form method="GET" action="<?= url('accounting/customer-repair') ?>" class="row g-2 align-items-end">
            <?= report_route_hidden_input('accounting/customer-repair') ?>
            <div class="col-md-6">
                <label class="form-label">Customer</label>
                <select name="customer_id" class="form-select">
                    <option value="">— Scan all affected —</option>
                    <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= $customerId === (int) $c['id'] ? 'selected' : '' ?>>
                        <?= e($c['name']) ?> (<?= e($c['customer_code']) ?>) — <?= format_money($c['current_balance']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-primary">Analyze</button>
            </div>
        </form>
    </div>
</div>

<?php if ($detail && !isset($detail['error'])): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning-subtle">
        <strong><?= e($detail['name']) ?></strong> (<?= e($detail['customer_code']) ?>)
    </div>
    <div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <div class="text-muted small">Current Balance</div>
                <div class="fs-5 fw-bold text-danger"><?= format_money($detail['current_balance']) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Expected (Ledger)</div>
                <div class="fs-5 fw-bold text-success"><?= format_money($detail['expected_balance']) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Difference</div>
                <div class="fs-5 fw-bold"><?= format_money($detail['difference']) ?></div>
            </div>
            <div class="col-md-3">
                <div class="text-muted small">Unbilled Order Exposure</div>
                <div class="fs-5"><?= format_money($detail['unbilled_exposure']) ?></div>
            </div>
        </div>

        <?php if (!empty($detail['duplicate_order_invoice'])): ?>
        <h6 class="text-danger">Duplicate Order + Invoice Debits</h6>
        <div class="table-responsive mb-3">
            <table class="table table-sm">
                <thead>
                    <tr>
                        <th>Order</th>
                        <th>Order Debit</th>
                        <th>Invoice</th>
                        <th>Duplicate</th>
                        <th>Proposed Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($detail['duplicate_order_invoice'] as $dup): ?>
                    <tr>
                        <td><?= e($dup['order_no']) ?></td>
                        <td><?= format_money($dup['order_debit']) ?></td>
                        <td><?= e($dup['invoice_no']) ?></td>
                        <td><?= format_money($dup['duplicate_amount']) ?></td>
                        <td><span class="badge bg-warning text-dark">Reverse order receivable</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (!empty($detail['repair_plan'])): ?>
        <h6>Repair Plan</h6>
        <ul class="mb-3">
            <?php foreach ($detail['repair_plan'] as $step): ?>
            <li><?= e($step['description'] ?? $step['reason'] ?? $step['action']) ?></li>
            <?php endforeach; ?>
        </ul>

        <?php if (can('accounting.corrections.edit') && empty($lockInfo['locked'])): ?>
        <form method="POST" action="<?= url('accounting/customer-repair/apply') ?>" class="border rounded p-3 bg-light"
              onsubmit="return confirm('Apply accounting repair for this customer?');">
            <?= report_route_hidden_input('accounting/customer-repair/apply') ?>
            <?= CSRF::field() ?>
            <input type="hidden" name="customer_id" value="<?= (int) $detail['customer_id'] ?>">
            <div class="mb-2">
                <label class="form-label">Confirmation — type <strong>YES</strong> to apply</label>
                <input type="text" name="confirm" class="form-control" placeholder="YES" autocomplete="off" required>
            </div>
            <button type="submit" class="btn btn-danger">
                <i class="fas fa-wrench"></i> Apply Repair
            </button>
        </form>
        <?php endif; ?>
        <?php else: ?>
        <div class="alert alert-success mb-0">No repair actions required. Ledger matches expected state.</div>
        <?php endif; ?>
    </div>
</div>
<?php elseif ($detail && isset($detail['error'])): ?>
<div class="alert alert-danger"><?= e($detail['error']) ?></div>
<?php endif; ?>

<?php if ($customerId <= 0 && $affected !== []): ?>
<div class="card">
    <div class="card-header"><strong>Affected Customers</strong> (<?= count($affected) ?>)</div>
    <div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th class="text-end">Current</th>
                    <th class="text-end">Expected</th>
                    <th class="text-end">Diff</th>
                    <th>Issues</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($affected as $row): ?>
                <tr>
                    <td><?= e($row['name']) ?></td>
                    <td class="text-end"><?= format_money($row['current_balance']) ?></td>
                    <td class="text-end"><?= format_money($row['expected_balance']) ?></td>
                    <td class="text-end text-danger"><?= format_money($row['difference']) ?></td>
                    <td>
                        <?php if (!empty($row['duplicate_order_invoice'])): ?>
                        <span class="badge bg-warning text-dark">Duplicate debit</span>
                        <?php endif; ?>
                        <?php if (!empty($row['payment_issues'])): ?>
                        <span class="badge bg-info">Payment sync</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <a href="<?= url('accounting/customer-repair?customer_id=' . (int) $row['customer_id']) ?>" class="btn btn-sm btn-outline-primary">Review</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php elseif ($customerId <= 0 && !empty($scanRequested)): ?>
<div class="alert alert-info">Scan complete — no discrepancies detected.</div>
<?php elseif ($customerId <= 0): ?>
<div class="alert alert-info">Select a customer and click Analyze, or choose “Scan all affected” to run a full scan.</div>
<?php endif; ?>
