<?php /** @var array $lockInfo */ ?>
<?php require __DIR__ . '/../_nav.php'; ?>
<?php require __DIR__ . '/_subnav.php'; ?>

<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="fas fa-lock"></i> Financial Lock</h5>
            </div>
            <div class="card-body">
                <?php if (!empty($lockInfo['locked'])): ?>
                <div class="alert alert-warning">
                    <strong>Accounting is LOCKED</strong><br>
                    Reason: <?= e($lockInfo['reason'] ?: 'Financial year closed') ?><br>
                    <?php if (!empty($lockInfo['locked_at'])): ?>
                    Locked at: <?= e($lockInfo['locked_at']) ?>
                    <?php endif; ?>
                </div>
                <p class="text-muted small">While locked, no edit, delete, or reverse operations are allowed. Unlock temporarily to make corrections — every unlock is audited.</p>
                <form method="POST" action="<?= url('accounting/corrections/lock/store') ?>">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="lock_action" value="unlock">
                    <label class="form-label">Unlock Reason <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control mb-3" rows="3" required minlength="10" placeholder="Why is the period being unlocked? (min 10 characters)"></textarea>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-unlock"></i> Temporarily Unlock</button>
                </form>
                <?php else: ?>
                <div class="alert alert-success"><i class="fas fa-unlock"></i> Accounting is <strong>unlocked</strong>. Corrections may be performed by Super Admin.</div>
                <p class="text-muted small">Lock accounting when a financial period is closed. This prevents all ledger edits, deletes, and reversals until explicitly unlocked.</p>
                <form method="POST" action="<?= url('accounting/corrections/lock/store') ?>">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="lock_action" value="lock">
                    <label class="form-label">Lock Reason <span class="text-danger">*</span></label>
                    <textarea name="reason" class="form-control mb-3" rows="3" required minlength="10" placeholder="e.g. Financial Year 2024-25 closed"></textarea>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-lock"></i> Lock Accounting</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
