<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-money-check"></i> Driver Payment</h5>
                <a href="<?= base_url('drivers') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url('drivers/payment/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Driver <span class="text-danger">*</span></label>
                        <select name="driver_id" class="form-select" required>
                            <option value="">Select Driver</option>
                            <?php foreach ($drivers ?? [] as $d): ?>
                            <option value="<?= $d['id'] ?>"><?= e($d['name']) ?> — Due: <?= format_money($d['current_balance']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Payment Date</label>
                        <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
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
                            <option value="bank">Bank Transfer</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Reference No</label>
                        <input type="text" name="reference_no" class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-accent w-100"><i class="fas fa-check"></i> Process Payment</button>
                </form>
            </div>
        </div>
    </div>
</div>
