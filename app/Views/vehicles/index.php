<?php
$f = $fleet ?? [];
$fc = $f['document_counters'] ?? [];
$flt = $filters ?? [];
?>

<?= ui('page_header', [
    'title' => 'Fleet',
    'subtitle' => 'Fleet command center — vehicles, utilization & compliance',
    'actions' => '<a href="' . base_url('vehicles/create') . '" class="btn btn-accent"><i class="fas fa-plus"></i> Add Vehicle</a>',
]) ?>

<div class="section-heading"><i class="fas fa-truck-moving"></i> Fleet Overview</div>
<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Total Fleet', 'value' => (string)(int)($f['total_fleet'] ?? 0), 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Running Today', 'value' => (string)(int)($f['running_vehicles'] ?? 0), 'icon' => 'fa-route', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Available', 'value' => (string)(int)($f['idle_vehicles'] ?? 0), 'icon' => 'fa-parking', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Maintenance', 'value' => (string)(int)($f['maintenance_vehicles'] ?? 0), 'icon' => 'fa-wrench', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Breakdown', 'value' => (string)(int)($f['breakdown_vehicles'] ?? 0), 'icon' => 'fa-exclamation-triangle', 'accent' => 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Docs Expired', 'value' => (string)(int)($fc['red'] ?? 0), 'icon' => 'fa-file-contract', 'accent' => 'danger']) ?>
</div>

<div class="section-heading"><i class="fas fa-file-contract"></i> Document Compliance</div>
<div class="kpi-grid mb-4">
    <?= ui('kpi_card', ['label' => 'Docs OK', 'value' => (string)(int)($fc['green'] ?? 0), 'icon' => 'fa-check-circle', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => '15–30 Days', 'value' => (string)(int)($fc['yellow'] ?? 0), 'icon' => 'fa-clock', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => '7–15 Days', 'value' => (string)(int)($fc['orange'] ?? 0), 'icon' => 'fa-clock', 'accent' => 'warning']) ?>
    <?= ui('kpi_card', ['label' => 'Expired', 'value' => (string)(int)($fc['red'] ?? 0), 'icon' => 'fa-times-circle', 'accent' => 'danger']) ?>
</div>

<div class="row g-3 mb-4">
    <div class="col-md-4">
        <div class="card h-100"><div class="card-header py-2"><h6 class="mb-0">Maintenance Due Today</h6></div>
        <div class="card-body p-0">
            <?php if (empty($f['maintenance_due_today'])): ?><p class="text-muted small p-3 mb-0">None due today.</p>
            <?php else: ?><ul class="list-group list-group-flush"><?php foreach ($f['maintenance_due_today'] as $m): ?>
            <li class="list-group-item py-2"><a href="<?= base_url('vehicles/' . $m['vehicle_id']) ?>"><?= e($m['vehicle_number']) ?></a> <span class="small text-muted"><?= e($m['maintenance_type']) ?></span></li>
            <?php endforeach; ?></ul><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card h-100"><div class="card-header py-2"><h6 class="mb-0">Due This Week</h6></div>
        <div class="card-body p-0">
            <?php if (empty($f['maintenance_due_week'])): ?><p class="text-muted small p-3 mb-0">None this week.</p>
            <?php else: ?><ul class="list-group list-group-flush"><?php foreach ($f['maintenance_due_week'] as $m): ?>
            <li class="list-group-item py-2"><a href="<?= base_url('vehicles/' . $m['vehicle_id']) ?>"><?= e($m['vehicle_number']) ?></a> · <?= format_date($m['next_service_due']) ?></li>
            <?php endforeach; ?></ul><?php endif; ?>
        </div></div>
    </div>
    <div class="col-md-4">
        <div class="card h-100 border-danger"><div class="card-header py-2 text-danger"><h6 class="mb-0">Overdue Maintenance</h6></div>
        <div class="card-body p-0">
            <?php if (empty($f['maintenance_overdue'])): ?><p class="text-muted small p-3 mb-0">No overdue.</p>
            <?php else: ?><ul class="list-group list-group-flush"><?php foreach ($f['maintenance_overdue'] as $m): ?>
            <li class="list-group-item py-2"><a href="<?= base_url('vehicles/' . $m['vehicle_id']) ?>"><?= e($m['vehicle_number']) ?></a> · <?= format_date($m['next_service_due']) ?></li>
            <?php endforeach; ?></ul><?php endif; ?>
        </div></div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-4">
        <div class="card h-100"><div class="card-header"><h6>Top 5 Profitable (Month)</h6></div><div class="card-body p-0">
            <table class="table table-sm mb-0"><tbody>
            <?php foreach ($f['top_profitable'] ?? [] as $v): ?>
            <tr><td><a href="<?= base_url('vehicles/' . $v['id']) ?>"><?= e($v['vehicle_number']) ?></a></td><td class="text-end text-success"><?= format_money($v['profit'] ?? 0) ?></td></tr>
            <?php endforeach; ?>
            <?php if (empty($f['top_profitable'])): ?><tr><td colspan="2" class="text-muted text-center">No data</td></tr><?php endif; ?>
            </tbody></table>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100"><div class="card-header"><h6>Highest Diesel (Month)</h6></div><div class="card-body p-0">
            <table class="table table-sm mb-0"><tbody>
            <?php foreach ($f['highest_diesel'] ?? [] as $v): ?>
            <tr><td><a href="<?= base_url('vehicles/' . $v['id']) ?>"><?= e($v['vehicle_number']) ?></a></td><td class="text-end"><?= e($v['diesel_litres']) ?> L</td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div></div>
    </div>
    <div class="col-lg-4">
        <div class="card h-100"><div class="card-header"><h6>Lowest Utilization (Month)</h6></div><div class="card-body p-0">
            <table class="table table-sm mb-0"><tbody>
            <?php foreach ($f['lowest_utilization'] ?? [] as $v): ?>
            <tr><td><a href="<?= base_url('vehicles/' . $v['id']) ?>"><?= e($v['vehicle_number']) ?></a></td><td class="text-end text-warning"><?= e($v['utilization_pct'] ?? 0) ?>%</td></tr>
            <?php endforeach; ?>
            </tbody></table>
        </div></div>
    </div>
</div>

<?php if (!empty($f['vehicles_running_list'])): ?>
<div class="card mb-4"><div class="card-header"><h6><i class="fas fa-circle text-success"></i> Vehicles Running Today</h6></div>
<div class="card-body p-0"><table class="table table-sm mb-0"><thead><tr><th>Vehicle</th><th>Driver</th><th>Trips</th></tr></thead><tbody>
<?php foreach ($f['vehicles_running_list'] as $v): ?>
<tr><td><a href="<?= base_url('vehicles/' . $v['id']) ?>"><?= e($v['vehicle_number']) ?></a></td><td><?= e($v['driver_name'] ?? '-') ?></td><td><?= (int)$v['trips_today'] ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>

<div class="card mb-4">
    <div class="card-header"><h5><i class="fas fa-filter"></i> Fleet List</h5></div>
    <div class="card-body border-bottom">
        <form method="GET" action="<?= base_url('vehicles') ?>" class="row g-2 align-items-end">
            <?= report_route_hidden_input('vehicles') ?>
            <div class="col-md-2"><input type="text" name="search" class="form-control form-control-sm" placeholder="Search..." value="<?= e($flt['search'] ?? '') ?>"></div>
            <div class="col-md-2">
                <select name="live_status" class="form-select form-select-sm">
                    <option value="">All Availability</option>
                    <?php foreach (['available','on_trip','maintenance','breakdown','inactive'] as $s): ?>
                    <option value="<?= $s ?>" <?= ($flt['live_status'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst(str_replace('_',' ',$s)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="lifecycle" class="form-select form-select-sm">
                    <option value="">All Lifecycle</option>
                    <?php foreach (['active','maintenance','breakdown','inactive','sold'] as $s): ?>
                    <option value="<?= $s ?>" <?= ($flt['lifecycle'] ?? '') === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="vehicle_type" class="form-select form-select-sm">
                    <option value="">All Types</option>
                    <?php foreach (['tractor','dumper','truck','pickup','tipper','other'] as $t): ?>
                    <option value="<?= $t ?>" <?= ($flt['vehicle_type'] ?? '') === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <select name="driver_id" class="form-select form-select-sm">
                    <option value="">All Drivers</option>
                    <?php foreach ($drivers ?? [] as $d): ?>
                    <option value="<?= $d['id'] ?>" <?= (int)($flt['driver_id'] ?? 0) === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-1 flex-wrap">
                <label class="form-check-label small"><input type="checkbox" name="maintenance_due" value="1" class="form-check-input" <?= !empty($flt['maintenance_due']) ? 'checked' : '' ?>> Maint. Due</label>
                <label class="form-check-label small"><input type="checkbox" name="insurance_due" value="1" class="form-check-input" <?= !empty($flt['insurance_due']) ? 'checked' : '' ?>> Insurance</label>
                <label class="form-check-label small"><input type="checkbox" name="permit_due" value="1" class="form-check-input" <?= !empty($flt['permit_due']) ? 'checked' : '' ?>> Permit</label>
            </div>
            <div class="col-12"><button type="submit" class="btn btn-sm btn-primary">Apply Filters</button>
            <a href="<?= base_url('vehicles') ?>" class="btn btn-sm btn-outline-secondary">Reset</a></div>
        </form>
    </div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Vehicle</th><th>Type</th><th>Driver</th><th>Status</th><th>Insurance</th><th>Util %</th><th></th></tr></thead>
            <tbody>
                <?php if (empty($vehicles)): ?>
                <tr><td colspan="7" class="text-center text-muted py-4">No vehicles match filters.</td></tr>
                <?php else: foreach ($vehicles as $v): ?>
                <tr>
                    <td><a href="<?= base_url('vehicles/' . $v['id']) ?>" class="fw-semibold"><?= e($v['vehicle_number']) ?></a></td>
                    <td><?= ucfirst(e($v['vehicle_type'])) ?></td>
                    <td><?= e($v['driver_name'] ?? '-') ?></td>
                    <td><?= status_badge($v['live_status']) ?></td>
                    <td><?php if (!empty($v['insurance_alert'])): ?><?= doc_alert_badge($v['insurance_alert']['alert_level']) ?> <?php endif; ?><?= $v['insurance_expiry'] ? format_date($v['insurance_expiry']) : '-' ?></td>
                    <td><?= e($v['utilization_pct'] ?? 0) ?>%</td>
                    <td><a href="<?= base_url('vehicles/' . $v['id']) ?>" class="btn btn-sm btn-outline-primary">Open</a></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($f['document_alerts'])): ?>
<div class="card border-warning mb-4"><div class="card-header"><h5>Document Alerts</h5></div>
<div class="card-body p-0"><table class="table mb-0"><thead><tr><th>Vehicle</th><th>Document</th><th>Expiry</th><th>Alert</th></tr></thead><tbody>
<?php foreach ($f['document_alerts'] as $a): ?>
<tr><td><a href="<?= base_url('vehicles/' . $a['vehicle_id']) ?>"><?= e($a['vehicle_number']) ?></a></td><td><?= e($a['label']) ?></td><td><?= format_date($a['expiry_date']) ?></td><td><?= doc_alert_badge($a['alert_level']) ?></td></tr>
<?php endforeach; ?>
</tbody></table></div></div>
<?php endif; ?>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'vehicles') ?>
<?php endif; ?>
