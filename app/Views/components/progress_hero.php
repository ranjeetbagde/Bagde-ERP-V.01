<?php
/** @var string $title @var float|int $pct @var array $stats — [['label','value','class'?],...] @var string|null $badge */
?>
<div class="progress-hero">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <h5 class="mb-0 fw-semibold"><?= e($title) ?></h5>
        <?php if (!empty($badge)): ?><?= $badge ?><?php else: ?>
        <span class="badge badge-running"><?= e((string)$pct) ?>%</span>
        <?php endif; ?>
    </div>
    <div class="progress-hero__bar">
        <div class="progress-hero__fill" style="width: <?= max(0, min(100, (float)$pct)) ?>%"></div>
    </div>
    <div class="progress-hero__stats">
        <?php foreach ($stats as $stat): ?>
        <div>
            <span class="progress-hero__stat-value <?= e($stat['class'] ?? '') ?>"><?= $stat['value'] ?></span>
            <span class="progress-hero__stat-label"><?= e($stat['label']) ?></span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
