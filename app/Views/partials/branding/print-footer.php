<?php if (Branding::showPrintFooter()): ?>
<div class="erp-print-footer">
    <p>Generated using Bagde ERP</p>
    <p>Version <?= e(PrintDocumentHelper::printVersionLabel()) ?></p>
</div>
<?php endif; ?>
