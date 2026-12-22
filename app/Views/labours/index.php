<?php
$status = $status ?? 'all';
$statusQuery = static function (string $s) use ($search, $status): string {
    $params = ['status' => $s];
    if ($search) {
        $params['search'] = $search;
    }
    return base_url('labours?' . http_build_query($params));
};
?>
<div class="action-bar">
    <div class="filters d-flex flex-wrap gap-2 align-items-center">
        <div class="btn-group btn-group-sm" role="group">
            <a href="<?= $statusQuery('all') ?>" class="btn btn-outline-secondary <?= $status === 'all' ? 'active' : '' ?>">All</a>
            <a href="<?= $statusQuery('active') ?>" class="btn btn-outline-success <?= $status === 'active' ? 'active' : '' ?>">Active</a>
            <a href="<?= $statusQuery('inactive') ?>" class="btn btn-outline-danger <?= $status === 'inactive' ? 'active' : '' ?>">Inactive</a>
        </div>
        <form method="GET" action="<?= base_url('labours') ?>" class="d-flex gap-2">
            <?= report_route_hidden_input('labours') ?>
            <?php if ($status !== 'all'): ?>
                <input type="hidden" name="status" value="<?= e($status) ?>">
            <?php endif; ?>
            <input type="text" name="search" class="form-control form-control-sm" placeholder="Search name, mobile..." value="<?= e($search ?? '') ?>" style="max-width:240px">
            <button type="submit" class="btn btn-primary btn-sm">Search</button>
        </form>
    </div>
    <div class="d-flex gap-2">
        <?php if (can('labours.advance')): ?>
        <a href="<?= base_url('labours/advance') ?>" class="btn btn-outline-warning btn-sm"><i class="fas fa-hand-holding-usd"></i> Advance</a>
        <?php endif; ?>
        <?php if (can('labours.payment')): ?>
        <a href="<?= base_url('labours/payment') ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-money-check"></i> Payment</a>
        <?php endif; ?>
        <?php if (can('labours.create')): ?>
        <a href="<?= base_url('labours/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> Add Labour</a>
        <?php endif; ?>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-hard-hat"></i> Labours</h5></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Name</th><th>Mobile</th><th class="text-end">Balance Due</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
                <tbody>
                    <?php if (empty($labours)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-5">No labours found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($labours as $l): ?>
                        <tr class="<?= !labour_is_active($l['is_active'] ?? 1) ? 'table-secondary' : '' ?>">
                            <td><a href="<?= base_url('labours/' . $l['id']) ?>"><?= e($l['name']) ?></a></td>
                            <td><?= e($l['mobile'] ?? '-') ?></td>
                            <td class="text-end"><?= format_money($l['current_balance']) ?></td>
                            <td><?= labour_status_badge($l['is_active'] ?? 1) ?></td>
                            <td class="text-end">
                                <a href="<?= base_url('labours/' . $l['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon" title="View"><i class="fas fa-eye"></i></a>
                                <a href="<?= base_url('labours/' . $l['id'] . '/ledger') ?>" class="btn btn-sm btn-outline-info btn-icon" title="Ledger"><i class="fas fa-book"></i></a>
                                <?php if (can('labours.edit')): ?>
                                <a href="<?= base_url('labours/' . $l['id'] . '/edit') ?>" class="btn btn-sm btn-outline-secondary btn-icon" title="Edit"><i class="fas fa-edit"></i></a>
                                <?php endif; ?>
                                <?php if (can('labours.edit')): ?>
                                <?php if (labour_is_active($l['is_active'] ?? 1)): ?>
                                <form method="POST" action="<?= base_url('labours/' . $l['id'] . '/deactivate') ?>" class="d-inline" onsubmit="return confirm('Deactivate this labour? They will be hidden from new trip assignments.')">
                                    <?= CSRF::field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-warning btn-icon" title="Deactivate"><i class="fas fa-user-slash"></i></button>
                                </form>
                                <?php else: ?>
                                <form method="POST" action="<?= base_url('labours/' . $l['id'] . '/activate') ?>" class="d-inline">
                                    <?= CSRF::field() ?>
                                    <button type="submit" class="btn btn-sm btn-outline-success btn-icon" title="Activate"><i class="fas fa-user-check"></i></button>
                                </form>
                                <?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?php
    $pageParams = array_filter([
        'status' => ($status ?? 'all') !== 'all' ? $status : null,
        'search' => $search ?? null,
    ]);
    $paginate = static function (int $page) use ($pageParams): string {
        $pageParams['page'] = $page;
        return base_url('labours?' . http_build_query($pageParams));
    };
    $cur = (int) $pagination['page'];
    $total = (int) $pagination['total_pages'];
    ?>
    <nav class="pagination-nav"><ul class="pagination">
        <?php if ($cur > 1): ?><li><a href="<?= $paginate($cur - 1) ?>">&laquo;</a></li><?php endif; ?>
        <?php for ($i = max(1, $cur - 2); $i <= min($total, $cur + 2); $i++): ?>
            <li<?= $i === $cur ? ' class="active"' : '' ?>><a href="<?= $paginate($i) ?>"><?= $i ?></a></li>
        <?php endfor; ?>
        <?php if ($cur < $total): ?><li><a href="<?= $paginate($cur + 1) ?>">&raquo;</a></li><?php endif; ?>
    </ul></nav>
<?php endif; ?>
