<div class="action-bar">
    <div></div>
    <div class="d-flex gap-2">
        <?php if (can('stock.create')): ?>
        <a href="<?= base_url('stock') ?>" class="btn btn-outline-info btn-sm"><i class="fas fa-warehouse"></i> Stock</a>
        <a href="<?= base_url('stock/purchase') ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-cart-plus"></i> Purchase</a>
        <a href="<?= base_url('materials/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> Add Material</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-cubes"></i> Materials</h5></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead><tr><th>Name</th><th>Code</th><th>Unit</th><th class="text-end">Default Rate</th><th class="text-end">Current Stock</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($materials)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">No materials.</td></tr>
                <?php else: foreach ($materials as $m): ?>
                <tr>
                    <td><?= e($m['name']) ?></td>
                    <td><code><?= e($m['code'] ?? '-') ?></code></td>
                    <td><?= e($m['unit']) ?></td>
                    <td class="text-end"><?= format_money($m['default_rate']) ?></td>
                    <td class="text-end fw-semibold"><?= e($m['current_stock']) ?></td>
                    <td><?= status_badge(!empty($m['is_active']) ? 'active' : 'inactive') ?></td>
                    <td class="text-end">
                        <?php if (can('stock.edit')): ?>
                        <a href="<?= base_url('materials/' . $m['id'] . '/edit') ?>" class="btn btn-sm btn-outline-secondary btn-icon"><i class="fas fa-edit"></i></a>
                        <?php endif; ?>
                        <?php if (can('stock.view')): ?>
                        <a href="<?= base_url('stock/' . $m['id'] . '/ledger') ?>" class="btn btn-sm btn-outline-info btn-icon"><i class="fas fa-book"></i></a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
