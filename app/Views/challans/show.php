<div class="action-bar">
    <div><a href="<?= base_url('challans') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <div class="d-flex gap-2">
        <a href="<?= base_url('challans/' . $challan['id'] . '/print') ?>" class="btn btn-primary btn-sm" target="_blank"><i class="fas fa-print"></i> Print</a>
        <a href="<?= base_url('challans/' . $challan['id'] . '/pdf') ?>" class="btn btn-outline-danger btn-sm"><i class="fas fa-file-pdf"></i> PDF</a>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5>Challan <?= e($challan['challan_no']) ?></h5></div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="detail-item"><label>Date</label><span><?= format_date($challan['challan_date']) ?></span></div>
            <div class="detail-item"><label>Customer</label><span><?= e($challan['customer_name'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Material</label><span><?= e($challan['material_name'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Quantity</label><span><?= e($challan['quantity']) ?> <?= e($challan['unit'] ?? '') ?></span></div>
            <div class="detail-item"><label>Source</label><span><?= e($challan['source'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Destination</label><span><?= e($challan['destination'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Vehicle</label><span><?= e($challan['vehicle_no'] ?? $challan['trip_vehicle_no'] ?? '—') ?></span></div>
            <div class="detail-item"><label>Driver</label><span><?= e($challan['driver_name'] ?? $challan['trip_driver_name'] ?? '—') ?></span></div>
            <?php if (!empty($challan['trip_id'])): ?>
            <div class="detail-item"><label>Trip</label><span><a href="<?= base_url('trips/' . $challan['trip_id']) ?>"><?= e($challan['trip_no'] ?? '') ?></a></span></div>
            <?php endif; ?>
        </div>
    </div>
</div>
