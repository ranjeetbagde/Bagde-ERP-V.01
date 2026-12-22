<?php
/**
 * Authentication & Authorization
 */

declare(strict_types=1);

class Auth
{
    /** Attempt login with credentials */
    public static function attempt(string $email, string $password, bool $remember = false): bool
    {
        $user = Database::fetchOne(
            'SELECT * FROM users WHERE email = ? AND deleted_at IS NULL AND is_active = 1',
            [$email]
        );

        if (!$user || !password_verify($password, $user['password'])) {
            return false;
        }

        self::loginUser($user);

        if ($remember) {
            self::setRememberToken($user['id']);
        }

        // Update last login
        Database::update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);

        // Log activity
        ActivityLog::log($user['id'], 'login', 'User logged in');

        return true;
    }

    /** Set user session data */
    private static function loginUser(array $user): void
    {
        self::regenerate();
        Session::set('user_id', $user['id']);
        Session::set('user_name', $user['name']);
        Session::set('user_email', $user['email']);
        Session::set('user_role', $user['role']);
    }

    /** Regenerate session ID on login */
    private static function regenerate(): void
    {
        session_regenerate_id(true);
    }

    /** Set remember me cookie */
    private static function setRememberToken(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $expires = date('Y-m-d H:i:s', strtotime('+' . REMEMBER_COOKIE_DAYS . ' days'));

        Database::insert('remember_tokens', [
            'user_id'    => $userId,
            'token_hash' => $hash,
            'expires_at' => $expires,
        ]);

        setcookie(REMEMBER_COOKIE_NAME, $userId . ':' . $token, [
            'expires'  => strtotime($expires),
            'path'     => app_cookie_path(),
            'secure'   => request_is_https(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    /** Check remember me cookie */
    public static function checkRememberMe(): void
    {
        if (self::check() || !isset($_COOKIE[REMEMBER_COOKIE_NAME])) {
            return;
        }

        $raw = (string) ($_COOKIE[REMEMBER_COOKIE_NAME] ?? '');
        $parts = explode(':', $raw, 2);
        if (count($parts) !== 2 || !ctype_digit($parts[0]) || $parts[1] === '') {
            return;
        }

        [$userId, $token] = $parts;
        $hash = hash('sha256', $token);

        $record = Database::fetchOne(
            'SELECT rt.*, u.* FROM remember_tokens rt
             JOIN users u ON u.id = rt.user_id
             WHERE rt.user_id = ? AND rt.token_hash = ? AND rt.expires_at > NOW()
             AND u.deleted_at IS NULL AND u.is_active = 1',
            [(int) $userId, $hash]
        );

        if ($record) {
            self::loginUser($record);
        }
    }

    /** Check if user is logged in */
    public static function check(): bool
    {
        return Session::has('user_id');
    }

    /** Get current user ID */
    public static function id(): ?int
    {
        return Session::get('user_id');
    }

    /** Get current user data */
    public static function user(): ?array
    {
        if (!self::check()) {
            return null;
        }
        return Database::fetchOne('SELECT * FROM users WHERE id = ?', [self::id()]);
    }

    /** Get current user role */
    public static function role(): ?string
    {
        return Session::get('user_role');
    }

    /** Logout user */
    public static function logout(): void
    {
        if (self::check()) {
            ActivityLog::log(self::id(), 'logout', 'User logged out');
        }

        // Clear remember token
        if (isset($_COOKIE[REMEMBER_COOKIE_NAME])) {
            $raw = (string) $_COOKIE[REMEMBER_COOKIE_NAME];
            $parts = explode(':', $raw, 2);
            if (!empty($parts[0]) && ctype_digit($parts[0])) {
                Database::query('DELETE FROM remember_tokens WHERE user_id = ?', [(int) $parts[0]]);
            }
            setcookie(REMEMBER_COOKIE_NAME, '', time() - 3600, app_cookie_path());
        }

        Session::destroy();
    }

    /** Safe post-login redirect target from ?redirect= request URI (always a relative route). */
    public static function resolveRedirectTarget(?string $raw): string
    {
        return app_route_from_request_uri(trim((string) $raw));
    }

    /** Build login URL preserving intended destination (path-only redirect param). */
    public static function loginUrlWithRedirect(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $route = app_route_from_request_uri($uri);
        $login = url('login');
        return $login . (str_contains($login, '?') ? '&' : '?') . 'redirect=' . rawurlencode($route);
    }

    /** Require authenticated user with a valid active session */
    public static function requireLogin(): void
    {
        self::checkRememberMe();

        if (!self::check() || !self::sessionUserValid()) {
            $intended = $_SERVER['REQUEST_URI'] ?? '';
            LiveTrace::log('Auth', 'requireLogin failed', [
                'REQUEST_URI' => $intended,
                'GET'         => $_GET,
                'had_session' => self::check(),
            ]);
            Session::destroy();
            $target = self::loginUrlWithRedirect();
            LiveTrace::logRedirect('Auth', 'requireLogin', 149, $target, 'Session invalid or not logged in');
            header('Location: ' . $target);
            exit;
        }
    }

    /** Verify session user still exists and is active */
    private static function sessionUserValid(): bool
    {
        $userId = Session::get('user_id');
        if (!$userId) {
            return false;
        }

        $user = Database::fetchOne(
            'SELECT id FROM users WHERE id = ? AND deleted_at IS NULL AND is_active = 1',
            [(int) $userId]
        );

        return $user !== null;
    }

    /** Require guest (not logged in) */
    public static function requireGuest(): void
    {
        self::checkRememberMe();
        if (self::check()) {
            $target = self::resolveRedirectTarget($_GET['redirect'] ?? '');
            LiveTrace::log('Auth', 'requireGuest authenticated — redirecting away from login', [
                'redirect_param' => $_GET['redirect'] ?? null,
                'target'         => $target,
                'REQUEST_URI'    => $_SERVER['REQUEST_URI'] ?? '',
            ]);
            LiveTrace::logRedirect('Auth', 'requireGuest', 175, $target, 'Authenticated user hit guest route — resume intended URL or dashboard');
            RequestTrace::logRedirect(
                $target,
                __FILE__,
                175,
                'Auth::requireGuest() — authenticated user hit guest route'
            );
            RequestTrace::flush(302);
            header('Location: ' . url($target));
            exit;
        }
    }

    /** Require specific role(s) */
    public static function requireRole(array $roles): void
    {
        self::requireLogin();
        if (!in_array(self::role(), $roles, true)) {
            http_response_code(403);
            View::render('errors/403', [], 'main');
            exit;
        }
    }

    /** Check permission for current role */
    public static function hasPermission(string $permission): bool
    {
        $role = self::role();
        if (!$role) {
            return false;
        }

        // Admin has all permissions
        if ($role === 'admin') {
            return true;
        }

        $perm = Database::fetchOne(
            'SELECT id FROM role_permissions WHERE role = ? AND permission IN (' . implode(',', array_fill(0, count(self::permissionAliases($permission)), '?')) . ')',
            array_merge([$role], self::permissionAliases($permission))
        );

        return $perm !== null;
    }

    /** Permission aliases for backward compatibility after renames */
    private static function permissionAliases(string $permission): array
    {
        $aliases = [
            'documents.upload'   => ['documents.upload', 'documents.create'],
            'documents.download' => ['documents.download', 'documents.view'],
        ];

        return $aliases[$permission] ?? [$permission];
    }

    /** Get all permissions for a role */
    public static function getPermissions(string $role): array
    {
        if ($role === 'admin') {
            return ['*'];
        }
        return Database::fetchAll(
            'SELECT permission FROM role_permissions WHERE role = ?',
            [$role]
        );
    }

    /** Enforce route permission from config/permissions.php */
    public static function requirePermissionForRoute(string $handlerKey): void
    {
        if (!self::check()) {
            return;
        }

        static $map = null;
        if ($map === null) {
            $file = CONFIG_PATH . '/permissions.php';
            $map = file_exists($file) ? require $file : [];
        }

        $permission = $map[$handlerKey] ?? null;
        if ($permission === null) {
            return;
        }

        if (!self::hasPermission($permission)) {
            http_response_code(403);
            View::render('errors/403', ['message' => 'You do not have permission to access this page.'], 'main');
            exit;
        }
    }
}
