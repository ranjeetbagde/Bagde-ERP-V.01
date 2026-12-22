<?php /** @var string $content @var string $actions */ ?>
<div class="filter-panel">
    <div class="flex-grow-1"><?= $content ?></div>
    <?php if (!empty($actions)): ?><div class="d-flex gap-2 align-items-end"><?= $actions ?></div><?php endif; ?>
</div>
