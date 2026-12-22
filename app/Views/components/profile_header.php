<?php
/** @var string $title @var string|null $subtitle @var string $initial @var string $type @var string $tags @var string $actions */
$type = $type ?? 'customer';
$initial = $initial ?? strtoupper(substr($title, 0, 1));
?>
<div class="profile-header">
    <div class="profile-header__avatar <?= e($type) ?>"><?= e($initial) ?></div>
    <div class="profile-header__meta flex-grow-1">
        <h2><?= e($title) ?></h2>
        <?php if (!empty($subtitle)): ?><p class="text-muted mb-0 small"><?= e($subtitle) ?></p><?php endif; ?>
        <?php if (!empty($tags)): ?><div class="profile-header__tags"><?= $tags ?></div><?php endif; ?>
    </div>
    <?php if (!empty($actions)): ?><div class="profile-header__actions"><?= $actions ?></div><?php endif; ?>
</div>
