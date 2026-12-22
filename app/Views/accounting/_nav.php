<?php

/** @var string $accountPage */

$tabs = [

    'overview'        => ['route' => 'accounting', 'label' => 'Overview', 'icon' => 'fa-gauge-high'],

    'income'          => ['route' => 'accounting/income', 'label' => 'Income', 'icon' => 'fa-arrow-trend-up'],

    'expenses'        => ['route' => 'accounting/expenses', 'label' => 'Expenses', 'icon' => 'fa-receipt'],

    'cash-book'       => ['route' => 'accounting/cash-book', 'label' => 'Cash Book', 'icon' => 'fa-money-bill-wave'],

    'bank-book'       => ['route' => 'accounting/bank-book', 'label' => 'Bank Book', 'icon' => 'fa-building-columns'],

    'day-book'        => ['route' => 'accounting/day-book', 'label' => 'Day Book', 'icon' => 'fa-book-open'],

    'customer-ledger' => ['route' => 'accounting/customer-ledger', 'label' => 'Customer Ledger', 'icon' => 'fa-users'],

    'advances'        => ['route' => 'accounting/advances', 'label' => 'Advances', 'icon' => 'fa-hand-holding-usd'],

    'invoice-payments'=> ['route' => 'accounting/invoice-payments', 'label' => 'Invoice Payments', 'icon' => 'fa-file-invoice-dollar'],

    'outstanding'     => ['route' => 'accounting/outstanding', 'label' => 'Outstanding', 'icon' => 'fa-hand-holding-dollar'],

    'supplier-ledger' => ['route' => 'accounting/supplier-ledger', 'label' => 'Supplier Ledger', 'icon' => 'fa-truck-field'],

    'reconciliation'  => ['route' => 'accounting/reconciliation', 'label' => 'Reconciliation', 'icon' => 'fa-scale-balanced'],

    'audit-log'       => ['route' => 'accounting/audit-log', 'label' => 'Audit Log', 'icon' => 'fa-clipboard-list'],

];

if (can('accounting.corrections.view')) {

    $tabs['financial-reconciliation'] = ['route' => 'accounting/financial-reconciliation', 'label' => 'Integrity Audit', 'icon' => 'fa-shield-halved'];

    $tabs['corrections'] = ['route' => 'accounting/corrections', 'label' => 'Corrections', 'icon' => 'fa-pen-to-square'];

    $tabs['customer-repair'] = ['route' => 'accounting/customer-repair', 'label' => 'Customer Repair', 'icon' => 'fa-wrench'];

    $tabs['payment-integrity'] = ['route' => 'accounting/payment-integrity', 'label' => 'Payment Integrity', 'icon' => 'fa-link'];

}

$mainKeys = ['overview','income','expenses','cash-book','bank-book','customer-ledger','outstanding','reconciliation'];
$mainTabs = array_intersect_key($tabs, array_flip($mainKeys));
$moreTabs = array_diff_key($tabs, array_flip($mainKeys));
$active = $accountPage ?? 'overview';

$correctionsActive = str_starts_with($active, 'corrections');

?>

<div class="accounting-nav mb-3">
    <div class="d-flex flex-wrap gap-1 align-items-center">
        <?php foreach ($mainTabs as $key => $tab): ?>
        <a href="<?= base_url($tab['route']) ?>"
           class="btn btn-sm <?= ($active === $key) ? 'btn-primary' : 'btn-outline-secondary' ?>">
            <i class="fas <?= e($tab['icon']) ?>"></i> <?= e($tab['label']) ?>
        </a>
        <?php endforeach; ?>
        <?php if ($moreTabs): $moreActive = isset($moreTabs[$active]) || $correctionsActive; ?>
        <div class="dropdown">
            <button class="btn btn-sm dropdown-toggle <?= $moreActive ? 'btn-primary' : 'btn-outline-secondary' ?>" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="fas fa-ellipsis"></i> More
            </button>
            <ul class="dropdown-menu">
                <?php foreach ($moreTabs as $key => $tab): ?>
                <li><a class="dropdown-item <?= ($active === $key || ($key === 'corrections' && $correctionsActive)) ? 'active' : '' ?>" href="<?= base_url($tab['route']) ?>"><i class="fas <?= e($tab['icon']) ?> me-2"></i><?= e($tab['label']) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </div>
</div>
