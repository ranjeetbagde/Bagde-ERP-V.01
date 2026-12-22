<div class="action-bar">
    <div><a href="<?= base_url('settings') ?>" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left"></i> Settings</a></div>
    <button type="button" class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#userModal"><i class="fas fa-plus"></i> Add User</button>
</div>

<div class="card">
    <div class="card-header"><h5><i class="fas fa-users-cog"></i> Users</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Last Login</th><th class="text-end">Actions</th></tr></thead>
            <tbody>
                <?php if (empty($users)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No users.</td></tr>
                <?php else: foreach ($users as $u): ?>
                <tr>
                    <td><?= e($u['name']) ?></td>
                    <td><?= e($u['email']) ?></td>
                    <td><span class="badge badge-default"><?= e(ucfirst($u['role'])) ?></span></td>
                    <td><?= status_badge(!empty($u['is_active']) ? 'active' : 'inactive') ?></td>
                    <td><?= format_datetime($u['last_login'] ?? null) ?></td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="editUser(<?= htmlspecialchars(json_encode($u), ENT_QUOTES) ?>)"><i class="fas fa-edit"></i></button>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="<?= base_url('settings/users/store') ?>" id="userForm">
                <?= CSRF::field() ?>
                <div class="modal-header"><h5 class="modal-title" id="userModalTitle">Add User</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                <div class="modal-body">
                    <input type="hidden" name="user_id" id="user_id">
                    <div class="mb-3"><label class="form-label">Name</label><input type="text" name="name" id="user_name" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" id="user_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Password</label><input type="password" name="password" id="user_password" class="form-control"><small class="text-muted">Leave blank to keep current (edit mode)</small></div>
                    <div class="mb-3">
                        <label class="form-label">Role</label>
                        <select name="role" id="user_role" class="form-select">
                            <option value="admin">Admin</option>
                            <option value="manager">Manager</option>
                            <option value="accountant">Accountant</option>
                            <option value="operator">Operator</option>
                            <option value="viewer">Viewer</option>
                        </select>
                    </div>
                    <div class="form-check">
                        <input type="checkbox" name="is_active" class="form-check-input" id="user_active" checked>
                        <label class="form-check-label" for="user_active">Active</label>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save User</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$pageScripts = <<<'JS'
<script>
function editUser(u) {
    document.getElementById('userModalTitle').textContent = 'Edit User';
    document.getElementById('userForm').action = routeUrl('settings/users/' + u.id + '/update');
    document.getElementById('user_id').value = u.id;
    document.getElementById('user_name').value = u.name;
    document.getElementById('user_email').value = u.email;
    document.getElementById('user_role').value = u.role;
    document.getElementById('user_active').checked = u.is_active == 1;
    document.getElementById('user_password').required = false;
    new bootstrap.Modal(document.getElementById('userModal')).show();
}
</script>
JS;
?>
