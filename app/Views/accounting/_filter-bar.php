<?php
/** @var array $filters @var string $accountRoute @var string $accountPage */
$route = $accountRoute ?? 'accounting';
$period = $filters['period'] ?? 'this_month';
$from = $filters['from'] ?? date('Y-m-01');
$to = $filters['to'] ?? date('Y-m-d');
$search = $filters['search'] ?? '';
$presets = [
    'today'          => 'Today',
    'yesterday'      => 'Yesterday',
    'this_week'      => 'This Week',
    'this_month'     => 'This Month',
    'financial_year' => 'Financial Year',
    'custom'         => 'Custom Date',
];
$baseQuery = static function (string $preset, array $extra = []) use ($route, $search): string {
    $params = array_merge(['period' => $preset, 'page' => 1], $extra);
    if ($search !== '') {
        $params['q'] = $search;
    }
    return url($route . '?' . http_build_query($params));
};
?>
<div class="card mb-3">
    <div class="card-body py-3">
        <div class="d-flex flex-wrap gap-1 mb-3">
            <?php foreach ($presets as $key => $label): ?>
            <a href="<?= e($baseQuery($key)) ?>"
               class="btn btn-sm <?= $period === $key ? 'btn-primary' : 'btn-outline-primary' ?>">
                <?= e($label) ?>
            </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="<?= url($route) ?>" class="row g-2 align-items-end">
            <?= report_route_hidden_input($route) ?>
            <div class="col-md-2">
                <label class="form-label small mb-0">From</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-0">To</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>">
            </div>
            <?php if (($accountPage ?? '') === 'day-book'): ?>
            <div class="col-md-2">
                <label class="form-label small mb-0">Day Book Date</label>
                <input type="date" name="date" class="form-control form-control-sm" value="<?= e($date ?? $from) ?>">
            </div>
            <?php endif; ?>
            <div class="col-md-3">
                <label class="form-label small mb-0">Search</label>
                <input type="text" name="q" class="form-control form-control-sm" value="<?= e($search) ?>" placeholder="Reference, customer, description…">
            </div>
            <input type="hidden" name="period" value="custom">
            <div class="col-md-auto d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary btn-sm"><i class="fas fa-filter"></i> Apply</button>
                <a href="<?= url($route) ?>" class="btn btn-outline-secondary btn-sm">Reset</a>
                <?php if (can('reports.export')): ?>
                <a href="<?= url('accounting/export/' . ($accountPage ?? 'overview') . '?' . http_build_query(array_filter([
                    'from' => $from,
                    'to' => $to,
                    'q' => $search,
                    'period' => 'custom',
                    'date' => $date ?? null,
                ]))) ?>" class="btn btn-outline-success btn-sm"><i class="fas fa-file-excel"></i> Export Excel</a>
                <?php endif; ?>
                <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm no-print"><i class="fas fa-file-pdf"></i> Export PDF</button>
            </div>
        </form>
    </div>
</div>
