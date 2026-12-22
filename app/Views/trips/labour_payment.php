<?php
$selectedLabours = [];
foreach ($trip['labours'] ?? [] as $tl) {
    $selectedLabours[(int) $tl['labour_id']] = $tl;
}
$isAdd = !TripAccessService::hasLabourPayment($trip);
?>

<?= ui('page_header', [
    'title' => $pageTitle,
    'breadcrumb' => '<a href="' . base_url('trips') . '">Trips</a> / '
        . '<a href="' . base_url('trips/' . $trip['id']) . '">' . e($trip['trip_no']) . '</a> / Labour Payment',
    'subtitle' => format_date($trip['trip_date']) . ' · ' . e($trip['customer_name'])
        . ($isCompleted ? ' · ' . status_badge('completed') : ''),
    'actions' => '<a href="' . base_url('trips/' . $trip['id']) . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Trip</a>',
]) ?>

<?php if ($isCompleted): ?>
<div class="alert alert-info">
    <i class="fas fa-info-circle"></i>
    This trip is completed. Saving labour payment will recalculate trip cost, order profit, ledgers, and reports.
    <?php if ($requiresReason): ?>
    A correction reason (min. 10 characters) is required.
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-hard-hat"></i> <?= e($pageTitle) ?></h5>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= url('trips/' . $trip['id'] . '/labour-payment') ?>" id="labourPaymentForm">
                    <?= CSRF::field() ?>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <label class="form-label">Trip No</label>
                            <input type="text" class="form-control bg-light" value="<?= e($trip['trip_no']) ?>" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Current Labour Cost (₹)</label>
                            <input type="number" step="0.01" name="labour_cost" id="labour_cost" class="form-control"
                                value="<?= e(old('labour_cost', $trip['labour_cost'] ?? '0')) ?>"
                                oninput="splitLabourCost(); calculateProfitPreview();" required min="0">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Trip Revenue (₹)</label>
                            <input type="text" class="form-control bg-light" value="<?= e(format_money($trip['amount'])) ?>" readonly>
                        </div>
                    </div>

                    <div class="form-section mb-4">
                        <div class="form-section-title">
                            Labour Assignment
                            <button type="button" class="btn btn-sm btn-outline-primary ms-2" onclick="splitLabourCost()">
                                <i class="fas fa-divide"></i> Auto Split
                            </button>
                        </div>
                        <div class="row g-2" id="labourGrid">
                            <?php foreach ($labours as $l): ?>
                            <?php $sel = $selectedLabours[$l['id']] ?? null; ?>
                            <div class="col-md-4 col-lg-3">
                                <div class="card p-2 h-100 labour-card" data-labour-id="<?= $l['id'] ?>">
                                    <div class="form-check">
                                        <input type="checkbox" class="form-check-input labour-check" id="labour_<?= $l['id'] ?>"
                                            value="<?= $l['id'] ?>"
                                            <?= $sel ? 'checked' : '' ?>
                                            onchange="toggleLabourRow(this); splitLabourCost(); calculateProfitPreview();">
                                        <label class="form-check-label fw-semibold" for="labour_<?= $l['id'] ?>">
                                            <?= e($l['name']) ?>
                                        </label>
                                    </div>
                                    <input type="number" step="0.01" data-labour-amount="<?= $l['id'] ?>"
                                        class="form-control form-control-sm mt-1 labour-amount" placeholder="Amount"
                                        value="<?= amount_input($sel['amount'] ?? '0') ?>" oninput="calculateProfitPreview()"
                                        <?= $sel ? '' : 'disabled' ?>>
                                </div>
                            </div>
                            <?php endforeach; ?>
                            <?php if (empty($labours)): ?>
                            <div class="col-12 text-muted">
                                <i class="fas fa-info-circle"></i> No labours available.
                                <a href="<?= base_url('labours/create') ?>">Add labour</a>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($requiresReason): ?>
                    <div class="mb-4">
                        <label class="form-label">Correction Reason <span class="text-danger">*</span></label>
                        <textarea name="correction_reason" class="form-control" rows="3" required minlength="10"
                            placeholder="Explain why labour payment is being added or changed after trip completion (min. 10 characters)"><?= e(old('correction_reason')) ?></textarea>
                    </div>
                    <?php endif; ?>

                    <div class="d-flex gap-2 flex-wrap">
                        <button type="submit" class="btn btn-primary" onclick="return prepareLabourSubmit()">
                            <i class="fas fa-save"></i> Save Labour Payment
                        </button>
                        <a href="<?= base_url('trips/' . $trip['id']) ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>

                <?php if ($canReverse): ?>
                <hr class="my-4">
                <form method="POST" action="<?= url('trips/' . $trip['id'] . '/labour-payment/reverse') ?>"
                    onsubmit="return confirm('Reverse all labour payment for this trip? Ledgers and profit will be recalculated.')">
                    <?= CSRF::field() ?>
                    <label class="form-label text-danger">Reverse Labour Payment (Admin only)</label>
                    <textarea name="correction_reason" class="form-control mb-2" rows="2" required minlength="10"
                        placeholder="Reason for reversing labour payment (min. 10 characters)"></textarea>
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="fas fa-undo"></i> Reverse Labour Payment
                    </button>
                </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h6 class="mb-0">Profit Preview</h6></div>
            <div class="card-body">
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Trip Revenue</span>
                    <span class="fw-semibold"><?= format_money($trip['amount']) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Other Expenses</span>
                    <span class="text-danger">-<?= format_money((float) $trip['total_expense'] - (float) $trip['labour_cost']) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2 border-bottom">
                    <span class="text-muted">Labour (new)</span>
                    <span class="text-danger" id="preview_labour">-<?= format_money($trip['labour_cost']) ?></span>
                </div>
                <div class="d-flex justify-content-between py-2">
                    <span class="fw-semibold">Net Profit (est.)</span>
                    <span class="fw-bold" id="preview_profit"><?= format_money($trip['net_profit']) ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const tripAmount = <?= json_encode((float) $trip['amount']) ?>;
const otherExpense = <?= json_encode((float) $trip['total_expense'] - (float) $trip['labour_cost']) ?>;

function toggleLabourRow(cb) {
    const amtInput = cb.closest('.labour-card').querySelector('.labour-amount');
    amtInput.disabled = !cb.checked;
    if (!cb.checked) amtInput.value = '0';
}

function splitLabourCost() {
    const total = parseFloat(document.getElementById('labour_cost').value) || 0;
    const checked = document.querySelectorAll('.labour-check:checked');
    if (checked.length === 0) return;
    const share = (total / checked.length).toFixed(2);
    checked.forEach(cb => {
        cb.closest('.labour-card').querySelector('.labour-amount').value = share;
    });
    calculateProfitPreview();
}

function calculateProfitPreview() {
    const labour = parseFloat(document.getElementById('labour_cost').value) || 0;
    const profit = tripAmount - otherExpense - labour;
    document.getElementById('preview_labour').textContent = '-₹' + labour.toLocaleString('en-IN', {minimumFractionDigits: 2});
    const el = document.getElementById('preview_profit');
    el.textContent = '₹' + profit.toLocaleString('en-IN', {minimumFractionDigits: 2});
    el.className = 'fw-bold ' + (profit >= 0 ? 'text-success' : 'text-danger');
}

function prepareLabourSubmit() {
    document.querySelectorAll('.labour-submit-field').forEach(el => el.remove());
    document.querySelectorAll('.labour-check:checked').forEach(function(cb) {
        const card = cb.closest('.labour-card');
        const amount = card.querySelector('.labour-amount').value;
        const form = document.getElementById('labourPaymentForm');
        const idInput = document.createElement('input');
        idInput.type = 'hidden';
        idInput.name = 'labour_ids[]';
        idInput.value = cb.value;
        idInput.className = 'labour-submit-field';
        form.appendChild(idInput);
        const amtInput = document.createElement('input');
        amtInput.type = 'hidden';
        amtInput.name = 'labour_amounts[]';
        amtInput.value = amount;
        amtInput.className = 'labour-submit-field';
        form.appendChild(amtInput);
    });
    document.querySelectorAll('.labour-amount').forEach(el => el.disabled = true);
    return true;
}
</script>
