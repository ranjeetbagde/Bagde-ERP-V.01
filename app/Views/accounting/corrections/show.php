<?php /** @var array $entry @var array $history @var bool $canReverse @var bool $canEdit @var bool $canDelete @var array $lockInfo */ ?>
<?php require __DIR__ . '/../_nav.php'; ?>
<?php require __DIR__ . '/_subnav.php'; ?>

<div class="action-bar mb-3">
    <a href="<?= base_url('accounting/corrections') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<?php if (!empty($lockInfo['locked'])): ?>
<div class="alert alert-warning"><i class="fas fa-lock"></i> Financial lock is active. Edit, delete, and reverse are blocked.</div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Ledger Entry #<?= (int) $entry['id'] ?></h5>
                <span class="badge <?= ($entry['status'] ?? 'active') === 'active' ? 'badge-completed' : 'badge-pending' ?>">
                    <?= e(ucfirst($entry['status'] ?? 'active')) ?>
                </span>
            </div>
            <div class="card-body">
                <div class="detail-grid">
                    <div class="detail-item"><label>Ledger</label><span><?= e(ucfirst($entry['ledger_type'])) ?></span></div>
                    <div class="detail-item"><label>Date</label><span><?= format_date($entry['transaction_date']) ?></span></div>
                    <div class="detail-item"><label>Party</label><span><?= e($entry['party_name'] ?? '—') ?></span></div>
                    <div class="detail-item"><label>Reference</label><span><?= e($entry['reference_no'] ?? '—') ?> (<?= e($entry['reference_type'] ?? '') ?>)</span></div>
                    <div class="detail-item"><label>Description</label><span><?= e($entry['description']) ?></span></div>
                    <?php if ($entry['ledger_type'] === 'customer'): ?>
                    <div class="detail-item"><label>Debit</label><span><?= format_money($entry['debit'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Credit</label><span><?= format_money($entry['credit'] ?? 0) ?></span></div>
                    <?php elseif ($entry['ledger_type'] === 'cash'): ?>
                    <div class="detail-item"><label>Receipt</label><span><?= format_money($entry['receipt'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Payment</label><span><?= format_money($entry['payment'] ?? 0) ?></span></div>
                    <?php else: ?>
                    <div class="detail-item"><label>Deposit</label><span><?= format_money($entry['deposit'] ?? 0) ?></span></div>
                    <div class="detail-item"><label>Withdrawal</label><span><?= format_money($entry['withdrawal'] ?? 0) ?></span></div>
                    <?php endif; ?>
                    <div class="detail-item"><label>Balance</label><span><?= format_money($entry['balance'] ?? 0) ?></span></div>
                </div>
            </div>
            <div class="card-footer d-flex flex-wrap gap-2">
                <?php if ($canReverse && can('accounting.corrections.reverse')): ?>
                <button type="button" class="btn btn-warning btn-sm" data-bs-toggle="modal" data-bs-target="#reverseModal">
                    <i class="fas fa-rotate-left"></i> Reverse Entry
                </button>
                <?php endif; ?>
                <?php if ($canEdit && can('accounting.corrections.edit')): ?>
                <a href="<?= base_url('accounting/corrections/' . $entry['ledger_type'] . '/' . $entry['id'] . '/edit') ?>" class="btn btn-primary btn-sm">
                    <i class="fas fa-pen"></i> Edit
                </a>
                <?php endif; ?>
                <?php if (!$canDelete && ($entry['status'] ?? '') === 'active'): ?>
                <span class="text-muted small align-self-center"><i class="fas fa-info-circle"></i> Use Reverse Entry instead of Delete for linked transactions.</span>
                <?php endif; ?>
                <?php if ($canDelete && can('accounting.corrections.delete')): ?>
                <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#deleteModal">
                    <i class="fas fa-trash"></i> Delete
                </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header"><h6 class="mb-0">Correction History</h6></div>
            <div class="card-body p-0">
                <?php if (empty($history)): ?>
                <p class="text-muted p-3 mb-0">No corrections recorded for this entry.</p>
                <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($history as $h): ?>
                    <div class="list-group-item">
                        <div class="d-flex justify-content-between">
                            <strong><?= e(ucfirst($h['action'])) ?></strong>
                            <small class="text-muted"><?= format_datetime($h['performed_at']) ?></small>
                        </div>
                        <small class="text-muted"><?= e($h['user_name'] ?? '') ?></small>
                        <p class="mb-1 small"><?= e($h['reason']) ?></p>
                        <?php if (!empty($h['old_data'])): ?>
                        <details class="small">
                            <summary>Old / New values</summary>
                            <pre class="small mb-0 mt-1"><?= e($h['old_data']) ?></pre>
                            <?php if (!empty($h['new_data'])): ?><pre class="small mb-0"><?= e($h['new_data']) ?></pre><?php endif; ?>
                        </details>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php if ($canReverse && can('accounting.corrections.reverse')): ?>
<div class="modal fade" id="reverseModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('accounting/corrections/' . $entry['ledger_type'] . '/' . $entry['id'] . '/reverse') ?>" class="modal-content">
            <?= CSRF::field() ?>
            <div class="modal-header"><h5 class="modal-title">Reverse Entry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p>Creates an opposite accounting entry. The original entry will be marked <strong>Reversed</strong> and preserved in the audit trail.</p>
                <label class="form-label">Correction Reason <span class="text-danger">*</span></label>
                <textarea name="reason" class="form-control" rows="3" required minlength="10" placeholder="Minimum 10 characters — e.g. Wrong amount entered"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-warning">Create Reversal</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if ($canDelete && can('accounting.corrections.delete')): ?>
<div class="modal fade" id="deleteModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" action="<?= url('accounting/corrections/' . $entry['ledger_type'] . '/' . $entry['id'] . '/delete') ?>" class="modal-content">
            <?= CSRF::field() ?>
            <div class="modal-header"><h5 class="modal-title">Delete Orphan Entry</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <p class="text-danger">This entry is not linked to invoices, payments, orders, or trips. It will be soft-deleted.</p>
                <label class="form-label">Correction Reason <span class="text-danger">*</span></label>
                <textarea name="reason" class="form-control" rows="3" required minlength="10"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Delete Entry</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>
