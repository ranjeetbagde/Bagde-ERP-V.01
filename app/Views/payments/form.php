<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-money-bill-wave"></i> Receive Payment</h5>
                <a href="<?= base_url('payments') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= url('payments/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label d-block">Payment Type <span class="text-danger">*</span></label>
                            <div class="d-flex flex-wrap gap-3">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_type" id="type_advance" value="advance"
                                        <?= old('payment_type', $_GET['payment_type'] ?? 'advance') === 'advance' ? 'checked' : '' ?>
                                        onchange="togglePaymentType()">
                                    <label class="form-check-label" for="type_advance">Advance Payment</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="payment_type" id="type_invoice" value="invoice"
                                        <?= old('payment_type', $_GET['payment_type'] ?? '') === 'invoice' ? 'checked' : '' ?>
                                        onchange="togglePaymentType()">
                                    <label class="form-check-label" for="type_invoice">Invoice Payment</label>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Customer <span class="text-danger">*</span></label>
                            <select name="customer_id" id="customer_id" class="form-select" required onchange="loadCustomerLinks(this.value)">
                                <option value="">Select Customer</option>
                                <?php foreach ($customers ?? [] as $c): ?>
                                <option value="<?= $c['id'] ?>" data-balance="<?= $c['current_balance'] ?>"
                                    <?= (int) old('customer_id', $_GET['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?> — Due: <?= format_money($c['current_balance']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6" id="field_order">
                            <label class="form-label">Order <span class="text-danger">*</span></label>
                            <select name="order_id" id="order_id" class="form-select">
                                <option value="">Select Order</option>
                            </select>
                        </div>
                        <div class="col-md-6 d-none" id="field_invoice">
                            <label class="form-label">Invoice <span class="text-danger">*</span></label>
                            <select name="invoice_id" id="invoice_id" class="form-select">
                                <option value="">Select Invoice</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount (₹) <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" name="amount" class="form-control" required min="0.01">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Payment Mode</label>
                            <select name="payment_mode" id="payment_mode" class="form-select" onchange="togglePaymentFields()">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="bank">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                            </select>
                        </div>
                        <div class="col-md-4 payment-extra d-none" id="field_reference">
                            <label class="form-label">Reference / UTR No <span class="text-danger reference-required d-none">*</span></label>
                            <input type="text" name="reference_no" class="form-control">
                        </div>
                        <div class="col-md-4 payment-extra d-none" id="field_bank">
                            <label class="form-label">Bank Name</label>
                            <input type="text" name="bank_name" class="form-control">
                        </div>
                        <div class="col-md-4 payment-extra d-none" id="field_cheque">
                            <label class="form-label">Cheque No</label>
                            <input type="text" name="cheque_no" class="form-control">
                        </div>
                        <div class="col-md-4 payment-extra d-none" id="field_cheque_date">
                            <label class="form-label">Cheque Date</label>
                            <input type="date" name="cheque_date" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent mt-3"><i class="fas fa-check"></i> Save Payment</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$pageScripts = <<<'JS'
<script>
function paymentType() {
    return document.querySelector('input[name="payment_type"]:checked')?.value || 'advance';
}
function togglePaymentType() {
    const type = paymentType();
    const orderField = document.getElementById('field_order');
    const invoiceField = document.getElementById('field_invoice');
    const orderSel = document.getElementById('order_id');
    const invoiceSel = document.getElementById('invoice_id');
    if (type === 'advance') {
        orderField.classList.remove('d-none');
        invoiceField.classList.add('d-none');
        orderSel.required = true;
        invoiceSel.required = false;
        invoiceSel.value = '';
    } else {
        orderField.classList.add('d-none');
        invoiceField.classList.remove('d-none');
        orderSel.required = false;
        invoiceSel.required = true;
        orderSel.value = '';
    }
    const cid = document.getElementById('customer_id').value;
    if (cid) loadCustomerLinks(cid);
}
function togglePaymentFields() {
    const mode = document.getElementById('payment_mode').value;
    document.querySelectorAll('.payment-extra').forEach(el => el.classList.add('d-none'));
    document.querySelectorAll('.reference-required').forEach(el => el.classList.add('d-none'));
    if (mode === 'upi' || mode === 'bank') {
        document.getElementById('field_reference').classList.remove('d-none');
    }
    if (mode === 'bank') document.getElementById('field_bank').classList.remove('d-none');
    if (mode === 'cheque') {
        document.getElementById('field_cheque').classList.remove('d-none');
        document.getElementById('field_cheque_date').classList.remove('d-none');
        document.getElementById('field_bank').classList.remove('d-none');
    }
}
function loadCustomerLinks(customerId) {
    const type = paymentType();
    if (type === 'advance') {
        const sel = document.getElementById('order_id');
        sel.innerHTML = '<option value="">Select Order</option>';
        if (!customerId) return;
        ajax(routeUrl('api/orders/by-customer/' + customerId + '?uninvoiced=1')).then(d => {
            (d.orders || []).forEach(o => {
                const opt = document.createElement('option');
                opt.value = o.id;
                opt.textContent = o.order_no + ' — Bal: ₹' + fmtAmt(o.balance_amount || 0);
                sel.appendChild(opt);
            });
        });
    } else {
        const sel = document.getElementById('invoice_id');
        sel.innerHTML = '<option value="">Select Invoice</option>';
        if (!customerId) return;
        ajax(routeUrl('api/invoices/by-customer/' + customerId)).then(d => {
            (d.invoices || []).forEach(i => {
                const opt = document.createElement('option');
                opt.value = i.id;
                opt.textContent = i.invoice_no + ' — Due: ₹' + fmtAmt(i.balance_amount || 0);
                sel.appendChild(opt);
            });
        });
    }
}
document.addEventListener('DOMContentLoaded', function() {
    togglePaymentType();
    togglePaymentFields();
    const cid = document.getElementById('customer_id').value;
    if (cid) loadCustomerLinks(cid);
});
</script>
JS;
?>
