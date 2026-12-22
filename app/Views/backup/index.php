<div class="row g-4">
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h5><i class="fas fa-database"></i> Create Backup</h5></div>
            <div class="card-body">
                <p class="text-muted">Create a full database backup. Backups are stored securely on the server.</p>
                <form method="POST" action="<?= base_url('backup/create') ?>">
                    <?= CSRF::field() ?>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-download"></i> Create Backup Now</button>
                </form>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header"><h5><i class="fas fa-upload"></i> Restore Backup</h5></div>
            <div class="card-body">
                <div class="alert alert-warning"><i class="fas fa-exclamation-triangle"></i> Restoring will overwrite current data. Proceed with caution.</div>
                <form method="POST" action="<?= base_url('backup/restore') ?>">
                    <?= CSRF::field() ?>
                    <div class="mb-3">
                        <label class="form-label">Select Server Backup</label>
                        <select name="backup_file" class="form-select" required>
                            <option value="">Choose backup file...</option>
                            <?php foreach ($backups ?? [] as $b): ?>
                            <option value="<?= e($b['filename']) ?>"><?= e($b['filename']) ?> (<?= format_datetime($b['created'] ?? null) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-check mb-3">
                        <input type="checkbox" name="confirm_restore" class="form-check-input" id="confirm_restore" required>
                        <label class="form-check-label" for="confirm_restore">I understand this will replace all current data</label>
                    </div>
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Are you sure? This cannot be undone.')"><i class="fas fa-upload"></i> Restore Selected Backup</button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-6">
        <div class="card">
            <div class="card-header"><h5>Available Backups</h5></div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead><tr><th>File</th><th>Size</th><th>Date</th><th class="text-end">Actions</th></tr></thead>
                    <tbody>
                        <?php if (empty($backups)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-4">No backups yet.</td></tr>
                        <?php else: foreach ($backups as $b): ?>
                        <tr>
                            <td><code><?= e($b['filename']) ?></code></td>
                            <td><?= e(round(($b['size'] ?? 0) / 1024, 1)) ?> KB</td>
                            <td><?= format_datetime($b['created'] ?? null) ?></td>
                            <td class="text-end">
                                <a href="<?= base_url('backup/download/' . urlencode($b['filename'])) ?>" class="btn btn-sm btn-outline-primary"><i class="fas fa-download"></i></a>
                            </td>
                        </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
