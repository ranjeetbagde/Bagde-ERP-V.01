<?php if (!empty($error)): ?>
    <div class="alert alert-danger"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($msg = Session::getFlash('error')): ?>
    <div class="alert alert-danger"><?= e($msg) ?></div>
<?php endif; ?>
<?php if ($msg = Session::getFlash('success')): ?>
    <div class="alert alert-success"><?= e($msg) ?></div>
<?php endif; ?>

<form method="POST" action="<?= url('login') ?>">
    <?= CSRF::field() ?>
    <?php if (!empty($redirect)): ?>
    <input type="hidden" name="redirect" value="<?= e($redirect) ?>">
    <?php endif; ?>
    <div class="mb-3">
        <label class="form-label">Email Address</label>
        <div class="input-group">
            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
            <input type="email" name="email" class="form-control" value="<?= e(old('email')) ?>" required autofocus>
        </div>
    </div>
    <div class="mb-3">
        <label class="form-label">Password</label>
        <div class="input-group">
            <span class="input-group-text"><i class="fas fa-lock"></i></span>
            <input type="password" name="password" class="form-control" required>
        </div>
    </div>
    <div class="login-meta">
        <div class="form-check">
            <input type="checkbox" name="remember" class="form-check-input" id="remember">
            <label class="form-check-label" for="remember">Remember me</label>
        </div>
        <a href="<?= base_url('forgot-password') ?>" class="text-muted small">Forgot Password?</a>
    </div>
    <button type="submit" class="btn btn-primary login-submit">
        <i class="fas fa-sign-in-alt"></i> Sign In
    </button>
</form>
