<?php $about = Branding::aboutInfo(); ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-info-circle"></i> About Bagde ERP</h5>
                <a href="<?= base_url('settings') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Settings</a>
            </div>
            <div class="card-body">
                <div class="text-center mb-4 pb-4 border-bottom">
                    <img src="<?= brand_logo_url() ?>"<?php if ($logoSrcset = brand_logo_srcset()): ?> srcset="<?= e($logoSrcset) ?>"<?php endif; ?> alt="<?= e($about['product']) ?>" style="max-height:72px" class="mb-3">
                    <h3 class="mb-1"><?= e($about['product']) ?></h3>
                    <p class="text-muted mb-0">Version <?= e($about['version']) ?> · <?= e($about['release']) ?></p>
                </div>

                <dl class="row erp-about-list">
                    <dt class="col-sm-4">Version</dt>
                    <dd class="col-sm-8"><?= e($about['version']) ?></dd>

                    <dt class="col-sm-4">Release</dt>
                    <dd class="col-sm-8"><?= e($about['release']) ?></dd>

                    <dt class="col-sm-4">Build Number</dt>
                    <dd class="col-sm-8"><?= e($about['build']) ?></dd>

                    <dt class="col-sm-4">Release Date</dt>
                    <dd class="col-sm-8"><?= format_date($about['release_date']) ?></dd>

                    <dt class="col-sm-4">Developed By</dt>
                    <dd class="col-sm-8"><?= e($about['developer_company']) ?></dd>

                    <dt class="col-sm-4">Lead Developer</dt>
                    <dd class="col-sm-8"><?= e($about['developer_name']) ?></dd>

                    <dt class="col-sm-4">Website</dt>
                    <dd class="col-sm-8"><a href="<?= e($about['website']) ?>" target="_blank" rel="noopener"><?= e($about['website']) ?></a></dd>

                    <dt class="col-sm-4">Support Email</dt>
                    <dd class="col-sm-8"><a href="mailto:<?= e($about['support_email']) ?>"><?= e($about['support_email']) ?></a></dd>

                    <dt class="col-sm-4">License</dt>
                    <dd class="col-sm-8"><?= e($about['license']) ?></dd>

                    <dt class="col-sm-4">Database Version</dt>
                    <dd class="col-sm-8"><small class="text-muted"><?= e($about['database_version']) ?></small></dd>

                    <dt class="col-sm-4">Migration Version</dt>
                    <dd class="col-sm-8"><?= e($about['migration_version']) ?></dd>
                </dl>

                <hr>
                <p class="text-muted small mb-0 text-center"><?= e($about['copyright']) ?></p>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h5 class="mb-0">Quick Links</h5></div>
            <div class="card-body d-grid gap-2">
                <a href="<?= base_url('settings') ?>" class="btn btn-outline-primary"><i class="fas fa-cog"></i> Settings</a>
                <?php if (can('settings.view')): ?>
                <a href="<?= base_url('activity-log') ?>" class="btn btn-outline-secondary"><i class="fas fa-history"></i> Activity Log</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
