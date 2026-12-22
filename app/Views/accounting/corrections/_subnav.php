<?php
/** Corrections sub-navigation */
$sub = $accountPage ?? 'corrections-index';
?>
<div class="d-flex flex-wrap gap-1 mb-3">
    <a href="<?= base_url('accounting/corrections') ?>" class="btn btn-sm <?= str_starts_with($sub, 'corrections-index') || str_starts_with($sub, 'corrections-show') || str_starts_with($sub, 'corrections-edit') ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <i class="fas fa-list"></i> Browse Entries
    </a>
    <a href="<?= base_url('accounting/corrections/report') ?>" class="btn btn-sm <?= str_starts_with($sub, 'corrections-report') ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <i class="fas fa-clipboard-list"></i> Correction Report
    </a>
    <?php if (can('accounting.corrections.edit')): ?>
    <a href="<?= base_url('accounting/corrections/lock') ?>" class="btn btn-sm <?= str_starts_with($sub, 'corrections-lock') ? 'btn-primary' : 'btn-outline-secondary' ?>">
        <i class="fas fa-lock"></i> Financial Lock
    </a>
    <?php endif; ?>
</div>
