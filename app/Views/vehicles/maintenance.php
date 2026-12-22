<div class="row">
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-wrench"></i> Maintenance — <?= e($vehicle['vehicle_number']) ?></h5>
                <a href="<?= base_url('vehicles/' . $vehicle['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url('vehicles/' . $vehicle['id'] . '/maintenance/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="date" name="maintenance_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Type <span class="text-danger">*</span></label>
                            <select name="maintenance_type" class="form-select" required>
                                <option value="">Select Type</option>
                                <?php foreach (['Service','Repair','Breakdown','Tyre','Engine','Electrical','Body Work','Other'] as $t): ?>
                                <option value="<?= $t ?>"><?= $t ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Vendor / Workshop</label>
                            <input type="text" name="vendor" class="form-control" placeholder="Workshop name">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Cost (₹)</label>
                            <input type="number" step="0.01" name="cost" class="form-control" value="0">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Next Service Due (Date)</label>
                            <input type="date" name="next_service_due" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Reminder By</label>
                            <select name="reminder_by" class="form-select">
                                <option value="date">Date</option>
                                <option value="odometer">Odometer (Future)</option>
                                <option value="engine_hours">Engine Hours (Future)</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Next Service Odometer (Future)</label>
                            <input type="number" name="next_service_odometer" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Next Service Engine Hours (Future)</label>
                            <input type="number" name="next_service_engine_hours" class="form-control" placeholder="Optional">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Odometer Reading</label>
                            <input type="number" name="odometer" class="form-control" value="<?= e($vehicle['current_odometer'] ?? '') ?>" placeholder="Current reading">
                        </div>
                        <div class="col-12">
                            <label class="form-label">Description</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="Work done, parts replaced..."></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Maintenance</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
