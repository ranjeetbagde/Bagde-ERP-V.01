<div class="action-bar">
    <div><a href="<?= base_url('materials/stock') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <form method="GET" action="<?= base_url('materials/' . $material['id'] . '/ledger') ?>" class="d-flex gap-2 align-items-end">
        <?= report_route_hidden_input('materials/' . $material['id'] . '/ledger') ?>
        <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
        <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>

<div class="card mb-3"><div class="card-body py-3">
    <strong><?= e($material['name']) ?></strong> — Current Stock: <span class="fw-bold"><?= e($material['current_stock']) ?> <?= e($material['unit']) ?></span>
</div></div>

<div class="card">
    <div class="card-header"><h5>Stock Ledger</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Reference</th><th>Description</th><th class="text-end">In</th><th class="text-end">Out</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <?php if (empty($ledger)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No entries.</td></tr>
                <?php else: foreach ($ledger as $row): ?>
                <tr>
                    <td><?= format_date($row['transaction_date']) ?></td>
                    <td><?= e($row['reference_no'] ?? '-') ?></td>
                    <td><?= e($row['description'] ?? '-') ?></td>
                    <td class="text-end text-success"><?= $row['quantity_in'] > 0 ? e($row['quantity_in']) : '-' ?></td>
                    <td class="text-end text-danger"><?= $row['quantity_out'] > 0 ? e($row['quantity_out']) : '-' ?></td>
                    <td class="text-end fw-semibold"><?= amount_input($row['balance']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
