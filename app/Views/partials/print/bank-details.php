<?php
/** @var array $bank from PrintDocumentHelper::bankDetails() */
if (!PrintDocumentHelper::hasBankDetails($bank ?? [])) {
    return;
}
$bank = $bank ?? PrintDocumentHelper::bankDetails();
?>
<div class="erp-doc__bank">
    <div class="erp-doc__bank-title">Bank Details for Payment</div>
    <div class="erp-doc__bank-grid">
        <span>
            <?php if ($bank['bank_name'] !== ''): ?><strong>Bank:</strong> <?= e($bank['bank_name']) ?><br><?php endif; ?>
            <?php if ($bank['account_name'] !== ''): ?><strong>A/C Name:</strong> <?= e($bank['account_name']) ?><br><?php endif; ?>
            <?php if ($bank['account_number'] !== ''): ?><strong>A/C No:</strong> <?= e($bank['account_number']) ?><?php endif; ?>
        </span>
        <span>
            <?php if ($bank['ifsc'] !== ''): ?><strong>IFSC:</strong> <?= e($bank['ifsc']) ?><br><?php endif; ?>
            <?php if ($bank['branch'] !== ''): ?><strong>Branch:</strong> <?= e($bank['branch']) ?><br><?php endif; ?>
            <?php if ($bank['upi'] !== ''): ?><strong>UPI:</strong> <?= e($bank['upi']) ?><?php endif; ?>
        </span>
        <span>
            <div class="erp-doc__qr-placeholder">QR</div>
        </span>
    </div>
</div>
