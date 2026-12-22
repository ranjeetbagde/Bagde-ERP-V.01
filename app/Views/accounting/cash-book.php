<?php /** @var array $entries @var float $openingBalance @var float $closingBalance @var float $totalReceipts @var float $totalPayments @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon green"><i class="fas fa-arrow-down"></i></div><div class="stat-info"><h3><?= format_money($totalReceipts ?? 0) ?></h3><p>Receipts</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon red"><i class="fas fa-arrow-up"></i></div><div class="stat-info"><h3><?= format_money($totalPayments ?? 0) ?></h3><p>Payments</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon blue"><i class="fas fa-wallet"></i></div><div class="stat-info"><h3><?= format_money($closingBalance ?? 0) ?></h3><p>Closing Balance</p></div></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-icon purple"><i class="fas fa-book"></i></div><div class="stat-info"><h3><?= format_money($openingBalance ?? 0) ?></h3><p>Opening Balance</p></div></div></div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-book"></i> Cash Book</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>Particulars</th><th>Reference</th><th class="text-end">Receipt</th><th class="text-end">Payment</th><th class="text-end">Balance</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_date($e['transaction_date']) ?></td>
                    <td><?= e($e['particulars'] ?? $e['description'] ?? '-') ?></td>
                    <td><?= e($e['reference_no'] ?? '-') ?></td>
                    <td class="text-end text-success"><?= ($e['receipt'] ?? 0) > 0 ? format_money($e['receipt']) : '-' ?></td>
                    <td class="text-end text-danger"><?= ($e['payment'] ?? 0) > 0 ? format_money($e['payment']) : '-' ?></td>
                    <td class="text-end fw-semibold"><?= format_money($e['balance']) ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
