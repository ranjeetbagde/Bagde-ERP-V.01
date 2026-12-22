<?php
$audit = $audit ?? [];
$summary = $audit['summary'] ?? [];
$overallPass = !empty($summary['overall_pass']);
?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="mb-3">
    <span class="text-muted small">Generated <?= e($audit['generated_at'] ?? '') ?></span>
    · Billing: <strong><?= e($audit['billing_label'] ?? '') ?></strong>
</div>

<div class="alert <?= $overallPass ? 'alert-success' : 'alert-danger' ?> mb-4">
    <div class="d-flex align-items-center gap-2">
        <i class="fas fa-<?= $overallPass ? 'check-circle' : 'exclamation-triangle' ?> fa-lg"></i>
        <div>
            <strong><?= $overallPass ? 'OVERALL PASS' : 'RECONCILIATION ISSUES DETECTED' ?></strong>
            <div class="small mb-0">
                <?= (int) ($summary['invoices_passed'] ?? 0) ?> / <?= (int) ($summary['invoices_total'] ?? 0) ?> invoices pass all checks.
                <?php if (!empty($summary['invoices_failed'])): ?>
                    · <?= (int) $summary['invoices_failed'] ?> failed
                <?php endif; ?>
                <?php if (!empty($summary['orphan_payments'])): ?>
                    · <?= (int) $summary['orphan_payments'] ?> orphan payment(s)
                <?php endif; ?>
                <?php if (!empty($summary['duplicate_ledger'])): ?>
                    · <?= (int) $summary['duplicate_ledger'] ?> duplicate ledger group(s)
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-check"></i></div><div class="stat-info"><h3><?= (int) ($summary['invoices_passed'] ?? 0) ?></h3><p>Invoices PASS</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-times"></i></div><div class="stat-info"><h3><?= (int) ($summary['invoices_failed'] ?? 0) ?></h3><p>Invoices FAIL</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon orange"><i class="fas fa-unlink"></i></div><div class="stat-info"><h3><?= (int) ($summary['orphan_payments'] ?? 0) ?></h3><p>Orphan Payments</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-clone"></i></div><div class="stat-info"><h3><?= (int) ($summary['duplicate_ledger'] ?? 0) ?></h3><p>Duplicate Ledger</p></div></div></div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">System Checks</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                    <?php foreach ($audit['system_checks'] ?? [] as $check): ?>
                        <tr>
                            <td class="w-25">
                                <span class="badge bg-<?= !empty($check['pass']) ? 'success' : 'danger' ?>">
                                    <?= !empty($check['pass']) ? 'PASS' : 'FAIL' ?>
                                </span>
                            </td>
                            <td><?= e($check['label'] ?? '') ?></td>
                            <td class="text-muted small"><?= e($check['detail'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="mb-0">Dashboard KPI Sources</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                    <?php foreach ($audit['kpi_audit'] ?? [] as $check): ?>
                        <tr>
                            <td class="w-25">
                                <span class="badge bg-<?= !empty($check['pass']) ? 'success' : 'danger' ?>">
                                    <?= !empty($check['pass']) ? 'PASS' : 'FAIL' ?>
                                </span>
                            </td>
                            <td><?= e($check['label'] ?? '') ?></td>
                            <td class="text-muted small"><?= e($check['detail'] ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header"><h5 class="mb-0">Report Module Verification</h5></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <tbody>
            <?php foreach ($audit['report_audit'] ?? [] as $check): ?>
                <tr>
                    <td class="w-25">
                        <span class="badge bg-<?= !empty($check['pass']) ? 'success' : 'danger' ?>">
                            <?= !empty($check['pass']) ? 'PASS' : 'FAIL' ?>
                        </span>
                    </td>
                    <td><?= e($check['label'] ?? '') ?></td>
                    <td class="text-muted small"><?= e($check['detail'] ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($audit['orphan_payments'])): ?>
<div class="card mb-4 border-warning">
    <div class="card-header bg-warning-subtle"><h5 class="mb-0 text-warning-emphasis">Orphan Payments</h5></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Payment</th><th>Date</th><th>Order</th><th>Invoice</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            <?php foreach ($audit['orphan_payments'] as $p): ?>
                <tr>
                    <td><a href="<?= base_url('payments/' . $p['id']) ?>"><?= e($p['payment_no']) ?></a></td>
                    <td><?= format_date($p['payment_date']) ?></td>
                    <td><?= e($p['order_no'] ?? '-') ?></td>
                    <td><?= e($p['invoice_no'] ?? '-') ?></td>
                    <td class="text-end"><?= format_money($p['amount']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($audit['duplicate_ledger'])): ?>
<div class="card mb-4 border-danger">
    <div class="card-header bg-danger-subtle"><h5 class="mb-0 text-danger">Duplicate Ledger Entries</h5></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Reference</th><th>Debit</th><th>Credit</th><th>Description</th><th>Count</th></tr></thead>
            <tbody>
            <?php foreach ($audit['duplicate_ledger'] as $row): ?>
                <tr>
                    <td><?= e($row['reference_type']) ?> #<?= (int) $row['reference_id'] ?></td>
                    <td><?= format_money($row['debit']) ?></td>
                    <td><?= format_money($row['credit']) ?></td>
                    <td><?= e($row['description']) ?></td>
                    <td><span class="badge bg-danger"><?= (int) $row['entry_count'] ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Invoice Reconciliation — PASS / FAIL</h5>
        <span class="text-muted small">Customer → Order → Trips → Challans → Invoice → Payments</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Status</th>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Order</th>
                        <th>Date</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Received</th>
                        <th class="text-end">Outstanding</th>
                        <th>Payment Status</th>
                        <th>Checks</th>
                    </tr>
                </thead>
                <tbody>
                <?php if (empty($audit['invoices'])): ?>
                    <tr><td colspan="10" class="text-center text-muted py-4">No invoices to audit.</td></tr>
                <?php else: foreach ($audit['invoices'] as $row):
                    $inv = $row['invoice'];
                    $pass = !empty($row['pass']);
                ?>
                    <tr class="<?= $pass ? '' : 'table-danger' ?>">
                        <td>
                            <span class="badge bg-<?= $pass ? 'success' : 'danger' ?>"><?= $pass ? 'PASS' : 'FAIL' ?></span>
                        </td>
                        <td>
                            <a href="<?= base_url('invoices/' . $inv['id']) ?>"><?= e($inv['invoice_no']) ?></a>
                        </td>
                        <td><?= e($inv['customer_name'] ?? '') ?></td>
                        <td><?= e($inv['order_no'] ?? '—') ?></td>
                        <td><?= format_date($inv['invoice_date']) ?></td>
                        <td class="text-end"><?= format_money($inv['total_amount']) ?></td>
                        <td class="text-end"><?= format_money($inv['amount_received']) ?></td>
                        <td class="text-end"><?= format_money($inv['balance_amount']) ?></td>
                        <td><?= e($row['payment_status'] ?? '') ?></td>
                        <td>
                            <?php if ($pass): ?>
                                <span class="text-success small">All checks pass</span>
                            <?php else: ?>
                                <ul class="list-unstyled mb-0 small">
                                <?php foreach ($row['checks'] ?? [] as $check): ?>
                                    <?php if (empty($check['pass'])): ?>
                                        <li class="text-danger"><i class="fas fa-times"></i> <?= e($check['label']) ?></li>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="card mt-4">
    <div class="card-header"><h5 class="mb-0">Audit Rules Reference</h5></div>
    <div class="card-body small text-muted">
        <ol class="mb-0">
            <li>Invoice Total = Item Total + GST − Discount</li>
            <li>Net Payable = Invoice Total − Advance (order prepayment adjusted on invoice)</li>
            <li>Customer Ledger Debit = Invoice Total (invoice billing policy)</li>
            <li>Payments post Customer Ledger Credits only</li>
            <li>Outstanding = Invoice Total − Amount Received</li>
            <li>Payment status: Unpaid / Partially Paid / Paid</li>
            <li>Cash payments → Cash Book · Bank/UPI → Bank Book</li>
            <li>Trip revenue never posts customer ledger under invoice billing</li>
            <li>Dashboard KPIs from independent tables — no duplicate counting</li>
        </ol>
    </div>
</div>
