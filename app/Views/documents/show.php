<?php /** @var array $document */ ?>

<div class="action-bar">

    <a href="<?= url('documents') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back</a>

    <div class="d-flex gap-2">

        <?php if (can('documents.download')): ?>

        <a href="<?= url('documents/' . $document['id'] . '/download') ?>" class="btn btn-primary btn-sm"><i class="fas fa-download"></i> Download</a>

        <?php endif; ?>

        <?php if (can('documents.delete')): ?>

        <form method="POST" action="<?= url('documents/' . $document['id'] . '/delete') ?>" class="d-inline" onsubmit="return confirm('Delete this document?')">

            <?= CSRF::field() ?>

            <button type="submit" class="btn btn-outline-danger btn-sm"><i class="fas fa-trash"></i> Delete</button>

        </form>

        <?php endif; ?>

    </div>

</div>



<div class="card">

    <div class="card-header"><h5><i class="fas fa-file-alt"></i> <?= e($document['original_name'] ?? $document['file_name']) ?></h5></div>

    <div class="card-body">

        <div class="detail-grid">

            <div class="detail-item"><label>Document Type</label><span><?= e(ucfirst($document['document_type'] ?? 'general')) ?></span></div>

            <div class="detail-item"><label>Linked Entity</label><span><?= e(ucfirst($document['entity_type'] ?? '')) ?> #<?= (int) ($document['entity_id'] ?? 0) ?></span></div>

            <div class="detail-item"><label>File Size</label><span><?= e(round(((int) ($document['file_size'] ?? 0)) / 1024, 1)) ?> KB</span></div>

            <div class="detail-item"><label>Uploaded</label><span><?= format_datetime($document['created_at']) ?></span></div>

            <div class="detail-item"><label>Uploaded By</label><span><?= e($document['uploaded_by_name'] ?? '—') ?></span></div>

            <div class="detail-item"><label>Stored As</label><span class="small text-muted"><?= e($document['file_name']) ?></span></div>

        </div>

    </div>

</div>

