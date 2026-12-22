<?php /** @var array $entries @var array|null $pagination @var string $ledgerType @var string $status @var array $lockInfo */ ?>
<?php require __DIR__ . '/../_nav.php'; ?>
<?php require __DIR__ . '/_subnav.php'; ?>
<?php require __DIR__ . '/../_filter-bar.php'; ?>

<?php if (!empty($lockInfo['locked'])): ?>
<div class="alert alert-warning mb-3">
    <i class="fas fa-lock"></i> <strong>Financial Lock Active</strong> —
    <?= e($lockInfo['reason'] ?? 'Period closed') ?>.
    Corrections are blocked until unlocked.
    <?php if (can('accounting.corrections.edit')): ?>
    <a href="<?= base_url('accounting/corrections/lock') ?>" class="alert-link">Manage lock</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" action="<?= url('accounting/corrections') ?>" class="row g-2 align-items-end">
            <input type="hidden" name="period" value="custom">
            <input type="hidden" name="from" value="<?= e($from ?? '') ?>">
            <input type="hidden" name="to" value="<?= e($to ?? '') ?>">
            <input type="hidden" name="q" value="<?= e($search ?? '') ?>">
            <div class="col-md-3">
                <label class="form-label small mb-0">Ledger</label>
                <select name="ledger_type" class="form-select form-select-sm">
                    <option value="">All Ledgers</option>
                    <option value="customer" <?= ($ledgerType ?? '') === 'customer' ? 'selected' : '' ?>>Customer Ledger</option>
                    <option value="cash" <?= ($ledgerType ?? '') === 'cash' ? 'selected' : '' ?>>Cash Book</option>
                    <option value="bank" <?= ($ledgerType ?? '') === 'bank' ? 'selected' : '' ?>>Bank Book</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0">Status</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">All Status</option>
                    <option value="active" <?= ($status ?? '') === 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="reversed" <?= ($status ?? '') === 'reversed' ? 'selected' : '' ?>>Reversed</option>
                    <option value="deleted" <?= ($status ?? '') === 'deleted' ? 'selected' : '' ?>>Deleted</option>
                </select>
            </div>
            <div class="col-md-auto">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-pen-to-square"></i> Ledger Entries</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ledger</th>
                    <th>Party</th>
                    <th>Reference</th>
                    <th>Description</th>
                    <th class="text-end">Debit/Receipt</th>
                    <th class="text-end">Credit/Payment</th>
                    <th>Status</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="9" class="text-center text-muted py-4">No ledger entries found for this period.</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['transaction_date']) ?></td>
                    <td><?= e(ucfirst($e['ledger_type'])) ?></td>
                    <td><?= e($e['party_name'] ?? '—') ?></td>
                    <td><?= e($e['reference_no'] ?? '—') ?></td>
                    <td><small><?= e($e['description']) ?></small></td>
                    <td class="text-end"><?= $e['debit_display'] > 0 ? format_money($e['debit_display']) : '—' ?></td>
                    <td class="text-end"><?= $e['credit_display'] > 0 ? format_money($e['credit_display']) : '—' ?></td>
                    <td><span class="badge <?= ($e['status'] ?? 'active') === 'active' ? 'badge-completed' : 'badge-pending' ?>"><?= e(ucfirst($e['status'] ?? 'active')) ?></span></td>
                    <td class="text-end">
                        <a href="<?= base_url('accounting/corrections/' . $e['ledger_type'] . '/' . $e['id']) ?>" class="btn btn-sm btn-outline-primary">View</a>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../_pagination.php'; ?>
