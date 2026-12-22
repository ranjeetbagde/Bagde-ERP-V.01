<?php
/** @var array $orders */
/** @var int $orderId */
/** @var array|null $preview */
/** @var string|null $previewError */
/** @var string|null $previewExceptionTrace */
/** @var array $debugContext */
$p = $preview ?? null;
$debugContext = $debugContext ?? [];
?>
<?php if (defined('DEBUG') && DEBUG): ?>
<div class="card border-info mb-3">
    <div class="card-header bg-info-subtle"><strong>Invoice Preview Debug</strong></div>
    <div class="card-body small font-monospace">
        <div><strong>REQUEST_URI:</strong> <?= e((string) ($_SERVER['REQUEST_URI'] ?? '')) ?></div>
        <div><strong>QUERY_STRING:</strong> <?= e((string) ($_SERVER['QUERY_STRING'] ?? '')) ?></div>
        <div><strong>$_GET:</strong> <?= e(json_encode($_GET, JSON_UNESCAPED_SLASHES)) ?></div>
        <div><strong>order_id:</strong> <?= e((string) $orderId) ?></div>
    </div>
</div>
<?php endif; ?>

<div class="action-bar">
    <a href="<?= base_url('invoices') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Back to Invoices</a>
</div>

<?php foreach (Session::getAllFlash() as $type => $message): ?>
<div class="alert alert-<?= $type === 'error' ? 'danger' : $type ?> alert-dismissible">
    <?= e($message) ?>
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endforeach; ?>

<div class="card mb-4">
    <div class="card-header">
        <h5><i class="fas fa-file-invoice-dollar"></i> Generate Invoice from Order</h5>
    </div>
    <div class="card-body">
        <div class="alert alert-light border mb-4 small">
            <i class="fas fa-info-circle"></i> Select an order. Customer, delivery challans, quantities, GST, advance, and outstanding are loaded automatically from completed deliveries.
        </div>

        <div class="row g-3 align-items-end mb-4">
            <div class="col-md-8">
                <label class="form-label" for="order_id">Select Order</label>
                <select id="order_id" class="form-select">
                    <option value="">— Choose an order —</option>
                    <?php foreach ($orders as $o): ?>
                    <option value="<?= (int) $o['id'] ?>" <?= (int) $orderId === (int) $o['id'] ? 'selected' : '' ?>>
                        <?= e($o['order_no']) ?> · <?= e($o['customer_name']) ?> · <?= format_date($o['order_date']) ?> · <?= e(ucfirst($o['status'])) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4">
                <a href="<?= base_url('orders') ?>" class="btn btn-outline-primary">View All Orders</a>
            </div>
        </div>

        <?php if ($p): ?>
        <?php if (!empty($p['existing_invoice'])): ?>
        <div class="alert alert-info">
            Is order ka pichla invoice <a href="<?= base_url('invoices/' . $p['existing_invoice']['id']) ?>"><?= e($p['existing_invoice']['invoice_no']) ?></a> hai.
            Neeche sirf wo trips hain jo abhi tak invoice me nahi aayi — unka naya (partial) invoice banega.
        </div>
        <?php endif; ?>

        <div class="detail-grid mb-4">
            <div class="detail-item"><label>Customer</label><span><?= e($p['customer']['name'] ?? '') ?></span></div>
            <div class="detail-item"><label>GST No</label><span><?= e($p['customer']['gst_number'] ?? '—') ?></span></div>
            <div class="detail-item"><label>Delivered Qty</label><span><?= e($p['delivered_qty']) ?> <?= e($p['unit']) ?></span></div>
            <div class="detail-item"><label>Order Qty</label><span><?= e($p['order_qty']) ?> <?= e($p['unit']) ?></span></div>
            <div class="detail-item"><label>Invoice Type</label><span><?= e(strtoupper($p['invoice_type'])) ?></span></div>
            <div class="detail-item"><label>Delivery Challans</label><span><?= count($p['challans']) ?></span></div>
        </div>

        <?php if (!empty($p['challans'])): ?>
        <div class="table-responsive mb-4">
            <table class="table table-sm table-bordered">
                <thead><tr><th>Challan</th><th>Trip</th><th>Date</th></tr></thead>
                <tbody>
                    <?php foreach ($p['challans'] as $c): ?>
                    <tr>
                        <td><?= e($c['challan_no']) ?></td>
                        <td><?= e($c['trip_no']) ?></td>
                        <td><?= format_date($c['challan_date']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <?php if (!empty($p['items'])): ?>
        <div class="table-responsive mb-4">
            <table class="table table-sm">
                <thead><tr><th>Description</th><th>Material</th><th class="text-end">Qty</th><th class="text-end">Rate</th><th class="text-end">Amount</th></tr></thead>
                <tbody>
                    <?php foreach ($p['items'] as $item): ?>
                    <tr>
                        <td>
                            <?php if (!empty($p['is_pickup'])): ?>
                                <?= e($item['description'] ?? $item['material_name'] ?? 'Material') ?>
                            <?php else: ?>
                                Trip <?= e($item['trip_no'] ?? '—') ?><?= !empty($item['challan_no']) ? ' / ' . e($item['challan_no']) : '' ?>
                            <?php endif; ?>
                        </td>
                        <td><?= e($item['material_name']) ?></td>
                        <td class="text-end"><?= e($item['quantity']) ?> <?= e($item['unit']) ?></td>
                        <td class="text-end"><?= format_money($item['rate']) ?></td>
                        <td class="text-end"><?= format_money($item['amount']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="4" class="text-end">Subtotal</td><td class="text-end"><?= format_money($p['subtotal']) ?></td></tr>
                    <?php if ($p['discount'] > 0): ?>
                    <tr><td colspan="4" class="text-end">Discount</td><td class="text-end">-<?= format_money($p['discount']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($p['cgst_amount'] > 0): ?>
                    <tr><td colspan="4" class="text-end">CGST</td><td class="text-end"><?= format_money($p['cgst_amount']) ?></td></tr>
                    <tr><td colspan="4" class="text-end">SGST</td><td class="text-end"><?= format_money($p['sgst_amount']) ?></td></tr>
                    <?php endif; ?>
                    <?php if ($p['igst_amount'] > 0): ?>
                    <tr><td colspan="4" class="text-end">IGST</td><td class="text-end"><?= format_money($p['igst_amount']) ?></td></tr>
                    <?php endif; ?>
                    <tr class="table-primary"><td colspan="4" class="text-end fw-bold">Invoice Total</td><td class="text-end fw-bold"><?= format_money($p['total_amount']) ?></td></tr>
                    <tr><td colspan="4" class="text-end">Advance Adjusted</td><td class="text-end text-info"><?= format_money($p['advance']) ?></td></tr>
                    <tr><td colspan="4" class="text-end fw-bold">Outstanding</td><td class="text-end fw-bold text-danger"><?= format_money($p['outstanding']) ?></td></tr>
                </tfoot>
            </table>
        </div>
        <?php endif; ?>

        <?php if ($p['can_invoice']): ?>
        <form method="POST" action="<?= url('orders/' . $orderId . '/generate-invoice') ?>" onsubmit="return confirm('Generate invoice for the delivered trips shown above?')">
            <?= CSRF::field() ?>
            <button type="submit" class="btn btn-success btn-lg"><i class="fas fa-file-invoice-dollar"></i> Generate Invoice</button>
        </form>
        <?php elseif (!empty($p['invoice_message'])): ?>
        <div class="alert alert-warning mb-0"><i class="fas fa-exclamation-triangle"></i> <?= e($p['invoice_message']) ?></div>
        <?php endif; ?>
        <?php elseif ($orderId > 0): ?>
        <div class="alert alert-danger mb-0">
            <strong>Invoice preview could not be loaded.</strong>
            <?php if (!empty($previewError)): ?>
            <div class="mt-2"><strong>Exception:</strong> <?= e($previewError) ?></div>
            <?php endif; ?>
            <?php if (defined('DEBUG') && DEBUG && !empty($previewExceptionTrace)): ?>
            <pre class="mt-2 mb-0 small"><?= e($previewExceptionTrace) ?></pre>
            <?php endif; ?>
            <ul class="mb-0 mt-3">
                <li><strong>Customer found:</strong> <?= !empty($debugContext['customerFound']) ? 'yes' : 'no' ?><?= !empty($debugContext['customerName']) ? ' — ' . e($debugContext['customerName']) : '' ?></li>
                <li><strong>Order found:</strong> <?= !empty($debugContext['orderFound']) ? 'yes' : 'no' ?><?= !empty($debugContext['orderNo']) ? ' — ' . e($debugContext['orderNo']) : '' ?></li>
                <li><strong>Eligible challans count:</strong> <?= e((string) ($debugContext['eligibleChallansCount'] ?? 0)) ?></li>
                <li><strong>Invoice eligibility:</strong> <?= e(json_encode($debugContext['invoiceEligibility'] ?? null, JSON_UNESCAPED_SLASHES)) ?></li>
            </ul>
        </div>
        <?php else: ?>
        <p class="text-muted mb-0">Select an order above to preview the invoice.</p>
        <?php endif; ?>
    </div>
</div>
<script>
document.getElementById('order_id').addEventListener('change', function () {
    var orderId = this.value;
    if (!orderId) {
        return;
    }
    var base = (document.querySelector('meta[name="base-url"]')?.content || '').replace(/\/$/, '');
    var usePretty = document.querySelector('meta[name="use-pretty-urls"]')?.content === '1';
    var href = usePretty
        ? base + '/invoices/create?order_id=' + orderId
        : base + '/index.php?url=invoices/create&order_id=' + orderId;
    window.location.href = href;
});
</script>
