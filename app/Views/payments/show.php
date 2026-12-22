<div class="action-bar">
    <div><a href="<?= base_url('payments') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <div class="d-flex gap-2">
        <a href="<?= base_url('payments/' . $payment['id'] . '/print') ?>" class="btn btn-primary btn-sm" target="_blank"><i class="fas fa-print"></i> Print Receipt</a>
        <a href="<?= base_url('payments/' . $payment['id'] . '/pdf') ?>" class="btn btn-outline-secondary btn-sm" target="_blank"><i class="fas fa-file-pdf"></i> PDF</a>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5>Payment <?= e($payment['payment_no']) ?></h5></div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="detail-item"><label>Date</label><span><?= format_date($payment['payment_date']) ?></span></div>
            <div class="detail-item"><label>Customer</label><span><a href="<?= base_url('customers/' . $payment['customer_id']) ?>"><?= e($payment['customer_name'] ?? '') ?></a></span></div>
            <div class="detail-item"><label>Amount</label><span class="text-success fs-4 fw-bold"><?= format_money($payment['amount']) ?></span></div>
            <div class="detail-item"><label>Type</label><span><?= e(ucfirst($payment['payment_type'] ?? 'general')) ?></span></div>
            <div class="detail-item"><label>Mode</label><span><?= e(ucfirst($payment['payment_mode'])) ?></span></div>
            <?php if (!empty($payment['reference_no'])): ?>
            <div class="detail-item"><label>Reference</label><span><?= e($payment['reference_no']) ?></span></div>
            <?php endif; ?>
            <?php if (!empty($payment['order_id'])): ?>
            <div class="detail-item"><label>Order</label><span><a href="<?= base_url('orders/' . $payment['order_id']) ?>"><?= e($payment['order_no'] ?? '') ?></a></span></div>
            <?php endif; ?>
            <?php if (!empty($payment['linked_invoice_id'])): ?>
            <div class="detail-item"><label>Invoice</label><span><a href="<?= base_url('invoices/' . $payment['linked_invoice_id']) ?>"><?= e($payment['invoice_no'] ?? '') ?></a></span></div>
            <?php endif; ?>
            <?php if (!empty($payment['remarks'])): ?>
            <div class="detail-item"><label>Remarks</label><span><?= e($payment['remarks']) ?></span></div>
            <?php endif; ?>
            <div class="detail-item"><label>Recorded</label><span><?= format_datetime($payment['created_at']) ?></span></div>
        </div>
    </div>
</div>
