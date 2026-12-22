<?php
/** @var string $title @var string $icon @var string $tableId @var string $head @var string $body @var string $toolbar @var string $footer @var bool $searchable */
$icon = $icon ?? 'fa-table';
$tableId = $tableId ?? 'dataTable';
$searchable = $searchable ?? true;
?>
<div class="data-table-wrap">
    <div class="data-table-toolbar">
        <h6 class="mb-0 fw-semibold"><i class="fas <?= e($icon) ?> text-brand me-2"></i><?= e($title) ?></h6>
        <div class="d-flex gap-2 flex-wrap align-items-center">
            <?php if ($searchable): ?>
            <div class="data-table-toolbar__search">
                <i class="fas fa-search"></i>
                <input type="text" placeholder="Search…" data-table-search="<?= e($tableId) ?>" aria-label="Search table">
            </div>
            <?php endif; ?>
            <?= $toolbar ?? '' ?>
        </div>
    </div>
    <div class="table-responsive">
        <table class="data-table" id="<?= e($tableId) ?>">
            <?= $head ?>
            <?= $body ?>
        </table>
    </div>
    <?php if (!empty($footer)): ?>
    <div class="data-table-footer"><?= $footer ?></div>
    <?php endif; ?>
</div>
