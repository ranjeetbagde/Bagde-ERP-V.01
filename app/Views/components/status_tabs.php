<?php
/** @var array $tabs — [['url','label','active'?],...] */
?>
<div class="status-tabs">
    <?php foreach ($tabs as $tab): ?>
    <a href="<?= $tab['url'] ?>" class="<?= !empty($tab['active']) ? 'active' : '' ?>"><?= e($tab['label']) ?></a>
    <?php endforeach; ?>
</div>
