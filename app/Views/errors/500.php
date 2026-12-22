<div class="row justify-content-center align-items-center" style="min-height:60vh">
    <div class="col-md-6 text-center">
        <div class="empty-state">
            <i class="fas fa-exclamation-circle fa-4x text-warning mb-4"></i>
            <h1 class="display-4 fw-bold text-warning">500</h1>
            <h5>Something went wrong</h5>
            <p class="text-muted"><?= e($message ?? 'An unexpected error occurred. Please try again or contact support.') ?></p>
            <a href="<?= base_url('dashboard') ?>" class="btn btn-primary mt-3"><i class="fas fa-home"></i> Go to Dashboard</a>
        </div>
    </div>
</div>
