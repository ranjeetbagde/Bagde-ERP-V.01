<?php
$filterContent = '<form method="GET" action="' . base_url('customers') . '" class="d-flex gap-2 flex-wrap align-items-end w-100">
    <div class="filter-field flex-grow-1"><label>Search</label>
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Name, mobile, code…" value="' . e($search ?? '') . '">
    </div>
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Search</button>
    ' . (!empty($search) ? '<a href="' . base_url('customers') . '" class="btn btn-outline-secondary btn-sm">Clear</a>' : '') . '
</form>';

$total = (int) ($pagination['total'] ?? count($customers));
$thead = '<thead><tr>
    <th data-sort>Code</th><th data-sort>Name</th><th>Mobile</th><th>City</th>
    <th data-sort class="text-end">Balance</th><th>Status</th><th class="text-end no-print">Actions</th>
</tr></thead>';

ob_start();
if (empty($customers)) {
    echo '<tbody><tr><td colspan="7">' . ui('empty_state', [
        'title' => 'No customers found',
        'message' => 'Add your first customer to start taking orders.',
        'icon' => 'fa-users',
        'action' => '<a href="' . base_url('customers/create') . '" class="btn btn-primary btn-sm">Add Customer</a>',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($customers as $c) {
        $balClass = ($c['current_balance'] ?? 0) > 0 ? 'text-danger' : 'text-success';
        echo '<tr>
            <td><code class="text-brand">' . e($c['customer_code']) . '</code></td>
            <td><a href="' . base_url('customers/' . $c['id']) . '" class="fw-semibold">' . e($c['name']) . '</a></td>
            <td>' . e($c['mobile'] ?? '—') . '</td>
            <td>' . e($c['city'] ?? '—') . '</td>
            <td class="text-end fw-semibold ' . $balClass . '">' . format_money($c['current_balance']) . '</td>
            <td>' . status_badge(!empty($c['is_active']) ? 'active' : 'inactive') . '</td>
            <td class="text-end no-print">' . Ui::rowActions([
                ['url' => 'customers/' . $c['id'], 'icon' => 'fa-eye'],
                ['url' => 'customers/' . $c['id'] . '/edit', 'icon' => 'fa-edit', 'variant' => 'secondary'],
                ['url' => 'customers/' . $c['id'] . '/ledger', 'icon' => 'fa-book', 'variant' => 'secondary', 'title' => 'Ledger'],
            ]) . '</td>
        </tr>';
    }
    echo '</tbody>';
}
$tbody = ob_get_clean();
?>

<?= ui('page_header', [
    'title' => 'Customers',
    'subtitle' => 'CRM — ' . $total . ' customers',
    'actions' => '<a href="' . base_url('customers/create') . '" class="btn btn-accent"><i class="fas fa-user-plus"></i> Add Customer</a>',
]) ?>

<?= ui('filter_bar', ['content' => $filterContent]) ?>

<?= ui('data_table', [
    'title' => 'Customer Directory',
    'icon' => 'fa-users',
    'tableId' => 'customersTable',
    'head' => $thead,
    'body' => $tbody,
    'footer' => '<span>' . $total . ' customers</span>',
]) ?>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'customers') ?>
<?php endif; ?>
