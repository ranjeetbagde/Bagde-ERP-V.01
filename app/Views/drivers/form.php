<?php $isEdit = !empty($driver); ?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5><?= $isEdit ? 'Edit Driver' : 'Add Driver' ?></h5>
                <a href="<?= base_url('drivers') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url($isEdit ? 'drivers/' . $driver['id'] . '/update' : 'drivers/store') ?>" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Name <span class="text-danger">*</span></label>
                            <input type="text" name="name" class="form-control" value="<?= e(old('name', $driver['name'] ?? '')) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Mobile <span class="text-danger">*</span></label>
                            <input type="text" name="mobile" class="form-control" value="<?= e(old('mobile', $driver['mobile'] ?? '')) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Address</label>
                            <textarea name="address" class="form-control" rows="2"><?= e(old('address', $driver['address'] ?? '')) ?></textarea>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Licence Number</label>
                            <input type="text" name="licence_number" class="form-control" value="<?= e(old('licence_number', $driver['licence_number'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Licence Expiry</label>
                            <input type="date" name="licence_expiry" class="form-control" value="<?= e(old('licence_expiry', $driver['licence_expiry'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Licence File</label>
                            <input type="file" name="licence_file" class="form-control" accept="image/*,.pdf">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Bank Name</label>
                            <input type="text" name="bank_name" class="form-control" value="<?= e(old('bank_name', $driver['bank_name'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Account Number</label>
                            <input type="text" name="account_number" class="form-control" value="<?= e(old('account_number', $driver['account_number'] ?? '')) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">IFSC</label>
                            <input type="text" name="ifsc_code" class="form-control" value="<?= e(old('ifsc_code', $driver['ifsc_code'] ?? '')) ?>">
                        </div>
                        <?php if ($isEdit): ?>
                        <div class="col-12">
                            <div class="form-check">
                                <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?= !empty($driver['is_active']) ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_active">Active</label>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save</button>
                        <a href="<?= base_url('drivers') ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
