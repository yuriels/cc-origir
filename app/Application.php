<?php
declare(strict_types=1);

namespace Origir\CC;

use Origir\CC\Controllers\AdminController;
use Origir\CC\Controllers\ApiController;
use Origir\CC\Controllers\AuthController;
use Origir\CC\Controllers\DownloadController;
use Origir\CC\Controllers\InstallController;
use Origir\CC\Controllers\PublicController;
use Throwable;

final class Application
{
    public function __construct(private string $nonce)
    {
    }

    public function run(): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $path = $this->resolvePath();

        try {
            if ($path === '/__rewrite_check') {
                header('Content-Type: text/plain; charset=utf-8');
                header('Cache-Control: no-store');
                echo 'origir-cc-rewrite-ok';
                return;
            }
            if (!is_installed()) {
                if ($path === '/setup' || $path === '/install') {
                    (new InstallController())->handle($method, '/setup');
                    return;
                }
                if (str_starts_with($path, '/api/') || str_starts_with($path, '/repos/')) {
                    json_error('服务尚未完成安装，请先访问 /setup。', 503);
                }
                redirect(install_url('/setup'));
            }
            $this->registerScheduledSync($path);
            $this->dispatch($method, $path);
        } catch (Throwable $e) {
            $this->handleException($e, $path);
        }
    }

    /**
     * 在页面响应结束后按后台设置执行到期的定时同步（无服务器 cron 时也可工作）。
     */
    private function registerScheduledSync(string $path): void
    {
        if (PHP_SAPI === 'cli') {
            return;
        }
        if (str_starts_with($path, '/api/') || str_starts_with($path, '/repos/') || str_starts_with($path, '/download/')) {
            return;
        }
        register_shutdown_function(static function (): void {
            try {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    session_write_close();
                }
                if (!SyncService::scheduledSyncDue()) {
                    return;
                }
                ignore_user_abort(true);
                if (function_exists('fastcgi_finish_request')) {
                    @fastcgi_finish_request();
                } else {
                    while (ob_get_level() > 0) {
                        @ob_end_flush();
                    }
                    @flush();
                }
                @set_time_limit(0);
                SyncService::runScheduledSyncIfDue();
            } catch (Throwable $e) {
                app_log('scheduled sync hook failed', ['error' => $e->getMessage()]);
            }
        });
    }

    private function resolvePath(): string
    {
        $r = $_GET['r'] ?? null;
        if (is_string($r) && $r !== '') {
            $decoded = parse_url($r, PHP_URL_PATH);
            $path = '/' . trim((string) $decoded, '/');
            return $path === '/' ? '/' : $path;
        }
        $uri = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        $uri = '/' . ltrim($uri, '/');
        $base = app_base_path();
        if ($base !== '' && ($uri === $base || str_starts_with($uri, $base . '/'))) {
            $uri = substr($uri, strlen($base));
        }
        $path = '/' . trim($uri, '/');
        if ($path === '/' || $path === '/index.php') {
            return '/';
        }
        return $path;
    }

    private function dispatch(string $method, string $path): void
    {
        if ($method === 'OPTIONS' && (str_starts_with($path, '/api/') || str_starts_with($path, '/repos/') || str_starts_with($path, '/download/'))) {
            (new ApiController())->options();
            return;
        }

        if ($path === '/' && $method === 'GET') {
            (new PublicController())->home();
            return;
        }
        if ($path === '/docs' && $method === 'GET') {
            (new PublicController())->docs();
            return;
        }
        if ($path === '/station' && $method === 'GET') {
            (new PublicController())->station();
            return;
        }
        if (preg_match('~^/p/([^/]+)$~', $path, $m) && $method === 'GET') {
            (new PublicController())->project(rawurldecode($m[1]));
            return;
        }

        // 管理后台登录
        if ($path === '/admin/login') {
            $controller = new AuthController();
            if ($method === 'GET') {
                $controller->showLogin();
                return;
            }
            if ($method === 'POST') {
                $controller->login();
                return;
            }
        }
        if ($path === '/admin/logout' && $method === 'POST') {
            (new AuthController())->logout();
            return;
        }

        // 管理后台
        if ($path === '/admin' && $method === 'GET') {
            (new AdminController())->dashboard();
            return;
        }
        if ($path === '/admin/logs' && $method === 'GET') {
            (new AdminController())->logs();
            return;
        }
        if ($path === '/admin/settings' && $method === 'GET') {
            (new AdminController())->settings();
            return;
        }
        if ($path === '/admin/sync-all' && $method === 'POST') {
            (new AdminController())->syncAll();
            return;
        }
        if ($path === '/admin/verify-all' && $method === 'POST') {
            (new AdminController())->verifyAll();
            return;
        }
        if ($path === '/admin/projects/create' && $method === 'POST') {
            (new AdminController())->createProject();
            return;
        }
        if ($path === '/admin/settings/update' && $method === 'POST') {
            (new AdminController())->updateSettings();
            return;
        }
        if ($path === '/admin/settings/password' && $method === 'POST') {
            (new AdminController())->updatePassword();
            return;
        }
        if ($path === '/admin/settings/schedule' && $method === 'POST') {
            (new AdminController())->updateSchedule();
            return;
        }
        if ($path === '/admin/station' && $method === 'GET') {
            (new AdminController())->stationSource();
            return;
        }
        if ($path === '/admin/station/update' && $method === 'POST') {
            (new AdminController())->updateStationSource();
            return;
        }
        if ($path === '/admin/station/projects/create' && $method === 'POST') {
            (new AdminController())->createExternalProject();
            return;
        }
        if ($path === '/admin/sources' && $method === 'GET') {
            (new AdminController())->sources();
            return;
        }
        if ($path === '/admin/sources/create' && $method === 'POST') {
            (new AdminController())->createSource();
            return;
        }
        if (preg_match('~^/admin/sources/(\d+)$~', $path, $m) && $method === 'GET') {
            (new AdminController())->source((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/sources/(\d+)/token$~', $path, $m) && $method === 'POST') {
            (new AdminController())->updateSourceToken((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/sources/(\d+)/import$~', $path, $m) && $method === 'POST') {
            (new AdminController())->importSourceProject((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/sources/(\d+)/sync$~', $path, $m) && $method === 'POST') {
            (new AdminController())->syncSource((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/sources/(\d+)/delete$~', $path, $m) && $method === 'POST') {
            (new AdminController())->deleteSource((int) $m[1]);
            return;
        }
        if ($path === '/admin/system' && $method === 'GET') {
            (new AdminController())->system();
            return;
        }
        if ($path === '/admin/system/check' && $method === 'POST') {
            (new AdminController())->checkSystem();
            return;
        }
        if ($path === '/admin/system/update' && $method === 'POST') {
            (new AdminController())->applySystemUpdate();
            return;
        }
        if ($path === '/admin/system/upload' && $method === 'POST') {
            (new AdminController())->uploadSystemUpdate();
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/categories/create$~', $path, $m) && $method === 'POST') {
            (new AdminController())->createCategory((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/categories/(\d+)/delete$~', $path, $m) && $method === 'POST') {
            (new AdminController())->deleteCategory((int) $m[1], (int) $m[2]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/assets/(\d+)/category$~', $path, $m) && $method === 'POST') {
            (new AdminController())->setAssetCategory((int) $m[1], (int) $m[2]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)$~', $path, $m) && $method === 'GET') {
            (new AdminController())->project((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/update$~', $path, $m) && $method === 'POST') {
            (new AdminController())->updateProject((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/sync$~', $path, $m) && $method === 'POST') {
            (new AdminController())->syncProject((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/verify$~', $path, $m) && $method === 'POST') {
            (new AdminController())->verifyProject((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/upload$~', $path, $m) && $method === 'POST') {
            (new AdminController())->uploadPackage((int) $m[1]);
            return;
        }
        if (preg_match('~^/admin/projects/(\d+)/delete$~', $path, $m) && $method === 'POST') {
            (new AdminController())->deleteProject((int) $m[1]);
            return;
        }

        // 下载镜像与校验文件
        if (($method === 'GET' || $method === 'HEAD') && preg_match('~^/download/([^/]+)/([^/]+)/([^/]+)$~', $path, $m)) {
            (new DownloadController())->download(rawurldecode($m[1]), rawurldecode($m[2]), rawurldecode($m[3]));
            return;
        }

        // 规范化 JSON API
        if ($method === 'GET' || $method === 'HEAD') {
            $api = new ApiController();
            if ($path === '/api/v1/health') {
                $api->health();
                return;
            }
            if ($path === '/api/v1/projects') {
                $api->projects();
                return;
            }
            if ($path === '/api/v1/station') {
                $api->stationIndex();
                return;
            }
            if (preg_match('~^/api/v1/station/projects/([^/]+)$~', $path, $m)) {
                $api->stationProject(rawurldecode($m[1]));
                return;
            }
            if (preg_match('~^/api/v1/projects/([^/]+)/latest$~', $path, $m)) {
                $api->latest(rawurldecode($m[1]));
                return;
            }
            if (preg_match('~^/api/v1/projects/([^/]+)/releases/([^/]+)$~', $path, $m)) {
                $api->releaseByTag(rawurldecode($m[1]), rawurldecode($m[2]));
                return;
            }
            if (preg_match('~^/api/v1/projects/([^/]+)/releases$~', $path, $m)) {
                $api->releases(rawurldecode($m[1]));
                return;
            }
            if (preg_match('~^/api/v1/projects/([^/]+)$~', $path, $m)) {
                $api->project(rawurldecode($m[1]));
                return;
            }
            if (preg_match('~^/repos/([^/]+)/([^/]+)/releases/latest$~', $path, $m)) {
                $api->githubLatest(rawurldecode($m[1]), rawurldecode($m[2]));
                return;
            }
            if (preg_match('~^/repos/([^/]+)/([^/]+)/releases$~', $path, $m)) {
                $api->githubReleases(rawurldecode($m[1]), rawurldecode($m[2]));
                return;
            }
        }

        if (str_starts_with($path, '/api/') || preg_match('~^/repos/[^/]+/[^/]+/releases(/.*)?$~', $path)) {
            if (!in_array($method, ['GET', 'HEAD'], true)) {
                header('Allow: GET, HEAD, OPTIONS');
                json_error('仅支持 GET / HEAD / OPTIONS 请求。', 405);
            }
            json_error('接口不存在。', 404);
        }
        if (str_starts_with($path, '/setup') || str_starts_with($path, '/install')) {
            redirect(route_url('/'));
        }
        (new PublicController())->notFound();
    }

    private function handleException(Throwable $e, string $path): void
    {
        app_log('unhandled exception', [
            'message' => $e->getMessage(),
            'file' => $e->getFile() . ':' . $e->getLine(),
            'path' => $path,
        ]);
        if (!headers_sent()) {
            http_response_code(500);
        }
        if (request_wants_json() || str_starts_with($path, '/api/') || str_starts_with($path, '/repos/') || str_starts_with($path, '/download/')) {
            json_error('服务器内部错误，请稍后重试。', 500);
        }
        render('errors/500', [
            'pageTitle' => '服务器错误 · ' . CC_NAME,
            'detail' => !empty(config('debug')) ? $e->getMessage() : null,
            'activeNav' => '',
        ], 'layouts/plain');
    }
}
