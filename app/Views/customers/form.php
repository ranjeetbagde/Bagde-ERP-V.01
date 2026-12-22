<?php $isEdit = !empty($customer); ?>
<div class="row justify-content-center">
    <div class="col-lg-10">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-user-plus"></i> <?= $isEdit ? 'Edit Customer' : 'Add Customer' ?></h5>
                <a href="<?= base_url('customers') ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back</a>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url($isEdit ? 'customers/' . $customer['id'] . '/update' : 'customers/store') ?>">
                    <?= CSRF::field() ?>

                    <div class="form-section">
                        <div class="form-section-title">Basic Information</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Customer Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-control" value="<?= e(old('name', $customer['name'] ?? '')) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Mobile</label>
                                <input type="text" name="mobile" class="form-control" value="<?= e(old('mobile', $customer['mobile'] ?? '')) ?>" maxlength="15">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="email" class="form-control" value="<?= e(old('email', $customer['email'] ?? '')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">GST Number</label>
                                <input type="text" name="gst_number" class="form-control" value="<?= e(old('gst_number', $customer['gst_number'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">Address</div>
                        <div class="row g-3">
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address" class="form-control" rows="2"><?= e(old('address', $customer['address'] ?? '')) ?></textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">City</label>
                                <input type="text" name="city" class="form-control" value="<?= e(old('city', $customer['city'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">State</label>
                                <input type="text" name="state" class="form-control" value="<?= e(old('state', $customer['state'] ?? '')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Pincode</label>
                                <input type="text" name="pincode" class="form-control" value="<?= e(old('pincode', $customer['pincode'] ?? '')) ?>">
                            </div>
                        </div>
                    </div>

                    <div class="form-section">
                        <div class="form-section-title">Financial</div>
                        <div class="row g-3">
                            <?php if (!$isEdit): ?>
                            <div class="col-md-4">
                                <label class="form-label">Opening Balance</label>
                                <input type="number" step="0.01" name="opening_balance" class="form-control" value="<?= e(old('opening_balance', '0')) ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Balance Type</label>
                                <select name="balance_type" class="form-select">
                                    <option value="dr" <?= old('balance_type', 'dr') === 'dr' ? 'selected' : '' ?>>Debit (Receivable)</option>
                                    <option value="cr" <?= old('balance_type') === 'cr' ? 'selected' : '' ?>>Credit (Payable)</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="col-md-4">
                                <label class="form-label">Credit Limit</label>
                                <input type="number" step="0.01" name="credit_limit" class="form-control" value="<?= e(old('credit_limit', $customer['credit_limit'] ?? '0')) ?>">
                            </div>
                            <?php if ($isEdit): ?>
                            <div class="col-md-4">
                                <div class="form-check mt-4">
                                    <input type="checkbox" name="is_active" class="form-check-input" id="is_active" <?= !empty($customer['is_active']) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="is_active">Active</label>
                                </div>
                            </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <label class="form-label">Notes</label>
                                <textarea name="notes" class="form-control" rows="2"><?= e(old('notes', $customer['notes'] ?? '')) ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> <?= $isEdit ? 'Update' : 'Save' ?> Customer</button>
                        <a href="<?= base_url('customers') ?>" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
