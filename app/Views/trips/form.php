<?php

$isEdit = !empty($trip);

$isCreate = !$isEdit;

$isAdmin = $isAdmin ?? (Auth::role() === 'admin');

$canEditOrderFields = $isAdmin;

$dispatchableOrders = $dispatchableOrders ?? [];

$preselectedOrderId = (int) ($preselectedOrderId ?? $_GET['order_id'] ?? 0);



$selectedLabours = [];

if ($isEdit && !empty($trip['labours'])) {

    foreach ($trip['labours'] as $tl) {

        $selectedLabours[$tl['labour_id']] = $tl;

    }

}

?>

<div class="row">

    <div class="col-lg-9">

        <div class="card">

            <div class="card-header">

                <h5><i class="fas fa-truck"></i> <?= $isEdit ? 'Edit Trip ' . e($trip['trip_no']) : 'New Trip' ?></h5>

                <a href="<?= base_url('trips') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>

            </div>

            <div class="card-body">

                <form method="POST" action="<?= base_url($isEdit ? 'trips/' . $trip['id'] . '/update' : 'trips/store') ?>" id="tripForm">

                    <?= CSRF::field() ?>



                    <?php if ($isCreate): ?>

                    <div id="orderAlert" class="alert alert-danger d-none" role="alert"></div>



                    <!-- Step 1: Select Order -->

                    <div class="form-section">

                        <div class="form-section-title">Select Order</div>

                        <div class="row g-3">

                            <?php if (!empty($nextTripNo)): ?>

                            <div class="col-md-4">

                                <label class="form-label">Trip No</label>

                                <input type="text" class="form-control bg-light" value="<?= e($nextTripNo) ?>" readonly>

                            </div>

                            <?php endif; ?>

                            <div class="col-md-8">

                                <label class="form-label">Order Number <span class="text-danger">*</span></label>

                                <select name="order_id" id="order_id" class="form-select" required onchange="loadOrderTripPrefill(this.value)">

                                    <option value="">Select Order</option>

                                    <?php foreach ($dispatchableOrders as $o): ?>

                                    <option value="<?= $o['id'] ?>"

                                        <?= $preselectedOrderId === (int) $o['id'] ? 'selected' : '' ?>>

                                        <?= e($o['order_no']) ?> — <?= e($o['customer_name']) ?> / <?= e($o['material_name']) ?>

                                        (<?= e($o['trips_remaining']) ?> <?= e($o['unit']) ?> remaining)

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                                <?php if (empty($dispatchableOrders)): ?>

                                <small class="text-warning"><i class="fas fa-exclamation-triangle"></i> No running orders with remaining trips. <a href="<?= base_url('orders/create') ?>">Create an order</a> first.</small>

                                <?php endif; ?>

                            </div>

                        </div>

                    </div>



                    <!-- Auto-filled from Order -->

                    <div class="form-section" id="orderFieldsSection" style="display:none">

                        <div class="form-section-title">

                            Order Details

                            <?php if (!$canEditOrderFields): ?>

                            <span class="badge badge-pending ms-2"><i class="fas fa-lock"></i> Locked</span>

                            <?php endif; ?>

                        </div>

                        <div class="row g-3">

                            <div class="col-md-4">

                                <label class="form-label">Trip Date</label>

                                <input type="date" name="trip_date" id="trip_date" class="form-control order-locked-field" value="<?= e(date('Y-m-d')) ?>" readonly required>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Trip Status</label>

                                <input type="text" id="trip_status_display" class="form-control bg-light" value="Pending" readonly>

                                <input type="hidden" name="status" value="pending">

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Order Status</label>

                                <input type="text" id="order_status_display" class="form-control bg-light" readonly>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Customer</label>

                                <input type="text" id="customer_display" class="form-control bg-light order-locked-field" readonly>

                                <input type="hidden" name="customer_id" id="customer_id" value="">

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Site</label>

                                <input type="text" id="site_display" class="form-control order-locked-field" readonly>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Material</label>

                                <input type="text" id="material_display" class="form-control bg-light order-locked-field" readonly>

                                <input type="hidden" name="material_id" id="material_id" value="">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Quantity</label>

                                <input type="number" step="0.001" name="quantity" id="quantity" class="form-control order-locked-field" oninput="calculateTripAmount()" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Unit</label>

                                <input type="text" name="unit" id="unit" class="form-control order-locked-field" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Trip Rate (₹)</label>

                                <input type="number" step="0.01" name="rate" id="rate" class="form-control order-locked-field" oninput="calculateTripAmount()" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Amount (₹)</label>

                                <input type="number" step="0.01" name="amount" id="amount" class="form-control bg-light fw-bold" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Remaining Trips</label>

                                <input type="text" id="remaining_display" class="form-control bg-light order-locked-field" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Labour Charge (₹)</label>

                                <input type="number" step="0.01" name="labour_cost" id="labour_cost" class="form-control order-locked-field" oninput="splitLabourCost(); calculateTripProfit();" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Source</label>

                                <input type="text" name="source" id="source" class="form-control order-locked-field" readonly>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Destination</label>

                                <input type="text" name="destination" id="destination" class="form-control order-locked-field" readonly>

                            </div>

                        </div>

                    </div>



                    <!-- Vehicle & Driver -->

                    <div class="form-section" id="dispatchSection" style="display:none">

                        <div class="form-section-title">Dispatch Assignment</div>

                        <div class="row g-3">

                            <div class="col-md-4">

                                <label class="form-label">Vehicle <span class="text-danger">*</span></label>

                                <select name="vehicle_id" id="vehicle_id" class="form-select" required onchange="onVehicleSelect(this)">

                                    <option value="">Select Vehicle</option>

                                    <?php foreach ($vehicles ?? [] as $veh): ?>

                                    <option value="<?= $veh['id'] ?>"

                                        data-driver-id="<?= (int)($veh['current_driver_id'] ?? 0) ?>"

                                        <?= (int) old('vehicle_id', $_GET['vehicle_id'] ?? 0) === (int) $veh['id'] ? 'selected' : '' ?>>

                                        <?= e($veh['vehicle_number']) ?> (<?= ucfirst(e($veh['vehicle_type'] ?? 'vehicle')) ?>)

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                                <?php if (empty($vehicles)): ?>

                                <small class="text-danger">No vehicles in fleet. <a href="<?= base_url('vehicles/create') ?>">Add vehicle first</a></small>

                                <?php endif; ?>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Driver</label>

                                <select name="driver_id" id="driver_id" class="form-select">

                                    <option value="">Select Driver</option>

                                    <?php foreach ($drivers as $d): ?>

                                    <option value="<?= $d['id'] ?>" <?= (int) old('driver_id', 0) === (int) $d['id'] ? 'selected' : '' ?>>

                                        <?= e($d['name']) ?> <?= !empty($d['mobile']) ? '(' . e($d['mobile']) . ')' : '' ?>

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Driver Payment (₹)</label>

                                <input type="number" step="0.01" name="driver_payment" id="driver_payment" class="form-control" value="<?= e(old('driver_payment', '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                        </div>

                    </div>



                    <?php else: /* Edit mode — original layout */ ?>

                    <div class="form-section">

                        <div class="form-section-title">Trip Information</div>

                        <div class="row g-3">

                            <div class="col-md-4">

                                <label class="form-label">Trip Date <span class="text-danger">*</span></label>

                                <input type="date" name="trip_date" class="form-control" value="<?= e(old('trip_date', $trip['trip_date'] ?? date('Y-m-d'))) ?>" required>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Customer <span class="text-danger">*</span></label>

                                <select name="customer_id" id="customer_id" class="form-select" required disabled>

                                    <option value="">Select Customer</option>

                                    <?php foreach ($customers as $c): ?>

                                    <option value="<?= $c['id'] ?>" <?= (int) old('customer_id', $trip['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>

                                        <?= e($c['name']) ?>

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                                <input type="hidden" name="customer_id" value="<?= $trip['customer_id'] ?>">

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Order</label>

                                <select name="order_id" id="order_id" class="form-select" disabled>

                                    <option value="">No Order / Direct Trip</option>

                                    <?php if (!empty($trip['order_id'])): ?>

                                    <option value="<?= $trip['order_id'] ?>" selected><?= e($trip['order_no'] ?? 'Order #' . $trip['order_id']) ?></option>

                                    <?php endif; ?>

                                </select>

                                <?php if (!empty($trip['order_id'])): ?><input type="hidden" name="order_id" value="<?= $trip['order_id'] ?>"><?php endif; ?>

                            </div>

                            <div class="col-md-4">

                                <label class="form-label">Material <span class="text-danger">*</span></label>

                                <select name="material_id" id="material_id" class="form-select" required disabled>

                                    <option value="">Select Material</option>

                                    <?php foreach ($materials as $m): ?>

                                    <option value="<?= $m['id'] ?>" <?= (int) old('material_id', $trip['material_id'] ?? 0) === (int) $m['id'] ? 'selected' : '' ?>>

                                        <?= e($m['name']) ?>

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                                <input type="hidden" name="material_id" value="<?= $trip['material_id'] ?>">

                            </div>

                        </div>

                    </div>



                    <div class="form-section">

                        <div class="form-section-title">Quantity & Billing</div>

                        <div class="row g-3">

                            <div class="col-md-3">

                                <label class="form-label">Quantity</label>

                                <input type="number" step="0.001" name="quantity" id="quantity" class="form-control" value="<?= e(old('quantity', $trip['quantity'] ?? '1')) ?>" oninput="calculateTripAmount()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Unit</label>

                                <select name="unit" id="unit" class="form-select">

                                    <?php foreach (['trip','ton','brass','cft','bag','kg','nos'] as $u): ?>

                                    <option value="<?= $u ?>" <?= old('unit', $trip['unit'] ?? 'trip') === $u ? 'selected' : '' ?>><?= ucfirst($u) ?></option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Rate (₹)</label>

                                <input type="number" step="0.01" name="rate" id="rate" class="form-control" value="<?= e(old('rate', $trip['rate'] ?? '')) ?>" oninput="calculateTripAmount()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Amount (₹)</label>

                                <input type="number" step="0.01" name="amount" id="amount" class="form-control bg-light fw-bold" value="<?= e(old('amount', $trip['amount'] ?? '')) ?>" readonly>

                            </div>

                        </div>

                    </div>



                    <div class="form-section">

                        <div class="form-section-title">Route & Vehicle</div>

                        <div class="row g-3">

                            <div class="col-md-3">

                                <label class="form-label">Source</label>

                                <input type="text" name="source" class="form-control" value="<?= e(old('source', $trip['source'] ?? '')) ?>">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Destination</label>

                                <input type="text" name="destination" class="form-control" value="<?= e(old('destination', $trip['destination'] ?? '')) ?>">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Vehicle <span class="text-danger">*</span></label>

                                <select name="vehicle_id" id="vehicle_id" class="form-select" required onchange="onVehicleSelect(this)">

                                    <option value="">Select Vehicle</option>

                                    <?php foreach ($vehicles ?? [] as $veh): ?>

                                    <option value="<?= $veh['id'] ?>"

                                        data-driver-id="<?= (int)($veh['current_driver_id'] ?? 0) ?>"

                                        <?= (int) old('vehicle_id', $trip['vehicle_id'] ?? 0) === (int) $veh['id'] ? 'selected' : '' ?>>

                                        <?= e($veh['vehicle_number']) ?>

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Driver</label>

                                <select name="driver_id" id="driver_id" class="form-select">

                                    <option value="">Select Driver</option>

                                    <?php foreach ($drivers as $d): ?>

                                    <option value="<?= $d['id'] ?>" <?= (int) old('driver_id', $trip['driver_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>>

                                        <?= e($d['name']) ?>

                                    </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Driver Payment (₹)</label>

                                <input type="number" step="0.01" name="driver_payment" id="driver_payment" class="form-control" value="<?= e(old('driver_payment', $trip['driver_payment'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                        </div>

                    </div>

                    <?php endif; ?>



                    <!-- Expenses -->

                    <div class="form-section" <?= $isCreate ? 'id="expensesSection" style="display:none"' : '' ?>>

                        <div class="form-section-title">Expenses</div>

                        <div class="row g-3">

                            <div class="col-md-3">

                                <label class="form-label">Diesel (Litres)</label>

                                <input type="number" step="0.01" name="diesel_litres" id="diesel_litres" class="form-control" value="<?= e(old('diesel_litres', $trip['diesel_litres'] ?? '0')) ?>">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Diesel Amount (₹)</label>

                                <input type="number" step="0.01" name="diesel_amount" id="diesel_amount" class="form-control" value="<?= e(old('diesel_amount', $trip['diesel_amount'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Royalty (₹)</label>

                                <input type="number" step="0.01" name="royalty" id="royalty" class="form-control" value="<?= e(old('royalty', $trip['royalty'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Loading Charge (₹)</label>

                                <input type="number" step="0.01" name="loading_charge" id="loading_charge" class="form-control" value="<?= e(old('loading_charge', $trip['loading_charge'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Unloading Charge (₹)</label>

                                <input type="number" step="0.01" name="unloading_charge" id="unloading_charge" class="form-control" value="<?= e(old('unloading_charge', $trip['unloading_charge'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                            <div class="col-md-3">

                                <label class="form-label">Other Expense (₹)</label>

                                <input type="number" step="0.01" name="other_expense" id="other_expense" class="form-control" value="<?= e(old('other_expense', $trip['other_expense'] ?? '0')) ?>" oninput="calculateTripProfit()">

                            </div>

                            <?php if ($isEdit): ?>

                            <div class="col-md-3">

                                <label class="form-label">Total Labour Cost (₹)</label>

                                <input type="number" step="0.01" name="labour_cost" id="labour_cost" class="form-control" value="<?= e(old('labour_cost', $trip['labour_cost'] ?? '0')) ?>" oninput="splitLabourCost(); calculateTripProfit();">

                            </div>

                            <?php endif; ?>

                        </div>

                    </div>



                    <!-- Labour Selection -->

                    <div class="form-section" <?= $isCreate ? 'id="labourSection" style="display:none"' : '' ?>>

                        <div class="form-section-title">

                            Labour Assignment

                            <button type="button" class="btn btn-sm btn-outline-primary ms-2" onclick="splitLabourCost()"><i class="fas fa-divide"></i> Auto Split</button>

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

                                            onchange="toggleLabourRow(this); splitLabourCost(); calculateTripProfit();">

                                        <label class="form-check-label fw-semibold" for="labour_<?= $l['id'] ?>">

                                            <?= e($l['name']) ?>

                                            <?php if (!labour_is_active($l['is_active'] ?? 1)): ?>

                                                <?= labour_status_badge(false) ?>

                                            <?php endif; ?>

                                        </label>

                                    </div>

                                    <input type="number" step="0.01" data-labour-amount="<?= $l['id'] ?>"

                                        class="form-control form-control-sm mt-1 labour-amount" placeholder="Amount"

                                        value="<?= amount_input($sel['amount'] ?? '0') ?>" oninput="calculateTripProfit()"

                                        <?= $sel ? '' : 'disabled' ?>>

                                </div>

                            </div>

                            <?php endforeach; ?>

                            <?php if (empty($labours)): ?>

                            <div class="col-12 text-muted"><i class="fas fa-info-circle"></i> No labours available. <a href="<?= base_url('labours/create') ?>">Add labour</a></div>

                            <?php endif; ?>

                        </div>

                    </div>



                    <div class="form-section" <?= $isCreate ? 'id="remarksSection" style="display:none"' : '' ?>>

                        <label class="form-label">Remarks</label>

                        <textarea name="remarks" class="form-control" rows="2"><?= e(old('remarks', $trip['remarks'] ?? '')) ?></textarea>

                    </div>



                    <div class="d-flex gap-2" <?= $isCreate ? 'id="submitSection" style="display:none"' : '' ?>>

                        <button type="submit" class="btn btn-primary btn-lg" id="saveTripBtn"><i class="fas fa-save"></i> Save Trip</button>

                        <a href="<?= base_url('trips') ?>" class="btn btn-outline-secondary btn-lg">Cancel</a>

                    </div>

                </form>

            </div>

        </div>

    </div>



    <!-- Sidebar -->

    <div class="col-lg-3">

        <?php if ($isCreate): ?>

        <div class="card mb-3 sticky-top" id="orderSummaryCard" style="top:80px; display:none">

            <div class="card-header"><h5><i class="fas fa-file-invoice"></i> Order Summary</h5></div>

            <div class="card-body">

                <div class="small">

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Customer</span><span class="fw-semibold text-end" id="sum_customer">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Material</span><span class="fw-semibold text-end" id="sum_material">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Source</span><span class="fw-semibold text-end" id="sum_source">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Destination</span><span class="fw-semibold text-end" id="sum_destination">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Trip Rate</span><span class="fw-semibold" id="sum_trip_rate">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Labour Charge</span><span class="fw-semibold" id="sum_labour_charge">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Total Trips</span><span class="fw-semibold" id="sum_total_trips">—</span></div>

                    <div class="d-flex justify-content-between py-2 border-bottom"><span class="text-muted">Completed</span><span class="fw-semibold text-success" id="sum_completed_trips">—</span></div>

                    <div class="d-flex justify-content-between py-2"><span class="text-muted">Remaining</span><span class="fw-semibold text-warning" id="sum_remaining_trips">—</span></div>

                </div>

            </div>

        </div>

        <?php endif; ?>



        <div class="card sticky-top" style="top:<?= $isCreate ? '420' : '80' ?>px">

            <div class="card-header"><h5><i class="fas fa-calculator"></i> Profit Summary</h5></div>

            <div class="card-body">

                <div class="mb-3">

                    <label class="form-label text-muted small">Trip Amount</label>

                    <div class="fs-4 fw-bold text-primary" id="display_amount"><?= format_money($trip['amount'] ?? 0) ?></div>

                </div>

                <div class="mb-3">

                    <label class="form-label">Total Expense (₹)</label>

                    <input type="text" id="total_expense" class="form-control bg-light text-danger fw-bold" readonly value="<?= amount_input($trip['total_expense'] ?? '0.00') ?>">

                </div>

                <div class="mb-3">

                    <label class="form-label">Net Profit (₹)</label>

                    <input type="text" id="net_profit" class="form-control bg-light fw-bold" readonly value="<?= e($trip['net_profit'] ?? '0.00') ?>">

                </div>

                <hr>

                <div class="small text-muted">

                    <div class="d-flex justify-content-between"><span>Diesel</span><span id="sum_diesel">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Royalty</span><span id="sum_royalty">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Loading</span><span id="sum_loading">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Unloading</span><span id="sum_unloading">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Other</span><span id="sum_other">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Labour</span><span id="sum_labour">₹0</span></div>

                    <div class="d-flex justify-content-between"><span>Driver</span><span id="sum_driver">₹0</span></div>

                </div>

            </div>

        </div>

    </div>

</div>



<?php

$canEditOrderFieldsJs = $canEditOrderFields ? 'true' : 'false';

$pageScripts = <<<JS

<script>

const TRIP_CAN_EDIT_ORDER = {$canEditOrderFieldsJs};



function onVehicleSelect(sel) {

    const driverId = sel.options[sel.selectedIndex]?.dataset?.driverId;

    if (driverId && driverId !== '0') {

        const driverSel = document.getElementById('driver_id');

        if (driverSel) driverSel.value = driverId;

    }

}



function setOrderFieldsLocked(locked) {

    document.querySelectorAll('.order-locked-field').forEach(function(el) {

        if (el.tagName === 'SELECT') {

            el.disabled = locked;

        } else {

            el.readOnly = locked;

        }

    });

}



function loadOrderTripPrefill(orderId) {

    const alertEl = document.getElementById('orderAlert');

    const sections = ['orderFieldsSection', 'dispatchSection', 'expensesSection', 'labourSection', 'remarksSection', 'submitSection'];

    const summaryCard = document.getElementById('orderSummaryCard');

    const saveBtn = document.getElementById('saveTripBtn');



    alertEl?.classList.add('d-none');

    sections.forEach(function(id) {

        const el = document.getElementById(id);

        if (el) el.style.display = 'none';

    });

    if (summaryCard) summaryCard.style.display = 'none';

    if (saveBtn) saveBtn.disabled = true;



    if (!orderId) return;



    ajax(routeUrl('api/orders/' + orderId + '/trip-prefill')).then(function(data) {

        if (!data.dispatchable) {

            alertEl.textContent = data.message || 'This order cannot accept new trips.';

            alertEl.classList.remove('d-none');

            return;

        }



        const pf = data.prefill || {};

        const sm = data.summary || {};



        document.getElementById('customer_id').value = pf.customer_id || '';

        document.getElementById('material_id').value = pf.material_id || '';

        document.getElementById('customer_display').value = sm.customer || '';

        document.getElementById('site_display').value = sm.site || '';

        document.getElementById('material_display').value = sm.material || '';

        document.getElementById('quantity').value = pf.quantity || 1;

        document.getElementById('unit').value = pf.unit || 'trip';

        document.getElementById('rate').value = pf.rate || 0;

        document.getElementById('source').value = pf.source || '';

        document.getElementById('destination').value = pf.destination || '';

        document.getElementById('labour_cost').value = pf.labour_charge || 0;

        document.getElementById('trip_date').value = pf.trip_date || new Date().toISOString().slice(0, 10);

        document.getElementById('order_status_display').value = (pf.order_status || '').charAt(0).toUpperCase() + (pf.order_status || '').slice(1);

        document.getElementById('remaining_display').value = (pf.remaining || 0) + ' ' + (pf.unit || '');



        document.getElementById('sum_customer').textContent = sm.customer || '—';

        document.getElementById('sum_material').textContent = sm.material || '—';

        document.getElementById('sum_source').textContent = sm.source || '—';

        document.getElementById('sum_destination').textContent = sm.destination || '—';

        document.getElementById('sum_trip_rate').textContent = formatINR(sm.trip_rate || 0);

        document.getElementById('sum_labour_charge').textContent = formatINR(sm.labour_charge || 0);

        document.getElementById('sum_total_trips').textContent = sm.total_trips ?? '—';

        document.getElementById('sum_completed_trips').textContent = sm.completed_trips ?? '—';

        document.getElementById('sum_remaining_trips').textContent = (sm.remaining_trips ?? '—') + (pf.unit ? ' ' + pf.unit : '');



        setOrderFieldsLocked(!TRIP_CAN_EDIT_ORDER);

        calculateTripAmount();

        splitLabourCost();



        sections.forEach(function(id) {

            const el = document.getElementById(id);

            if (el) el.style.display = '';

        });

        if (summaryCard) summaryCard.style.display = '';

        if (saveBtn) saveBtn.disabled = false;

    }).catch(function() {

        alertEl.textContent = 'Failed to load order details. Please try again.';

        alertEl.classList.remove('d-none');

    });

}



function updateProfitSummary() {

    const fmt = v => '₹' + parseFloat(v || 0).toLocaleString('en-IN', {minimumFractionDigits:2});

    document.getElementById('display_amount').textContent = fmt(document.getElementById('amount')?.value);

    document.getElementById('sum_diesel').textContent = fmt(document.getElementById('diesel_amount')?.value);

    document.getElementById('sum_royalty').textContent = fmt(document.getElementById('royalty')?.value);

    document.getElementById('sum_loading').textContent = fmt(document.getElementById('loading_charge')?.value);

    document.getElementById('sum_unloading').textContent = fmt(document.getElementById('unloading_charge')?.value);

    document.getElementById('sum_other').textContent = fmt(document.getElementById('other_expense')?.value);

    document.getElementById('sum_labour').textContent = fmt(document.getElementById('labour_cost')?.value);

    document.getElementById('sum_driver').textContent = fmt(document.getElementById('driver_payment')?.value);

    const profit = parseFloat(document.getElementById('net_profit')?.value || 0);

    const profitEl = document.getElementById('net_profit');

    if (profitEl) profitEl.classList.toggle('text-success', profit >= 0);

    if (profitEl) profitEl.classList.toggle('text-danger', profit < 0);

}



const origCalcProfit = typeof calculateTripProfit === 'function' ? calculateTripProfit : function() {};

calculateTripProfit = function() { origCalcProfit(); updateProfitSummary(); };



function toggleLabourRow(cb) {

    const amtInput = cb.closest('.labour-card').querySelector('.labour-amount');

    amtInput.disabled = !cb.checked;

    if (!cb.checked) amtInput.value = '0';

}



document.addEventListener('DOMContentLoaded', function() {

    calculateTripAmount();

    updateProfitSummary();

    const orderSel = document.getElementById('order_id');

    if (orderSel && orderSel.value) {

        loadOrderTripPrefill(orderSel.value);

    }

});



document.getElementById('tripForm').addEventListener('submit', function(e) {

    document.querySelectorAll('.labour-submit-field').forEach(el => el.remove());

    document.querySelectorAll('.labour-check:checked').forEach(function(cb) {

        const card = cb.closest('.labour-card');

        const amount = card.querySelector('.labour-amount').value;

        const idInput = document.createElement('input');

        idInput.type = 'hidden';

        idInput.name = 'labour_ids[]';

        idInput.value = cb.value;

        idInput.className = 'labour-submit-field';

        e.target.appendChild(idInput);

        const amtInput = document.createElement('input');

        amtInput.type = 'hidden';

        amtInput.name = 'labour_amounts[]';

        amtInput.value = amount;

        amtInput.className = 'labour-submit-field';

        e.target.appendChild(amtInput);

    });

    document.querySelectorAll('.labour-amount').forEach(el => el.disabled = true);

    if (!TRIP_CAN_EDIT_ORDER) {

        document.querySelectorAll('.order-locked-field').forEach(function(el) {

            el.readOnly = false;

            el.disabled = false;

        });

    }

});

</script>

JS;

?>

