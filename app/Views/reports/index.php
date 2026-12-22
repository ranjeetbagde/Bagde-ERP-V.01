<div class="row g-4">

    <div class="col-12">

        <?= ui('page_header', [

            'title' => 'Reports',

            'subtitle' => 'Interactive operational & financial analytics',

        ]) ?>

    </div>

    <?php

    $reportCards = [

        ['daily', 'fa-calendar-day', 'Daily Report', 'Today\'s operations summary', 'primary'],

        ['weekly', 'fa-calendar-week', 'Weekly Report', 'Week performance overview', 'primary'],

        ['monthly', 'fa-calendar-alt', 'Monthly Report', 'Monthly P&L & trips', 'primary'],

        ['yearly', 'fa-calendar', 'Yearly Report', 'Annual business summary', 'primary'],

        ['orders', 'fa-file-invoice', 'Orders Report', 'Order status & balances', 'orange'],

        ['company-delivery', 'fa-truck', 'Company Delivery Orders', 'Orders with company delivery workflow', 'primary', 'reports/company-delivery'],

        ['customer-pickup', 'fa-dolly', 'Customer Pickup Orders', 'Orders with customer pickup workflow', 'primary', 'reports/customer-pickup'],

        ['pickup-register', 'fa-clipboard-list', 'Pickup Register', 'All pickup orders with collection details', 'orange', 'reports/pickup-register'],

        ['pending-pickup', 'fa-clock', 'Pending Pickup Report', 'Awaiting customer collection', 'orange', 'reports/pending-pickup'],

        ['completed-pickup', 'fa-check-circle', 'Completed Pickup Report', 'Collected pickups by date', 'success', 'reports/completed-pickup'],

        ['customer', 'fa-users', 'Customer Report', 'Customer-wise analysis', 'orange'],

        ['trip', 'fa-truck', 'Trip Report', 'Trip details & profit', 'orange'],

        ['vehicle', 'fa-truck-moving', 'Vehicle Report', 'Fleet profit & utilization', 'orange'],

        ['driver', 'fa-id-card', 'Driver Report', 'Driver payments & trips', 'orange'],

        ['labour', 'fa-hard-hat', 'Labour Report', 'Labour earnings', 'orange'],

        ['diesel', 'fa-gas-pump', 'Diesel Report', 'Fuel consumption analytics', 'orange'],

        ['expense', 'fa-receipt', 'Expense Report', 'Expense breakdown', 'orange'],

        ['profit', 'fa-chart-line', 'Profit Report', 'Profit analysis', 'success'],

        ['outstanding', 'fa-exclamation-circle', 'Outstanding Report', 'Receivables & payables', 'danger'],

        ['reconciliation', 'fa-balance-scale', 'Accounting Reconciliation', 'PASS/FAIL audit per invoice', 'danger', 'reports/reconciliation'],
    ];

    $iconStyles = [

        'primary' => '',

        'orange'  => 'background:var(--accent-50);color:var(--brand-orange)',

        'success' => 'background:var(--success-50);color:var(--success)',

        'danger'  => 'background:var(--danger-50);color:var(--danger)',

    ];

    foreach ($reportCards as $card):
        [$slug, $icon, $title, $desc, $accent] = $card;
        $href = base_url($card[5] ?? ('reports/' . $slug));
        $style = $iconStyles[$accent] ?? '';
    ?>

    <div class="col-md-4 col-lg-3">

        <a href="<?= $href ?>" class="report-card">

            <div class="report-card__icon"<?= $style ? ' style="' . $style . '"' : '' ?>>

                <i class="fas <?= $icon ?>"></i>

            </div>

            <div class="report-card__title"><?= e($title) ?></div>

            <p class="report-card__desc"><?= e($desc) ?></p>

        </a>

    </div>

    <?php endforeach; ?>

</div>


