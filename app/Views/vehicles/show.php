<?php
$p = $profile ?? [];
$c = $p['costing'] ?? [];
$u = $p['utilization'] ?? [];
$liveStatus = $p['live_status'] ?? 'available';
$vehActions = '<a href="' . base_url('vehicles') . '" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i></a>';
if (FleetService::isDispatchable($vehicle)) {
    $vehActions .= ' <a href="' . base_url('trips/create?vehicle_id=' . $vehicle['id']) . '" class="btn btn-primary btn-sm"><i class="fas fa-truck"></i> Dispatch</a>';
}
$vehActions .= ' <a href="' . base_url('vehicles/' . $vehicle['id'] . '/maintenance') . '" class="btn btn-outline-warning btn-sm"><i class="fas fa-wrench"></i> Maintenance</a>';
$vehActions .= ' <a href="' . base_url('vehicles/' . $vehicle['id'] . '/edit') . '" class="btn btn-outline-primary btn-sm"><i class="fas fa-edit"></i></a>';
$driverLine = $vehicle['driver_name']
    ? 'Driver: <a href="' . base_url('drivers/' . $vehicle['current_driver_id']) . '">' . e($vehicle['driver_name']) . '</a>'
    : 'No driver assigned';
?>

<?= ui('page_header', [
    'title' => 'Fleet Command Center',
    'breadcrumb' => '<a href="' . base_url('vehicles') . '">Fleet</a> / ' . e($vehicle['vehicle_number']),
    'actions' => $vehActions,
]) ?>

<?= ui('profile_header', [
    'title' => $vehicle['vehicle_number'],
    'subtitle' => ucfirst(e($vehicle['vehicle_type'])) . ($vehicle['brand_model'] ? ' · ' . e($vehicle['brand_model']) : ''),
    'initial' => strtoupper(substr($vehicle['vehicle_number'], 0, 2)),
    'type' => 'vehicle',
    'tags' => status_badge($liveStatus) . ' ' . status_badge($vehicle['lifecycle_status'] ?? 'active'),
    'actions' => '',
]) ?>

<div class="chart-widget mb-4">
    <form method="GET" action="<?= base_url('vehicles/' . $vehicle['id']) ?>" class="row g-2 align-items-end">
        <?= report_route_hidden_input('vehicles/' . $vehicle['id']) ?>
        <div class="col-auto"><label class="form-label small mb-0 text-muted">Costing Period</label></div>
        <div class="col-md-3"><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? date('Y-m-01')) ?>"></div>
        <div class="col-md-3"><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? date('Y-m-d')) ?>"></div>
        <div class="col-auto"><button type="submit" class="btn btn-sm btn-primary">Apply</button></div>
        <div class="col ms-auto text-end small text-muted"><?= $driverLine ?></div>
    </form>
</div>

<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Revenue', 'value' => format_money($c['revenue'] ?? 0), 'icon' => 'fa-arrow-trend-up', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Net Profit', 'value' => format_money($c['net_profit'] ?? 0), 'icon' => 'fa-coins', 'accent' => ($c['net_profit'] ?? 0) >= 0 ? 'success' : 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Diesel', 'value' => format_money($c['diesel_cost'] ?? 0), 'icon' => 'fa-gas-pump', 'accent' => 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Maintenance', 'value' => format_money($c['maintenance_cost'] ?? 0), 'icon' => 'fa-wrench', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Utilization', 'value' => e($u['utilization_pct'] ?? 0) . '%', 'icon' => 'fa-chart-pie', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Running Days', 'value' => (string)(int)($u['running_days'] ?? 0), 'icon' => 'fa-calendar-check', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Trips', 'value' => (string)(int)($c['trip_count'] ?? 0), 'icon' => 'fa-route', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Profit / Day', 'value' => format_money($u['profit_per_day'] ?? 0), 'icon' => 'fa-chart-line', 'accent' => 'success']) ?>
</div>

<div class="ui-tabs" data-ui-tabs>
    <ul class="ui-tabs__nav">
        <li class="active"><button type="button" data-tab="tab-overview">Overview</button></li>
        <li><button type="button" data-tab="tab-trips">Trips</button></li>
        <li><button type="button" data-tab="tab-timeline">Timeline</button></li>
        <li><button type="button" data-tab="tab-documents">Documents</button></li>
        <li><button type="button" data-tab="tab-maintenance">Maintenance</button></li>
    </ul>

    <div id="tab-overview" class="ui-tabs__panel active">
        <div class="row g-4">
            <div class="col-md-6">
                <div class="chart-widget">
                    <h6 class="fw-semibold mb-3">Cost Breakdown</h6>
                    <div class="d-flex justify-content-between py-2 border-bottom"><span>Labour</span><span class="text-danger"><?= format_money($c['labour_cost'] ?? 0) ?></span></div>
                    <div class="d-flex justify-content-between py-2 border-bottom"><span>Driver</span><span class="text-danger"><?= format_money($c['driver_cost'] ?? 0) ?></span></div>
                    <div class="d-flex justify-content-between py-2 border-bottom"><span>Other</span><span class="text-danger"><?= format_money($c['other_expenses'] ?? 0) ?></span></div>
                    <div class="d-flex justify-content-between py-2 fw-bold"><span>Total Expense</span><span class="text-danger"><?= format_money($c['total_expense'] ?? 0) ?></span></div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="chart-widget">
                    <h6 class="fw-semibold mb-3">Utilization</h6>
                    <div class="d-flex justify-content-between py-2 border-bottom"><span>Idle Days</span><span><?= (int)($u['idle_days'] ?? 0) ?></span></div>
                    <div class="d-flex justify-content-between py-2 border-bottom"><span>Revenue / Day</span><span><?= format_money($u['revenue_per_day'] ?? 0) ?></span></div>
                    <div class="d-flex justify-content-between py-2"><span>Profit / Day</span><span class="text-success"><?= format_money($u['profit_per_day'] ?? 0) ?></span></div>
                </div>
            </div>
        </div>
    </div>

    <div id="tab-trips" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead><tr><th>Trip</th><th>Date</th><th>Customer</th><th class="text-end">Profit</th></tr></thead>
                <tbody>
                    <?php if (empty($p['active_trips'])): ?>
                    <tr><td colspan="4"><?= ui('empty_state', ['title' => 'No trips in period', 'message' => 'Trips for this vehicle in the selected period will appear here.', 'icon' => 'fa-truck']) ?></td></tr>
                    <?php else: foreach ($p['active_trips'] as $t): ?>
                    <tr>
                        <td><a href="<?= base_url('trips/' . $t['id']) ?>"><?= e($t['trip_no']) ?></a></td>
                        <td><?= format_date($t['trip_date']) ?></td>
                        <td><?= e($t['customer_name']) ?></td>
                        <td class="text-end"><?= format_money($t['net_profit']) ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div id="tab-timeline" class="ui-tabs__panel">
        <?php if (empty($p['timeline'])): ?>
        <?= ui('empty_state', ['title' => 'No activity', 'message' => 'Vehicle events will be logged here.', 'icon' => 'fa-stream']) ?>
        <?php else: ?>
        <div class="ui-timeline">
            <?php foreach ($p['timeline'] as $ev):
                $icons = ['trip_dispatched'=>'fa-truck','trip_completed'=>'fa-check','maintenance'=>'fa-wrench','driver_assigned'=>'fa-user','driver_released'=>'fa-user-minus','document_updated'=>'fa-file','status_changed'=>'fa-exchange-alt'];
                $icon = $icons[$ev['type']] ?? 'fa-circle';
            ?>
            <div class="ui-timeline__item done">
                <div class="ui-timeline__dot"></div>
                <div class="ui-timeline__title"><i class="fas <?= $icon ?> text-muted me-1"></i>
                    <?php if ($ev['link']): ?><a href="<?= base_url($ev['link']) ?>"><?= e($ev['title']) ?></a><?php else: ?><?= e($ev['title']) ?><?php endif; ?>
                </div>
                <?php if ($ev['detail']): ?><div class="ui-timeline__body"><?= e($ev['detail']) ?></div><?php endif; ?>
                <div class="ui-timeline__meta"><?= format_date($ev['date']) ?></div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <div id="tab-documents" class="ui-tabs__panel">
        <div class="data-table-wrap">
            <ul class="list-group list-group-flush">
                <?php foreach ($p['document_expiries'] ?? [] as $doc): ?>
                <li class="list-group-item d-flex justify-content-between align-items-center">
                    <div><strong><?= e($doc['label']) ?></strong><div class="small text-muted"><?= format_date($doc['expiry_date']) ?></div></div>
                    <?= doc_alert_badge($doc['alert_level']) ?>
                </li>
                <?php endforeach; ?>
                <?php if (empty($p['document_expiries'])): ?>
                <li class="list-group-item"><?= ui('empty_state', ['title' => 'No expiry dates', 'message' => 'Set document expiry dates in vehicle edit.', 'icon' => 'fa-file-contract']) ?></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>

    <div id="tab-maintenance" class="ui-tabs__panel">
        <div class="data-table-wrap mb-4">
            <div class="data-table-toolbar">
                <h6 class="mb-0"><i class="fas fa-wrench me-2"></i>Maintenance Log</h6>
                <a href="<?= base_url('vehicles/' . $vehicle['id'] . '/maintenance') ?>" class="btn btn-sm btn-outline-primary">Add Record</a>
            </div>
            <table class="data-table">
                <thead><tr><th>Date</th><th>Type</th><th class="text-end">Cost</th></tr></thead>
                <tbody>
                    <?php if (empty($p['maintenance_log'])): ?>
                    <tr><td colspan="3"><?= ui('empty_state', ['title' => 'No maintenance', 'message' => 'Maintenance records will appear here.', 'icon' => 'fa-wrench']) ?></td></tr>
                    <?php else: foreach ($p['maintenance_log'] as $m): ?>
                    <tr><td><?= format_date($m['maintenance_date']) ?></td><td><?= e($m['maintenance_type']) ?></td><td class="text-end"><?= format_money($m['cost']) ?></td></tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <div class="data-table-wrap">
            <div class="data-table-toolbar"><h6 class="mb-0">Driver Assignment History</h6></div>
            <table class="data-table">
                <thead><tr><th>Driver</th><th>Assigned</th><th>Released</th></tr></thead>
                <tbody>
                    <?php if (empty($p['driver_history'])): ?>
                    <tr><td colspan="3" class="text-center text-muted py-3">No history.</td></tr>
                    <?php else: foreach ($p['driver_history'] as $a): ?>
                    <tr>
                        <td><a href="<?= base_url('drivers/' . $a['driver_id']) ?>"><?= e($a['driver_name']) ?></a></td>
                        <td><?= format_date($a['assigned_date']) ?></td>
                        <td><?= $a['released_date'] ? format_date($a['released_date']) : '<span class="badge badge-completed">Current</span>' ?></td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
