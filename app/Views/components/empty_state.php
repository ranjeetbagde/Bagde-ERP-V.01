<?php
/** @var string $title @var string $message @var string $icon @var string $action */
$icon = $icon ?? 'fa-inbox';
?>
<div class="empty-state-pro">
    <div class="empty-state-pro__icon"><i class="fas <?= e($icon) ?>"></i></div>
    <h5><?= e($title) ?></h5>
    <p><?= e($message) ?></p>
    <?php if (!empty($action)): ?><?= $action ?><?php endif; ?>
</div>
