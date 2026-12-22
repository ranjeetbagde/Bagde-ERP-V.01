<div class="action-bar">
    <div><a href="<?= base_url('labours') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a></div>
    <div class="d-flex gap-2">
        <?php if (can('labours.edit')): ?>
        <a href="<?= base_url('labours/' . $labour['id'] . '/edit') ?>" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> Edit</a>
        <?php endif; ?>
        <a href="<?= base_url('labours/' . $labour['id'] . '/ledger') ?>" class="btn btn-outline-info btn-sm"><i class="fas fa-book"></i> Ledger</a>
        <?php if (can('labours.advance')): ?>
        <a href="<?= base_url('labours/advance?labour_id=' . $labour['id']) ?>" class="btn btn-outline-warning btn-sm"><i class="fas fa-hand-holding-usd"></i> Advance</a>
        <?php endif; ?>
        <?php if (can('labours.edit')): ?>
        <?php if (labour_is_active($labour['is_active'] ?? 1)): ?>
        <form method="POST" action="<?= base_url('labours/' . $labour['id'] . '/deactivate') ?>" class="d-inline" onsubmit="return confirm('Deactivate this labour? They will be hidden from new trip assignments.')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-outline-warning btn-sm"><i class="fas fa-user-slash"></i> Deactivate</button>
        </form>
        <?php else: ?>
        <form method="POST" action="<?= base_url('labours/' . $labour['id'] . '/activate') ?>" class="d-inline">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-outline-success btn-sm"><i class="fas fa-user-check"></i> Activate</button>
        </form>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="stat-card">
            <div class="stat-icon orange"><i class="fas fa-wallet"></i></div>
            <div class="stat-info"><h3><?= format_money($labour['current_balance']) ?></h3><p>Balance Due</p></div>
        </div>
    </div>
</div>

<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0">Labour Details</h5>
        <?= labour_status_badge($labour['is_active'] ?? 1) ?>
    </div>
    <div class="card-body">
        <div class="detail-grid">
            <div class="detail-item"><label>Name</label><span><?= e($labour['name']) ?></span></div>
            <div class="detail-item"><label>Mobile</label><span><?= e($labour['mobile'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Address</label><span><?= e($labour['address'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Aadhaar</label><span><?= e($labour['aadhaar_number'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Bank</label><span><?= e($labour['bank_name'] ?? '-') ?></span></div>
            <div class="detail-item"><label>Account</label><span><?= e($labour['account_number'] ?? '-') ?></span></div>
        </div>
    </div>
</div>

<?php if (!empty($recentTrips)): ?>
<div class="card">
    <div class="card-header"><h5>Recent Trip Assignments</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Trip</th><th>Date</th><th>Customer</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
                <?php foreach ($recentTrips as $t): ?>
                <tr>
                    <td><?= e($t['trip_no'] ?? '-') ?></td>
                    <td><?= format_date($t['trip_date'] ?? '') ?></td>
                    <td><?= e($t['customer_name'] ?? '-') ?></td>
                    <td class="text-end"><?= format_money($t['amount'] ?? 0) ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($payments)): ?>
<div class="card mt-4">
    <div class="card-header"><h5>Recent Payments</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Receipt No</th><th>Period</th><th>Date</th><th class="text-end">Net Paid</th><th></th></tr></thead>
            <tbody>
                <?php foreach ($payments as $p): ?>
                <tr>
                    <td><?= e($p['payment_no']) ?></td>
                    <td><?= format_date($p['week_start']) ?> — <?= format_date($p['week_end']) ?></td>
                    <td><?= format_date($p['payment_date']) ?></td>
                    <td class="text-end"><?= format_money($p['net_payable']) ?></td>
                    <td class="text-end">
                        <?php if (!empty($p['is_paid'])): ?>
                        <a href="<?= base_url('labours/payment/' . $p['id'] . '/receipt') ?>" class="btn btn-sm btn-outline-primary">Receipt</a>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>
