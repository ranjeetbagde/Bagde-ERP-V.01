<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-gas-pump"></i> Diesel Purchase</h5>
                <a href="<?= base_url('diesel') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= url('diesel/store') ?>" id="dieselForm">
                    <?= CSRF::field() ?>
                    <?= report_route_hidden_input('diesel/store') ?>
                    <div class="mb-3">
                        <label class="form-label">Purchase Date</label>
                        <input type="date" name="purchase_date" class="form-control" value="<?= e(old('purchase_date', date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Pump / Supplier Name</label>
                        <input type="text" name="pump_name" class="form-control" value="<?= e(old('pump_name')) ?>">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-4">
                            <label class="form-label">Litres</label>
                            <input type="number" step="0.01" name="litres" id="litres" class="form-control" oninput="calcDiesel()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Rate/Litre</label>
                            <input type="number" step="0.01" name="rate" id="rate" class="form-control" oninput="calcDiesel()" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Amount</label>
                            <input type="number" step="0.01" name="amount" id="amount" class="form-control bg-light" readonly>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Vehicle Number</label>
                        <input type="text" name="vehicle_no" class="form-control" value="<?= e(old('vehicle_no')) ?>">
                    </div>
                    <?php if (!empty($trips)): ?>
                    <div class="mb-3">
                        <label class="form-label">Link to Trip (Optional)</label>
                        <select name="trip_id" class="form-select">
                            <option value="">None</option>
                            <?php foreach ($trips as $t): ?>
                            <option value="<?= $t['id'] ?>"><?= e($t['trip_no']) ?> — <?= format_date($t['trip_date']) ?> (<?= e($t['tractor_number'] ?? '-') ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">If linked, this purchase becomes the trip diesel cost (manual trip diesel is not added on top).</div>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Payment Mode</label>
                        <select name="payment_mode" class="form-select">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI</option>
                            <option value="bank">Bank</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Remarks</label>
                        <textarea name="remarks" class="form-control" rows="2"></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Save Purchase</button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php $pageScripts = '<script>function calcDiesel(){const l=parseFloat(document.getElementById("litres").value)||0,r=parseFloat(document.getElementById("rate").value)||0;document.getElementById("amount").value=fmtAmt(l*r);}</script>'; ?>
