<?php
/** @var string $label @var string $value @var string $icon @var string $accent @var string|null $delta @var string|null $deltaDir @var bool|null $highlight */
$icon = $icon ?? 'fa-chart-line';
$accent = $accent ?? 'primary';
$isHighlight = !empty($highlight);
?>
<div class="kpi-card accent-<?= e($accent) ?><?= $isHighlight ? ' kpi-card--highlight' : '' ?>">
    <div class="kpi-card__top">
        <span class="kpi-card__label" title="<?= e($label) ?>"><?= e($label) ?></span>
        <div class="kpi-card__icon"><i class="fas <?= e($icon) ?>"></i></div>
    </div>
    <div class="kpi-card__bottom">
        <div class="kpi-card__value"><?= $value ?></div>
        <?php if (!empty($delta)): ?>
        <div class="kpi-card__delta <?= ($deltaDir ?? '') === 'down' ? 'down' : 'up' ?>"><?= e($delta) ?></div>
        <?php endif; ?>
    </div>
</div>

