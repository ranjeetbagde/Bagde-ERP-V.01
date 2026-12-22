<?php
/**
 * Admin-only manual invoice (legacy mode). No trip loading — order workflow is standard.
 */
?>
<div class="row justify-content-center">
    <div class="col-lg-11">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-file-invoice-dollar"></i> Legacy Manual Invoice</h5>
                <a href="<?= base_url('invoices') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <div class="alert alert-warning py-2 mb-4">
                    <small><i class="fas fa-lock"></i> <strong>Admin Legacy Mode.</strong> Standard billing: open the <a href="<?= base_url('orders') ?>">Order</a>, complete delivery challans, then use <strong>Generate Invoice</strong>.</small>
                </div>
                <?php if (!empty($billingPolicy)): ?>
                <div class="alert alert-info py-2 mb-4"><small>Billing policy: <strong><?= e($billingPolicy) ?></strong></small></div>
                <?php endif; ?>

                <form method="POST" action="<?= url('invoices/legacy/store') ?>" id="invoiceForm">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="legacy_mode" value="1">
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label">Invoice No</label>
                            <input type="text" class="form-control" value="<?= e($nextInvoiceNo ?? '') ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Customer <span class="text-danger">*</span></label>
                            <select name="customer_id" id="customer_id" class="form-select" required>
                                <option value="">Select Customer</option>
                                <?php foreach ($customers ?? [] as $c): ?>
                                <option value="<?= $c['id'] ?>"><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Invoice Type</label>
                            <select name="invoice_type" id="invoice_type" class="form-select" onchange="toggleGst()">
                                <option value="non_gst">Non-GST</option>
                                <option value="tax">GST Invoice</option>
                                <option value="proforma">Proforma</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order Reference (Optional)</label>
                            <select name="order_id" class="form-select">
                                <option value="">None</option>
                                <?php foreach ($orders ?? [] as $o): ?>
                                <option value="<?= $o['id'] ?>"><?= e($o['order_no']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <div class="form-section-title">Invoice Items</div>
                    <div class="table-responsive mb-3">
                        <table class="table" id="itemsTable">
                            <thead>
                                <tr>
                                    <th>Description</th>
                                    <th>Material</th>
                                    <th>Qty</th>
                                    <th>Unit</th>
                                    <th>Rate</th>
                                    <th class="text-end">Amount</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="item-row">
                                    <td><input type="text" name="items[0][description]" class="form-control form-control-sm" required></td>
                                    <td>
                                        <select name="items[0][material_id]" class="form-select form-select-sm" required>
                                            <option value="">Material</option>
                                            <?php foreach ($materials ?? [] as $m): ?>
                                            <option value="<?= $m['id'] ?>"><?= e($m['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[0][quantity]" class="form-control form-control-sm item-qty" value="1" oninput="calcInvoiceRow(this)"></td>
                                    <td><input type="text" name="items[0][unit]" class="form-control form-control-sm" value="trip"></td>
                                    <td><input type="number" step="0.01" name="items[0][rate]" class="form-control form-control-sm item-rate" oninput="calcInvoiceRow(this)"></td>
                                    <td><input type="number" step="0.01" name="items[0][amount]" class="form-control form-control-sm item-amount text-end" readonly></td>
                                    <td></td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr><td colspan="7"><button type="button" class="btn btn-sm btn-outline-primary" onclick="addInvoiceRow()"><i class="fas fa-plus"></i> Add Row</button></td></tr>
                            </tfoot>
                        </table>
                    </div>

                    <div class="row g-3 justify-content-end">
                        <div class="col-md-3">
                            <label class="form-label">Subtotal</label>
                            <input type="text" id="subtotal_display" class="form-control bg-light" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Discount</label>
                            <input type="number" step="0.01" name="discount" id="discount" class="form-control" value="0" oninput="calcInvoiceTotal()">
                        </div>
                        <div class="col-md-3 gst-fields" style="display:none">
                            <label class="form-label">Inter-state (IGST)</label>
                            <div class="form-check mt-2">
                                <input type="checkbox" name="igst" id="igst" class="form-check-input" onchange="calcInvoiceTotal()">
                                <label class="form-check-label" for="igst">Apply IGST</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Advance Adjusted</label>
                            <input type="number" step="0.01" name="advance_received" id="advance_received" class="form-control" value="0">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Total Amount</label>
                            <input type="text" id="total_display" class="form-control fw-bold bg-light" readonly>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-warning mt-3"><i class="fas fa-save"></i> Save Legacy Invoice</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$materialOptions = '';
foreach ($materials ?? [] as $m) {
    $materialOptions .= '<option value="' . $m['id'] . '">' . e($m['name']) . '</option>';
}
$pageScripts = <<<JS
<script>
let itemIndex = 1;
function toggleGst() {
    const show = document.getElementById('invoice_type').value === 'tax';
    document.querySelectorAll('.gst-fields').forEach(el => el.style.display = show ? 'block' : 'none');
    calcInvoiceTotal();
}
function calcInvoiceRow(el) {
    const row = el.closest('tr');
    const qty = parseFloat(row.querySelector('.item-qty').value) || 0;
    const rate = parseFloat(row.querySelector('.item-rate').value) || 0;
    row.querySelector('.item-amount').value = fmtAmt(qty * rate);
    calcInvoiceTotal();
}
function calcInvoiceTotal() {
    let sub = 0;
    document.querySelectorAll('.item-amount').forEach(el => sub += parseFloat(el.value) || 0);
    const discount = parseFloat(document.getElementById('discount').value) || 0;
    const taxable = Math.max(0, sub - discount);
    let tax = 0;
    if (document.getElementById('invoice_type').value === 'tax') {
        tax = taxable * 0.18;
    }
    document.getElementById('subtotal_display').value = fmtAmt(sub);
    document.getElementById('total_display').value = fmtAmt(taxable + tax);
}
function addInvoiceRow() {
    const tbody = document.querySelector('#itemsTable tbody');
    const tr = document.createElement('tr');
    tr.className = 'item-row';
    tr.innerHTML = `<td><input type="text" name="items[\${itemIndex}][description]" class="form-control form-control-sm" required></td>
        <td><select name="items[\${itemIndex}][material_id]" class="form-select form-select-sm" required><option value="">Material</option>{$materialOptions}</select></td>
        <td><input type="number" step="0.001" name="items[\${itemIndex}][quantity]" class="form-control form-control-sm item-qty" value="1" oninput="calcInvoiceRow(this)"></td>
        <td><input type="text" name="items[\${itemIndex}][unit]" class="form-control form-control-sm" value="trip"></td>
        <td><input type="number" step="0.01" name="items[\${itemIndex}][rate]" class="form-control form-control-sm item-rate" oninput="calcInvoiceRow(this)"></td>
        <td><input type="number" step="0.01" name="items[\${itemIndex}][amount]" class="form-control form-control-sm item-amount text-end" readonly></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove();calcInvoiceTotal()"><i class="fas fa-times"></i></button></td>`;
    tbody.appendChild(tr);
    itemIndex++;
}
document.addEventListener('DOMContentLoaded', () => { toggleGst(); calcInvoiceTotal(); });
</script>
JS;
?>
