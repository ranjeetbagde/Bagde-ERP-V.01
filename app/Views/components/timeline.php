<?php

/** @var array $items — step/title, date/meta, status, actions? (array of label+url+class) */

?>

<div class="ui-timeline">

    <?php foreach ($items as $item):

        $status = $item['status'] ?? 'done';

        $title = $item['step'] ?? $item['title'] ?? '';

        $meta = $item['date'] ?? $item['meta'] ?? '';

        $actions = $item['actions'] ?? [];

    ?>

    <div class="ui-timeline__item <?= e($status) ?>">

        <div class="ui-timeline__dot"></div>

        <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">

            <div class="flex-grow-1">

                <div class="ui-timeline__title"><?= e($title) ?></div>

                <?php if ($meta): ?><div class="ui-timeline__meta"><?= e($meta) ?></div><?php endif; ?>

                <?php if (!empty($item['body'])): ?><div class="ui-timeline__body"><?= e($item['body']) ?></div><?php endif; ?>

            </div>

            <div class="d-flex flex-wrap gap-1 align-items-center justify-content-end">

                <?php if (!empty($actions)): ?>

                    <?php foreach ($actions as $action):

                        if (!empty($action['form'])):

                            echo $action['form'];

                            continue;

                        endif;

                        $url = $action['url'] ?? $action['link'] ?? '';

                        if (!$url) continue;

                        $class = $action['class'] ?? 'btn btn-sm btn-outline-primary';

                        $target = !empty($action['target']) ? ' target="' . e($action['target']) . '"' : '';

                    ?>

                    <a href="<?= str_starts_with($url, 'http') ? e($url) : base_url($url) ?>" class="<?= e($class) ?>"<?= $target ?>><?= e($action['label'] ?? 'Open') ?></a>

                    <?php endforeach; ?>

                <?php elseif ($status === 'done'): ?>

                <span class="badge badge-completed">Done</span>

                <?php elseif ($status === 'pending' && !empty($item['link'])): ?>

                <a href="<?= base_url($item['link']) ?>" class="btn btn-sm btn-outline-warning">Action</a>

                <?php elseif ($status === 'pending'): ?>

                <span class="badge badge-pending">Pending</span>

                <?php elseif (!empty($item['link'])): ?>

                <a href="<?= base_url($item['link']) ?>" class="btn btn-sm btn-outline-secondary">Open</a>

                <?php endif; ?>

            </div>

        </div>

    </div>

    <?php endforeach; ?>

</div>

