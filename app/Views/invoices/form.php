<?php
/** @var array|null $invoice — edit mode only */
$isEdit = !empty($invoice);
?>
<div class="row justify-content-center">
    <div class="col-lg-11">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-file-invoice-dollar"></i> Edit Invoice <?= e($invoice['invoice_no'] ?? '') ?></h5>
                <a href="<?= base_url('invoices/' . ($invoice['id'] ?? '')) ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <?php if (!empty($invoice['order_id'])): ?>
                <div class="alert alert-info py-2 mb-4"><small>This invoice is linked to <a href="<?= base_url('orders/' . $invoice['order_id']) ?>">order <?= e($invoice['order_no'] ?? '') ?></a>. Items were auto-generated from delivery challans.</small></div>
                <?php endif; ?>
                <?php if (!empty($billingPolicy)): ?>
                <div class="alert alert-info py-2 mb-4"><small>Billing policy: <strong><?= e($billingPolicy) ?></strong></small></div>
                <?php endif; ?>

                <form method="POST" action="<?= url('invoices/' . $invoice['id'] . '/update') ?>" id="invoiceForm">
                    <?= CSRF::field() ?>
                    <div class="row g-3 mb-4">
                        <div class="col-md-3">
                            <label class="form-label">Invoice No</label>
                            <input type="text" class="form-control" value="<?= e($invoice['invoice_no']) ?>" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Invoice Date</label>
                            <input type="date" name="invoice_date" class="form-control" value="<?= e($invoice['invoice_date']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Customer</label>
                            <select name="customer_id" class="form-select" required>
                                <?php foreach ($customers ?? [] as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= (int)$invoice['customer_id'] === (int)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Invoice Type</label>
                            <select name="invoice_type" id="invoice_type" class="form-select" onchange="toggleGst()">
                                <option value="non_gst" <?= ($invoice['invoice_type'] ?? '') === 'non_gst' ? 'selected' : '' ?>>Non-GST</option>
                                <option value="tax" <?= ($invoice['invoice_type'] ?? '') === 'tax' ? 'selected' : '' ?>>GST Invoice</option>
                                <option value="proforma" <?= ($invoice['invoice_type'] ?? '') === 'proforma' ? 'selected' : '' ?>>Proforma</option>
                            </select>
                        </div>
                        <?php if (!empty($invoice['order_id'])): ?>
                        <input type="hidden" name="order_id" value="<?= (int)$invoice['order_id'] ?>">
                        <?php else: ?>
                        <div class="col-md-4">
                            <label class="form-label">Order (Optional)</label>
                            <select name="order_id" class="form-select">
                                <option value="">None</option>
                                <?php foreach ($orders ?? [] as $o): ?>
                                <option value="<?= $o['id'] ?>" <?= (int)($invoice['order_id'] ?? 0) === (int)$o['id'] ? 'selected' : '' ?>><?= e($o['order_no']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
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
                                    <?php if (empty($invoice['order_id'])): ?><th></th><?php endif; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $existingItems = $invoice['items'] ?? [];
                                $itemCount = max(1, count($existingItems));
                                if (empty($existingItems)) {
                                    $existingItems = [['description'=>'','material_id'=>'','quantity'=>1,'unit'=>'trip','rate'=>0,'amount'=>0]];
                                }
                                foreach ($existingItems as $idx => $item):
                                ?>
                                <tr class="item-row">
                                    <td><input type="text" name="items[<?= $idx ?>][description]" class="form-control form-control-sm" value="<?= e($item['description'] ?? '') ?>" required <?= !empty($invoice['order_id']) ? 'readonly' : '' ?>></td>
                                    <td>
                                        <select name="items[<?= $idx ?>][material_id]" class="form-select form-select-sm" required <?= !empty($invoice['order_id']) ? 'disabled' : '' ?>>
                                            <option value="">Material</option>
                                            <?php foreach ($materials ?? [] as $m): ?>
                                            <option value="<?= $m['id'] ?>" <?= (int)($item['material_id'] ?? 0) === (int)$m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <?php if (!empty($invoice['order_id'])): ?>
                                        <input type="hidden" name="items[<?= $idx ?>][material_id]" value="<?= (int)($item['material_id'] ?? 0) ?>">
                                        <?php endif; ?>
                                        <?php if (!empty($item['trip_id'])): ?>
                                        <input type="hidden" name="items[<?= $idx ?>][trip_id]" value="<?= (int)$item['trip_id'] ?>">
                                        <?php endif; ?>
                                    </td>
                                    <td><input type="number" step="0.001" name="items[<?= $idx ?>][quantity]" class="form-control form-control-sm item-qty" value="<?= e($item['quantity'] ?? 1) ?>" oninput="calcInvoiceRow(this)" <?= !empty($invoice['order_id']) ? 'readonly' : '' ?>></td>
                                    <td><input type="text" name="items[<?= $idx ?>][unit]" class="form-control form-control-sm" value="<?= e($item['unit'] ?? 'trip') ?>" <?= !empty($invoice['order_id']) ? 'readonly' : '' ?>></td>
                                    <td><input type="number" step="0.01" name="items[<?= $idx ?>][rate]" class="form-control form-control-sm item-rate" value="<?= amount_input($item['rate'] ?? 0) ?>" oninput="calcInvoiceRow(this)" <?= !empty($invoice['order_id']) ? 'readonly' : '' ?>></td>
                                    <td><input type="number" step="0.01" name="items[<?= $idx ?>][amount]" class="form-control form-control-sm item-amount text-end" value="<?= amount_input($item['amount'] ?? 0) ?>" readonly></td>
                                    <?php if (empty($invoice['order_id'])): ?>
                                    <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="this.closest('tr').remove();calcInvoiceTotal()"><i class="fas fa-times"></i></button></td>
                                    <?php endif; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <?php if (empty($invoice['order_id'])): ?>
                            <tfoot>
                                <tr><td colspan="7"><button type="button" class="btn btn-sm btn-outline-primary" onclick="addInvoiceRow()"><i class="fas fa-plus"></i> Add Row</button></td></tr>
                            </tfoot>
                            <?php endif; ?>
                        </table>
                    </div>

                    <div class="row g-3 justify-content-end">
                        <div class="col-md-3">
                            <label class="form-label">Subtotal</label>
                            <input type="text" id="subtotal_display" class="form-control bg-light" readonly>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Discount</label>
                            <input type="number" step="0.01" name="discount" id="discount" class="form-control" value="<?= e($invoice['discount'] ?? 0) ?>" oninput="calcInvoiceTotal()">
                        </div>
                        <div class="col-md-3 gst-fields" style="display:none">
                            <label class="form-label">Inter-state (IGST)</label>
                            <div class="form-check mt-2">
                                <input type="checkbox" name="igst" id="igst" class="form-check-input" onchange="calcInvoiceTotal()" <?= !empty($invoice['igst_amount']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="igst">Apply IGST</label>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Advance Adjusted</label>
                            <input type="number" step="0.01" name="advance_received" id="advance_received" class="form-control" value="<?= e($invoice['advance_received'] ?? 0) ?>">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label">Total Amount</label>
                            <input type="text" id="total_display" class="form-control fw-bold bg-light" readonly>
                        </div>
                    </div>

                    <div class="mt-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"><?= e($invoice['remarks'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary mt-3"><i class="fas fa-save"></i> Update Invoice</button>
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
let itemIndex = {$itemCount};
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
