<?php /** @var array $entry */ ?>
<?php require __DIR__ . '/../_nav.php'; ?>
<?php require __DIR__ . '/_subnav.php'; ?>

<div class="action-bar mb-3">
    <a href="<?= base_url('accounting/corrections/' . $entry['ledger_type'] . '/' . $entry['id']) ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>
</div>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Edit Ledger Entry #<?= (int) $entry['id'] ?></h5></div>
            <div class="card-body">
                <form method="POST" action="<?= url('accounting/corrections/' . $entry['ledger_type'] . '/' . $entry['id'] . '/update') ?>">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Date</label>
                            <input type="date" name="transaction_date" class="form-control" value="<?= e($entry['transaction_date']) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <input type="text" name="description" class="form-control" value="<?= e($entry['description']) ?>" required maxlength="255">
                        </div>
                        <?php if ($entry['ledger_type'] === 'customer'): ?>
                        <div class="col-md-6">
                            <label class="form-label">Debit (₹)</label>
                            <input type="number" step="0.01" name="debit" class="form-control" value="<?= amount_input($entry['debit'] ?? 0) ?>" min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Credit (₹)</label>
                            <input type="number" step="0.01" name="credit" class="form-control" value="<?= amount_input($entry['credit'] ?? 0) ?>" min="0">
                        </div>
                        <?php elseif ($entry['ledger_type'] === 'cash'): ?>
                        <div class="col-md-6">
                            <label class="form-label">Receipt (₹)</label>
                            <input type="number" step="0.01" name="receipt" class="form-control" value="<?= amount_input($entry['receipt'] ?? 0) ?>" min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment (₹)</label>
                            <input type="number" step="0.01" name="payment" class="form-control" value="<?= amount_input($entry['payment'] ?? 0) ?>" min="0">
                        </div>
                        <?php else: ?>
                        <div class="col-md-6">
                            <label class="form-label">Deposit (₹)</label>
                            <input type="number" step="0.01" name="deposit" class="form-control" value="<?= amount_input($entry['deposit'] ?? 0) ?>" min="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Withdrawal (₹)</label>
                            <input type="number" step="0.01" name="withdrawal" class="form-control" value="<?= amount_input($entry['withdrawal'] ?? 0) ?>" min="0">
                        </div>
                        <?php endif; ?>
                        <div class="col-12">
                            <label class="form-label">Correction Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" class="form-control" rows="3" required minlength="10" placeholder="Minimum 10 characters — explain why this correction is needed"></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent mt-3"><i class="fas fa-check"></i> Save Correction</button>
                </form>
            </div>
        </div>
    </div>
</div>
