<?php
$challan = PrintDocumentHelper::enrichChallan($challan);
$vehicleNo = $challan['vehicle_no'] ?? '';
$driverName = $challan['driver_name'] ?? '';
$tripTime = !empty($challan['trip_time']) ? format_datetime($challan['trip_time']) : format_date($challan['trip_date'] ?? $challan['challan_date']);
$remarks = trim(($challan['remarks'] ?? '') . ' ' . ($challan['trip_remarks'] ?? ''));
$customerAddr = PrintDocumentHelper::formatAddress($challan, 'customer');
$deliveryAddr = $challan['destination'] ?? $customerAddr;
?>
<?= partial('partials/print/document-open', ['docTitle' => 'Delivery Challan']); ?>

<div class="erp-doc__grid-2">
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Deliver To</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer</div>
                    <div class="erp-doc__kv-value"><strong><?= e($challan['customer_name'] ?? '') ?></strong></div>
                </div>
                <?php if (!empty($challan['customer_code'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Customer Code</div>
                    <div class="erp-doc__kv-value"><?= e($challan['customer_code']) ?></div>
                </div>
                <?php endif; ?>
                <?php if ($customerAddr !== ''): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Billing Address</div>
                    <div class="erp-doc__kv-value"><?= e($customerAddr) ?></div>
                </div>
                <?php endif; ?>
                <?php if ($deliveryAddr !== ''): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Delivery Address</div>
                    <div class="erp-doc__kv-value"><?= e($deliveryAddr) ?></div>
                </div>
                <?php endif; ?>
                <?php if (!empty($challan['customer_mobile'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Mobile</div>
                    <div class="erp-doc__kv-value"><?= e($challan['customer_mobile']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">GSTIN</div>
                    <div class="erp-doc__kv-value"><?= e($challan['customer_gst'] ?? '—') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="erp-doc__col">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Challan Details</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Challan No</div>
                    <div class="erp-doc__kv-value"><strong><?= e($challan['challan_no']) ?></strong></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($challan['challan_date']) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Trip No</div>
                    <div class="erp-doc__kv-value"><?= e($challan['trip_no'] ?? '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Trip Date / Time</div>
                    <div class="erp-doc__kv-value"><?= e($tripTime) ?></div>
                </div>
                <?php if (!empty($challan['order_no'])): ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Order No</div>
                    <div class="erp-doc__kv-value"><?= e($challan['order_no']) ?></div>
                </div>
                <?php endif; ?>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Delivery Type</div>
                    <div class="erp-doc__kv-value"><?= e(PrintDocumentHelper::deliveryTypeLabel($challan['delivery_type'] ?? 'company_delivery')) ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Vehicle No</div>
                    <div class="erp-doc__kv-value"><?= e($vehicleNo ?: '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Driver</div>
                    <div class="erp-doc__kv-value"><?= e($driverName ?: '—') ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<table class="erp-doc__items">
    <thead>
        <tr>
            <th class="center" style="width:5%">Sr.</th>
            <th style="width:20%">Material</th>
            <th class="num" style="width:12%">Quantity</th>
            <th class="center" style="width:10%">Unit</th>
            <th style="width:18%">Source</th>
            <th style="width:18%">Destination</th>
            <th class="num" style="width:12%">Rate</th>
            <th class="num" style="width:12%">Amount</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td class="center">1</td>
            <td><?= e($challan['material_name'] ?? '') ?></td>
            <td class="num"><?= e($challan['quantity']) ?></td>
            <td class="center"><?= e($challan['unit'] ?? 'trip') ?></td>
            <td><?= e($challan['source'] ?? '—') ?></td>
            <td><?= e($challan['destination'] ?? '—') ?></td>
            <td class="num"><?= format_money($challan['rate'] ?? 0) ?></td>
            <td class="num"><?= format_money($challan['amount'] ?? 0) ?></td>
        </tr>
    </tbody>
</table>

<?php if ($remarks !== ''): ?>
<p style="margin:8px 0 0;font-size:9.5pt;"><strong>Remarks:</strong> <?= e($remarks) ?></p>
<?php endif; ?>

<div class="erp-doc__bottom">
    <div class="erp-doc__bottom-left">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Transport Details</div>
            <div class="erp-doc__kv">
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Vehicle Number</div>
                    <div class="erp-doc__kv-value"><?= e($vehicleNo ?: '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Driver Name</div>
                    <div class="erp-doc__kv-value"><?= e($driverName ?: '—') ?></div>
                </div>
                <div class="erp-doc__kv-row">
                    <div class="erp-doc__kv-label">Delivery Date</div>
                    <div class="erp-doc__kv-value"><?= format_date($challan['challan_date']) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="erp-doc__bottom-right">
        <div class="erp-doc__box">
            <div class="erp-doc__box-title">Acknowledgement</div>
            <p style="margin:0;font-size:9pt;color:#555;">Received the above material in good condition. Quantity verified at site.</p>
        </div>
    </div>
</div>

<?= partial('partials/print/signatures', [
    'leftLabel' => 'Receiver\'s Signature',
    'centerLabel' => 'Prepared By',
    'rightLabel' => 'Authorized Signatory',
]); ?>
<?= partial('partials/print/document-close'); ?>
