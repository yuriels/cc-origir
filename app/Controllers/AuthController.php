<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\Auth;
use Origir\CC\Csrf;
use Origir\CC\Database;
use Origir\CC\RateLimiter;

final class AuthController
{
    public function showLogin(): void
    {
        if (Auth::check()) {
            redirect(route_url('/admin'));
        }
        render('auth/login', [
            'pageTitle' => '控制台登录 · ' . setting('site_name', CC_NAME),
            'error' => $_SESSION['_login_error'] ?? null,
            'username' => (string) ($_SESSION['_login_username'] ?? ''),
        ], 'layouts/auth');
        unset($_SESSION['_login_error'], $_SESSION['_login_username']);
    }

    public function login(): void
    {
        if (Auth::check()) {
            redirect(route_url('/admin'));
        }
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        if (!Csrf::check()) {
            $this->fail('页面校验已过期，请刷新后重新登录。', $username);
        }
        $bucket = 'login:' . client_ip();
        if (RateLimiter::hits($bucket) >= 8) {
            $this->fail('登录尝试过于频繁，请 15 分钟后再试。', $username);
        }
        $admin = Database::fetch('SELECT id, password_hash FROM admins WHERE username = ?', [$username]);
        if ($admin === null || !password_verify($password, (string) $admin['password_hash'])) {
            RateLimiter::hit($bucket, 900);
            app_log('admin login failed', ['username' => $username, 'ip' => client_ip()]);
            $this->fail('用户名或密码不正确。', $username);
        }
        RateLimiter::clear($bucket);
        Auth::login((int) $admin['id']);
        flash('success', '欢迎回来，' . $username . '。');
        redirect(route_url('/admin'));
    }

    public function logout(): void
    {
        if (!Csrf::check()) {
            redirect(route_url('/admin'));
        }
        Auth::logout();
        start_session();
        flash('success', '已退出登录。');
        redirect(route_url('/admin/login'));
    }

    private function fail(string $message, string $username): never
    {
        $_SESSION['_login_error'] = $message;
        $_SESSION['_login_username'] = $username;
        redirect(route_url('/admin/login'));
    }
}
