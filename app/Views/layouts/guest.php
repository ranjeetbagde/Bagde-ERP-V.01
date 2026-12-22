<!DOCTYPE html>

<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="base-url" content="<?= app_url() ?>">

    <meta name="asset-base" content="<?= asset_url('') ?>">

    <meta name="route-entry" content="<?= app_url() ?>/index.php">

    <meta name="use-pretty-urls" content="<?= use_pretty_urls() ? '1' : '0' ?>">

    <title>Login - Bagde ERP</title>
    <link href="<?= asset('images/logo.png') ?>" rel="icon" type="image/png">

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link href="<?= asset('vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">

    <link href="<?= asset('vendor/fontawesome/css/all.min.css') ?>" rel="stylesheet">

    <link href="<?= asset('css/style.css') . '?v=20261221-restore2' ?>" rel="stylesheet">

</head>

<body>

<div class="login-page">

    <div class="login-shell">

        <div class="login-card fade-in">

            <div class="login-logo">

                <img src="<?= brand_logo_url() ?>"<?php if ($logoSrcset = brand_logo_srcset()): ?> srcset="<?= e($logoSrcset) ?>"<?php endif; ?> alt="Bagde Building Material Supplier" class="login-brand-logo">

                <p class="login-tagline">Building Material & Transport Management</p>

            </div>

            <?= $content ?>

        </div>

        <?= partial('partials/branding/login-footer') ?>

    </div>

</div>

<script src="<?= asset('vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>

</body>

</html>
