<?php $isEdit = !empty($vehicle); ?>
<div class="row">
    <div class="col-lg-9">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-truck"></i> <?= $isEdit ? 'Edit Vehicle' : 'Add Vehicle' ?></h5>
                <a href="<?= base_url('vehicles') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url($isEdit ? 'vehicles/' . $vehicle['id'] . '/update' : 'vehicles/store') ?>">
                    <?= CSRF::field() ?>

                    <div class="form-section">
                        <div class="form-section-title">Vehicle Identity</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Vehicle Number <span class="text-danger">*</span></label>
                                <input type="text" name="vehicle_number" class="form-control text-uppercase" value="<?= e(old('vehicle_number', $vehicle['vehicle_number'] ?? '')) ?>" required placeholder="MP09XX1234">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Vehicle Type</label>
                                <select name="vehicle_type" class="form-select">
                                    <?php foreach (['tractor','dumper','truck','pickup','tipper','other'] as $t): ?>
                                    <option value="<?= $t ?>" <?= old('vehicle_type', $vehicle['vehicle_type'] ?? 'tractor') === $t ? 'selected' : '' ?>><?= ucfirst($t) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Brand / Model</label>
                                <input type="text" name="brand_model" class="form-control" value="<?= e(old('brand_model', $vehicle['brand_model'] ?? '')) ?>" placeholder="Mahindra 575 DI">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Registration Number</label>
                                <input type="text" name="registration_number" class="form-control" value="<?= e(old('registration_number', $vehicle['registration_number'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Owner (Future)</label>
                                <input type="text" name="owner_name" class="form-control" value="<?= e(old('owner_name', $vehicle['owner_name'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Current Driver</label>
                                <select name="current_driver_id" class="form-select">
                                    <option value="">No Driver Assigned</option>
                                    <?php foreach ($drivers as $d): ?>
                                    <option value="<?= $d['id'] ?>" <?= (int) old('current_driver_id', $vehicle['current_driver_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>>
                                        <?= e($d['name']) ?> <?= $d['mobile'] ? '(' . e($d['mobile']) . ')' : '' ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">Document Expiry Dates</div>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">RC Expiry</label>
                                <input type="date" name="rc_expiry" class="form-control" value="<?= e(old('rc_expiry', $vehicle['rc_expiry'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Insurance Expiry</label>
                                <input type="date" name="insurance_expiry" class="form-control" value="<?= e(old('insurance_expiry', $vehicle['insurance_expiry'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">PUC Expiry</label>
                                <input type="date" name="puc_expiry" class="form-control" value="<?= e(old('puc_expiry', $vehicle['puc_expiry'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Fitness Expiry</label>
                                <input type="date" name="fitness_expiry" class="form-control" value="<?= e(old('fitness_expiry', $vehicle['fitness_expiry'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Permit Expiry</label>
                                <input type="date" name="permit_expiry" class="form-control" value="<?= e(old('permit_expiry', $vehicle['permit_expiry'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Lifecycle Status</label>
                                <select name="lifecycle_status" class="form-select">
                                    <?php foreach (['active'=>'Active','maintenance'=>'Under Maintenance','breakdown'=>'Breakdown','inactive'=>'Inactive','sold'=>'Sold (Future)'] as $val => $lbl): ?>
                                    <option value="<?= $val ?>" <?= old('lifecycle_status', $vehicle['lifecycle_status'] ?? $vehicle['operational_status'] ?? 'active') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <small class="text-muted">On Trip / Available are computed automatically from trips.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Sold Date</label>
                                <input type="date" name="sold_date" class="form-control" value="<?= e(old('sold_date', $vehicle['sold_date'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2"><?= e(old('notes', $vehicle['notes'] ?? '')) ?></textarea>
                            </div>
                            <?php if ($isEdit): ?>
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?= !empty($vehicle['is_active']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="is_active">Active in Fleet</label>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Vehicle</button>
                </form>
            </div>
        </div>
    </div>
</div>
