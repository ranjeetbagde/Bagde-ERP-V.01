<?php $about = Branding::aboutInfo(); ?>
<div class="modal fade" id="erpAboutModal" tabindex="-1" aria-labelledby="erpAboutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0 pb-0">
                <div>
                    <h5 class="modal-title mb-1" id="erpAboutModalLabel"><?= e($about['product']) ?></h5>
                    <p class="text-muted small mb-0"><?= e($about['version_label']) ?> · <?= e($about['release']) ?></p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body pt-3">
                <dl class="row mb-0 erp-about-list">
                    <dt class="col-sm-5">ERP Version</dt>
                    <dd class="col-sm-7"><?= e($about['version']) ?></dd>

                    <dt class="col-sm-5">Build Number</dt>
                    <dd class="col-sm-7"><?= e($about['build']) ?></dd>

                    <dt class="col-sm-5">Release Date</dt>
                    <dd class="col-sm-7"><?= e(format_date($about['release_date'])) ?></dd>

                    <dt class="col-sm-5">Developer</dt>
                    <dd class="col-sm-7"><?= e($about['developer_name']) ?><br><span class="text-muted"><?= e($about['developer_company']) ?></span></dd>

                    <dt class="col-sm-5">Website</dt>
                    <dd class="col-sm-7"><a href="<?= e($about['website']) ?>" target="_blank" rel="noopener"><?= e($about['website']) ?></a></dd>

                    <dt class="col-sm-5">Support</dt>
                    <dd class="col-sm-7"><a href="mailto:<?= e($about['support_email']) ?>"><?= e($about['support_email']) ?></a></dd>

                    <dt class="col-sm-5">License</dt>
                    <dd class="col-sm-7"><?= e($about['license']) ?></dd>

                    <dt class="col-sm-5">Database Version</dt>
                    <dd class="col-sm-7"><small><?= e($about['database_version']) ?></small></dd>

                    <dt class="col-sm-5">Migration Version</dt>
                    <dd class="col-sm-7"><?= e($about['migration_version']) ?></dd>
                </dl>
            </div>
            <div class="modal-footer border-0 pt-0">
                <small class="text-muted"><?= e($about['copyright']) ?></small>
            </div>
        </div>
    </div>
</div>
