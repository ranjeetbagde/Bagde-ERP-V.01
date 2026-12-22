<?php
/** @var string $leftLabel @var string $centerLabel @var string $rightLabel @var string $centerSub */
$leftLabel = $leftLabel ?? 'Customer Signature';
$centerLabel = $centerLabel ?? 'Prepared By';
$rightLabel = $rightLabel ?? 'Authorized Signatory';
$centerSub = $centerSub ?? '';
?>
<div class="erp-doc__signatures">
    <div>
        <div class="erp-doc__sign-line"><?= e($leftLabel) ?></div>
    </div>
    <div>
        <div class="erp-doc__sign-line">
            <?= e($centerLabel) ?>
            <?php if ($centerSub !== ''): ?><div class="erp-doc__sign-sub"><?= e($centerSub) ?></div><?php endif; ?>
        </div>
    </div>
    <div>
        <div class="erp-doc__sign-line"><?= e($rightLabel) ?></div>
    </div>
</div>
