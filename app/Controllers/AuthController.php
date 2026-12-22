<?php
/**
 * Auth Controller - Login, Logout, Password Reset
 */

declare(strict_types=1);

class AuthController extends Controller
{
    /** Show login form */
    public function loginForm(): void
    {
        $this->view('auth/login', [
            'redirect' => $_GET['redirect'] ?? '',
        ], 'guest');
    }

    /** Process login */
    public function login(): void
    {
        $redirect = $_POST['redirect'] ?? $_GET['redirect'] ?? '';

        if (!$this->validateCsrf()) {
            Session::flash('error', 'Invalid request. Please try again.');
            $this->redirect('login' . ($redirect ? '?redirect=' . rawurlencode($redirect) : ''));
        }

        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $remember = isset($_POST['remember']);

        if (empty($email) || empty($password)) {
            Session::flash('error', 'Email and password are required.');
            $this->redirect('login' . ($redirect ? '?redirect=' . rawurlencode($redirect) : ''));
        }

        if (Auth::attempt($email, $password, $remember)) {
            $target = Auth::resolveRedirectTarget($redirect);
            LiveTrace::log('AuthController', 'login success redirect', [
                'redirect_param' => $redirect,
                'target'         => $target,
                'app_url'        => app_url(),
                'http_host'      => $_SERVER['HTTP_HOST'] ?? '',
            ]);
            $this->redirect($target);
        }

        Session::flash('error', 'Invalid email or password.');
        $this->redirect('login' . ($redirect ? '?redirect=' . rawurlencode($redirect) : ''));
    }

    /** Logout */
    public function logout(): void
    {
        Auth::logout();
        $this->redirect('login');
    }

    /** Show forgot password form */
    public function forgotForm(): void
    {
        $this->view('auth/forgot-password', [], 'guest');
    }

    /** Send password reset link */
    public function forgotPassword(): void
    {
        if (!$this->validateCsrf()) {
            Session::flash('error', 'Invalid request.');
            $this->redirect('forgot-password');
        }

        $email = trim($_POST['email'] ?? '');
        $user = Database::fetchOne('SELECT id FROM users WHERE email = ? AND deleted_at IS NULL', [$email]);

        if ($user) {
            $token = bin2hex(random_bytes(32));
            Database::update('users', [
                'reset_token'   => hash('sha256', $token),
                'reset_expires' => date('Y-m-d H:i:s', strtotime('+1 hour')),
            ], 'id = ?', [$user['id']]);

            // In production, send email with reset link
            Session::flash('success', 'If the email exists, a reset link has been sent.');
        } else {
            Session::flash('success', 'If the email exists, a reset link has been sent.');
        }

        $this->redirect('login');
    }

    /** Show reset password form */
    public function resetForm(string $token): void
    {
        $this->view('auth/reset-password', ['token' => $token], 'guest');
    }

    /** Process password reset */
    public function resetPassword(): void
    {
        if (!$this->validateCsrf()) {
            Session::flash('error', 'Invalid request.');
            $this->redirect('login');
        }

        $token = $_POST['token'] ?? '';
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['password_confirm'] ?? '';

        if ($password !== $confirm || strlen($password) < 6) {
            Session::flash('error', 'Passwords must match and be at least 6 characters.');
            $this->redirect('reset-password/' . $token);
        }

        $hash = hash('sha256', $token);
        $user = Database::fetchOne(
            'SELECT id FROM users WHERE reset_token = ? AND reset_expires > NOW() AND deleted_at IS NULL',
            [$hash]
        );

        if (!$user) {
            Session::flash('error', 'Invalid or expired reset link.');
            $this->redirect('login');
        }

        Database::update('users', [
            'password'      => password_hash($password, PASSWORD_DEFAULT),
            'reset_token'   => null,
            'reset_expires' => null,
        ], 'id = ?', [$user['id']]);

        Session::flash('success', 'Password reset successfully. Please login.');
        $this->redirect('login');
    }
}
