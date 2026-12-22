<?php
/** @var array $trip */
/** @var string $nextChallanNo */
?>
<div class="action-bar">
    <a href="<?= base_url('trips/' . $trip['id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Trip</a>
</div>

<div class="card mb-4">
    <div class="card-header">
        <h5><i class="fas fa-file-alt"></i> Preview Delivery Challan</h5>
        <span class="badge bg-primary"><?= e($nextChallanNo) ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted mb-4">All details are taken from the trip and order. Review and click Generate — no manual entry required.</p>
        <div class="detail-grid mb-4">
            <div class="detail-item"><label>Trip</label><span><?= e($trip['trip_no']) ?></span></div>
            <div class="detail-item"><label>Date</label><span><?= format_date($trip['trip_date']) ?></span></div>
            <div class="detail-item"><label>Customer</label><span><?= e($trip['customer_name']) ?></span></div>
            <div class="detail-item"><label>Material</label><span><?= e($trip['material_name']) ?></span></div>
            <div class="detail-item"><label>Quantity</label><span><?= e($trip['quantity']) ?> <?= e($trip['unit']) ?></span></div>
            <div class="detail-item"><label>Rate</label><span><?= format_money($trip['rate']) ?></span></div>
            <div class="detail-item"><label>Vehicle</label><span><?= e($trip['fleet_number'] ?? $trip['tractor_number'] ?? '—') ?></span></div>
            <div class="detail-item"><label>Driver</label><span><?= e($trip['driver_name'] ?? '—') ?></span></div>
            <div class="detail-item"><label>Source</label><span><?= e($trip['source'] ?? '—') ?></span></div>
            <div class="detail-item"><label>Destination</label><span><?= e($trip['destination'] ?? '—') ?></span></div>
            <?php if (!empty($trip['order_no'])): ?>
            <div class="detail-item"><label>Order</label><span><?= e($trip['order_no']) ?></span></div>
            <?php endif; ?>
        </div>

        <form method="POST" action="<?= url('challans/generate/' . $trip['id']) ?>" class="d-inline">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-accent btn-lg"><i class="fas fa-check"></i> Generate Challan</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h6 class="mb-0">Print Preview</h6></div>
    <div class="card-body">
        <div class="border rounded p-4 bg-light">
            <div class="text-center mb-3">
                <h4 class="mb-0"><?= e(setting('company_name', 'Bagde Building Material Supplier')) ?></h4>
                <small class="text-muted">Delivery Challan · <?= e($nextChallanNo) ?></small>
            </div>
            <div class="row mb-3">
                <div class="col-md-6"><strong>To:</strong> <?= e($trip['customer_name']) ?><br><small><?= e($trip['customer_address'] ?? '') ?></small></div>
                <div class="col-md-6 text-md-end"><strong>Date:</strong> <?= format_date($trip['trip_date']) ?></div>
            </div>
            <table class="table table-bordered mb-0">
                <thead><tr><th>Material</th><th>Qty</th><th>Vehicle</th><th>Driver</th><th>Destination</th></tr></thead>
                <tbody>
                    <tr>
                        <td><?= e($trip['material_name']) ?></td>
                        <td><?= e($trip['quantity']) ?> <?= e($trip['unit']) ?></td>
                        <td><?= e($trip['fleet_number'] ?? $trip['tractor_number'] ?? '—') ?></td>
                        <td><?= e($trip['driver_name'] ?? '—') ?></td>
                        <td><?= e($trip['destination'] ?? '—') ?></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</div>
