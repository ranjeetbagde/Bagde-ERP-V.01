<?php
/** @var list<array<string, mixed>> $pending */
/** @var list<array<string, mixed>> $applied */
/** @var list<array<string, mixed>> $logs */
/** @var list<array<string, mixed>> $schemaGaps */
?>
<div class="row g-4">
    <div class="col-12">
        <?php if (($pending ?? []) !== []): ?>
        <div class="alert alert-warning">
            <h5 class="alert-heading mb-2"><i class="fas fa-exclamation-triangle"></i> Database Upgrade Required</h5>
            <p class="mb-2"><?= count($pending) ?> pending migration(s). The application may fail until these are applied.</p>
            <form method="POST" action="<?= url('settings/migrations/apply-all') ?>" class="d-inline"
                  onsubmit="return confirm('Apply ALL pending migrations? Back up the database first.');">
                <?= CSRF::field() ?>
                <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-play"></i> Apply All Pending</button>
            </form>
            <a href="<?= url('settings/health') ?>" class="btn btn-outline-secondary btn-sm ms-2">System Health</a>
            <a href="<?= url('backup') ?>" class="btn btn-outline-secondary btn-sm">Backup First</a>
        </div>
        <?php elseif (($schemaGaps ?? []) !== []): ?>
        <div class="alert alert-danger">
            <h5 class="alert-heading mb-2"><i class="fas fa-database"></i> Schema Mismatch Detected</h5>
            <p class="mb-0">Migrations may be marked applied but critical columns are still missing. Re-run the relevant migration or apply pending updates below.</p>
        </div>
        <?php else: ?>
        <div class="alert alert-success">
            <i class="fas fa-check-circle"></i> Database schema is up to date (code: <?= e($codeVersion ?? '') ?>, applied: <?= e($appliedVersion ?? '') ?>).
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-clock"></i> Pending Migrations</h5>
                <span class="badge bg-warning text-dark"><?= count($pending ?? []) ?></span>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>File</th><th>Size</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                    <?php if (empty($pending)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No pending migrations.</td></tr>
                    <?php else: foreach ($pending as $i => $m): ?>
                        <tr>
                            <td><code><?= e($m['migration_name']) ?></code><?= $i === 0 ? ' <span class="badge bg-primary">Next</span>' : '' ?></td>
                            <td><?= e(round(($m['size'] ?? 0) / 1024, 1)) ?> KB</td>
                            <td class="text-end">
                                <form method="POST" action="<?= url('settings/migrations/apply') ?>" class="d-inline"
                                      onsubmit="return confirm('Apply <?= e($m['migration_name']) ?>?');">
                                    <?= CSRF::field() ?>
                                    <input type="hidden" name="migration_name" value="<?= e($m['migration_name']) ?>">
                                    <button type="submit" class="btn btn-sm btn-primary" <?= $i > 0 ? 'disabled title="Apply in order"' : '' ?>>
                                        <i class="fas fa-play"></i> Apply
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($pending)): ?>
            <div class="card-footer">
                <form method="POST" action="<?= url('settings/migrations/apply-all') ?>"
                      onsubmit="return confirm('Apply ALL <?= count($pending) ?> pending migrations?');">
                    <?= CSRF::field() ?>
                    <button type="submit" class="btn btn-warning"><i class="fas fa-forward"></i> Apply All Pending (<?= count($pending) ?>)</button>
                </form>
            </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($schemaGaps)): ?>
        <div class="card mt-4">
            <div class="card-header"><h5 class="mb-0 text-danger"><i class="fas fa-columns"></i> Missing Critical Columns</h5></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Table</th><th>Column</th><th>Fix migration</th></tr></thead>
                    <tbody>
                    <?php foreach ($schemaGaps as $gap): ?>
                        <tr>
                            <td><code><?= e($gap['table']) ?></code></td>
                            <td><code><?= e($gap['column']) ?></code><br><small class="text-muted"><?= e($gap['label']) ?></small></td>
                            <td><code><?= e($gap['migration']) ?></code></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-check"></i> Applied Migrations</h5></div>
            <div class="card-body p-0" style="max-height: 360px; overflow-y: auto;">
                <table class="table table-sm mb-0">
                    <thead><tr><th>File</th><th>Applied</th><th>By</th></tr></thead>
                    <tbody>
                    <?php if (empty($applied)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-4">No migrations recorded yet.</td></tr>
                    <?php else: foreach ($applied as $row): ?>
                        <tr>
                            <td><code><?= e($row['migration_name']) ?></code></td>
                            <td><?= format_datetime($row['applied_at'] ?? null) ?></td>
                            <td><?= e($row['applied_by_name'] ?? ($row['applied_by'] === null ? 'Auto-detected' : '—')) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header"><h5 class="mb-0"><i class="fas fa-list"></i> Migration Logs</h5></div>
            <div class="card-body p-0" style="max-height: 280px; overflow-y: auto;">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Time</th><th>File</th><th>Status</th><th>Message</th></tr></thead>
                    <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-3">No logs yet.</td></tr>
                    <?php else: foreach ($logs as $log): ?>
                        <tr>
                            <td class="text-nowrap"><?= format_datetime($log['created_at'] ?? null) ?></td>
                            <td><code><?= e($log['migration_name']) ?></code></td>
                            <td>
                                <span class="badge <?= ($log['status'] ?? '') === 'success' ? 'bg-success' : 'bg-danger' ?>">
                                    <?= e(ucfirst($log['status'] ?? '')) ?>
                                </span>
                            </td>
                            <td><small><?= e($log['message'] ?? '') ?></small></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="mt-3">
    <a href="<?= url('settings') ?>" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Back to Settings</a>
    <a href="<?= url('settings/health') ?>" class="btn btn-outline-primary"><i class="fas fa-heartbeat"></i> System Health</a>
</div>
