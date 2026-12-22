<?php
/** @var string $docTitle Document title e.g. TAX INVOICE */
$company = PrintDocumentHelper::company();
$docTitle = $docTitle ?? 'Document';
?>
<div class="erp-doc">
    <header class="erp-doc__header">
        <div class="erp-doc__header-logo">
            <?php if (!empty($company['logo'])): ?>
            <img src="<?= e($company['logo']) ?>" alt="<?= e($company['name']) ?>">
            <?php endif; ?>
        </div>
        <div class="erp-doc__header-company">
            <h1 class="erp-doc__company-name"><?= e($company['name']) ?></h1>
            <?php if ($company['address'] !== ''): ?>
            <p class="erp-doc__company-line"><?= e($company['address']) ?></p>
            <?php endif; ?>
            <?php
            $loc = array_filter([$company['city'], $company['state'], $company['pincode']]);
            if ($loc):
            ?>
            <p class="erp-doc__company-line"><?= e(implode(', ', $loc)) ?></p>
            <?php endif; ?>
            <div class="erp-doc__company-meta">
                <?php if ($company['phone'] !== ''): ?><span>M: <?= e($company['phone']) ?></span><?php endif; ?>
                <?php if ($company['email'] !== ''): ?><span>E: <?= e($company['email']) ?></span><?php endif; ?>
                <?php if ($company['website'] !== ''): ?><span>W: <?= e($company['website']) ?></span><?php endif; ?>
            </div>
            <div class="erp-doc__company-meta">
                <?php if ($company['gstin'] !== ''): ?><span>GSTIN: <?= e($company['gstin']) ?></span><?php endif; ?>
                <?php if ($company['pan'] !== ''): ?><span>PAN: <?= e($company['pan']) ?></span><?php endif; ?>
            </div>
        </div>
    </header>

    <div class="erp-doc__title"><?= e($docTitle) ?></div>
