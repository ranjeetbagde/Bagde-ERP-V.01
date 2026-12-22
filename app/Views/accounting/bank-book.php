<?php /** @var array $entries @var float $openingBalance @var float $closingBalance @var float $totalDeposits @var float $totalWithdrawals @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-arrow-down"></i></div><div class="stat-info"><h3><?= format_money($totalDeposits ?? 0) ?></h3><p>Deposits</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-arrow-up"></i></div><div class="stat-info"><h3><?= format_money($totalWithdrawals ?? 0) ?></h3><p>Withdrawals</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-building-columns"></i></div><div class="stat-info"><h3><?= format_money($closingBalance ?? 0) ?></h3><p>Closing Balance</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-book"></i></div><div class="stat-info"><h3><?= format_money($openingBalance ?? 0) ?></h3><p>Opening Balance</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-building-columns"></i> Bank Book</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Particulars</th><th>Reference</th><th class="text-end">Deposit</th><th class="text-end">Withdrawal</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['transaction_date']) ?></td>
                    <td><?= e($e['description'] ?? '-') ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td class="text-end text-success"><?= ($e['deposit'] ?? 0) > 0 ? format_money($e['deposit']) : '-' ?></td>
                    <td class="text-end text-danger"><?= ($e['withdrawal'] ?? 0) > 0 ? format_money($e['withdrawal']) : '-' ?></td>
                    <td class="text-end fw-semibold"><?= format_money($e['balance']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
