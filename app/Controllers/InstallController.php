<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\Auth;
use Origir\CC\Csrf;
use Origir\CC\Installer;
use Origir\CC\Requirements;
use Throwable;

final class InstallController
{
    public function handle(string $method, string $path): void
    {
        if (is_installed()) {
            redirect(route_url('/'));
        }
        if (has_partial_install()) {
            http_response_code(500);
            render('errors/500', ['pageTitle' => '安装未完成 · ' . CC_NAME, 'detail' => '检测到 config/config.php 存在但 install.lock 缺失，请检查权限或清理未完成的安装文件。'], 'layouts/plain');
            return;
        }
        if ($path === '/setup' && $method === 'GET') {
            $this->index();
            return;
        }
        if ($path === '/setup' && $method === 'POST') {
            $this->submit();
            return;
        }
        http_response_code(404);
        render('errors/404', ['pageTitle' => '页面不存在 · ' . CC_NAME], 'layouts/plain');
    }

    private function index(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures();
        $old = [
            'site_name' => CC_NAME,
            'site_url' => detect_site_url(),
            'site_description' => '面向国内网络环境的 GitHub Releases 更新检测与校验节点。',
            'username' => 'admin',
        ];
        render('install/index', [
            'pageTitle' => '安装向导 · ' . CC_NAME,
            'checks' => $checks,
            'failures' => $failures,
            'errors' => [],
            'old' => $old,
        ], 'layouts/auth');
    }

    private function submit(): void
    {
        $checks = Requirements::checks();
        $failures = Requirements::failures();
        $old = [
            'site_name' => trim((string) ($_POST['site_name'] ?? CC_NAME)),
            'site_url' => rtrim(trim((string) ($_POST['site_url'] ?? '')), '/'),
            'site_description' => trim((string) ($_POST['site_description'] ?? '')),
            'username' => trim((string) ($_POST['username'] ?? 'admin')),
        ];
        $errors = [];
        if (!Csrf::check()) {
            $errors['_form'] = '页面已过期，请刷新后重新提交。';
        }
        if ($failures !== []) {
            $errors['_form'] = '请先解决环境检查中未通过的项目。';
        }
        if ($old['site_name'] === '' || mb_strlen($old['site_name'], 'UTF-8') > 60) {
            $errors['site_name'] = '站点名称需为 1–60 个字符。';
        }
        if (!filter_var($old['site_url'], FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $old['site_url'])) {
            $errors['site_url'] = '请填写完整的站点地址，例如 https://cc.example.com。';
        }
        if (mb_strlen($old['site_description'], 'UTF-8') > 200) {
            $errors['site_description'] = '站点描述不能超过 200 个字符。';
        }
        if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $old['username'])) {
            $errors['username'] = '管理员用户名需为 3–20 位字母、数字或下划线。';
        }
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['password_confirm'] ?? '');
        if (strlen($password) < 10) {
            $errors['password'] = '管理员密码至少需要 10 位字符。';
        } elseif (strlen($password) > 72) {
            $errors['password'] = '管理员密码不能超过 72 个字节。';
        } elseif ($password !== $confirm) {
            $errors['password_confirm'] = '两次输入的密码不一致。';
        }

        if ($errors !== []) {
            http_response_code(422);
            render('install/index', [
                'pageTitle' => '安装向导 · ' . CC_NAME,
                'checks' => $checks,
                'failures' => $failures,
                'errors' => $errors,
                'old' => $old,
            ], 'layouts/auth');
            return;
        }
        try {
            $result = Installer::install([
                'site_name' => $old['site_name'],
                'site_url' => $old['site_url'],
                'site_description' => $old['site_description'] !== '' ? $old['site_description'] : '面向国内网络环境的 GitHub Releases 更新检测与校验节点。',
            ], $old['username'], $password);
            Auth::login((int) $result['admin_id']);
            flash('success', '安装完成。接下来添加第一个要同步的 GitHub 仓库。');
            redirect(route_url('/admin'));
        } catch (Throwable $e) {
            http_response_code(500);
            $errors['_form'] = $e->getMessage();
            render('install/index', [
                'pageTitle' => '安装向导 · ' . CC_NAME,
                'checks' => $checks,
                'failures' => $failures,
                'errors' => $errors,
                'old' => $old,
            ], 'layouts/auth');
        }
    }
}
