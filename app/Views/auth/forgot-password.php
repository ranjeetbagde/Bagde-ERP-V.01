<form method="POST" action="<?= url('forgot-password') ?>">
    <?= CSRF::field() ?>
    <p class="text-muted mb-3">Enter your email address and we'll send you a reset link.</p>
    <div class="mb-3">
        <label class="form-label">Email Address</label>
        <input type="email" name="email" class="form-control" required>
    </div>
    <button type="submit" class="btn btn-primary w-100">Send Reset Link</button>
    <div class="text-center mt-3">
        <a href="<?= url('login') ?>">Back to Login</a>
    </div>
</form>
