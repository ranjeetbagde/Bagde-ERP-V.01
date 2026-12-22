<?php
/** @var string $title @var string|null $subtitle @var string|null $breadcrumb @var string $actions */
?>
<div class="page-header">
    <div>
        <?php if (!empty($breadcrumb)): ?>
        <div class="page-header__breadcrumb"><?= $breadcrumb ?></div>
        <?php endif; ?>
        <h1 class="page-header__title"><?= e($title) ?></h1>
        <?php if (!empty($subtitle)): ?>
        <p class="page-header__subtitle"><?= e($subtitle) ?></p>
        <?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?>
    <div class="page-header__actions"><?= $actions ?></div>
    <?php endif; ?>
</div>
