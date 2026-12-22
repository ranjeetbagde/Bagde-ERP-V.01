<div class="action-bar">
    <form method="GET" action="<?= base_url('search') ?>" class="w-100">
        <div class="input-group" style="max-width:600px">
            <span class="input-group-text"><i class="fas fa-search"></i></span>
            <input type="text" name="q" class="form-control form-control-lg" placeholder="Search customers, orders, trips, payments..." value="<?= e($query ?? '') ?>" autofocus>
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>
</div>

<?php if (!empty($query)): ?>
<div class="row g-4">
    <?php
    $sections = [
        'customers' => ['icon' => 'fa-users', 'label' => 'Customers', 'url' => 'customers'],
        'orders' => ['icon' => 'fa-file-invoice', 'label' => 'Orders', 'url' => 'orders'],
        'trips' => ['icon' => 'fa-truck', 'label' => 'Trips', 'url' => 'trips'],
        'invoices' => ['icon' => 'fa-file-invoice-dollar', 'label' => 'Invoices', 'url' => 'invoices'],
        'labours' => ['icon' => 'fa-hard-hat', 'label' => 'Labours', 'url' => 'labours'],
        'drivers' => ['icon' => 'fa-id-card', 'label' => 'Drivers', 'url' => 'drivers'],
    ];
    $hasResults = false;
    foreach ($sections as $key => $sec):
        if (empty($results[$key])) continue;
        $hasResults = true;
    ?>
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h5><i class="fas <?= $sec['icon'] ?>"></i> <?= $sec['label'] ?></h5></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <tbody>
                        <?php foreach ($results[$key] as $item): ?>
                        <tr>
                            <td><a href="<?= base_url($sec['url'] . '/' . $item['id']) ?>"><?= e($item['title'] ?? $item['name'] ?? $item['order_no'] ?? $item['trip_no'] ?? $item['payment_no'] ?? '-') ?></a></td>
                            <td class="text-muted small"><?= e($item['subtitle'] ?? $item['mobile'] ?? '') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <?php if (!$hasResults): ?>
    <div class="col-12">
        <div class="empty-state">
            <i class="fas fa-search"></i>
            <h5>No results for "<?= e($query) ?>"</h5>
            <p>Try different keywords or check spelling.</p>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="empty-state">
    <i class="fas fa-search"></i>
    <h5>Global Search</h5>
    <p>Search across customers, orders, trips, payments, labours, and drivers.</p>
</div>
<?php endif; ?>
