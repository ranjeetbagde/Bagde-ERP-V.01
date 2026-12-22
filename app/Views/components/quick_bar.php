<?php
/** @var array $actions — [['url','label','icon','primary'?],...] */
?>
<div class="quick-bar">
    <?php foreach ($actions as $a): ?>
    <a href="<?= base_url($a['url']) ?>" class="quick-bar__btn<?= !empty($a['primary']) ? ' primary' : '' ?>">
        <i class="fas <?= e($a['icon'] ?? 'fa-plus') ?>"></i>
        <?= e($a['label']) ?>
    </a>
    <?php endforeach; ?>
</div>
