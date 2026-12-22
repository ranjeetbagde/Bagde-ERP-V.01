<div class="action-bar">

    <div></div>

    <div class="d-flex gap-2">

        <?php if (can('documents.upload')): ?>

        <a href="<?= url('documents/upload') ?>" class="btn btn-accent"><i class="fas fa-upload"></i> Upload Document</a>

        <?php endif; ?>

    </div>

</div>



<div class="card">

    <div class="card-header">

        <h5><i class="fas fa-folder-open"></i> Documents</h5>

        <form method="GET" action="<?= url('documents') ?>" class="d-flex gap-2">
            <?= report_route_hidden_input('documents') ?>

            <select name="document_type" class="form-select form-select-sm" onchange="this.form.submit()">

                <option value="">All Types</option>

                <?php foreach ($documentTypes ?? ['licence','aadhaar','invoice','receipt','contract','general','other'] as $cat): ?>

                <option value="<?= $cat ?>" <?= ($documentType ?? '') === $cat ? 'selected' : '' ?>><?= ucfirst($cat) ?></option>

                <?php endforeach; ?>

            </select>

            <?php if (!empty($entityType)): ?>

            <input type="hidden" name="entity_type" value="<?= e($entityType) ?>">

            <input type="hidden" name="entity_id" value="<?= (int) ($entityId ?? 0) ?>">

            <?php endif; ?>

        </form>

    </div>

    <div class="card-body">

        <?php if (empty($documents)): ?>

            <div class="empty-state">

                <i class="fas fa-folder-open"></i>

                <h5>No documents uploaded</h5>

                <?php if (can('documents.upload')): ?>

                <a href="<?= url('documents/upload') ?>" class="btn btn-primary btn-sm mt-2">Upload Document</a>

                <?php endif; ?>

            </div>

        <?php else: ?>

        <div class="row g-3">

            <?php foreach ($documents as $doc): ?>

            <div class="col-md-4 col-lg-3">

                <div class="card h-100">

                    <div class="card-body">

                        <div class="d-flex align-items-start gap-2">

                            <i class="fas fa-file-alt fa-2x text-primary"></i>

                            <div class="flex-grow-1 min-w-0">

                                <h6 class="mb-1">

                                    <a href="<?= url('documents/' . $doc['id']) ?>" class="text-decoration-none text-truncate d-block">

                                        <?= e($doc['original_name'] ?? $doc['file_name']) ?>

                                    </a>

                                </h6>

                                <small class="text-muted"><?= e(ucfirst($doc['document_type'] ?? 'general')) ?> · <?= e(ucfirst($doc['entity_type'] ?? '')) ?> #<?= (int) ($doc['entity_id'] ?? 0) ?></small>

                                <div class="small text-muted"><?= format_date($doc['created_at']) ?></div>

                            </div>

                        </div>

                        <div class="d-flex gap-1 mt-2 flex-wrap">

                            <a href="<?= url('documents/' . $doc['id']) ?>" class="btn btn-sm btn-outline-secondary"><i class="fas fa-eye"></i></a>

                            <?php if (can('documents.download')): ?>

                            <a href="<?= url('documents/' . $doc['id'] . '/download') ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-download"></i></a>

                            <?php endif; ?>

                            <?php if (can('documents.delete')): ?>

                            <form method="POST" action="<?= url('documents/' . $doc['id'] . '/delete') ?>" onsubmit="return confirm('Delete this document?')">

                                <?= CSRF::field() ?>

                                <button type="submit" class="btn btn-sm btn-outline-danger"><i class="fas fa-trash"></i></button>

                            </form>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            </div>

            <?php endforeach; ?>

        </div>

        <?php endif; ?>

    </div>

</div>

