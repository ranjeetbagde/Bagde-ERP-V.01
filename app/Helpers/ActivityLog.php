<?php
/**
 * Activity Log Helper
 */

declare(strict_types=1);

class ActivityLog
{
    /** Log user activity */
    public static function log(?int $userId, string $action, string $description, ?string $module = null, ?int $recordId = null): void
    {
        Database::insert('activity_logs', [
            'user_id'     => $userId,
            'action'      => $action,
            'description' => $description,
            'module'      => $module,
            'record_id'   => $recordId,
            'ip_address'  => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent'  => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255),
        ]);
    }

    /** Get recent activity logs */
    public static function recent(int $limit = 50): array
    {
        return Database::fetchAll(
            'SELECT al.*, u.name as user_name FROM activity_logs al
             LEFT JOIN users u ON u.id = al.user_id
             ORDER BY al.created_at DESC LIMIT ?',
            [$limit]
        );
    }
}
