<?php
/** @var string $title @var string $canvasId @var string $actions @var int|null $height */
$height = $height ?? 160;
?>
<div class="chart-widget" id="<?= e($canvasId) ?>_container">
    <div class="chart-widget__header">
        <h6 class="chart-widget__title"><?= e($title) ?></h6>
        <?php if (!empty($actions)): ?><div><?= $actions ?></div><?php endif; ?>
    </div>
    <div class="chart-widget__body">
        <canvas id="<?= e($canvasId) ?>" height="<?= (int)$height ?>"></canvas>
        <div class="chart-empty-state d-none" id="<?= e($canvasId) ?>_empty">
            <i class="fas fa-chart-line"></i>
            <p>No data recorded for this period</p>
        </div>
    </div>
</div>

