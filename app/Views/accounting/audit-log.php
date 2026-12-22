<?php /** @var array $entries @var array|null $pagination */ ?>
<?php require __DIR__ . '/_nav.php'; ?>
<?php require __DIR__ . '/_filter-bar.php'; ?>

<div class="card">
    <div class="card-header"><h5 class="mb-0"><i class="fas fa-clipboard-list"></i> Audit Log</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Date</th><th>User</th><th>Module</th><th>Action</th><th>Description</th></tr></thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4">No accounting records found</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_datetime($e['created_at']) ?></td>
                    <td><?= e($e['user_name'] ?? 'System') ?></td>
                    <td><?= e($e['module'] ?? '-') ?></td>
                    <td><?= e($e['action'] ?? '-') ?></td>
                    <td><?= e($e['description'] ?? '-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
