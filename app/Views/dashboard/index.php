<?php
$s = $stats ?? [];
$f = $fleet ?? [];
$greeting = date('H') < 12 ? 'Morning' : (date('H') < 17 ? 'Afternoon' : 'Evening');
$userName = Auth::user()['name'] ?? 'Team';
?>

<?= ui('page_header', [
    'title' => "Good {$greeting}, {$userName}",
    'subtitle' => 'Operations Command Center — ' . format_date(date('Y-m-d')),
]) ?>

<?= ui('quick_bar', ['actions' => [
    ['url' => 'trips/create', 'label' => 'New Trip', 'icon' => 'fa-truck', 'primary' => true],
    ['url' => 'orders/create', 'label' => 'New Order', 'icon' => 'fa-file-invoice'],
    ['url' => 'customers/create', 'label' => 'New Customer', 'icon' => 'fa-user-plus'],
    ['url' => 'challans/create', 'label' => 'Generate Challan', 'icon' => 'fa-file-alt'],
    ['url' => 'payments/create', 'label' => 'Receive Payment', 'icon' => 'fa-money-bill-wave'],
]]) ?>

<!-- Financial & Liquidity Overview -->
<div class="section-heading"><i class="fas fa-coins text-warning"></i> Financial & Liquidity Status</div>
<div class="kpi-grid kpi-grid--4 mb-3">
    <?= ui('kpi_card', ['label' => 'Customer Balance', 'value' => format_money($s['customer_balance'] ?? $s['outstanding_amount'] ?? 0), 'icon' => 'fa-users', 'accent' => 'warning', 'highlight' => true]) ?>
    <?= ui('kpi_card', ['label' => 'Invoice Outstanding', 'value' => format_money($s['invoice_outstanding'] ?? 0), 'icon' => 'fa-file-invoice-dollar', 'accent' => 'warning', 'highlight' => true]) ?>
    <?= ui('kpi_card', ['label' => 'Cash in Hand', 'value' => format_money($s['cash_balance'] ?? 0), 'icon' => 'fa-wallet', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Bank Balance', 'value' => format_money($s['bank_balance'] ?? 0), 'icon' => 'fa-building-columns', 'accent' => 'primary']) ?>
</div>

<!-- Operations & Performance -->
<div class="section-heading"><i class="fas fa-gauge-high"></i> Operations & Performance (Today)</div>
<div class="kpi-grid kpi-grid--4 mb-3">
    <?= ui('kpi_card', ['label' => "Today's Trips", 'value' => (string)($s['today_trips'] ?? 0), 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Invoice Revenue', 'value' => format_money($s['today_invoice_revenue'] ?? 0), 'icon' => 'fa-file-invoice-dollar', 'accent' => 'success']) ?>
    <?= ui('kpi_card', ['label' => 'Advance Received', 'value' => format_money($s['today_advance_received'] ?? 0), 'icon' => 'fa-hand-holding-usd', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Invoice Payments', 'value' => format_money($s['today_invoice_payments'] ?? 0), 'icon' => 'fa-money-bill-wave', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => 'Trip Value', 'value' => format_money($s['today_revenue'] ?? 0), 'icon' => 'fa-route', 'accent' => 'primary']) ?>
    <?= ui('kpi_card', ['label' => "Expenses", 'value' => format_money($s['today_expenses'] ?? 0), 'icon' => 'fa-arrow-trend-down', 'accent' => 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Net Profit', 'value' => format_money($s['today_profit'] ?? 0), 'icon' => 'fa-coins', 'accent' => ($s['today_profit'] ?? 0) >= 0 ? 'success' : 'danger']) ?>
    <?= ui('kpi_card', ['label' => 'Diesel Used', 'value' => e($s['today_diesel_litres'] ?? 0) . ' L', 'icon' => 'fa-gas-pump', 'accent' => 'orange']) ?>
</div>

<!-- Delivery & Fleet Status (Compact 2-Column Section) -->
<div class="row g-3 mb-3 dashboard-split">
    <div class="col-lg-6">
        <div class="section-heading"><i class="fas fa-dolly"></i> Delivery Workflows</div>
        <div class="kpi-grid kpi-grid--half mb-0">
            <?= ui('kpi_card', ['label' => 'Company Delivery', 'value' => (string)($s['company_delivery_orders'] ?? 0), 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
            <?= ui('kpi_card', ['label' => 'Customer Pickup', 'value' => (string)($s['customer_pickup_orders'] ?? 0), 'icon' => 'fa-dolly', 'accent' => 'primary']) ?>
            <?= ui('kpi_card', ['label' => 'Pending Pickups', 'value' => (string)($s['pending_pickups'] ?? 0), 'icon' => 'fa-clock', 'accent' => 'warning']) ?>
            <?= ui('kpi_card', ['label' => 'Completed Pickups', 'value' => (string)($s['completed_pickups'] ?? 0), 'icon' => 'fa-check-circle', 'accent' => 'success']) ?>
            <?= ui('kpi_card', ['label' => "Today's Pickups", 'value' => (string)($s['today_pickups'] ?? 0), 'icon' => 'fa-calendar-day', 'accent' => 'orange']) ?>
        </div>
    </div>
    <div class="col-lg-6">
        <div class="section-heading"><i class="fas fa-truck-moving"></i> Fleet Status</div>
        <div class="kpi-grid kpi-grid--half mb-0">
            <?= ui('kpi_card', ['label' => 'Total Fleet', 'value' => (string)($f['total_fleet'] ?? 0), 'icon' => 'fa-truck', 'accent' => 'primary']) ?>
            <?= ui('kpi_card', ['label' => 'Idle Vehicles', 'value' => (string)($f['idle_vehicles'] ?? $s['idle_vehicles'] ?? 0), 'icon' => 'fa-parking', 'accent' => 'primary']) ?>
            <?= ui('kpi_card', ['label' => 'Maintenance', 'value' => (string)($f['maintenance_vehicles'] ?? 0), 'icon' => 'fa-wrench', 'accent' => 'warning']) ?>
            <?= ui('kpi_card', ['label' => 'Expired Docs', 'value' => (string)(($f['document_counters'] ?? [])['red'] ?? 0), 'icon' => 'fa-file-contract', 'accent' => 'danger']) ?>
            <?= ui('kpi_card', ['label' => 'Qty Pending', 'value' => e($s['pending_deliveries'] ?? 0), 'icon' => 'fa-boxes-stacked', 'accent' => 'warning']) ?>
            <?= ui('kpi_card', ['label' => 'Active Sites', 'value' => (string)($s['active_sites'] ?? 0), 'icon' => 'fa-map-marker-alt', 'accent' => 'primary']) ?>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-lg-8">
        <div class="data-table-wrap">
            <div class="data-table-toolbar">
                <h6 class="mb-0 fw-semibold"><i class="fas fa-route text-primary me-2"></i>Today's Trips</h6>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <div class="data-table-toolbar__search">
                        <i class="fas fa-search"></i>
                        <input type="text" placeholder="Filter trips…" data-table-search="todayTripsTable">
                    </div>
                    <a href="<?= base_url('trips/create') ?>" class="btn btn-sm btn-primary"><i class="fas fa-plus"></i> Dispatch</a>
                </div>
            </div>
            <div class="table-responsive">
                <table class="data-table" id="todayTripsTable">
                    <thead>
                        <tr>
                            <th data-sort>Trip</th>
                            <th data-sort>Order</th>
                            <th data-sort>Customer</th>
                            <th>Material</th>
                            <th>Site</th>
                            <th>Vehicle</th>
                            <th>Driver</th>
                            <th>Docs</th>
                            <th data-sort class="text-end">Profit</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($todayTrips)): ?>
                        <tr><td colspan="9"><?= ui('empty_state', ['title' => 'No trips today', 'message' => 'Dispatch from a running order to start operations.', 'icon' => 'fa-truck', 'action' => '<a href="' . base_url('trips/create') . '" class="btn btn-primary btn-sm">Dispatch Trip</a>']) ?></td></tr>
                        <?php else: foreach ($todayTrips as $t): ?>
                        <tr data-trip-row>
                            <td><a href="<?= base_url('trips/' . $t['id']) ?>" class="fw-semibold"><?= e($t['trip_no']) ?></a></td>
                            <td><?= $t['order_no'] ? '<a href="' . base_url('orders/' . $t['order_id']) . '">' . e($t['order_no']) . '</a>' : '—' ?></td>
                            <td><?= e($t['customer_name']) ?></td>
                            <td><?= e($t['material_name']) ?></td>
                            <td><small class="text-muted"><?= e($t['destination'] ?: '—') ?></small></td>
                            <td><?php if (!empty($t['vehicle_id'])): ?><a href="<?= base_url('vehicles/' . $t['vehicle_id']) ?>"><?= e($t['tractor_number'] ?: '—') ?></a><?php else: ?><?= e($t['tractor_number'] ?: '—') ?><?php endif; ?></td>
                            <td><?= e($t['driver_name'] ?: '—') ?></td>
                            <td>
                                <span class="badge <?= $t['challan_generated'] ? 'badge-completed' : 'badge-pending' ?>" title="Challan"><?= $t['challan_generated'] ? 'Challan' : 'Pending' ?></span>
                            </td>
                            <td class="text-end fw-semibold <?= $t['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= format_money($t['net_profit']) ?></td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($todayTrips)): ?>
            <div class="data-table-footer d-flex flex-wrap gap-2 align-items-center justify-content-between">
                <span id="todayTripsCount"><?= count($todayTrips) ?> trips today</span>
                <nav aria-label="Today trips pages"><ul class="pagination pagination-sm mb-0" id="todayTripsPagination"></ul></nav>
                <a href="<?= base_url('trips') ?>">View all trips</a>
            </div>
            <script>
            (function(){
                var rows=[].slice.call(document.querySelectorAll('#todayTripsTable tbody tr[data-trip-row]'));
                var perPage=10, pages=Math.ceil(rows.length/perPage), current=1;
                var nav=document.getElementById('todayTripsPagination');
                var count=document.getElementById('todayTripsCount');
                var filter=document.querySelector('[data-table-search="todayTripsTable"]');
                if(!rows.length||!nav) return;
                function show(page){
                    current=Math.min(Math.max(1,page),pages||1);
                    rows.forEach(function(r,i){ r.style.display=(i>=(current-1)*perPage && i<current*perPage)?'':'none'; });
                    count.textContent='Showing '+Math.min(perPage,rows.length-(current-1)*perPage)+' of '+rows.length+' trips today';
                    nav.innerHTML='';
                    if(pages<=1) return;
                    for(var i=1;i<=pages;i++){
                        var li=document.createElement('li');
                        li.className='page-item'+(i===current?' active':'');
                        var a=document.createElement('a');
                        a.className='page-link'; a.href='#'; a.textContent=i;
                        (function(pg){ a.addEventListener('click',function(e){e.preventDefault();show(pg);}); })(i);
                        li.appendChild(a); nav.appendChild(li);
                    }
                }
                if(filter){
                    filter.addEventListener('input',function(){
                        if(filter.value.trim()){ nav.style.display='none'; }
                        else { nav.style.display=''; show(current); }
                    });
                }
                show(1);
            })();
            </script>
            <?php endif; ?>
        </div>

        <div class="row g-4 mt-1">
            <div class="col-md-6">
                <?= ui('chart_widget', ['title' => 'Monthly Profit', 'canvasId' => 'profitChart']) ?>
            </div>
            <div class="col-md-6">
                <?= ui('chart_widget', ['title' => 'Trip Volume', 'canvasId' => 'tripsChart']) ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <?php if (!empty($f['top_profitable']) || !empty($f['highest_diesel'])): ?>
        <div class="chart-widget mb-4">
            <div class="chart-widget__header"><h6 class="chart-widget__title">Fleet Highlights</h6></div>
            <?php if (!empty($f['top_profitable'])): $top = $f['top_profitable'][0]; ?>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <div><small class="text-muted">Top Profitable</small><div><a href="<?= base_url('vehicles/' . $top['id']) ?>"><?= e($top['vehicle_number']) ?></a></div></div>
                <strong class="text-success"><?= format_money($top['profit'] ?? 0) ?></strong>
            </div>
            <?php endif; ?>
            <?php if (!empty($f['highest_diesel'])): $hd = $f['highest_diesel'][0]; ?>
            <div class="d-flex justify-content-between py-2 border-bottom">
                <div><small class="text-muted">Highest Diesel</small><div><a href="<?= base_url('vehicles/' . $hd['id']) ?>"><?= e($hd['vehicle_number']) ?></a></div></div>
                <strong><?= e($hd['diesel_litres']) ?> L</strong>
            </div>
            <?php endif; ?>
            <?php if (!empty($f['lowest_utilization'])): $lu = $f['lowest_utilization'][0]; ?>
            <div class="d-flex justify-content-between py-2">
                <div><small class="text-muted">Lowest Utilization</small><div><a href="<?= base_url('vehicles/' . $lu['id']) ?>"><?= e($lu['vehicle_number']) ?></a></div></div>
                <strong class="text-warning"><?= e($lu['utilization_pct'] ?? 0) ?>%</strong>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <div class="data-table-wrap mb-4">
            <div class="data-table-toolbar"><h6 class="mb-0 fw-semibold"><i class="fas fa-hourglass-half text-warning me-2"></i>Pending Orders</h6></div>
            <?php if (empty($pendingOrders)): ?>
            <?= ui('empty_state', ['title' => 'All delivered', 'message' => 'No pending orders right now.', 'icon' => 'fa-check-circle']) ?>
            <?php else: ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($pendingOrders as $o): ?>
                <li class="list-group-item">
                    <a href="<?= base_url('orders/' . $o['id']) ?>" class="fw-semibold"><?= e($o['order_no']) ?></a>
                    <div class="small text-muted"><?= e($o['customer_name']) ?> · <?= e($o['material_name']) ?></div>
                    <div class="small">Remaining: <strong><?= e($o['trips_remaining']) ?> <?= e($o['unit']) ?></strong></div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <div class="data-table-wrap mb-4">
            <div class="data-table-toolbar"><h6 class="mb-0 fw-semibold"><i class="fas fa-users text-primary me-2"></i>Customers Waiting</h6></div>
            <?php if (empty($waitingCustomers)): ?>
            <?= ui('empty_state', ['title' => 'No waiting customers', 'message' => 'All deliveries are on schedule.', 'icon' => 'fa-users']) ?>
            <?php else: ?>
            <ul class="list-group list-group-flush">
                <?php foreach ($waitingCustomers as $c): ?>
                <li class="list-group-item">
                    <a href="<?= base_url('customers/' . $c['id']) ?>"><?= e($c['name']) ?></a>
                    <div class="small text-muted"><?= e($c['mobile'] ?? '') ?> · <?= (int)$c['pending_orders'] ?> orders · <?= e($c['qty_pending']) ?> pending</div>
                </li>
                <?php endforeach; ?>
            </ul>
            <?php endif; ?>
        </div>

        <?php if (!empty($delayedTrips)): ?>
        <div class="data-table-wrap mb-4 border-danger">
            <div class="data-table-toolbar"><h6 class="mb-0 fw-semibold text-danger"><i class="fas fa-exclamation-triangle me-2"></i>Delayed Trips</h6></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($delayedTrips as $dt): ?>
                <li class="list-group-item">
                    <a href="<?= base_url('trips/' . $dt['id']) ?>"><?= e($dt['trip_no']) ?></a>
                    <div class="small text-muted"><?= e($dt['customer_name']) ?> · <?= format_date($dt['trip_date']) ?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>

        <?php if (!empty($f['document_alerts'])): ?>
        <div class="data-table-wrap mb-4">
            <div class="data-table-toolbar"><h6 class="mb-0 fw-semibold"><i class="fas fa-file-contract me-2"></i>Fleet Doc Expiry</h6></div>
            <ul class="list-group list-group-flush">
                <?php foreach (array_slice($f['document_alerts'], 0, 6) as $alert): ?>
                <li class="list-group-item">
                    <a href="<?= base_url('vehicles/' . $alert['vehicle_id']) ?>"><?= e($alert['vehicle_number']) ?></a>
                    <div class="small"><?= e($alert['label']) ?> · <?= format_date($alert['expiry_date']) ?> <?= doc_alert_badge($alert['alert_level'] ?? 'red') ?></div>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php
$pageScripts = <<<'JS'
<script>
(function() {
    function showChartEmpty(canvasId, msg) {
        var canvas = document.getElementById(canvasId);
        var emptyDiv = document.getElementById(canvasId + '_empty');
        if (canvas) canvas.style.display = 'none';
        if (emptyDiv) {
            if (msg) {
                var p = emptyDiv.querySelector('p');
                if (p) p.textContent = msg;
            }
            emptyDiv.classList.remove('d-none');
        }
    }

    if (typeof Chart === 'undefined') {
        showChartEmpty('profitChart', 'Chart library unavailable');
        showChartEmpty('tripsChart', 'Chart library unavailable');
        return;
    }

    fetch(routeUrl('api/dashboard/chart'))
        .then(function(r) { return r.ok ? r.json() : null; })
        .then(function(d) {
            if (!d || !d.labels || d.labels.length === 0) {
                showChartEmpty('profitChart', 'No profit data available');
                showChartEmpty('tripsChart', 'No trip volume data available');
                return;
            }

            var primary = '#0B3B8C';
            var orange = '#F59E0B';

            var hasProfitData = Array.isArray(d.data) && d.data.some(function(v) { return Number(v) !== 0; });
            var profitCanvas = document.getElementById('profitChart');
            if (!hasProfitData && profitCanvas) {
                showChartEmpty('profitChart', 'No profit recorded for this period');
            } else if (profitCanvas) {
                new Chart(profitCanvas, {
                    type: 'bar',
                    data: {
                        labels: d.labels,
                        datasets: [{ label: 'Profit (₹)', data: d.data, backgroundColor: primary, borderRadius: 4 }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { backgroundColor: '#0F172A', cornerRadius: 6, padding: 8 }
                        },
                        scales: {
                            y: { beginAtZero: true, grid: { color: '#F1F5F9' }, ticks: { font: { size: 10 } } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } }
                        }
                    }
                });
            }

            var hasTripsData = Array.isArray(d.trips) && d.trips.some(function(v) { return Number(v) > 0; });
            var tripsCanvas = document.getElementById('tripsChart');
            if (!hasTripsData && tripsCanvas) {
                showChartEmpty('tripsChart', 'No trips recorded for this period');
            } else if (tripsCanvas) {
                new Chart(tripsCanvas, {
                    type: 'line',
                    data: {
                        labels: d.labels,
                        datasets: [{
                            label: 'Trips',
                            data: d.trips,
                            borderColor: orange,
                            backgroundColor: 'rgba(245,158,11,0.1)',
                            fill: true,
                            tension: 0.3,
                            pointRadius: 3
                        }]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        plugins: {
                            legend: { display: false },
                            tooltip: { backgroundColor: '#0F172A', cornerRadius: 6, padding: 8 }
                        },
                        scales: {
                            y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } }, grid: { color: '#F1F5F9' } },
                            x: { grid: { display: false }, ticks: { font: { size: 10 } } }
                        }
                    }
                });
            }
        })
        .catch(function() {
            showChartEmpty('profitChart', 'Unable to load profit chart');
            showChartEmpty('tripsChart', 'Unable to load trip volume');
        });
})();
</script>
JS;
?>
