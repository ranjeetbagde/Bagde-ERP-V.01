<!DOCTYPE html>

<html lang="en" data-theme="light">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="<?= CSRF::generate() ?>">

    <meta name="base-url" content="<?= app_url() ?>">

    <meta name="asset-base" content="<?= asset_url('') ?>">

    <meta name="route-entry" content="<?= app_url() ?>/index.php">

    <meta name="use-pretty-urls" content="<?= use_pretty_urls() ? '1' : '0' ?>">

    <link href="<?= asset('images/logo.png') ?>" rel="icon" type="image/png">

    <title><?= e($pageTitle ?? 'Dashboard') ?> - Bagde ERP</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">

    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link href="<?= asset('vendor/bootstrap/css/bootstrap.min.css') ?>" rel="stylesheet">

    <link href="<?= asset('vendor/fontawesome/css/all.min.css') ?>" rel="stylesheet">

    <link href="<?= asset('css/style.css') . '?v=20261221-restore2' ?>" rel="stylesheet">

</head>

<body>

<div class="app-wrapper">

    <aside class="sidebar" id="appSidebar">

        <div class="sidebar-brand sidebar-logo">

            <img src="<?= asset('images/logo-sidebar.png') ?>" alt="Bagde Building Material Supplier" class="brand-logo">

        </div>

        <nav class="sidebar-nav">

            <?php if (can('dashboard.view')): ?>
            <div class="nav-section-title">Dashboard</div>
            <div class="nav-item"><a href="<?= base_url('dashboard') ?>" class="<?= is_active_route('dashboard') ? 'active' : '' ?>"><i class="fas fa-gauge-high"></i><span class="nav-label">Command Center</span></a></div>
            <?php endif; ?>

            <?php if (can('customers.view') || can('orders.view') || can('trips.view') || can('challans.view')): ?>
            <div class="nav-section-title">Operations</div>
            <?php if (can('customers.view')): ?>
            <div class="nav-item"><a href="<?= base_url('customers') ?>" class="<?= is_active_route('customers') ? 'active' : '' ?>"><i class="fas fa-users"></i><span class="nav-label">Customers</span></a></div>
            <?php endif; ?>
            <?php if (can('orders.view')): ?>
            <div class="nav-item"><a href="<?= base_url('orders') ?>" class="<?= is_active_route('orders') ? 'active' : '' ?>"><i class="fas fa-file-invoice"></i><span class="nav-label">Orders</span></a></div>
            <?php endif; ?>
            <?php if (can('trips.view')): ?>
            <div class="nav-item"><a href="<?= base_url('trips') ?>" class="<?= is_active_route('trips') ? 'active' : '' ?>"><i class="fas fa-truck"></i><span class="nav-label">Trips</span></a></div>
            <?php endif; ?>
            <?php if (can('challans.view')): ?>
            <div class="nav-item"><a href="<?= base_url('challans') ?>" class="<?= is_active_route('challans') ? 'active' : '' ?>"><i class="fas fa-file-alt"></i><span class="nav-label">Challans</span></a></div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (can('vehicles.view') || can('drivers.view') || can('diesel.view')): ?>
            <div class="nav-section-title">Fleet</div>
            <?php if (can('vehicles.view')): ?>
            <div class="nav-item"><a href="<?= base_url('vehicles') ?>" class="<?= is_active_route('vehicles') ? 'active' : '' ?>"><i class="fas fa-truck-moving"></i><span class="nav-label">Vehicles</span></a></div>
            <?php endif; ?>
            <?php if (can('drivers.view')): ?>
            <div class="nav-item"><a href="<?= base_url('drivers') ?>" class="<?= is_active_route('drivers') ? 'active' : '' ?>"><i class="fas fa-id-card"></i><span class="nav-label">Drivers</span></a></div>
            <?php endif; ?>
            <?php if (can('diesel.view')): ?>
            <div class="nav-item"><a href="<?= base_url('diesel') ?>" class="<?= is_active_route('diesel') ? 'active' : '' ?>"><i class="fas fa-gas-pump"></i><span class="nav-label">Diesel</span></a></div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (can('stock.view') || can('labours.view')): ?>
            <div class="nav-section-title">Inventory</div>
            <?php if (can('stock.view')): ?>
            <div class="nav-item"><a href="<?= base_url('materials') ?>" class="<?= is_active_route('materials') ? 'active' : '' ?>"><i class="fas fa-cubes"></i><span class="nav-label">Materials</span></a></div>
            <?php endif; ?>
            <?php if (can('stock.create')): ?>
            <div class="nav-item"><a href="<?= base_url('stock') ?>" class="<?= is_active_route('stock') ? 'active' : '' ?>"><i class="fas fa-warehouse"></i><span class="nav-label">Stock</span></a></div>
            <?php endif; ?>
            <?php if (can('labours.view')): ?>
            <div class="nav-item"><a href="<?= base_url('labours') ?>" class="<?= is_active_route('labours') ? 'active' : '' ?>"><i class="fas fa-hard-hat"></i><span class="nav-label">Labours</span></a></div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (can('payments.view') || can('invoices.view') || can('expenses.view') || can('accounting.view')): ?>
            <div class="nav-section-title">Finance</div>
            <?php if (can('payments.view')): ?>
            <div class="nav-item"><a href="<?= base_url('payments') ?>" class="<?= is_active_route('payments') ? 'active' : '' ?>"><i class="fas fa-money-bill-wave"></i><span class="nav-label">Payments</span></a></div>
            <?php endif; ?>
            <?php if (can('invoices.view')): ?>
            <div class="nav-item"><a href="<?= base_url('invoices') ?>" class="<?= is_active_route('invoices') ? 'active' : '' ?>"><i class="fas fa-file-invoice-dollar"></i><span class="nav-label">Invoices</span></a></div>
            <?php endif; ?>
            <?php if (can('expenses.view')): ?>
            <div class="nav-item"><a href="<?= base_url('expenses') ?>" class="<?= is_active_route('expenses') ? 'active' : '' ?>"><i class="fas fa-receipt"></i><span class="nav-label">Expenses</span></a></div>
            <?php endif; ?>
            <?php if (can('accounting.view')): ?>
            <div class="nav-item"><a href="<?= base_url('accounting') ?>" class="<?= is_active_route('accounting') ? 'active' : '' ?>"><i class="fas fa-book"></i><span class="nav-label">Accounting</span></a></div>
            <?php endif; ?>
            <?php endif; ?>

            <?php if (can('reports.view')): ?>
            <div class="nav-section-title">Reports</div>
            <div class="nav-item"><a href="<?= base_url('reports') ?>" class="<?= is_active_route('reports') ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i><span class="nav-label">Reports</span></a></div>
            <?php endif; ?>

            <?php if (can('documents.view') || can('settings.view') || Auth::role() === 'admin'): ?>
            <div class="nav-section-title">Settings</div>
            <?php if (can('documents.view')): ?>
            <div class="nav-item"><a href="<?= url('documents') ?>" class="<?= is_active_route('documents') ? 'active' : '' ?>"><i class="fas fa-folder-open"></i><span class="nav-label">Documents</span></a></div>
            <?php endif; ?>
            <?php if (can('settings.view')): ?>
            <div class="nav-item"><a href="<?= base_url('settings') ?>" class="<?= is_active_route('settings') ? 'active' : '' ?>"><i class="fas fa-cog"></i><span class="nav-label">Settings</span></a></div>
            <?php endif; ?>
            <?php if (Auth::role() === 'admin'): ?>
            <div class="nav-item"><a href="<?= base_url('settings/migrations') ?>" class="<?= is_active_route('settings/migrations') ? 'active' : '' ?>"><i class="fas fa-code-branch"></i><span class="nav-label">DB Migrations</span></a></div>
            <div class="nav-item"><a href="<?= base_url('settings/health') ?>" class="<?= is_active_route('settings/health') ? 'active' : '' ?>"><i class="fas fa-heartbeat"></i><span class="nav-label">System Health</span></a></div>
            <div class="nav-item"><a href="<?= base_url('backup') ?>" class="<?= is_active_route('backup') ? 'active' : '' ?>"><i class="fas fa-database"></i><span class="nav-label">Backup</span></a></div>
            <?php endif; ?>
            <?php endif; ?>

        </nav>

    </aside>



    <div class="sidebar-overlay" id="sidebarOverlay"></div>



    <div class="main-content">

        <header class="top-navbar">

            <div class="navbar-left">

                <button type="button" class="sidebar-toggle" aria-label="Toggle sidebar"><i class="fas fa-bars"></i></button>

                <h1 class="page-title"><?= e($pageTitle ?? 'Dashboard') ?></h1>

                <div class="navbar-date d-none d-lg-flex"><i class="fas fa-calendar-day"></i><?= format_date(date('Y-m-d'), 'D, d M Y') ?></div>

            </div>

            <div class="navbar-right">

                <?php if (can('search.view')): ?>
                <div class="search-box d-none d-md-block">
                    <i class="fas fa-search"></i>
                    <input type="text" placeholder="Search trips, orders, customers…" onkeydown="handleGlobalSearch(event)" aria-label="Global search">
                </div>
                <?php endif; ?>

                <div class="nav-notif-wrap position-relative">

                    <button type="button" class="nav-icon-btn" id="notifToggle" title="Notifications" aria-expanded="false">

                        <i class="fas fa-bell"></i>

                        <?php

                        $navStats = $stats ?? [];

                        $navFleet = $fleet ?? [];

                        $navDocRed = (int)(($navFleet['document_counters'] ?? [])['red'] ?? 0);

                        $navDelayed = (int)($navStats['delayed_trips'] ?? 0);

                        $alertCount = $navDocRed + $navDelayed;

                        ?>

                        <?php if ($alertCount > 0): ?><span class="badge-dot"></span><?php endif; ?>

                    </button>

                    <div class="notif-dropdown" id="notifDropdown">

                        <div class="notif-dropdown__header">Notifications</div>

                        <?php if ($navDelayed > 0): ?>

                        <div class="notif-dropdown__item"><i class="fas fa-exclamation-triangle text-danger me-2"></i><?= $navDelayed ?> delayed trips need challan</div>

                        <?php endif; ?>

                        <?php if ($navDocRed > 0): ?>

                        <div class="notif-dropdown__item"><i class="fas fa-file-contract text-warning me-2"></i><?= $navDocRed ?> fleet documents expired</div>

                        <?php endif; ?>

                        <?php if ($alertCount === 0): ?>

                        <div class="notif-dropdown__item text-muted">All clear — no urgent alerts</div>

                        <?php endif; ?>

                    </div>

                </div>

                <div class="position-relative" id="quickCreateWrap">

                    <button type="button" class="btn-quick-create" id="quickCreateBtn"><i class="fas fa-plus"></i><span>Create</span></button>

                    <div class="quick-create-menu" id="quickCreateMenu">
                        <?php if (can('orders.create')): ?><a href="<?= base_url('orders/create') ?>"><i class="fas fa-file-invoice"></i> New Order</a><?php endif; ?>
                        <?php if (can('trips.create')): ?><a href="<?= base_url('trips/create') ?>"><i class="fas fa-truck"></i> Dispatch Trip</a><?php endif; ?>
                        <?php if (can('challans.create')): ?><a href="<?= base_url('challans/create') ?>"><i class="fas fa-file-alt"></i> Generate Challan</a><?php endif; ?>
                        <?php if (can('invoices.create')): ?><a href="<?= base_url('invoices/create') ?>"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</a><?php endif; ?>
                        <?php if (can('payments.create')): ?><a href="<?= base_url('payments/create') ?>"><i class="fas fa-money-bill-wave"></i> Receive Payment</a><?php endif; ?>
                        <?php if (can('customers.create')): ?><a href="<?= base_url('customers/create') ?>"><i class="fas fa-user-plus"></i> New Customer</a><?php endif; ?>
                    </div>

                </div>

                <div class="user-menu">

                    <div class="user-avatar" aria-hidden="true"><?= strtoupper(substr(Session::get('user_name', 'U'), 0, 1)) ?></div>

                    <div class="user-info d-none d-md-block">

                        <div class="name"><?= e(Session::get('user_name')) ?></div>

                        <div class="role"><?= e(Session::get('user_role')) ?></div>

                    </div>

                </div>

                <a href="<?= base_url('logout') ?>" class="nav-icon-btn d-none d-lg-flex" title="Logout"><i class="fas fa-sign-out-alt"></i></a>

            </div>

        </header>



        <div class="page-content fade-in">

            <?php
            $migrationAlert = MigrationService::adminAlert();
            if (!empty($migrationAlert['show'])):
            ?>
            <div class="alert alert-warning alert-dismissible migration-upgrade-banner mb-3" role="alert">
                <div class="d-flex flex-wrap align-items-start justify-content-between gap-2">
                    <div>
                        <strong><i class="fas fa-database"></i> Database Upgrade Required</strong>
                        <?php if (!empty($migrationAlert['pending'])): ?>
                        <p class="mb-1 mt-1 small"><?= count($migrationAlert['pending']) ?> pending migration(s):</p>
                        <ul class="mb-0 small ps-3">
                            <?php foreach (array_slice($migrationAlert['pending'], 0, 5) as $pm): ?>
                            <li><code><?= e($pm['migration_name']) ?></code></li>
                            <?php endforeach; ?>
                            <?php if (count($migrationAlert['pending']) > 5): ?>
                            <li>… and <?= count($migrationAlert['pending']) - 5 ?> more</li>
                            <?php endif; ?>
                        </ul>
                        <?php endif; ?>
                        <?php if (!empty($migrationAlert['schema_gaps'])): ?>
                        <p class="mb-0 mt-1 small text-danger">Missing columns: <?= e(implode(', ', array_map(fn($g) => $g['table'] . '.' . $g['column'], $migrationAlert['schema_gaps']))) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex gap-2 flex-shrink-0">
                        <a href="<?= e($migrationAlert['url']) ?>" class="btn btn-sm btn-warning">Upgrade Database</a>
                        <a href="<?= e($migrationAlert['health_url']) ?>" class="btn btn-sm btn-outline-secondary">System Health</a>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
            <?php endif; ?>

            <?php foreach (Session::getAllFlash() as $type => $message): ?>

                <div class="alert alert-<?= $type === 'error' ? 'danger' : $type ?> alert-dismissible d-none" role="alert">

                    <?= e($message) ?>

                </div>

            <?php endforeach; ?>

            <?= $content ?>

        </div>

        <?= partial('partials/branding/app-footer') ?>

    </div>

</div>



<div class="quick-actions">

    <div class="quick-actions-inner">

        <?php if (can('trips.create')): ?><a href="<?= base_url('trips/create') ?>" class="quick-action-btn"><i class="fas fa-truck"></i>Trip</a><?php endif; ?>
        <?php if (can('orders.create')): ?><a href="<?= base_url('orders/create') ?>" class="quick-action-btn"><i class="fas fa-plus-circle"></i>Order</a><?php endif; ?>
        <?php if (can('payments.create')): ?><a href="<?= base_url('payments/create') ?>" class="quick-action-btn"><i class="fas fa-rupee-sign"></i>Pay</a><?php endif; ?>
        <?php if (can('labours.payment')): ?><a href="<?= base_url('labours/payment') ?>" class="quick-action-btn"><i class="fas fa-hard-hat"></i>Labour Pay</a><?php endif; ?>
        <?php if (can('labours.advance')): ?><a href="<?= base_url('labours/advance') ?>" class="quick-action-btn"><i class="fas fa-hand-holding-usd"></i>Labour Adv</a><?php endif; ?>
        <?php if (can('challans.create')): ?><a href="<?= base_url('challans/create') ?>" class="quick-action-btn"><i class="fas fa-file-alt"></i>Challan</a><?php endif; ?>
        <a href="<?= base_url('dashboard') ?>" class="quick-action-btn"><i class="fas fa-gauge-high"></i>Home</a>

    </div>

</div>



<div class="toast-container" id="toastContainer" aria-live="polite"></div>

<?= partial('partials/branding/about-modal') ?>

<script src="<?= asset('vendor/bootstrap/js/bootstrap.bundle.min.js') ?>"></script>

<script src="<?= asset('vendor/chartjs/chart.umd.min.js') ?>"></script>

<script src="<?= asset('js/app.js') ?>"></script>

<?php if (!empty($pageScripts)): ?>

    <?= $pageScripts ?>

<?php endif; ?>

</body>

</html>


