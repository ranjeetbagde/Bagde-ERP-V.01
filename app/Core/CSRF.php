<?php
/**
 * CSRF Protection
 */

declare(strict_types=1);

class CSRF
{
    /** Generate CSRF token */
    public static function generate(): string
    {
        if (!Session::has(CSRF_TOKEN_NAME)) {
            Session::set(CSRF_TOKEN_NAME, bin2hex(random_bytes(32)));
        }
        return Session::get(CSRF_TOKEN_NAME);
    }

    /** Validate CSRF token */
    public static function validate(string $token): bool
    {
        $stored = Session::get(CSRF_TOKEN_NAME, '');
        if (empty($stored) || empty($token)) {
            return false;
        }
        return hash_equals($stored, $token);
    }

    /** Output hidden input field */
    public static function field(): string
    {
        $token = self::generate();
        return '<input type="hidden" name="' . CSRF_TOKEN_NAME . '" value="' . htmlspecialchars($token) . '">';
    }
}
