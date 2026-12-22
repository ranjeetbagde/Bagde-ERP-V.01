<footer class="erp-app-footer">
    <button type="button" class="erp-app-footer__version" data-bs-toggle="modal" data-bs-target="#erpAboutModal" title="About Bagde ERP">
        <?= e(Branding::versionLabel(true)) ?>
    </button>
    <span class="erp-app-footer__sep">·</span>
    <span class="erp-app-footer__credit">Developed by <?= e(Branding::developerCompany()) ?></span>
</footer>
