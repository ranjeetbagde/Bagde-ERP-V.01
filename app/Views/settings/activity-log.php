<div class="action-bar">
    <div><a href="<?= base_url('settings') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Settings</a></div>
    <form method="GET" action="<?= base_url('settings/activity-log') ?>" class="d-flex gap-2 align-items-end">
        <?= report_route_hidden_input('settings/activity-log') ?>
        <div><label class="form-label small mb-0">From</label><input type="date" name="from" class="form-control form-control-sm" value="<?= e($from ?? '') ?>"></div>
        <div><label class="form-label small mb-0">To</label><input type="date" name="to" class="form-control form-control-sm" value="<?= e($to ?? '') ?>"></div>
        <select name="action" class="form-select form-select-sm">
            <option value="">All Actions</option>
            <?php foreach (['create','update','delete','login','logout'] as $act): ?>
            <option value="<?= $act ?>" <?= ($action ?? '') === $act ? 'selected' : '' ?>><?= ucfirst($act) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary btn-sm">Filter</button>
    </form>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-history"></i> Activity Log</h5></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr><th>Date/Time</th><th>User</th><th>Action</th><th>Description</th><th>Module</th></tr></thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No activity logged.</td></tr>
                <?php else: foreach ($logs as $log): ?>
                <tr>
                    <td class="text-nowrap"><?= format_datetime($log['created_at']) ?></td>
                    <td><?= e($log['user_name'] ?? 'System') ?></td>
                    <td><span class="badge badge-default"><?= e(ucfirst($log['action'])) ?></span></td>
                    <td><?= e($log['description']) ?></td>
                    <td><?= e($log['module'] ?? '-') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php if (!empty($pagination['total_pages']) && $pagination['total_pages'] > 1): ?>
    <?= pagination((int) $pagination['page'], (int) $pagination['total_pages'], 'activity-log') ?>
<?php endif; ?>
