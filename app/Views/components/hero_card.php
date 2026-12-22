<?php
/** @var array $items — label => value (HTML allowed in value) @var bool $light @var string|null $status */
$light = !empty($light);
?>
<div class="hero-card<?= $light ? ' light' : '' ?>">
    <?php if (!empty($status)): ?>
    <div class="mb-3"><?= $status ?></div>
    <?php endif; ?>
    <div class="hero-card__grid">
        <?php foreach ($items as $label => $value): ?>
        <div class="hero-card__item">
            <label><?= e($label) ?></label>
            <span><?= $value ?></span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
