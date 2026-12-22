<div class="row g-4">
    <div class="col-xl-8 col-lg-8">
        <div class="card">
            <div class="card-header">
                <h5><i class="fas fa-sliders text-primary me-2"></i> Company & System Settings</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= base_url('settings/update') ?>" enctype="multipart/form-data">
                    <?= CSRF::field() ?>
                    <div class="form-section">
                        <div class="form-section-title"><i class="fas fa-building"></i> Company Information</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Company Name</label>
                                <input type="text" name="company_name" class="form-control" value="<?= e($settings['company_name'] ?? '') ?>" placeholder="e.g. Bagde Building Material Supplier">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text" name="company_phone" class="form-control" value="<?= e($settings['company_phone'] ?? '') ?>" placeholder="e.g. +91 9876543210">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Email</label>
                                <input type="email" name="company_email" class="form-control" value="<?= e($settings['company_email'] ?? '') ?>" placeholder="e.g. support@bagdeenterprises.in">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">GST Number</label>
                                <input type="text" name="company_gst" class="form-control" value="<?= e($settings['company_gst'] ?? '') ?>" placeholder="e.g. 23XXXXX0000X1Z5">
                            </div>
                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="company_address" class="form-control" rows="2" placeholder="Full business address"><?= e($settings['company_address'] ?? '') ?></textarea>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Company Logo</label>
                                <div class="d-flex align-items-center gap-3 p-3 border rounded bg-light flex-wrap">
                                    <img src="<?= brand_logo_url() ?>"<?php if ($logoSrcset = brand_logo_srcset()): ?> srcset="<?= e($logoSrcset) ?>"<?php endif; ?> alt="Current logo" style="max-height:48px; max-width:180px; object-fit: contain;">
                                    <div class="flex-grow-1" style="min-width: 200px;">
                                        <input type="file" name="company_logo" class="form-control form-control-sm" accept="image/*">
                                        <small class="text-muted d-block mt-1">Upload PNG, JPG or WebP image to replace the default Bagde logo.</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="form-section">
                        <div class="form-section-title"><i class="fas fa-gear"></i> System Preferences</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Financial Year Start Month</label>
                                <select name="fy_start_month" class="form-select">
                                    <?php for ($m = 1; $m <= 12; $m++): ?>
                                    <option value="<?= $m ?>" <?= (int)($settings['fy_start_month'] ?? 4) === $m ? 'selected' : '' ?>><?= date('F', mktime(0,0,0,$m,1)) ?></option>
                                    <?php endfor; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Default Trip Unit</label>
                                <select name="default_trip_unit" class="form-select">
                                    <?php foreach (['trip','ton','brass'] as $u): ?>
                                    <option value="<?= $u ?>" <?= ($settings['default_trip_unit'] ?? 'trip') === $u ? 'selected' : '' ?>><?= ucfirst($u) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="form-section">
                        <div class="form-section-title"><i class="fas fa-file-invoice-dollar"></i> Accounting & Tax Rates</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Billing Policy</label>
                                <select class="form-select" disabled>
                                    <option value="invoice" selected>Billing by Invoice (Canonical — Order workflow)</option>
                                </select>
                                <input type="hidden" name="billing_policy" value="invoice">
                                <small class="text-muted d-block mt-1">Canonical rule: only <strong>POSTED INVOICE</strong> creates customer receivables.</small>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Inventory Enabled</label>
                                <select name="inventory_enabled" class="form-select">
                                    <option value="0" <?= ($settings['inventory_enabled'] ?? '0') === '0' ? 'selected' : '' ?>>No — Transport only</option>
                                    <option value="1" <?= ($settings['inventory_enabled'] ?? '') === '1' ? 'selected' : '' ?>>Yes — Deduct stock on trips</option>
                                </select>
                                <small class="text-muted d-block mt-1">Controls stock deduction upon dispatching trip records.</small>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">CGST Rate (%)</label>
                                <input type="number" step="0.01" name="cgst_rate" class="form-control" value="<?= e($settings['cgst_rate'] ?? '9') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">SGST Rate (%)</label>
                                <input type="number" step="0.01" name="sgst_rate" class="form-control" value="<?= e($settings['sgst_rate'] ?? '9') ?>">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">IGST Rate (%)</label>
                                <input type="number" step="0.01" name="igst_rate" class="form-control" value="<?= e($settings['igst_rate'] ?? '18') ?>">
                            </div>
                        </div>
                    </div>
                    <div class="form-section">
                        <div class="form-section-title"><i class="fas fa-code-branch"></i> Developer & Print Settings</div>
                        <div class="row g-3">
                            <div class="col-12">
                                <input type="hidden" name="show_erp_footer_on_print" value="0">
                                <div class="form-check form-switch">
                                    <input type="checkbox" class="form-check-input" name="show_erp_footer_on_print" value="1" id="showErpFooterOnPrint"
                                        <?= ($settings['show_erp_footer_on_print'] ?? '1') === '1' ? 'checked' : '' ?>>
                                    <label class="form-check-label fw-semibold" for="showErpFooterOnPrint">Show ERP Footer on Print</label>
                                </div>
                                <small class="text-muted d-block mt-1">When enabled, printed documents display a small Bagde ERP version footnote.</small>
                            </div>
                        </div>
                    </div>
                    <div class="form-actions mt-3 pt-3">
                        <?php if (can('settings.edit')): ?>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-save"></i> Save Settings</button>
                        <?php else: ?>
                        <p class="text-muted mb-0"><i class="fas fa-info-circle"></i> You have read-only access to settings.</p>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-xl-4 col-lg-4">
        <div class="card mb-4">
            <div class="card-header">
                <h5><i class="fas fa-compass text-primary me-2"></i> Quick Links</h5>
            </div>
            <div class="card-body d-grid gap-2">
                <?php if (can('settings.users')): ?>
                <a href="<?= base_url('settings/users') ?>" class="btn btn-outline-primary"><i class="fas fa-users-cog"></i> User Management</a>
                <?php endif; ?>
                <?php if (can('settings.view')): ?>
                <a href="<?= base_url('settings/about') ?>" class="btn btn-outline-primary"><i class="fas fa-info-circle"></i> About Bagde ERP</a>
                <a href="<?= base_url('activity-log') ?>" class="btn btn-outline-secondary"><i class="fas fa-history"></i> Activity Log</a>
                <?php endif; ?>
                <?php if (Auth::role() === 'admin'): ?>
                <a href="<?= base_url('settings/migrations') ?>" class="btn btn-outline-warning"><i class="fas fa-code-branch"></i> Database Migrations</a>
                <a href="<?= base_url('settings/health') ?>" class="btn btn-outline-primary"><i class="fas fa-heartbeat"></i> System Health</a>
                <a href="<?= base_url('backup') ?>" class="btn btn-outline-warning"><i class="fas fa-database"></i> Backup & Restore</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

