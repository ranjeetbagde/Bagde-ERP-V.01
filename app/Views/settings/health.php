<?php
/** @var array<string, mixed> $health */
$h = $health ?? [];
?>
<div class="row g-4">
    <div class="col-12">
        <div class="alert alert-<?= !empty($h['overall_ok']) ? 'success' : 'warning' ?>">
            <h5 class="alert-heading mb-1">
                <i class="fas fa-heartbeat"></i>
                System Status: <?= !empty($h['overall_ok']) ? 'Healthy' : 'Attention Required' ?>
            </h5>
            <?php if (empty($h['overall_ok'])): ?>
            <p class="mb-0">Pending migrations or schema gaps detected. Visit <a href="<?= url('settings/migrations') ?>">Database Migrations</a> to upgrade.</p>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0">Application</h6></div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt>Version</dt><dd><?= e($h['app_version'] ?? '—') ?></dd>
                    <dt>Build</dt><dd><?= e($h['app_build'] ?? '—') ?></dd>
                    <dt>PHP</dt><dd><?= e($h['php_version'] ?? PHP_VERSION) ?></dd>
                    <dt>Server</dt><dd><small><?= e($h['server_software'] ?? '—') ?></small></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0">Database</h6></div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt>MySQL Version</dt><dd><small><?= e($h['database_version'] ?? 'Unknown') ?></small></dd>
                    <dt>Code migrations</dt><dd><?= e($h['code_migration_version'] ?? '—') ?></dd>
                    <dt>Applied migrations</dt><dd><?= e($h['applied_migration_version'] ?? '000') ?> (<?= (int) ($h['migrations_applied_count'] ?? 0) ?> files)</dd>
                    <dt>Pending</dt>
                    <dd>
                        <?php $pc = (int) ($h['pending_count'] ?? 0); ?>
                        <span class="badge <?= $pc > 0 ? 'bg-warning text-dark' : 'bg-success' ?>"><?= $pc ?></span>
                        <?php if ($pc > 0): ?>
                        <a href="<?= url('settings/migrations') ?>" class="ms-1">Upgrade</a>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-6 col-lg-4">
        <div class="card h-100">
            <div class="card-header"><h6 class="mb-0">Storage & Backup</h6></div>
            <div class="card-body">
                <ul class="list-unstyled mb-0">
                    <li><?= !empty($h['storage_writable']) ? '✅' : '❌' ?> Storage writable</li>
                    <li><?= !empty($h['logs_writable']) ? '✅' : '❌' ?> Logs writable</li>
                    <li><?= !empty($h['backups_writable']) ? '✅' : '❌' ?> Backups folder writable</li>
                    <li>Backups on disk: <strong><?= (int) ($h['backup_count'] ?? 0) ?></strong></li>
                    <li>Last backup: <?= e($h['last_backup_at'] ?? 'Never') ?></li>
                </ul>
                <a href="<?= url('backup') ?>" class="btn btn-sm btn-outline-warning mt-3">Manage Backups</a>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header"><h6 class="mb-0">Schema Compatibility</h6></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead><tr><th>Table</th><th>Column</th><th>Status</th></tr></thead>
                    <tbody>
                    <?php
                    $checks = [
                        ['orders', 'delivery_type'],
                        ['orders', 'pickup_date'],
                        ['orders', 'pickup_time'],
                        ['orders', 'received_by'],
                        ['customer_payments', 'payment_type'],
                        ['customer_payments', 'invoice_id'],
                        ['customer_payments', 'status'],
                        ['trip_labours', 'labour_payment_id'],
                    ];
                    foreach ($checks as [$table, $column]):
                        $ok = SchemaCompat::hasColumn($table, $column);
                    ?>
                        <tr>
                            <td><code><?= e($table) ?></code></td>
                            <td><code><?= e($column) ?></code></td>
                            <td><span class="badge <?= $ok ? 'bg-success' : 'bg-danger' ?>"><?= $ok ? 'Present' : 'Missing' ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <?php if (!empty($h['financial_checks'])): ?>
    <div class="col-12">
        <div class="card border-<?= !empty($h['financial_ok']) ? 'success' : 'warning' ?>">
            <div class="card-header"><h6 class="mb-0">Financial Integrity</h6></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($h['financial_checks'] as $check): ?>
                <li class="list-group-item">
                    <span class="badge bg-<?= ($check['level'] ?? '') === 'critical' ? 'danger' : (($check['level'] ?? '') === 'high' ? 'warning text-dark' : 'secondary') ?>">
                        <?= e(strtoupper((string) ($check['level'] ?? 'info'))) ?>
                    </span>
                    <?= e($check['message'] ?? '') ?>
                    <?php if (!empty($check['repair'])): ?>
                    <br><small class="text-muted">Repair: <?= e($check['repair']) ?></small>
                    <?php endif; ?>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($h['pending_migrations'])): ?>
    <div class="col-12">
        <div class="card border-warning">
            <div class="card-header"><h6 class="mb-0">Pending Migration Files</h6></div>
            <ul class="list-group list-group-flush">
                <?php foreach ($h['pending_migrations'] as $m): ?>
                <li class="list-group-item"><code><?= e($m['migration_name']) ?></code></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</div>

<div class="mt-3">
    <a href="<?= url('settings') ?>" class="btn btn-outline-secondary"><i class="fas fa-arrow-left"></i> Settings</a>
    <a href="<?= url('settings/migrations') ?>" class="btn btn-outline-primary"><i class="fas fa-database"></i> Database Migrations</a>
</div>
