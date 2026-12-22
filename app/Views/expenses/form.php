<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-receipt"></i> Add Expense</h5>
                <a href="<?= base_url('expenses') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= url('expenses/store') ?>" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <?= report_route_hidden_input('expenses/store') ?>
                    <div class="mb-3">
                        <label class="form-label">Expense Date</label>
                        <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Category</label>
                        <select name="category_id" class="form-select" required>
                            <option value="">Select Category</option>
                            <?php foreach ($categories ?? [] as $cat): ?>
                            <option value="<?= $cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <input type="text" name="description" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Amount (₹)</label>
                        <input type="number" step="0.01" name="amount" class="form-control" required min="0.01">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Mode</label>
                        <select name="payment_mode" class="form-select">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="bank">Bank</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Link to Trip (Optional)</label>
                        <select name="trip_id" class="form-select">
                            <option value="">None — company expense (not in trip profit)</option>
                            <?php foreach ($trips ?? [] as $t): ?>
                            <option value="<?= (int) $t['id'] ?>"><?= e($t['trip_no']) ?> — <?= format_date($t['trip_date']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Trip-linked expenses update trip total_expense / net profit and are not subtracted again at company P&amp;L.</div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Receipt / Bill</label>
                        <input type="file" name="receipt_file" class="form-control" accept="image/*,.pdf">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Save Expense</button>
                </form>
            </div>
        </div>
    </div>
</div>
