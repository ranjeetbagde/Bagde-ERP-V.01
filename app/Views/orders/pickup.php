<?php $isPickup = !($isEdit ?? false); ?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5><i class="fas fa-dolly"></i> Pickup Details</h5>
                <a href="<?= base_url('orders/' . $order['id']) ?>" class="btn btn-sm btn-outline-secondary">Back to Order</a>
            </div>
            <div class="card-body">
                <div class="alert alert-light border mb-3">
                    <strong><?= e($order['order_no']) ?></strong> — <?= e($order['customer_name']) ?> · <?= e($order['material_name']) ?>
                    · <?= e($order['quantity']) ?> <?= e($order['unit']) ?>
                </div>
                <?php if (!empty($readonly)): ?>
                <div class="alert alert-info">Pickup details are locked after invoice generation.</div>
                <?php endif; ?>
                <form method="POST" action="<?= url('orders/' . $order['id'] . '/pickup/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Pickup Date <span class="text-danger">*</span></label>
                            <input type="date" name="pickup_date" class="form-control" required
                                value="<?= e($order['pickup_date'] ?? date('Y-m-d')) ?>"
                                <?= !empty($readonly) ? 'readonly' : '' ?>>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Pickup Time</label>
                            <input type="time" name="pickup_time" class="form-control"
                                value="<?= e($order['pickup_time'] ?? '') ?>"
                                <?= !empty($readonly) ? 'readonly' : '' ?>>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Received By <span class="text-danger">*</span></label>
                            <input type="text" name="received_by" class="form-control" required maxlength="100"
                                value="<?= e($order['received_by'] ?? '') ?>"
                                <?= !empty($readonly) ? 'readonly' : '' ?>>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Vehicle Number (Optional)</label>
                            <input type="text" name="pickup_vehicle_no" class="form-control" maxlength="30"
                                value="<?= e($order['pickup_vehicle_no'] ?? '') ?>"
                                <?= !empty($readonly) ? 'readonly' : '' ?>>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="pickup_remarks" class="form-control" rows="3"
                                <?= !empty($readonly) ? 'readonly' : '' ?>><?= e($order['pickup_remarks'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <?php if (empty($readonly)): ?>
                    <button type="submit" class="btn btn-accent mt-3"><i class="fas fa-check"></i> Save Pickup Details</button>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>
</div>
