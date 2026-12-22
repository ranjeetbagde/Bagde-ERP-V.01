<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-hand-holding-usd"></i> Labour Advance</h5>
                <a href="<?= base_url('labours') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url('labours/advance/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Labour <span class="text-danger">*</span></label>
                        <select name="labour_id" class="form-select" required>
                            <option value="">Select Labour</option>
                            <?php foreach ($labours ?? [] as $l): ?>
                            <option value="<?= $l['id'] ?>" <?= (int) old('labour_id', $_GET['labour_id'] ?? 0) === (int) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Advance Date</label>
                        <input type="date" name="advance_date" class="form-control" value="<?= e(old('advance_date', date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (₹) <span class="text-danger">*</span></label>
                        <input type="number" step="0.01" name="amount" class="form-control" value="<?= e(old('amount')) ?>" required min="0.01">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reason</label>
                        <input type="text" name="reason" class="form-control" value="<?= e(old('reason')) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Record Advance</button>
                </form>
            </div>
        </div>
    </div>
</div>
