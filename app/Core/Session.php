<?php
/**
 * Session Management
 */

declare(strict_types=1);

class Session
{
    /** Start session with security settings */
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', '1');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_samesite', 'Strict');
            session_set_cookie_params([
                'lifetime' => SESSION_LIFETIME,
                'path'     => function_exists('app_cookie_path') ? app_cookie_path() : '/',
                'secure'   => request_is_https(),
                'httponly' => true,
                'samesite' => 'Strict',
            ]);
            session_start();
        }

        // Regenerate session ID periodically
        if (!isset($_SESSION['_created'])) {
            $_SESSION['_created'] = time();
        } elseif (time() - $_SESSION['_created'] > 1800) {
            session_regenerate_id(true);
            $_SESSION['_created'] = time();
        }
    }

    /** Set session value */
    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    /** Get session value */
    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    /** Check if session key exists */
    public static function has(string $key): bool
    {
        return isset($_SESSION[$key]);
    }

    /** Remove session key */
    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    /** Destroy session */
    public static function destroy(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    /** Flash message - set */
    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][$type] = $message;
    }

    /** Flash message - get and clear */
    public static function getFlash(string $type): ?string
    {
        $message = $_SESSION['_flash'][$type] ?? null;
        unset($_SESSION['_flash'][$type]);
        return $message;
    }

    /** Get all flash messages */
    public static function getAllFlash(): array
    {
        $flash = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flash;
    }
}
