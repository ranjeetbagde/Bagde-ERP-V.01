<?php /** @var array $entries @var array|null $pagination @var string $action @var int $userId @var array $users */ ?>
<?php require __DIR__ . '/../_nav.php'; ?>
<?php require __DIR__ . '/_subnav.php'; ?>
<?php require __DIR__ . '/../_filter-bar.php'; ?>

<div class="card mb-3">
    <div class="card-body py-2">
        <form method="GET" action="<?= url('accounting/corrections/report') ?>" class="row g-2 align-items-end">
            <input type="hidden" name="period" value="custom">
            <input type="hidden" name="from" value="<?= e($from ?? '') ?>">
            <input type="hidden" name="to" value="<?= e($to ?? '') ?>">
            <input type="hidden" name="q" value="<?= e($search ?? '') ?>">
            <div class="col-md-3">
                <label class="form-label small mb-0">Action</label>
                <select name="action" class="form-select form-select-sm">
                    <option value="">All Actions</option>
                    <?php foreach (['edit','delete','reverse','lock','unlock'] as $a): ?>
                    <option value="<?= $a ?>" <?= ($action ?? '') === $a ? 'selected' : '' ?>><?= ucfirst($a) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-0">Performed By</label>
                <select name="user_id" class="form-select form-select-sm">
                    <option value="">All Users</option>
                    <?php foreach ($users ?? [] as $u): ?>
                    <option value="<?= $u['id'] ?>" <?= (int)($userId ?? 0) === (int)$u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-auto d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm">Filter</button>
                <a href="<?= url('accounting/corrections/report/export?' . http_build_query(array_filter([
                    'from' => $from ?? '', 'to' => $to ?? '', 'q' => $search ?? '', 'action' => $action ?? '', 'user_id' => $userId ?? 0, 'period' => 'custom',
                ]))) ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-file-csv"></i> Export CSV</a>
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-print"></i> Print</button>
            </div>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h5 class="mb-0">Accounting Correction Report</h5></div>
    <div class="card-body p-0">
        <table class="table mb-0">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Ledger</th>
                    <th>ID</th>
                    <th>Party</th>
                    <th>Action</th>
                    <th>Reason</th>
                    <th>By</th>
                    <th class="text-end">Old</th>
                    <th class="text-end">New</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($entries)): ?>
                <tr><td colspan="10" class="text-center text-muted py-4">No corrections in this period.</td></tr>
                <?php else: foreach ($entries as $e): ?>
                <tr>
                    <td><?= format_datetime($e['performed_at']) ?></td>
                    <td><?= e(ucfirst($e['ledger_type'])) ?></td>
                    <td>
                        <?php if ($e['ledger_type'] !== 'system' && (int)$e['ledger_id'] > 0): ?>
                        <a href="<?= base_url('accounting/corrections/' . $e['ledger_type'] . '/' . $e['ledger_id']) ?>">#<?= (int) $e['ledger_id'] ?></a>
                        <?php else: ?>—<?php endif; ?>
                    </td>
                    <td><?= e($e['party_name'] ?? '—') ?></td>
                    <td><?= e(ucfirst($e['action'])) ?></td>
                    <td><small><?= e($e['reason']) ?></small></td>
                    <td><?= e($e['user_name'] ?? '') ?></td>
                    <td class="text-end"><?= isset($e['old_amount']) ? format_money($e['old_amount']) : '—' ?></td>
                    <td class="text-end"><?= isset($e['new_amount']) ? format_money($e['new_amount']) : '—' ?></td>
                    <td><?= e($e['status_label'] ?? '') ?></td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../_pagination.php'; ?>
