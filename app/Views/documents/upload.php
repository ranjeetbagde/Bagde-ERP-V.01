<div class="action-bar">

    <a href="<?= url('documents') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Documents</a>

</div>



<div class="card">

    <div class="card-header"><h5><i class="fas fa-upload"></i> Upload Document</h5></div>

    <div class="card-body">

        <form method="POST" action="<?= url('documents/upload') ?>" enctype="multipart/form-data">

            <?= CSRF::field() ?>

            <div class="row g-3">

                <div class="col-md-6">

                    <label class="form-label">Linked To</label>

                    <select name="entity_type" class="form-select" required>

                        <option value="">Select entity type</option>

                        <?php foreach ($entityTypes ?? [] as $type): ?>

                        <option value="<?= $type ?>" <?= ($entityType ?? '') === $type ? 'selected' : '' ?>><?= ucfirst($type) ?></option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-6">

                    <label class="form-label">Entity ID</label>

                    <input type="number" name="entity_id" class="form-control" min="1" value="<?= (int) ($entityId ?? 0) ?: '' ?>" required placeholder="e.g. customer ID">

                </div>

                <div class="col-md-6">

                    <label class="form-label">Document Type</label>

                    <select name="document_type" class="form-select">

                        <?php foreach ($documentTypes ?? [] as $cat): ?>

                        <option value="<?= $cat ?>"><?= ucfirst($cat) ?></option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-6">

                    <label class="form-label">File</label>

                    <input type="file" name="document" class="form-control" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,image/*,application/pdf">

                    <small class="text-muted">PDF, JPG, PNG, DOC, DOCX — max <?= round(MAX_UPLOAD_SIZE / 1048576, 1) ?> MB</small>

                </div>

            </div>

            <div class="mt-4 d-flex gap-2">

                <button type="submit" class="btn btn-primary"><i class="fas fa-upload"></i> Upload</button>

                <a href="<?= url('documents') ?>" class="btn btn-outline-secondary">Cancel</a>

            </div>

        </form>

    </div>

</div>

