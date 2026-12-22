<div class="action-bar">

    <div class="filters">

        <form method="GET" action="<?= url('invoices') ?>" class="d-flex gap-2 align-items-end">
            <?= report_route_hidden_input('invoices') ?>

            <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>

            <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>

            <button type="submit" class="btn btn-primary btn-sm">Filter</button>

        </form>

    </div>

    <?php if (can('invoices.create')): ?>
    <a href="<?= base_url('invoices/create') ?>" class="btn btn-accent btn-sm"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</a>
    <?php endif; ?>
    <?php if (Auth::role() === 'admin'): ?>

    <a href="<?= base_url('invoices/legacy/create') ?>" class="btn btn-outline-warning btn-sm"><i class="fas fa-lock"></i> Legacy Invoice (Admin)</a>

    <?php endif; ?>

</div>



<div class="alert alert-light border mb-3 small">

    <i class="fas fa-info-circle"></i> Select an order on <a href="<?= base_url('invoices/create') ?>"><strong>Generate Invoice</strong></a> — customer, challans, GST, advance, and outstanding load automatically.

</div>



<div class="card">

    <div class="card-header"><h5><i class="fas fa-file-invoice-dollar"></i> Invoices</h5></div>

    <div class="card-body p-0">

        <table class="table table-hover mb-0">

            <thead><tr><th>Invoice No</th><th>Date</th><th>Customer</th><th>Order</th><th class="text-end">Amount</th><th class="text-end">Baki</th><th>Status</th><th class="text-end">Actions</th></tr></thead>

            <tbody>

                <?php if (empty($invoices)): ?>

                    <tr><td colspan="8" class="text-center text-muted py-5">No invoices.</td></tr>

                <?php else: foreach ($invoices as $inv): ?>

                <tr>

                    <td><a href="<?= base_url('invoices/' . $inv['id']) ?>"><?= e($inv['invoice_no']) ?></a></td>

                    <td><?= format_date($inv['invoice_date']) ?></td>

                    <td><?= e($inv['customer_name'] ?? '-') ?></td>

                    <td><?= !empty($inv['order_no']) ? e($inv['order_no']) : '—' ?></td>

                    <td class="text-end"><?= format_money($inv['total_amount']) ?></td>

                    <td class="text-end <?= (float) $inv['balance_amount'] > 0.01 ? 'text-danger fw-bold' : 'text-muted' ?>"><?= format_money($inv['balance_amount']) ?></td>
                    <?php
                    $payStatus = InvoiceModel::paymentStatusLabel($inv);
                    $badgeStatus = match ($payStatus) {
                        'Paid' => 'paid',
                        'Partially Paid' => 'partial',
                        default => 'unpaid',
                    };
                    ?>
                    <td><?= status_badge($badgeStatus) ?></td>

                    <td class="text-end">

                        <a href="<?= base_url('invoices/' . $inv['id']) ?>" class="btn btn-sm btn-outline-primary btn-icon"><i class="fas fa-eye"></i></a>

                        <a href="<?= base_url('invoices/' . $inv['id'] . '/print') ?>" class="btn btn-sm btn-outline-secondary btn-icon" target="_blank"><i class="fas fa-print"></i></a>
                        <?php
                        $waMobile = preg_replace('/\D+/', '', (string) ($inv['customer_mobile'] ?? ''));
                        if (strlen($waMobile) === 10) $waMobile = '91' . $waMobile;
                        ?>
                        <?php if ($waMobile !== '' && (float) $inv['balance_amount'] > 0.01): ?>
                        <a href="https://wa.me/<?= e($waMobile) ?>?text=<?= urlencode('Namaste ' . ($inv['customer_name'] ?? '') . ', invoice ' . $inv['invoice_no'] . ' ka ' . format_money($inv['balance_amount']) . ' baki hai. Kripya bhugtan kar dein. Dhanyavaad — Bagde Enterprises') ?>" class="btn btn-sm btn-outline-success btn-icon" target="_blank" rel="noopener" title="WhatsApp reminder"><i class="fab fa-whatsapp"></i></a>
                        <?php endif; ?>

                    </td>

                </tr>

                <?php endforeach; endif; ?>

            </tbody>

        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && (int) $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'invoices') ?>
<?php endif; ?>
