<div class="action-bar">
    <div class="filters">
        <form method="GET" action="<?= base_url('challans') ?>" class="d-flex gap-2">
            <?= report_route_hidden_input('challans') ?>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search challan no..." value="<?= e($search ?? '') ?>" style="max-width:220px">
            <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </form>
    </div>
    <a href="<?= base_url('challans/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> New Challan</a>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-file-alt"></i> Delivery Challans</h5></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead><tr><th>Challan No</th><th>Date</th><th>Customer</th><th>Material</th><th>Qty</th><th>Trip</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($challans)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-5">No challans.</td></tr>
                <?php else: foreach ($challans as $c): ?>
                <tr>
                    <td><a href="<?= base_url('challans/' . $c['id']) ?>"><?= e($c['challan_no']) ?></a></td>
                    <td><?= format_date($c['challan_date']) ?></td>
                    <td><?= e($c['customer_name'] ?? '-') ?></td>
                    <td><?= e($c['material_name'] ?? '-') ?></td>
                    <td><?= e($c['quantity'] ?? '-') ?></td>
                    <td><?= !empty($c['trip_no']) ? e($c['trip_no']) : '-' ?></td>
                    <td class="text-end">
                        <a href="<?= base_url('challans/' . $c['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon"><i class="fas fa-eye"></i></a>
                        <a href="<?= base_url('challans/' . $c['id'] . '/print') ?>" class="btn btn-sm btn-outline-secondary btn-icon" target="_blank"><i class="fas fa-print"></i></a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && (int) $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'challans') ?>
<?php endif; ?>

