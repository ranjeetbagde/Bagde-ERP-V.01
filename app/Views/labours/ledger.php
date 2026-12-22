<div class="action-bar">
    <div><a href="<?= base_url('labours/' . $labour['id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <form method="GET" action="<?= base_url('labours/' . $labour['id'] . '/ledger') ?>" class="d-flex gap-2 align-items-end">
        <?= report_route_hidden_input('labours/' . $labour['id'] . '/ledger') ?>
        <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
        <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>

<div class="card mb-3"><div class="card-body py-3">
    <strong><?= e($labour['name']) ?></strong> — Balance: <span class="text-danger fw-bold"><?= format_money($labour['current_balance']) ?></span>
</div></div>

<div class="card">
    <div class="card-header"><h5>Labour Ledger</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Reference</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <?php if (empty($ledger)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No entries.</td></tr>
                <?php else: foreach ($ledger as $row): ?>
                <tr>
                    <td><?= format_date($row['transaction_date']) ?></td>
                    <td><?= e($row['reference_no'] ?? '-') ?></td>
                    <td><?= e($row['description']) ?></td>
                    <td class="text-end"><?= $row['debit'] > 0 ? format_money($row['debit']) : '-' ?></td>
                    <td class="text-end"><?= $row['credit'] > 0 ? format_money($row['credit']) : '-' ?></td>
                    <td class="text-end fw-semibold"><?= format_money($row['balance']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
