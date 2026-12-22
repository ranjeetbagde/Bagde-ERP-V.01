<?php $isEdit = !empty($order); ?>
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-file-invoice"></i> <?= $isEdit ? 'Edit Order' : 'New Order' ?></h5>
                <a href="<?= base_url('orders') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url($isEdit ? 'orders/' . $order['id'] . '/update' : 'orders/store') ?>" id="orderForm">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Customer <span class="text-danger">*</span></label>
                            <select name="customer_id" id="customer_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?>>
                                <option value="">Select Customer</option>
                                <?php foreach ($customers as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= (int) old('customer_id', $order['customer_id'] ?? $_GET['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['name']) ?> (<?= e($c['customer_code']) ?>)
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isEdit): ?><input type="hidden" name="customer_id" value="<?= $order['customer_id'] ?>"><?php endif; ?>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Material <span class="text-danger">*</span></label>
                            <select name="material_id" id="material_id" class="form-select" <?= $isEdit ? 'disabled' : 'required' ?> onchange="setMaterialRate(this)">
                                <option value="">Select Material</option>
                                <?php foreach ($materials as $m): ?>
                                <option value="<?= $m['id'] ?>" data-rate="<?= $m['default_rate'] ?>" data-unit="<?= e($m['unit']) ?>"
                                    <?= (int) old('material_id', $order['material_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>>
                                    <?= e($m['name']) ?>
                                </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if ($isEdit): ?><input type="hidden" name="material_id" value="<?= $order['material_id'] ?>"><?php endif; ?>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Order Date</label>
                            <input type="date" name="order_date" class="form-control" value="<?= e(old('order_date', $order['order_date'] ?? date('Y-m-d'))) ?>" <?= $isEdit ? 'readonly' : '' ?>>
                        </div>
                        <?php if (!$isEdit): ?>
                        <div class="col-12">
                            <label class="form-label d-block">Delivery Type <span class="text-danger">*</span></label>
                            <?php $dt = old('delivery_type', 'company_delivery'); ?>
                            <div class="d-flex flex-wrap gap-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="delivery_type" id="dt_company" value="company_delivery" <?= $dt === 'company_delivery' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="dt_company">Company Delivery</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="delivery_type" id="dt_pickup" value="customer_pickup" <?= $dt === 'customer_pickup' ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="dt_pickup">Customer Pickup</label>
                                </div>
                            </div>
                            <small class="text-muted">Company Delivery uses trips and challans. Customer Pickup goes directly to invoice after pickup details.</small>
                        </div>
                        <?php else: ?>
                        <div class="col-md-4">
                            <label class="form-label">Delivery Type</label>
                            <input type="text" class="form-control bg-light" readonly value="<?= e(DeliveryWorkflowService::deliveryTypeLabel($order)) ?>">
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label">Quantity <span class="text-danger">*</span></label>
                            <input type="number" step="0.001" name="quantity" id="quantity" class="form-control" value="<?= e(old('quantity', $order['quantity'] ?? '')) ?>" oninput="calculateOrderTotal()" <?= $isEdit ? 'readonly' : 'required' ?>>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Unit</label>
                            <select name="unit" id="unit" class="form-select" <?= $isEdit ? 'disabled' : '' ?>>
                                <?php foreach (['trip','ton','brass','cft','bag','kg','nos'] as $u): ?>
                                <option value="<?= $u ?>" <?= old('unit', $order['unit'] ?? 'trip') === $u ? 'selected' : '' ?>><?= ucfirst($u) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rate (₹)</label>
                            <input type="number" step="0.01" name="rate" id="rate" class="form-control" value="<?= e(old('rate', $order['rate'] ?? '')) ?>" oninput="calculateOrderTotal()">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Labour Charge <?= ($order['unit'] ?? old('unit', 'trip')) === 'trip' ? 'Per Trip' : 'Per Unit' ?> (₹)</label>
                            <input type="number" step="0.01" min="0" name="labour_charge_per_unit" id="labour_charge_per_unit" class="form-control" value="<?= e(old('labour_charge_per_unit', $order['labour_charge_per_unit'] ?? '0')) ?>" <?= $isEdit ? 'readonly' : '' ?>>
                            <small class="text-muted">Auto-fills on trip dispatch. Admin can override on trip.</small>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Discount (₹)</label>
                            <input type="number" step="0.01" name="discount_amount" id="discount_amount" class="form-control" value="<?= e(old('discount_amount', $order['discount_amount'] ?? '0')) ?>" oninput="calculateOrderTotal()" <?= $isEdit ? 'readonly' : '' ?>>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Advance (₹)</label>
                            <input type="number" step="0.01" name="advance_amount" id="advance_amount" class="form-control" value="<?= e(old('advance_amount', $order['advance_amount'] ?? '0')) ?>" oninput="calculateOrderTotal()" <?= $isEdit ? 'readonly' : '' ?>>
                        </div>
                        <?php if (!$isEdit): ?>
                        <div class="col-md-4">
                            <label class="form-label">Advance Payment Mode</label>
                            <select name="advance_mode" class="form-select">
                                <option value="cash">Cash</option>
                                <option value="bank">Bank</option>
                                <option value="upi">UPI / Bank</option>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4">
                            <label class="form-label">Total Amount</label>
                            <input type="text" id="total_amount" class="form-control bg-light" readonly value="<?= amount_input($order['total_amount'] ?? '0.00') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Net Amount</label>
                            <input type="text" id="net_amount" class="form-control bg-light" readonly value="<?= e($order['net_amount'] ?? '0.00') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Balance Amount</label>
                            <input type="text" id="balance_amount" class="form-control bg-light fw-bold" readonly value="<?= amount_input($order['balance_amount'] ?? '0.00') ?>">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="2"><?= e(old('remarks', $order['remarks'] ?? '')) ?></textarea>
                        </div>
                    </div>
                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $isEdit ? 'Update' : 'Create' ?> Order</button>
                        <a href="<?= base_url('orders') ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php
$pageScripts = <<<'JS'
<script>
function setMaterialRate(sel) {
    const opt = sel.options[sel.selectedIndex];
    if (opt.dataset.rate) document.getElementById('rate').value = opt.dataset.rate;
    if (opt.dataset.unit) document.getElementById('unit').value = opt.dataset.unit;
    calculateOrderTotal();
}
document.addEventListener('DOMContentLoaded', calculateOrderTotal);
</script>
JS;
?>
