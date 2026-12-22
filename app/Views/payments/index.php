<div class="action-bar">
    <div class="filters">
        <form method="GET" action="<?= url('payments') ?>" class="d-flex gap-2 align-items-end flex-wrap">
            <?= report_route_hidden_input('payments') ?>
            <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
            <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
            <div><label class="form-label small mb-0">Type</label>
                <select name="payment_type" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="advance" <?= ($payment_type ?? '') === 'advance' ? 'selected' : '' ?>>Advance</option>
                    <option value="invoice" <?= ($payment_type ?? '') === 'invoice' ? 'selected' : '' ?>>Invoice Payment</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        </form>
    </div>
    <a href="<?= base_url('payments/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> Receive Payment</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-hand-holding-usd"></i></div><div class="stat-info"><h3><?= format_money($totalAdvance ?? 0) ?></h3><p>Advance Received</p></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-file-invoice-dollar"></i></div><div class="stat-info"><h3><?= format_money($totalInvoice ?? 0) ?></h3><p>Invoice Payments</p></div></div></div>
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon orange"><i class="fas fa-money-bill-wave"></i></div><div class="stat-info"><h3><?= format_money($totalReceived ?? 0) ?></h3><p>Total Received</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-money-bill-wave"></i> Customer Payments</h5></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead><tr><th>Payment No</th><th>Date</th><th>Type</th><th>Customer</th><th>Linked To</th><th>Mode</th><th class="text-end">Amount</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-5">No payments.</td></tr>
                <?php else: foreach ($payments as $p): ?>
                <tr>
                    <td><a href="<?= base_url('payments/' . $p['id']) ?>"><?= e($p['payment_no']) ?></a></td>
                    <td><?= format_date($p['payment_date']) ?></td>
                    <td><span class="badge <?= ($p['payment_type'] ?? '') === 'advance' ? 'badge-pending' : 'badge-completed' ?>"><?= e(ucfirst($p['payment_type'] ?? 'general')) ?></span></td>
                    <td><?= e($p['customer_name'] ?? '-') ?></td>
                    <td><?php if (!empty($p['invoice_no'])): ?><a href="<?= base_url('invoices/' . $p['invoice_id']) ?>"><?= e($p['invoice_no']) ?></a><?php elseif (!empty($p['order_no'])): ?><a href="<?= base_url('orders/' . $p['order_id']) ?>"><?= e($p['order_no']) ?></a><?php else: ?>—<?php endif; ?></td>
                    <td><?= e(ucfirst($p['payment_mode'])) ?></td>
                    <td class="text-end text-success"><?= format_money($p['amount']) ?></td>
                    <td class="text-end"><a href="<?= base_url('payments/' . $p['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon"><i class="fas fa-eye"></i></a></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && (int) $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'payments') ?>
<?php endif; ?>

