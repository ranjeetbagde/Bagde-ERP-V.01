<?php
$payBadge = match ($paymentStatus ?? 'Unpaid') {
    'Paid' => 'paid',
    'Partially Paid' => 'partial',
    default => 'unpaid',
};
?>
<div class="action-bar">
    <div>
        <a href="<?= base_url('invoices') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
        <?php if (!empty($invoice['order_id'])): ?>
        <a href="<?= base_url('orders/' . $invoice['order_id']) ?>" class="btn btn-outline-primary btn-sm"><i class="fas fa-file-invoice"></i> View Order</a>
        <?php endif; ?>
    </div>
    <div class="d-flex gap-2">
        <?php if (Auth::hasPermission('invoices.edit')): ?>
        <a href="<?= base_url('invoices/' . $invoice['id'] . '/edit') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-edit"></i> Edit</a>
        <?php endif; ?>
        <a href="<?= base_url('invoices/' . $invoice['id'] . '/print') ?>" class="btn btn-primary btn-sm" target="_blank"><i class="fas fa-print"></i> Print</a>
        <a href="<?= base_url('invoices/' . $invoice['id'] . '/pdf') ?>" class="btn btn-outline-danger btn-sm"><i class="fas fa-file-pdf"></i> PDF</a>
        <?php
        $waMobile = preg_replace('/\D+/', '', (string) ($invoice['customer_mobile'] ?? ''));
        if (strlen($waMobile) === 10) $waMobile = '91' . $waMobile;
        $waText = 'Namaste ' . ($invoice['customer_name'] ?? '') . ', aapka invoice ' . $invoice['invoice_no']
            . ' taiyaar hai. Total: ' . format_money($invoice['total_amount'])
            . ((float) ($invoice['balance_amount'] ?? 0) > 0.01
                ? ', baki: ' . format_money($invoice['balance_amount']) . '. Kripya bhugtan kar dein.'
                    . (setting('company_upi', '') !== '' ? ' UPI: ' . setting('company_upi', '') : '')
                    . ' Dhanyavaad — Bagde Enterprises'
                : '. Bhugtan mil gaya hai, dhanyavaad — Bagde Enterprises');
        ?>
        <?php if ($waMobile !== ''): ?>
        <a href="https://wa.me/<?= e($waMobile) ?>?text=<?= urlencode($waText) ?>" class="btn btn-success btn-sm" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> WhatsApp</a>
        <?php endif; ?>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="card mb-0">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Invoice <?= e($invoice['invoice_no']) ?></h5>
                <?= status_badge($payBadge) ?>
            </div>
            <div class="card-body">
                <div class="detail-grid mb-4">
                    <div class="detail-item"><label>Date</label><span><?= format_date($invoice['invoice_date']) ?></span></div>
                    <div class="detail-item"><label>Customer</label><span><a href="<?= base_url('customers/' . $invoice['customer_id']) ?>"><?= e($invoice['customer_name'] ?? '') ?></a></span></div>
                    <?php if (!empty($invoice['order_no'])): ?>
                    <div class="detail-item"><label>Order</label><span><a href="<?= base_url('orders/' . $invoice['order_id']) ?>"><?= e($invoice['order_no']) ?></a></span></div>
                    <?php endif; ?>
                    <div class="detail-item"><label>GST No</label><span><?= e($invoice['customer_gst'] ?? '-') ?></span></div>
                </div>
                <table class="table">
                    <thead><tr><th>Description</th><th>Qty</th><th>Rate</th><th class="text-end">Amount</th></tr></thead>
                    <tbody>
                        <?php foreach ($invoice['items'] ?? [] as $item): ?>
                        <tr>
                            <td><?= e($item['description']) ?><?php if (!empty($item['trip_no'])): ?><br><small class="text-muted"><?= e($item['trip_no']) ?></small><?php endif; ?></td>
                            <td><?= e($item['quantity']) ?> <?= e($item['unit']) ?></td>
                            <td><?= format_money($item['rate']) ?></td>
                            <td class="text-end"><?= format_money($item['amount']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr><td colspan="3" class="text-end">Subtotal</td><td class="text-end"><?= format_money($invoice['subtotal'] ?? $invoice['total_amount']) ?></td></tr>
                        <?php if (($invoice['discount'] ?? 0) > 0): ?>
                        <tr><td colspan="3" class="text-end">Discount</td><td class="text-end">-<?= format_money($invoice['discount']) ?></td></tr>
                        <?php endif; ?>
                        <?php if (($invoice['cgst_amount'] ?? 0) + ($invoice['sgst_amount'] ?? 0) + ($invoice['igst_amount'] ?? 0) > 0): ?>
                        <?php if (!empty($invoice['igst_amount'])): ?>
                        <tr><td colspan="3" class="text-end">IGST</td><td class="text-end"><?= format_money($invoice['igst_amount']) ?></td></tr>
                        <?php else: ?>
                        <tr><td colspan="3" class="text-end">CGST</td><td class="text-end"><?= format_money($invoice['cgst_amount']) ?></td></tr>
                        <tr><td colspan="3" class="text-end">SGST</td><td class="text-end"><?= format_money($invoice['sgst_amount']) ?></td></tr>
                        <?php endif; ?>
                        <?php endif; ?>
                        <tr class="table-primary"><td colspan="3" class="text-end fw-bold">Invoice Total</td><td class="text-end fw-bold"><?= format_money($invoice['total_amount']) ?></td></tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>
    <div class="col-lg-4">
        <div class="card mb-4">
            <div class="card-header"><h6 class="mb-0">Payment Summary</h6></div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Invoice Amount</span><strong><?= format_money($invoice['total_amount']) ?></strong></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Advance Adjusted</span><span class="text-info"><?= format_money($invoice['advance_received'] ?? 0) ?></span></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Received</span><span class="text-success"><?= format_money(($invoice['amount_received'] ?? 0) - ($invoice['advance_received'] ?? 0)) ?></span></div>
                <div class="d-flex justify-content-between py-2 border-bottom"><span>Outstanding</span><span class="text-danger fw-bold"><?= format_money($invoice['balance_amount']) ?></span></div>
                <div class="d-flex justify-content-between py-2"><span>Status</span><span><?= e($paymentStatus ?? 'Unpaid') ?></span></div>
            </div>
        </div>

        <?php if ((float)($invoice['balance_amount'] ?? 0) > 0.01 && can('payments.create')): ?>
        <div class="card" id="collect-payment">
            <div class="card-header"><h6 class="mb-0"><i class="fas fa-money-bill-wave"></i> Collect Payment</h6></div>
            <div class="card-body">
                <form method="POST" action="<?= url('invoices/' . $invoice['id'] . '/payment') ?>">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Amount</label>
                        <input type="number" step="0.01" name="amount" class="form-control" max="<?= amount_input($invoice['balance_amount']) ?>" value="<?= amount_input($invoice['balance_amount']) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Mode</label>
                        <select name="payment_mode" class="form-select">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="bank">Bank</option>
                            <option value="cheque">Cheque</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Date</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reference No</label>
                        <input type="text" name="reference_no" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-accent w-100"><i class="fas fa-check"></i> Collect Payment</button>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h6 class="mb-0">Payment History</h6></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Payment No</th><th>Mode</th><th>Reference</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <?php if (empty($payments)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No payments recorded yet<?= (float)($invoice['advance_received'] ?? 0) > 0 ? ' (advance adjusted at invoice generation)' : '' ?>.</td></tr>
                <?php else: foreach ($payments as $pay): ?>
                <tr>
                    <td><?= format_date($pay['payment_date']) ?></td>
                    <td><a href="<?= base_url('payments/' . $pay['id']) ?>"><?= e($pay['payment_no']) ?></a></td>
                    <td><?= e(ucfirst($pay['payment_mode'])) ?></td>
                    <td><?= e($pay['reference_no'] ?: '—') ?></td>
                    <td class="text-end text-success"><?= format_money($pay['amount']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
