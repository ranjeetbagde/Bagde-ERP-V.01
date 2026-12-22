<div class="action-bar">
    <div><a href="<?= base_url('materials') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <a href="<?= base_url('stock/purchase') ?>" class="btn btn-accent btn-sm"><i class="fas fa-cart-plus"></i> Stock Purchase</a>
</div>

<div class="row g-3 mb-4">
    <?php foreach ($materials ?? [] as $m): ?>
    <div class="col-md-4 col-lg-3">
        <div class="stat-card">
            <div class="stat-icon blue"><i class="fas fa-cube"></i></div>
            <div class="stat-info">
                <h3><?= e($m['current_stock']) ?></h3>
                <p><?= e($m['name']) ?> (<?= e($m['unit']) ?>)</p>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-warehouse"></i> Stock Overview</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Material</th><th>Unit</th><th class="text-end">Opening</th><th class="text-end">Current Stock</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($materials)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No materials.</td></tr>
                <?php else: foreach ($materials as $m): ?>
                <tr>
                    <td><?= e($m['name']) ?></td>
                    <td><?= e($m['unit']) ?></td>
                    <td class="text-end"><?= e($m['opening_stock']) ?></td>
                    <td class="text-end fw-bold <?= $m['current_stock'] <= 0 ? 'text-danger' : '' ?>"><?= e($m['current_stock']) ?></td>
                    <td class="text-end"><a href="<?= base_url('stock/' . $m['id'] . '/ledger') ?>" class="btn btn-sm btn-outline-info">Ledger</a></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
