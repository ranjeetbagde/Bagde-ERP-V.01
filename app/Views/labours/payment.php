<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-money-check"></i> Weekly Labour Payment</h5>
                <a href="<?= base_url('labours') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= url('labours/payment/calculate') ?>" id="calcForm" class="row g-3 mb-4">
                    <?= CSRF::field() ?>
                    <div class="col-md-4">
                        <label class="form-label">Labour</label>
                        <select name="labour_id" id="labour_id" class="form-select" required>
                            <option value="">Select</option>
                            <?php foreach ($labours ?? [] as $l): ?>
                            <option value="<?= $l['id'] ?>" <?= (int) ($selectedLabourId ?? 0) === (int) $l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?><?= empty($l['is_active']) ? ' (Inactive)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Week Start</label>
                        <input type="date" name="week_start" class="form-control" value="<?= e($weekStart ?? date('Y-m-d', strtotime('monday this week'))) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Week End</label>
                        <input type="date" name="week_end" class="form-control" value="<?= e($weekEnd ?? date('Y-m-d', strtotime('sunday this week'))) ?>" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-outline-primary w-100">Calculate</button>
                    </div>
                </form>

                <?php if (!empty($calculation)): ?>
                <form method="POST" action="<?= url('labours/payment/store') ?>">
                    <?= CSRF::field() ?>
                    <input type="hidden" name="labour_id" value="<?= e($calculation['labour_id']) ?>">
                    <input type="hidden" name="week_start" value="<?= e($calculation['week_start']) ?>">
                    <input type="hidden" name="week_end" value="<?= e($calculation['week_end']) ?>">
                    <div class="detail-grid mb-3">
                        <div class="detail-item"><label>Trip Earnings</label><span><?= format_money($calculation['trip_earnings']) ?></span></div>
                        <div class="detail-item"><label>Advance Deducted</label><span class="text-danger"><?= format_money($calculation['advance_deducted']) ?></span></div>
                        <div class="detail-item"><label>Other Deduction</label><span><?= format_money($calculation['other_deduction'] ?? 0) ?></span></div>
                        <div class="detail-item"><label>Net Payable</label><span class="fw-bold text-success fs-5"><?= format_money($calculation['net_payable']) ?></span></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Payment Date</label>
                            <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Payment Mode</label>
                            <select name="payment_mode" class="form-select">
                                <option value="cash">Cash</option>
                                <option value="upi">UPI</option>
                                <option value="bank">Bank</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Other Deduction</label>
                            <input type="number" step="0.01" name="other_deduction" class="form-control" value="0">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Remarks</label>
                            <textarea name="remarks" class="form-control" rows="2"></textarea>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-accent mt-3"><i class="fas fa-check"></i> Process Payment</button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
