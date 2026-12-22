<?php $isEdit = !empty($material); ?>
<div class="row justify-content-center">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h5><?= $isEdit ? 'Edit Material' : 'Add Material' ?></h5>
                <a href="<?= base_url('materials') ?>" class="btn btn-sm btn-outline-secondary">Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url($isEdit ? 'materials/' . $material['id'] . '/update' : 'materials/store') ?>">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" value="<?= e(old('name', $material['name'] ?? '')) ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Code</label>
                        <input type="text" name="code" class="form-control" value="<?= e(old('code', $material['code'] ?? '')) ?>">
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label">Unit</label>
                            <select name="unit" class="form-select">
                                <?php foreach (['trip','ton','brass','cft','bag','kg','nos'] as $u): ?>
                                <option value="<?= $u ?>" <?= old('unit', $material['unit'] ?? 'trip') === $u ? 'selected' : '' ?>><?= ucfirst($u) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Default Rate (₹)</label>
                            <input type="number" step="0.01" name="default_rate" class="form-control" value="<?= e(old('default_rate', $material['default_rate'] ?? '0')) ?>">
                        </div>
                    </div>
                    <?php if (!$isEdit): ?>
                    <div class="mb-3">
                        <label class="form-label">Opening Stock</label>
                        <input type="number" step="0.001" name="opening_stock" class="form-control" value="<?= e(old('opening_stock', '0')) ?>">
                    </div>
                    <?php else: ?>
                    <div class="mb-3 form-check">
                        <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?= !empty($material['is_active']) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is_active">Active</label>
                    </div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-save"></i> Save</button>
                </form>
            </div>
        </div>
    </div>
</div>
