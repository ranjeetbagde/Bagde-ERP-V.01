<?php
/**
 * Bagde ERP — UI Component Helpers
 */

declare(strict_types=1);

class Ui
{
    public static function render(string $component, array $data = []): string
    {
        return View::partial('components/' . $component, $data);
    }

    /** Build table row actions */
    public static function rowActions(array $links): string
    {
        $html = '<div class="data-table__actions">';
        foreach ($links as $link) {
            $class = 'btn btn-sm btn-outline-' . ($link['variant'] ?? 'primary') . ' btn-icon';
            $title = !empty($link['title']) ? ' title="' . e($link['title']) . '"' : '';
            $html .= '<a href="' . base_url($link['url']) . '" class="' . $class . '"' . $title . '><i class="fas ' . e($link['icon'] ?? 'fa-eye') . '"></i></a>';
        }
        $html .= '</div>';
        return $html;
    }
}
