<?php
$filterContent = '<form method="GET" action="' . base_url('drivers') . '" class="d-flex gap-2 flex-wrap align-items-end w-100">
    ' . report_route_hidden_input('drivers') . '
    <div class="filter-field flex-grow-1"><label>Search</label>
        <input type="text" name="search" class="form-control form-control-sm" placeholder="Name, mobile…" value="' . e($search ?? '') . '">
    </div>
    <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-search"></i> Search</button>
</form>';

$thead = '<thead><tr>
    <th data-sort>Name</th><th>Mobile</th><th>Licence</th><th data-sort class="text-end">Balance</th><th>Status</th><th class="text-end">Actions</th>
</tr></thead>';

ob_start();
if (empty($drivers)) {
    echo '<tbody><tr><td colspan="6">' . ui('empty_state', [
        'title' => 'No drivers found', 'message' => 'Add drivers to assign trips.', 'icon' => 'fa-id-card',
        'action' => '<a href="' . base_url('drivers/create') . '" class="btn btn-primary btn-sm">Add Driver</a>',
    ]) . '</td></tr></tbody>';
} else {
    echo '<tbody>';
    foreach ($drivers as $d) {
        echo '<tr>
            <td><a href="' . base_url('drivers/' . $d['id']) . '" class="fw-semibold">' . e($d['name']) . '</a></td>
            <td>' . e($d['mobile']) . '</td>
            <td>' . e($d['licence_number'] ?? '—') . '</td>
            <td class="text-end">' . format_money($d['current_balance']) . '</td>
            <td>' . status_badge(!empty($d['is_active']) ? 'active' : 'inactive') . '</td>
            <td class="text-end">' . Ui::rowActions([
                ['url' => 'drivers/' . $d['id'], 'icon' => 'fa-eye'],
                ['url' => 'drivers/' . $d['id'] . '/ledger', 'icon' => 'fa-book', 'variant' => 'secondary'],
            ]) . '</td>
        </tr>';
    }
    echo '</tbody>';
}
$tbody = ob_get_clean();
?>

<?= ui('page_header', [
    'title' => 'Drivers',
    'subtitle' => 'Driver profiles & trip assignments',
    'actions' => '
        <a href="' . base_url('drivers/advance') . '" class="btn btn-outline-warning btn-sm"><i class="fas fa-hand-holding-usd"></i> Advance</a>
        <a href="' . base_url('drivers/payment') . '" class="btn btn-outline-success btn-sm"><i class="fas fa-money-check"></i> Payment</a>
        <a href="' . base_url('drivers/create') . '" class="btn btn-accent"><i class="fas fa-plus"></i> Add Driver</a>',
]) ?>

<?= ui('filter_bar', ['content' => $filterContent]) ?>

<?= ui('data_table', [
    'title' => 'Driver Directory', 'icon' => 'fa-id-card', 'tableId' => 'driversTable',
    'head' => $thead, 'body' => $tbody,
]) ?>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'drivers') ?>
<?php endif; ?>
