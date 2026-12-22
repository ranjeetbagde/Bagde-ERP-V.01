<div class="action-bar">
    <div>
        <a href="<?= base_url('customers/' . $customer['id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Customer</a>
    </div>
    <div class="filters">
        <form method="GET" action="<?= base_url('customers/' . $customer['id'] . '/ledger') ?>" class="d-flex gap-2 flex-wrap align-items-end">
            <?= report_route_hidden_input('customers/' . $customer['id'] . '/ledger') ?>
            <div>
                <label class="form-label small mb-0">From</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>">
            </div>
            <div>
                <label class="form-label small mb-0">To</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>">
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            <a href="<?= base_url('customers/' . $customer['id'] . '/statement?' . http_build_query(['from' => $from, 'to' => $to])) ?>" class="btn btn-outline-secondary btn-sm" target="_blank"><i class="fas fa-print"></i> Print</a>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body py-3">
        <div class="detail-grid">
            <div class="detail-item"><label>Customer</label><span><?= e($customer['name']) ?> (<?= e($customer['customer_code']) ?>)</span></div>
            <div class="detail-item"><label>Current Balance</label><span class="text-danger fw-bold"><?= format_money($customer['current_balance']) ?></span></div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-book"></i> Customer Ledger</h5></div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Description</th>
                        <th class="text-end">Debit</th>
                        <th class="text-end">Credit</th>
                        <th class="text-end">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ledger)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4">No ledger entries found.</td></tr>
                    <?php else: ?>
                        <?php foreach ($ledger as $row): ?>
                        <tr>
                            <td><?= format_date($row['transaction_date']) ?></td>
                            <td><?= e($row['reference_no'] ?? ucfirst($row['reference_type'])) ?></td>
                            <td><?= e($row['description']) ?></td>
                            <td class="text-end"><?= $row['debit'] > 0 ? format_money($row['debit']) : '-' ?></td>
                            <td class="text-end"><?= $row['credit'] > 0 ? format_money($row['credit']) : '-' ?></td>
                            <td class="text-end fw-semibold"><?= format_money($row['balance']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
