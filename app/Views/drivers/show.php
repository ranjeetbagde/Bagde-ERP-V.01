<?php
$totalTrips = count($recentTrips ?? []);
$totalRevenue = array_sum(array_column($recentTrips ?? [], 'amount'));
$drvActions = '
    <a href="' . base_url('drivers') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a>
    <a href="' . base_url('drivers/' . $driver['id'] . '/edit') . '" class="btn btn-primary btn-sm"><i class="fas fa-edit"></i> Edit</a>
    <a href="' . base_url('drivers/' . $driver['id'] . '/ledger') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-book"></i> Ledger</a>
    <a href="' . base_url('drivers/advance?driver_id=' . $driver['id']) . '" class="btn btn-outline-warning btn-sm"><i class="fas fa-hand-holding-usd"></i> Advance</a>';
?>

<?= ui('page_header', [
    'title' => 'Driver Profile',
    'breadcrumb' => '<a href="' . base_url('drivers') . '">Drivers</a> / ' . e($driver['name']),
    'actions' => $drvActions,
]) ?>

<?= ui('profile_header', [
    'title' => $driver['name'],
    'subtitle' => e($driver['mobile']) . ' · Licence ' . e($driver['licence_number'] ?? '—'),
    'initial' => strtoupper(substr($driver['name'], 0, 1)),
    'type' => 'customer',
    'tags' => status_badge(!empty($driver['is_active']) ? 'active' : 'inactive'),
]) ?>

<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Balance Due', 'value' => format_money($driver['current_balance']), 'icon' => 'fa-wallet', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Recent Trips', 'value' => (string)$totalTrips, 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Trip Payments', 'value' => format_money(array_sum(array_column($recentTrips ?? [], 'driver_payment'))), 'icon' => 'fa-money-bill-wave', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Licence Expiry', 'value' => format_date($driver['licence_expiry'] ?? null) ?: '—', 'icon' => 'fa-id-card', 'accent' => 'primary']) ?>
</div>

<div class="ui-tabs" data-ui-tabs>
    <ul class="ui-tabs__nav">
        <li class="active"><button type="button" data-tab="tab-details">Details</button></li>
        <li><button type="button" data-tab="tab-trips">Trips</button></li>
    </ul>

    <div id="tab-details" class="ui-tabs__panel active">
        <div class="chart-widget">
            <div class="detail-grid">
                <div class="detail-item"><label>Mobile</label><span><?= e($driver['mobile']) ?></span></div>
                <div class="detail-item"><label>Licence No</label><span><?= e($driver['licence_number'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Licence Expiry</label><span><?= format_date($driver['licence_expiry'] ?? null) ?: '—' ?></span></div>
                <div class="detail-item"><label>Address</label><span><?= e($driver['address'] ?? '—') ?></span></div>
                <div class="detail-item"><label>Bank</label><span><?= e($driver['bank_name'] ?? '—') ?> <?= $driver['account_number'] ? '— ' . e($driver['account_number']) : '' ?></span></div>
            </div>
        </div>
    </div>

    <div id="tab-trips" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <div class="data-table-toolbar">
                <h6 class="mb-0"><i class="fas fa-route me-2"></i>Recent Trips</h6>
                <div class="data-table-toolbar__search"><i class="fas fa-search"></i><input type="text" placeholder="Search…" data-table-search="driverTripsTable"></div>
            </div>
            <?php if (empty($recentTrips)): ?>
            <?= ui('empty_state', ['title' => 'No trips', 'message' => 'Trips assigned to this driver will appear here.', 'icon' => 'fa-truck']) ?>
            <?php else: ?>
            <table class="data-table" id="driverTripsTable">
                <thead><tr><th data-sort>Trip</th><th data-sort>Date</th><th>Customer</th><th data-sort class="text-end">Payment</th></tr></thead>
                <tbody>
                    <?php foreach ($recentTrips as $t): ?>
                    <tr>
                        <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>
                        <td><?= format_date($t['trip_date']) ?></td>
                        <td><?= e($t['customer_name'] ?? '—') ?></td>
                        <td class="text-end"><?= format_money($t['driver_payment']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>
    </div>
</div>
