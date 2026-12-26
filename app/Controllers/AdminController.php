<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\Auth;
use Origir\CC\Csrf;
use Origir\CC\Database;
use Origir\CC\RateLimiter;
use Origir\CC\Settings;
use Origir\CC\StationClient;
use Origir\CC\SyncService;
use Origir\CC\SystemUpdater;
use Throwable;

final class AdminController
{
    public function dashboard(): void
    {
        $this->requireAdmin();
        $projects = SyncService::projectsWithLatest(false);
        $stats = SyncService::projectStats();
        $logs = SyncService::recentLogs(10);
        $diskFree = @disk_free_space(STORAGE_PATH);
        render('admin/dashboard', [
            'pageTitle' => '发布控制台 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'dashboard',
            'admin' => Auth::admin(),
            'projects' => $projects,
            'stats' => $stats,
            'logs' => $logs,
            'diskFree' => $diskFree !== false ? (int) $diskFree : null,
            'tokenConfigured' => SyncService::token() !== '',
            'schedule' => SyncService::scheduledSyncState(),
        ], 'layouts/admin');
    }

    public function project(int $id): void
    {
        $this->requireAdmin();
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$id]);
        if ($project === null) {
            $this->notFound();
            return;
        }
        $releases = SyncService::releasesFor($id, null, true);
        foreach ($releases as &$release) {
            $release['assets'] = SyncService::assetsForRelease((int) $release['id'], false);
        }
        unset($release);
        $logs = SyncService::recentLogs(20, $id);
        render('admin/project', [
            'pageTitle' => $project['name'] . ' · 发布控制台',
            'activeNav' => 'dashboard',
            'admin' => Auth::admin(),
            'project' => $project,
            'releases' => $releases,
            'logs' => $logs,
            'publicUrl' => route_url('/p/' . rawurlencode((string) $project['slug'])),
            'apiLatest' => api_url('/api/v1/projects/' . rawurlencode((string) $project['slug']) . '/latest'),
            'uploadLimit' => upload_limit_bytes(),
            'uploadTag' => (string) ($releases[0]['tag'] ?? ''),
            'categories' => SyncService::categoriesFor($id),
        ], 'layouts/admin');
    }

    public function logs(): void
    {
        $this->requireAdmin();
        $logs = SyncService::recentLogs(150);
        render('admin/logs', [
            'pageTitle' => '同步日志 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'logs',
            'admin' => Auth::admin(),
            'logs' => $logs,
        ], 'layouts/admin');
    }

    public function settings(): void
    {
        $this->requireAdmin();
        render('admin/settings', [
            'pageTitle' => '系统设置 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'settings',
            'admin' => Auth::admin(),
            'values' => [
                'site_name' => (string) setting('site_name', CC_NAME),
                'site_url' => (string) setting('site_url', base_url()),
                'site_description' => (string) setting('site_description', ''),
                'sync_release_limit' => (int) setting('sync_release_limit', 10),
                'max_asset_mb' => (int) setting('max_asset_mb', 256),
            ],
            'hasToken' => SyncService::token() !== '',
            'syncLogs' => SyncService::recentLogs(5),
            'schedule' => SyncService::scheduledSyncState(),
        ], 'layouts/admin');
    }

    public function syncAll(): void
    {
        $this->requireAdmin();
        $this->requireCsrf(route_url('/admin'));
        @set_time_limit(0);
        $results = SyncService::syncAll();
        if ($results === []) {
            flash('info', '还没有启用的项目，请先添加 GitHub 仓库。');
            redirect(route_url('/admin'));
        }
        $ok = 0;
        $partial = 0;
        $errors = [];
        foreach ($results as $result) {
            if ($result['status'] === 'ok') {
                $ok++;
            } elseif ($result['status'] === 'partial') {
                $partial++;
                $errors[] = $result['name'] . '：' . $result['message'];
            } else {
                $errors[] = $result['name'] . '：' . $result['message'];
            }
        }
        if ($errors === []) {
            flash('success', '全部同步完成：' . $ok . ' 个项目均为最新。');
        } else {
            flash($partial > 0 || $ok > 0 ? 'info' : 'error', '同步完成：' . $ok . ' 个正常，' . $partial . ' 个部分异常。' . implode('；', array_slice($errors, 0, 3)));
        }
        redirect(route_url('/admin'));
    }

    public function verifyAll(): void
    {
        $this->requireAdmin();
        $this->requireCsrf(route_url('/admin'));
        @set_time_limit(0);
        $results = SyncService::verifyAll();
        $ok = 0;
        $failed = 0;
        $errors = [];
        foreach ($results as $res) {
            $ok += (int) $res['ok'];
            $failed += (int) $res['failed'];
            if ($res['failed'] > 0) {
                $errors[] = $res['name'] . '：' . $res['message'];
            }
        }
        if ($results === []) {
            flash('info', '还没有项目可校验。');
        } elseif ($failed === 0) {
            flash('success', '校验完成：共 ' . $ok . ' 个镜像文件的 SHA-256 与大小均与本地记录一致。');
        } else {
            flash('error', '校验发现 ' . $failed . ' 个异常文件：' . implode('；', array_slice($errors, 0, 3)));
        }
        redirect(route_url('/admin'));
    }

    public function createProject(): void
    {
        $this->requireAdmin();
        $this->requireCsrf(route_url('/admin'));
        $repoInput = trim((string) ($_POST['repo'] ?? ''));
        $repoInput = preg_replace('~^https?://github\.com/~i', '', $repoInput) ?? $repoInput;
        $repoInput = trim($repoInput, "/ \t\n\r\0\x0B");
        if (str_ends_with(strtolower($repoInput), '.git')) {
            $repoInput = substr($repoInput, 0, -4);
        }
        $back = route_url('/admin');
        if (!preg_match('~^([A-Za-z0-9_.-]{1,64})/([A-Za-z0-9_.-]{1,100})$~', $repoInput, $m)) {
            flash('error', '仓库格式应为 owner/repo。');
            redirect($back);
        }
        $owner = $m[1];
        $repo = $m[2];
        $full = $owner . '/' . $repo;
        if (Database::value('SELECT id FROM projects WHERE repo_full = ? COLLATE NOCASE', [$full]) !== null) {
            flash('error', '该 GitHub 仓库已经添加过了。');
            redirect($back);
        }
        $slugInput = trim((string) ($_POST['slug'] ?? ''));
        $baseSlug = slugify($slugInput !== '' ? $slugInput : $repo, 'project');
        $slug = $baseSlug;
        for ($i = 2; $i < 100; $i++) {
            if (Database::value('SELECT id FROM projects WHERE slug = ?', [$slug]) === null) {
                break;
            }
            $slug = $baseSlug . '-' . $i;
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        if ($name === '') {
            $name = $repo;
        }
        if (mb_strlen($name, 'UTF-8') > 60) {
            flash('error', '项目名称不能超过 60 个字符。');
            redirect($back);
        }
        $description = trim((string) ($_POST['description'] ?? ''));
        if (mb_strlen($description, 'UTF-8') > 300) {
            flash('error', '项目描述不能超过 300 个字符。');
            redirect($back);
        }
        $homepage = trim((string) ($_POST['homepage'] ?? ''));
        if ($homepage !== '' && (!filter_var($homepage, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $homepage))) {
            flash('error', '项目主页需以 http:// 或 https:// 开头。');
            redirect($back);
        }
        $now = date('Y-m-d H:i:s');
        $id = Database::insert('projects', [
            'slug' => $slug,
            'repo_owner' => $owner,
            'repo_name' => $repo,
            'repo_full' => $full,
            'name' => $name,
            'description' => $description,
            'homepage' => $homepage,
            'enabled' => 1,
            'include_prerelease' => !empty($_POST['include_prerelease']) ? 1 : 0,
            'mirror_source' => !empty($_POST['mirror_source']) ? 1 : 0,
            'last_sync_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        app_log('project created', ['id' => $id, 'repo' => $full, 'slug' => $slug]);
        flash('success', '项目已添加：' . $name . '。点击“立即同步”从 GitHub 拉取 Releases 与附件。');
        redirect(route_url('/admin/projects/' . $id));
    }

    public function updateProject(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $id);
        $this->requireCsrf($back);
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$id]);
        if ($project === null) {
            $this->notFound();
            return;
        }
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $homepage = trim((string) ($_POST['homepage'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
            flash('error', '项目名称需为 1–60 个字符。');
            redirect($back);
        }
        if (mb_strlen($description, 'UTF-8') > 300) {
            flash('error', '项目描述不能超过 300 个字符。');
            redirect($back);
        }
        if ($homepage !== '' && (!filter_var($homepage, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $homepage))) {
            flash('error', '项目主页需以 http:// 或 https:// 开头。');
            redirect($back);
        }
        $isExternal = ($project['source_type'] ?? 'github') === 'external';
        if ($isExternal) {
            try {
                $manifestUrl = SyncService::normalizeManifestUrl((string) ($_POST['manifest_url'] ?? ''));
            } catch (Throwable $e) {
                flash('error', $e->getMessage());
                redirect($back);
            }
            Database::run(
                'UPDATE projects SET name = ?, description = ?, homepage = ?, enabled = ?, include_prerelease = ?, manifest_url = ?, updated_at = ? WHERE id = ?',
                [
                    $name,
                    $description,
                    $homepage,
                    !empty($_POST['enabled']) ? 1 : 0,
                    !empty($_POST['include_prerelease']) ? 1 : 0,
                    $manifestUrl,
                    date('Y-m-d H:i:s'),
                    $id,
                ]
            );
        } else {
            Database::run(
                'UPDATE projects SET name = ?, description = ?, homepage = ?, enabled = ?, include_prerelease = ?, mirror_source = ?, updated_at = ? WHERE id = ?',
                [
                    $name,
                    $description,
                    $homepage,
                    !empty($_POST['enabled']) ? 1 : 0,
                    !empty($_POST['include_prerelease']) ? 1 : 0,
                    !empty($_POST['mirror_source']) ? 1 : 0,
                    date('Y-m-d H:i:s'),
                    $id,
                ]
            );
        }
        flash('success', '项目设置已保存。');
        redirect($back);
    }

    public function syncProject(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $id);
        $this->requireCsrf($back);
        @set_time_limit(0);
        $result = SyncService::syncProject($id);
        $type = $result['status'] === 'ok' ? 'success' : ($result['status'] === 'partial' ? 'info' : 'error');
        $detail = '';
        if ($result['status'] !== 'error') {
            $detail = '（' . $result['releases'] . ' 个版本，' . $result['assets'] . ' 个文件，下载 ' . format_bytes($result['bytes']) . '）';
        }
        flash($type, $result['name'] . '：' . $result['message'] . $detail);
        redirect($back);
    }

    public function uploadPackage(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $id) . '#upload';
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMax = ini_bytes((string) ini_get('post_max_size'));
        if ($_POST === [] && $_FILES === [] && $contentLength > 0 && $postMax > 0 && $contentLength > $postMax) {
            flash('error', '上传内容超过服务器 post_max_size 限制（当前 ' . format_bytes($postMax) . '）。');
            redirect($back);
        }
        $this->requireCsrf($back);
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$id]);
        if ($project === null) {
            $this->notFound();
            return;
        }
        if (!filter_var((string) ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            flash('error', '服务器已禁用文件上传（file_uploads = Off），无法接收更新包。');
            redirect($back);
        }
        $file = $_FILES['package'] ?? null;
        if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'])) {
            flash('error', '请选择要上传的 ZIP 压缩包。');
            redirect($back);
        }
        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            flash('error', $this->uploadErrorMessage($error));
            redirect($back);
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            flash('error', '上传文件无效，请重新选择后上传。');
            redirect($back);
        }
        $releaseName = trim((string) ($_POST['name'] ?? ''));
        $releaseBody = trim((string) ($_POST['notes'] ?? ''));
        if (mb_strlen($releaseName, 'UTF-8') > 120) {
            flash('error', '版本名称不能超过 120 个字符。');
            redirect($back);
        }
        if (mb_strlen($releaseBody, 'UTF-8') > 5000) {
            flash('error', '更新说明不能超过 5000 个字符。');
            redirect($back);
        }
        @set_time_limit(0);
        try {
            $result = SyncService::uploadPackage(
                $id,
                (string) $file['tmp_name'],
                (string) $file['name'],
                trim((string) ($_POST['tag'] ?? '')),
                $releaseName,
                $releaseBody,
                trim((string) ($_POST['sha256'] ?? '')) !== '' ? trim((string) $_POST['sha256']) : null,
                ctype_digit((string) ($_POST['category_id'] ?? '')) ? (int) $_POST['category_id'] : null
            );
            $notes = [];
            if ($result['release_created']) {
                $notes[] = '已新建版本记录';
            }
            if ($result['replaced']) {
                $notes[] = '已替换同名文件';
            }
            flash('success', '上传成功：' . $result['filename'] . ' 已保存到版本 ' . $result['tag'] . '。ZIP 结构检查通过，SHA-256：' . $result['sha256'] . ($notes !== [] ? '（' . implode('，', $notes) . '）' : '') . '。');
        } catch (Throwable $e) {
            app_log('manual upload failed', ['project_id' => $id, 'error' => $e->getMessage()]);
            flash('error', '上传失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function updateSchedule(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/settings') . '#schedule';
        $this->requireCsrf($back);
        $interval = filter_var($_POST['auto_sync_interval'] ?? null, FILTER_VALIDATE_INT);
        if ($interval === false || $interval < 1 || $interval > 1440) {
            flash('error', '定时同步间隔需为 1–1440 分钟。');
            redirect($back);
        }
        $enabled = !empty($_POST['auto_sync_enabled']) ? '1' : '0';
        Settings::setMany([
            'auto_sync_enabled' => $enabled,
            'auto_sync_interval' => (string) $interval,
        ]);
        flash('success', $enabled === '1'
            ? '定时同步已开启：每 ' . $interval . ' 分钟检查一次，到期后在有页面访问时自动执行。'
            : '定时同步已关闭。');
        redirect($back);
    }

    public function createCategory(int $projectId): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $projectId) . '#categories';
        $this->requireCsrf($back);
        if (Database::fetch('SELECT id FROM projects WHERE id = ?', [$projectId]) === null) {
            $this->notFound();
            return;
        }
        try {
            $cat = SyncService::addCategory($projectId, (string) ($_POST['name'] ?? ''), (string) ($_POST['slug'] ?? ''));
            flash('success', '分类已添加：' . $cat['name'] . '。');
        } catch (Throwable $e) {
            flash('error', '添加分类失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function deleteCategory(int $projectId, int $categoryId): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $projectId) . '#categories';
        $this->requireCsrf($back);
        if (SyncService::deleteCategory($projectId, $categoryId)) {
            flash('success', '分类已删除，相关安装包已改为未分类。');
        } else {
            flash('error', '分类不存在。');
        }
        redirect($back);
    }

    public function setAssetCategory(int $projectId, int $assetId): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $projectId);
        $this->requireCsrf($back);
        $raw = trim((string) ($_POST['category_id'] ?? ''));
        $categoryId = $raw !== '' && ctype_digit($raw) ? (int) $raw : null;
        try {
            if (SyncService::setAssetCategory($projectId, $assetId, $categoryId)) {
                flash('success', '安装包分类已更新。');
            } else {
                flash('error', '安装包不存在。');
            }
        } catch (Throwable $e) {
            flash('error', '更新分类失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function stationSource(): void
    {
        $this->requireAdmin();
        $externalProjects = array_values(array_filter(
            SyncService::projectsWithLatest(false),
            static fn (array $p): bool => ($p['source_type'] ?? 'github') === 'external'
        ));
        render('admin/station_source', [
            'pageTitle' => '本站更新源 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'station',
            'admin' => Auth::admin(),
            'enabled' => setting_on('station_enabled', true),
            'stationName' => (string) setting('station_name', ''),
            'stationDescription' => (string) setting('station_description', ''),
            'hasToken' => trim((string) setting('station_token', '')) !== '',
            'baseUrl' => base_url(),
            'manifestUrl' => api_url('/api/v1/station'),
            'projectUrlTemplate' => api_url('/api/v1/station/projects/{slug}'),
            'stationPageUrl' => route_url('/station'),
            'stats' => SyncService::projectStats(),
            'externalProjects' => $externalProjects,
        ], 'layouts/admin');
    }

    public function createExternalProject(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/station') . '#external-project';
        $this->requireCsrf($back);
        $name = trim((string) ($_POST['name'] ?? ''));
        $slugInput = trim((string) ($_POST['slug'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $homepage = trim((string) ($_POST['homepage'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
            flash('error', '外部项目名称需为 1–60 个字符。');
            redirect($back);
        }
        if (mb_strlen($description, 'UTF-8') > 300) {
            flash('error', '项目描述不能超过 300 个字符。');
            redirect($back);
        }
        if ($homepage !== '' && (!filter_var($homepage, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $homepage))) {
            flash('error', '项目主页需以 http:// 或 https:// 开头。');
            redirect($back);
        }
        try {
            $manifestUrl = SyncService::normalizeManifestUrl((string) ($_POST['manifest_url'] ?? ''));
        } catch (Throwable $e) {
            flash('error', $e->getMessage());
            redirect($back);
        }
        $baseSlug = slugify($slugInput !== '' ? $slugInput : $name, 'project');
        $slug = $baseSlug;
        for ($i = 2; $i < 100; $i++) {
            if (Database::value('SELECT id FROM projects WHERE slug = ?', [$slug]) === null) {
                break;
            }
            $slug = $baseSlug . '-' . $i;
        }
        $repoFull = 'external/' . $slug;
        for ($i = 2; $i < 100; $i++) {
            if (Database::value('SELECT id FROM projects WHERE repo_full = ? COLLATE NOCASE', [$repoFull]) === null) {
                break;
            }
            $repoFull = 'external/' . $slug . '-' . $i;
        }
        $now = date('Y-m-d H:i:s');
        $projectId = Database::insert('projects', [
            'slug' => $slug,
            'repo_owner' => 'external',
            'repo_name' => $slug,
            'repo_full' => $repoFull,
            'name' => $name,
            'description' => $description,
            'homepage' => $homepage,
            'enabled' => 1,
            'include_prerelease' => !empty($_POST['include_prerelease']) ? 1 : 0,
            'mirror_source' => 0,
            'source_type' => 'external',
            'source_id' => 0,
            'upstream_slug' => '',
            'manifest_url' => $manifestUrl,
            'last_sync_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        app_log('external project created', ['id' => $projectId, 'slug' => $slug]);
        flash('success', '外部项目已创建：' . $name . '。可手动上传安装包，或配置在线检测清单后点击“检测更新”。');
        redirect(route_url('/admin/projects/' . $projectId));
    }

    public function updateStationSource(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/station');
        $this->requireCsrf($back);
        $name = trim((string) ($_POST['station_name'] ?? ''));
        $description = trim((string) ($_POST['station_description'] ?? ''));
        $tokenInput = trim((string) ($_POST['station_token'] ?? ''));
        $clearToken = !empty($_POST['clear_station_token']);
        if (mb_strlen($name, 'UTF-8') > 60) {
            flash('error', '更新源名称不能超过 60 个字符。');
            redirect($back);
        }
        if (mb_strlen($description, 'UTF-8') > 200) {
            flash('error', '更新源描述不能超过 200 个字符。');
            redirect($back);
        }
        if ($tokenInput !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $tokenInput)) {
            flash('error', '访问令牌格式不正确，应为 8–128 位字母、数字、下划线或连字符。');
            redirect($back);
        }
        $enabled = !empty($_POST['station_enabled']) ? '1' : '0';
        $save = [
            'station_enabled' => $enabled,
            'station_name' => $name,
            'station_description' => $description,
        ];
        if ($clearToken) {
            $save['station_token'] = '';
        } elseif ($tokenInput !== '') {
            $save['station_token'] = $tokenInput;
        }
        Settings::setMany($save);
        app_log('station source settings updated', ['enabled' => $enabled, 'token' => isset($save['station_token']) ? ($save['station_token'] === '' ? 'cleared' : 'updated') : 'unchanged']);
        flash('success', $enabled === '1' ? '本站更新源服务设置已保存，服务已开启。' : '本站更新源服务设置已保存，服务已关闭。');
        redirect($back);
    }

    public function updateSourceToken(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/sources/' . $id);
        $this->requireCsrf($back);
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$id]);
        if ($source === null) {
            $this->notFound();
            return;
        }
        $tokenInput = trim((string) ($_POST['api_token'] ?? ''));
        $clearToken = !empty($_POST['clear_api_token']);
        if ($tokenInput !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $tokenInput)) {
            flash('error', '访问令牌格式不正确，应为 8–128 位字母、数字、下划线或连字符。');
            redirect($back);
        }
        if ($clearToken) {
            Database::run('UPDATE update_sources SET api_token = ?, updated_at = ? WHERE id = ?', ['', date('Y-m-d H:i:s'), $id]);
            flash('success', '已清除上游访问令牌。');
        } elseif ($tokenInput !== '') {
            Database::run('UPDATE update_sources SET api_token = ?, updated_at = ? WHERE id = ?', [$tokenInput, date('Y-m-d H:i:s'), $id]);
            flash('success', '上游访问令牌已更新。');
        } else {
            flash('info', '未填写新令牌，保持原有设置。');
        }
        redirect($back);
    }

    public function sources(): void
    {
        $this->requireAdmin();
        $sources = Database::fetchAll(
            "SELECT s.*, (SELECT COUNT(*) FROM projects p WHERE p.source_type = 'station' AND p.source_id = s.id) AS project_count
             FROM update_sources s ORDER BY s.id ASC"
        );
        render('admin/sources', [
            'pageTitle' => '更新源 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'sources',
            'admin' => Auth::admin(),
            'sources' => $sources,
        ], 'layouts/admin');
    }

    public function source(int $id): void
    {
        $this->requireAdmin();
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$id]);
        if ($source === null) {
            $this->notFound();
            return;
        }
        $projects = Database::fetchAll("SELECT * FROM projects WHERE source_type = 'station' AND source_id = ? ORDER BY id ASC", [$id]);
        $imported = [];
        foreach ($projects as $project) {
            $imported[(string) $project['upstream_slug']] = $project;
        }
        $manifest = null;
        $error = null;
        try {
            $resp = StationClient::getJson(
                rtrim((string) $source['base_url'], '/') . '/api/v1/station',
                4 * 1024 * 1024,
                trim((string) ($source['api_token'] ?? ''))
            );
            if (empty($resp['ok']) || !is_array($resp['data'] ?? null)) {
                throw new \RuntimeException('更新站返回的数据格式不正确。');
            }
            $manifest = $resp['data'];
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        render('admin/source', [
            'pageTitle' => $source['name'] . ' · 更新源',
            'activeNav' => 'sources',
            'admin' => Auth::admin(),
            'source' => $source,
            'projects' => $projects,
            'imported' => $imported,
            'manifest' => $manifest,
            'error' => $error,
        ], 'layouts/admin');
    }

    public function createSource(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/sources');
        $this->requireCsrf($back);
        $name = trim((string) ($_POST['name'] ?? ''));
        try {
            $url = StationClient::normalizeBaseUrl((string) ($_POST['base_url'] ?? ''));
            if ($name === '') {
                $name = (string) (parse_url($url, PHP_URL_HOST) ?: '更新源');
            }
            if (mb_strlen($name, 'UTF-8') > 60) {
                throw new \RuntimeException('更新源名称不能超过 60 个字符。');
            }
            if (Database::value('SELECT id FROM update_sources WHERE base_url = ?', [$url]) !== null) {
                throw new \RuntimeException('该更新源地址已存在。');
            }
            $tokenInput = trim((string) ($_POST['api_token'] ?? ''));
            if ($tokenInput !== '' && !preg_match('/^[A-Za-z0-9_\-]{8,128}$/', $tokenInput)) {
                throw new \RuntimeException('访问令牌格式不正确，应为 8–128 位字母、数字、下划线或连字符。');
            }
            $resp = StationClient::getJson($url . '/api/v1/station', 4 * 1024 * 1024, $tokenInput);
            if (empty($resp['ok']) || !is_array($resp['data']['projects'] ?? null)) {
                throw new \RuntimeException('该地址不是可用的更新站（未返回有效的站点清单）。');
            }
            $now = date('Y-m-d H:i:s');
            $id = Database::insert('update_sources', [
                'name' => $name,
                'base_url' => $url,
                'api_token' => $tokenInput,
                'enabled' => 1,
                'last_sync_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            app_log('update source created', ['id' => $id, 'base_url' => $url]);
            flash('success', '更新源已添加：' . $name . '，可继续导入上游项目。');
            redirect(route_url('/admin/sources/' . $id));
        } catch (Throwable $e) {
            flash('error', '添加更新源失败：' . $e->getMessage());
            redirect($back);
        }
    }

    public function importSourceProject(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/sources/' . $id);
        $this->requireCsrf($back);
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$id]);
        if ($source === null) {
            $this->notFound();
            return;
        }
        $upSlug = trim((string) ($_POST['upstream_slug'] ?? ''));
        try {
            if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9._-]{0,49}$~', $upSlug)) {
                throw new \RuntimeException('上游项目标识无效。');
            }
            if (Database::value("SELECT id FROM projects WHERE source_type = 'station' AND source_id = ? AND upstream_slug = ?", [$id, $upSlug]) !== null) {
                throw new \RuntimeException('该项目已经导入过了。');
            }
            $resp = StationClient::getJson(
                rtrim((string) $source['base_url'], '/') . '/api/v1/station/projects/' . rawurlencode($upSlug),
                4 * 1024 * 1024,
                trim((string) ($source['api_token'] ?? ''))
            );
            if (empty($resp['ok']) || !is_array($resp['data']['project'] ?? null)) {
                throw new \RuntimeException('未能从更新站获取项目信息。');
            }
            $up = $resp['data']['project'];
            $baseSlug = slugify((string) ($up['slug'] ?? $upSlug), 'project');
            $slug = $baseSlug;
            for ($i = 2; $i < 100; $i++) {
                if (Database::value('SELECT id FROM projects WHERE slug = ?', [$slug]) === null) {
                    break;
                }
                $slug = $baseSlug . '-' . $i;
            }
            $name = trim((string) ($up['name'] ?? $upSlug));
            if ($name === '') {
                $name = $upSlug;
            }
            $name = mb_substr($name, 0, 60, 'UTF-8');
            $description = mb_substr(trim((string) ($up['description'] ?? '')), 0, 300, 'UTF-8');
            $homepage = trim((string) ($up['homepage'] ?? ''));
            if ($homepage !== '' && (!filter_var($homepage, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $homepage))) {
                $homepage = '';
            }
            $now = date('Y-m-d H:i:s');
            $projectId = Database::insert('projects', [
                'slug' => $slug,
                'repo_owner' => 'station-' . $id,
                'repo_name' => $upSlug,
                'repo_full' => 'station-' . $id . '/' . $upSlug,
                'name' => $name,
                'description' => $description,
                'homepage' => $homepage,
                'enabled' => 1,
                'include_prerelease' => 1,
                'mirror_source' => 0,
                'last_sync_status' => 'pending',
                'created_at' => $now,
                'updated_at' => $now,
                'source_type' => 'station',
                'source_id' => $id,
                'upstream_slug' => $upSlug,
            ]);
            app_log('station project imported', ['id' => $projectId, 'source_id' => $id, 'upstream' => $upSlug]);
            @set_time_limit(0);
            $result = SyncService::syncProject($projectId);
            $type = $result['status'] === 'ok' ? 'success' : ($result['status'] === 'partial' ? 'info' : 'error');
            flash($type, '已导入项目「' . $name . '」：' . $result['message']);
            redirect(route_url('/admin/projects/' . $projectId));
        } catch (Throwable $e) {
            flash('error', '导入失败：' . $e->getMessage());
            redirect($back);
        }
    }

    public function syncSource(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/sources/' . $id);
        $this->requireCsrf($back);
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$id]);
        if ($source === null) {
            $this->notFound();
            return;
        }
        @set_time_limit(0);
        try {
            $results = SyncService::syncSource($id);
            if ($results === []) {
                flash('info', '该更新源下还没有已启用的导入项目。');
            } else {
                $ok = 0;
                $bad = 0;
                $errors = [];
                foreach ($results as $res) {
                    if ($res['status'] === 'ok') {
                        $ok++;
                    } else {
                        $bad++;
                        $errors[] = $res['name'] . '：' . $res['message'];
                    }
                }
                flash($bad === 0 ? 'success' : 'info', '同步完成：' . $ok . ' 个正常，' . $bad . ' 个异常。' . implode('；', array_slice($errors, 0, 3)));
            }
        } catch (Throwable $e) {
            flash('error', '同步失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function deleteSource(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/sources');
        $this->requireCsrf($back);
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$id]);
        if ($source === null) {
            $this->notFound();
            return;
        }
        $count = (int) Database::value("SELECT COUNT(*) FROM projects WHERE source_type = 'station' AND source_id = ?", [$id]);
        if ($count > 0) {
            flash('error', '该更新源下还有 ' . $count . ' 个关联项目，请先删除这些项目后再删除更新源。');
            redirect($back);
        }
        Database::run('DELETE FROM update_sources WHERE id = ?', [$id]);
        flash('success', '更新源已删除。');
        redirect($back);
    }

    public function system(): void
    {
        $this->requireAdmin();
        render('admin/system', [
            'pageTitle' => '系统更新 · ' . setting('site_name', CC_NAME),
            'activeNav' => 'system',
            'admin' => Auth::admin(),
            'check' => SystemUpdater::check(false),
            'uploadLimit' => upload_ini_limit_bytes(256 * 1024 * 1024),
        ], 'layouts/admin');
    }

    public function checkSystem(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/system');
        $this->requireCsrf($back);
        $check = SystemUpdater::check(true);
        if (!empty($check['error'])) {
            flash('error', '检查更新失败：' . $check['error']);
        } elseif (!empty($check['has_update'])) {
            flash('info', '发现新版本 v' . $check['latest'] . '，可按需在线更新。');
        } else {
            flash('success', '当前已是最新版本（v' . CC_VERSION . '）。');
        }
        redirect($back);
    }

    public function applySystemUpdate(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/system');
        $this->requireCsrf($back);
        @set_time_limit(0);
        try {
            $result = SystemUpdater::apply();
            flash('success', '系统已更新：v' . $result['from'] . ' → v' . $result['to'] . '。备份保存于 ' . $result['backup'] . '，请刷新页面。');
        } catch (Throwable $e) {
            app_log('system update failed', ['error' => $e->getMessage()]);
            flash('error', '在线更新失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function uploadSystemUpdate(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/system');
        $contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $postMax = ini_bytes((string) ini_get('post_max_size'));
        if ($_POST === [] && $_FILES === [] && $contentLength > 0 && $postMax > 0 && $contentLength > $postMax) {
            flash('error', '上传内容超过服务器 post_max_size 限制（当前 ' . format_bytes($postMax) . '）。');
            redirect($back);
        }
        $this->requireCsrf($back);
        if (!filter_var((string) ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN)) {
            flash('error', '服务器已禁用文件上传（file_uploads = Off），无法接收更新包。');
            redirect($back);
        }
        $file = $_FILES['package'] ?? null;
        if (!is_array($file) || !isset($file['error'], $file['tmp_name'], $file['name'])) {
            flash('error', '请选择要上传的 ZIP 更新包。');
            redirect($back);
        }
        $error = (int) $file['error'];
        if ($error !== UPLOAD_ERR_OK) {
            flash('error', $this->uploadErrorMessage($error));
            redirect($back);
        }
        if (!is_uploaded_file((string) $file['tmp_name'])) {
            flash('error', '上传文件无效，请重新选择后上传。');
            redirect($back);
        }
        @set_time_limit(0);
        try {
            $result = SystemUpdater::applyUploaded((string) $file['tmp_name'], (string) $file['name']);
            flash('success', '系统已更新：v' . $result['from'] . ' → v' . $result['to'] . '。备份保存于 ' . $result['backup'] . '，上传包 SHA-256：' . $result['sha256'] . '，请刷新页面确认新版本运行正常。');
        } catch (Throwable $e) {
            app_log('manual system update failed', ['error' => $e->getMessage()]);
            flash('error', '手动更新失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function verifyProject(int $id): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/projects/' . $id);
        $this->requireCsrf($back);
        @set_time_limit(0);
        try {
            $result = SyncService::verifyProject($id);
            flash($result['failed'] === 0 ? 'success' : 'error', $result['message']);
        } catch (Throwable $e) {
            flash('error', '校验失败：' . $e->getMessage());
        }
        redirect($back);
    }

    public function deleteProject(int $id): void
    {
        $this->requireAdmin();
        $this->requireCsrf(route_url('/admin'));
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$id]);
        if ($project === null) {
            $this->notFound();
            return;
        }
        SyncService::deleteProjectFiles($project);
        Database::run('DELETE FROM projects WHERE id = ?', [$id]);
        app_log('project deleted', ['id' => $id, 'repo' => $project['repo_full']]);
        flash('success', '项目「' . $project['name'] . '」及其版本记录、镜像文件已删除。');
        redirect(route_url('/admin'));
    }

    public function updateSettings(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/settings');
        $this->requireCsrf($back);
        $name = trim((string) ($_POST['site_name'] ?? ''));
        $url = rtrim(trim((string) ($_POST['site_url'] ?? '')), '/');
        $desc = trim((string) ($_POST['site_description'] ?? ''));
        $limit = filter_var($_POST['sync_release_limit'] ?? null, FILTER_VALIDATE_INT);
        $maxMb = filter_var($_POST['max_asset_mb'] ?? null, FILTER_VALIDATE_INT);
        $tokenInput = trim((string) ($_POST['github_token'] ?? ''));
        $clearToken = !empty($_POST['clear_github_token']);

        if ($name === '' || mb_strlen($name, 'UTF-8') > 60) {
            flash('error', '站点名称需为 1–60 个字符。');
            redirect($back);
        }
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $url)) {
            flash('error', '站点地址需以 http:// 或 https:// 开头。');
            redirect($back);
        }
        $parts = parse_url($url);
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            flash('error', '站点地址不能包含查询参数、锚点或账号信息。');
            redirect($back);
        }
        if (mb_strlen($desc, 'UTF-8') > 200) {
            flash('error', '站点描述不能超过 200 个字符。');
            redirect($back);
        }
        if ($limit === false || $limit < 1 || $limit > 30) {
            flash('error', '每个项目同步的版本数需为 1–30。');
            redirect($back);
        }
        if ($maxMb === false || $maxMb < 1 || $maxMb > 2048) {
            flash('error', '单文件大小上限需为 1–2048 MB。');
            redirect($back);
        }
        if ($tokenInput !== '' && !preg_match('/^[A-Za-z0-9_\-]+$/', $tokenInput)) {
            flash('error', 'GitHub Token 格式不正确，只应包含字母、数字、下划线或连字符。');
            redirect($back);
        }
        $save = [
            'site_name' => $name,
            'site_url' => $url,
            'site_description' => $desc,
            'sync_release_limit' => (string) $limit,
            'max_asset_mb' => (string) $maxMb,
        ];
        if ($clearToken) {
            $save['github_token'] = '';
        } elseif ($tokenInput !== '') {
            $save['github_token'] = $tokenInput;
        }
        Settings::setMany($save);
        flash('success', '系统设置已保存。');
        redirect($back . '#site');
    }

    public function updatePassword(): void
    {
        $this->requireAdmin();
        $back = route_url('/admin/settings');
        $this->requireCsrf($back);
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['new_password_confirm'] ?? '');
        $admin = Auth::admin();
        $row = $admin ? Database::fetch('SELECT password_hash FROM admins WHERE id = ?', [$admin['id']]) : null;
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            flash('error', '当前密码不正确。');
            redirect($back . '#password');
        }
        if (strlen($new) < 10) {
            flash('error', '新密码至少需要 10 位字符。');
            redirect($back . '#password');
        }
        if (strlen($new) > 72) {
            flash('error', '新密码不能超过 72 个字节。');
            redirect($back . '#password');
        }
        if ($new !== $confirm) {
            flash('error', '两次输入的新密码不一致。');
            redirect($back . '#password');
        }
        Database::run('UPDATE admins SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $admin['id']]);
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $admin['id'];
        flash('success', '管理员密码已更新。');
        redirect($back . '#password');
    }

    private function uploadErrorMessage(int $error): string
    {
        $messages = [
            UPLOAD_ERR_INI_SIZE => '上传文件超过 PHP upload_max_filesize 限制（当前 ' . (string) ini_get('upload_max_filesize') . '）。',
            UPLOAD_ERR_FORM_SIZE => '上传文件超过表单允许的大小。',
            UPLOAD_ERR_PARTIAL => '文件只上传了一部分，请重新上传。',
            UPLOAD_ERR_NO_FILE => '请选择要上传的 ZIP 压缩包。',
            UPLOAD_ERR_NO_TMP_DIR => '服务器缺少临时目录，无法接收上传。',
            UPLOAD_ERR_CANT_WRITE => '服务器无法写入临时文件，无法接收上传。',
            UPLOAD_ERR_EXTENSION => '上传被 PHP 扩展中断。',
        ];
        return $messages[$error] ?? ('上传失败（错误码 ' . $error . '）。');
    }

    private function requireAdmin(): void
    {
        if (!Auth::check()) {
            if (request_wants_json()) {
                json_error('请先登录。', 401);
            }
            flash('error', '请先登录控制台。');
            redirect(route_url('/admin/login'));
        }
    }

    private function requireCsrf(string $back): void
    {
        if (!Csrf::check()) {
            flash('error', '页面校验已过期，请刷新页面后重试。');
            redirect($back);
        }
    }

    private function notFound(): void
    {
        http_response_code(404);
        render('public/404', [
            'pageTitle' => '页面不存在 · ' . setting('site_name', CC_NAME),
            'activeNav' => '',
        ], 'layouts/admin');
    }
}
