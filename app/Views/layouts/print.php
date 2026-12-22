<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="author" content="<?= e(Branding::pdfAuthor()) ?>">

    <meta name="creator" content="<?= e(Branding::pdfCreator()) ?>">

    <meta name="producer" content="<?= e(Branding::pdfProducer()) ?>">

    <title><?= e($pageTitle ?? 'Print') ?> — Bagde ERP</title>

    <link href="<?= asset('css/print-document.css') ?>" rel="stylesheet">

</head>

<body<?= !empty($autoPrint) ? ' onload="window.print()"' : '' ?>>

    <?php if (empty($hideToolbar)): ?>

    <div class="erp-doc-toolbar no-print">

        <?= $printToolbarActions ?? '<button type="button" class="btn" onclick="window.print()">Print Document</button>' ?>

    </div>

    <?php endif; ?>

    <?= $content ?>

    <?= partial('partials/branding/print-footer') ?>

</body>

</html>

