<?php /** @var array|null $pagination @var string $accountRoute @var array $filters */ ?>
<?php if (!empty($pagination) && ($pagination['total_pages'] ?? 1) > 1): ?>
<nav class="mt-3" aria-label="Accounting pagination">
    <ul class="pagination pagination-sm mb-0">
        <?php
        $page = (int) ($pagination['page'] ?? 1);
        $totalPages = (int) ($pagination['total_pages'] ?? 1);
        $query = array_filter([
            'from'   => $filters['from'] ?? null,
            'to'     => $filters['to'] ?? null,
            'period' => $filters['period'] ?? 'custom',
            'q'      => ($filters['search'] ?? '') !== '' ? $filters['search'] : null,
            'date'   => $_GET['date'] ?? null,
        ]);
        ?>
        <?php if ($page > 1): ?>
        <li class="page-item">
            <a class="page-link" href="<?= url(($accountRoute ?? 'accounting') . '?' . http_build_query(array_merge($query, ['page' => $page - 1]))) ?>">Previous</a>
        </li>
        <?php endif; ?>
        <li class="page-item disabled"><span class="page-link">Page <?= $page ?> of <?= $totalPages ?></span></li>
        <?php if ($page < $totalPages): ?>
        <li class="page-item">
            <a class="page-link" href="<?= url(($accountRoute ?? 'accounting') . '?' . http_build_query(array_merge($query, ['page' => $page + 1]))) ?>">Next</a>
        </li>
        <?php endif; ?>
    </ul>
</nav>
<?php endif; ?>
