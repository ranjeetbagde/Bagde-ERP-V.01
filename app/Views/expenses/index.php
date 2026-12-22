<div class="action-bar">
    <div class="filters">
        <form method="GET" action="<?= base_url('expenses') ?>" class="d-flex gap-2 align-items-end">
            <?= report_route_hidden_input('expenses') ?>
            <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
            <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
            <div>
                <label class="form-label small mb-0">Category</label>
                <select name="category_id" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($categories ?? [] as $cat): ?>
                    <option value="<?= $cat['id'] ?>" <?= (int)($categoryId ?? 0) === (int)$cat['id'] ? 'selected' : '' ?>><?= e($cat['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
        </form>
    </div>
    <a href="<?= base_url('expenses/create') ?>" class="btn btn-accent"><i class="fas fa-plus"></i> Add Expense</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-receipt"></i></div><div class="stat-info"><h3><?= format_money($totalAmount ?? 0) ?></h3><p>Total Expenses</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-receipt"></i> Expenses</h5></div>
    <div class="card-body p-0">
        <table class="table table-hover mb-0">
            <thead><tr><th>Date</th><th>Category</th><th>Description</th><th class="text-end">Amount</th><th>Mode</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($expenses)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-5">No expenses.</td></tr>
                <?php else: foreach ($expenses as $ex): ?>
                <tr>
                    <td><?= format_date($ex['expense_date']) ?></td>
                    <td><?= e($ex['category_name'] ?? '-') ?></td>
                    <td><?= e($ex['description']) ?></td>
                    <td class="text-end text-danger"><?= format_money($ex['amount']) ?></td>
                    <td><?= e(ucfirst($ex['payment_mode'] ?? 'cash')) ?></td>
                    <td class="text-end">
                        <form method="POST" action="<?= base_url('expenses/' . $ex['id'] . '/delete') ?>" class="d-inline" onsubmit="return confirm('Delete?')">
                            <?= CSRF::field() ?>
                            <button type="submit" class="btn btn-sm btn-outline-danger btn-icon"><i class="fas fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && (int) $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'expenses') ?>
<?php endif; ?>

