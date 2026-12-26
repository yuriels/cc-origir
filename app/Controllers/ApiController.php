<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\RateLimiter;
use Origir\CC\SyncService;

final class ApiController
{
    private const CACHE_HEADER = ['Cache-Control' => 'public, max-age=60'];

    public function health(): void
    {
        $stats = SyncService::projectStats();
        json_response([
            'ok' => true,
            'service' => 'origir-cc',
            'version' => CC_VERSION,
            'time' => date('c'),
            'data' => [
                'status' => $stats['error_projects'] > 0 ? 'degraded' : 'ok',
                'projects' => $stats['projects'],
                'releases' => $stats['releases'],
                'assets' => $stats['assets'],
                'bytes' => $stats['bytes'],
                'bytes_label' => format_bytes($stats['bytes']),
                'last_sync_at' => $stats['last_sync_at'],
                'error_projects' => $stats['error_projects'],
            ],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function projects(): void
    {
        $projects = SyncService::projectsWithLatest(true);
        $items = [];
        foreach ($projects as $project) {
            $latest = $project['latest'] ?? null;
            $items[] = array_merge($this->projectPayload($project), [
                'release_count' => (int) $project['release_count'],
                'asset_count' => (int) $project['asset_count'],
                'asset_bytes' => (int) $project['asset_bytes'],
                'latest' => is_array($latest) ? [
                    'tag' => $latest['tag'],
                    'version' => $this->versionFromTag((string) $latest['tag']),
                    'name' => $latest['name'],
                    'prerelease' => (bool) $latest['prerelease'],
                    'published_at' => $latest['published_at'],
                    'synced_at' => $latest['synced_at'],
                    'assets' => (int) $project['latest_asset_count'],
                    'bytes' => (int) $project['latest_asset_bytes'],
                    'api_url' => api_url('/api/v1/projects/' . rawurlencode((string) $project['slug']) . '/latest'),
                ] : null,
            ]);
        }
        json_ok(['projects' => $items], 200, self::CACHE_HEADER);
    }

    public function project(string $slug): void
    {
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            json_error('项目不存在或未启用。', 404);
        }
        $releases = SyncService::releasesFor((int) $project['id'], 20, true);
        $payloadReleases = [];
        foreach ($releases as $release) {
            $payloadReleases[] = $this->releasePayload($project, $release);
        }
        json_ok([
            'project' => $this->projectPayload($project),
            'latest' => $payloadReleases[0] ?? null,
            'releases' => $payloadReleases,
        ], 200, self::CACHE_HEADER);
    }

    public function latest(string $slug): void
    {
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            json_error('项目不存在或未启用。', 404);
        }
        $release = SyncService::latestRelease($project);
        if ($release === null) {
            json_error('该项目还没有已同步的发布版本。', 404);
        }
        json_ok([
            'project' => $this->projectPayload($project),
            'release' => $this->releasePayload($project, $release),
            'meta' => $this->meta(),
        ], 200, self::CACHE_HEADER);
    }

    public function releases(string $slug): void
    {
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            json_error('项目不存在或未启用。', 404);
        }
        $limit = isset($_GET['limit']) ? max(1, min(50, (int) $_GET['limit'])) : 20;
        $rows = SyncService::releasesFor((int) $project['id'], $limit, true);
        $out = [];
        foreach ($rows as $release) {
            $out[] = $this->releasePayload($project, $release);
        }
        json_ok([
            'project' => $this->projectPayload($project),
            'releases' => $out,
            'meta' => $this->meta(),
        ], 200, self::CACHE_HEADER);
    }

    public function releaseByTag(string $slug, string $tag): void
    {
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            json_error('项目不存在或未启用。', 404);
        }
        $release = SyncService::releaseByTag((int) $project['id'], $tag);
        if ($release === null) {
            json_error('未找到该版本。', 404);
        }
        json_ok([
            'project' => $this->projectPayload($project),
            'release' => $this->releasePayload($project, $release),
            'meta' => $this->meta(),
        ], 200, self::CACHE_HEADER);
    }

    public function githubLatest(string $owner, string $repo): void
    {
        $project = SyncService::findEnabledProjectByRepo($owner, $repo);
        if ($project === null) {
            json_response(['message' => 'Not Found'], 404, ['Cache-Control' => 'no-store']);
        }
        $release = SyncService::latestRelease($project);
        if ($release === null) {
            json_response(['message' => 'Not Found'], 404, ['Cache-Control' => 'no-store']);
        }
        json_response($this->githubRelease($project, $release), 200, self::CACHE_HEADER);
    }

    public function githubReleases(string $owner, string $repo): void
    {
        $project = SyncService::findEnabledProjectByRepo($owner, $repo);
        if ($project === null) {
            json_response(['message' => 'Not Found'], 404, ['Cache-Control' => 'no-store']);
        }
        $rows = SyncService::releasesFor((int) $project['id'], 30, true);
        $out = [];
        foreach ($rows as $release) {
            $out[] = $this->githubRelease($project, $release);
        }
        json_response($out, 200, self::CACHE_HEADER);
    }

    public function stationIndex(): void
    {
        $this->requireStationAccess();
        json_ok(SyncService::stationIndex(), 200, array_merge(self::CACHE_HEADER, $this->stationResponseHeaders()));
    }

    public function stationProject(string $slug): void
    {
        $this->requireStationAccess();
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            json_error('项目不存在或未启用。', 404, [], $this->stationResponseHeaders());
        }
        json_ok(SyncService::stationProjectDetail($project), 200, array_merge(self::CACHE_HEADER, $this->stationResponseHeaders()));
    }

    /**
     * 启用访问令牌后，响应不再允许跨域通配读取，也不进入共享缓存。
     *
     * @return array<string, string|null>
     */
    private function stationResponseHeaders(): array
    {
        return trim((string) setting('station_token', '')) !== ''
            ? ['Cache-Control' => 'private, no-store', 'Vary' => 'Authorization', 'Access-Control-Allow-Origin' => null]
            : [];
    }

    private function requireStationAccess(): void
    {
        if (!setting_on('station_enabled', true)) {
            json_error('本站更新源服务未启用。', 404, [], $this->stationResponseHeaders());
        }
        $expected = trim((string) setting('station_token', ''));
        if ($expected === '') {
            return;
        }
        $given = '';
        $auth = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($auth === '' && function_exists('getallheaders')) {
            foreach (getallheaders() as $name => $value) {
                if (is_string($value) && strtolower((string) $name) === 'authorization') {
                    $auth = $value;
                    break;
                }
            }
        }
        if (preg_match('/^Bearer\s+(.+)$/i', trim($auth), $m)) {
            $given = trim($m[1]);
        }
        if ($given !== '' && hash_equals($expected, $given)) {
            return;
        }
        $bucket = 'station_token:' . client_ip();
        if (RateLimiter::hits($bucket) >= 30) {
            header('Retry-After: 900');
            json_error('访问令牌尝试次数过多，请稍后再试。', 429, [], $this->stationResponseHeaders());
        }
        RateLimiter::hit($bucket, 900);
        header('WWW-Authenticate: Bearer');
        json_error('更新源访问令牌无效或缺失。', 401, [], $this->stationResponseHeaders());
    }

    public function options(): void
    {
        http_response_code(204);
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, HEAD, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept');
        header('Access-Control-Max-Age: 86400');
        exit;
    }

    /**
     * @return array<string, mixed>
     */
    private function projectPayload(array $project): array
    {
        $categories = [];
        foreach (SyncService::categoriesFor((int) $project['id']) as $category) {
            $categories[] = ['name' => (string) $category['name'], 'slug' => (string) $category['slug']];
        }
        return [
            'slug' => (string) $project['slug'],
            'name' => (string) $project['name'],
            'repo' => (string) $project['repo_full'],
            'description' => (string) $project['description'],
            'homepage' => (string) $project['homepage'],
            'url' => route_url('/p/' . rawurlencode((string) $project['slug'])),
            'api_url' => api_url('/api/v1/projects/' . rawurlencode((string) $project['slug'])),
            'categories' => $categories,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function releasePayload(array $project, array $release): array
    {
        $slug = (string) $project['slug'];
        $tag = (string) $release['tag'];
        $tagSeg = rawurlencode($tag);
        $assets = [];
        foreach (SyncService::assetsForRelease((int) $release['id'], true) as $asset) {
            $filename = (string) $asset['filename'];
            $fileSeg = rawurlencode($filename);
            $assets[] = [
                'name' => $filename,
                'size' => (int) $asset['size'],
                'sha256' => (string) $asset['sha256'],
                'content_type' => (string) $asset['content_type'],
                'url' => route_url('/download/' . rawurlencode($slug) . '/' . $tagSeg . '/' . $fileSeg),
                'checksum_url' => route_url('/download/' . rawurlencode($slug) . '/' . $tagSeg . '/' . $fileSeg . '.sha256'),
                'github_url' => (string) $asset['github_url'],
                'source' => (bool) $asset['is_source'],
                'verified' => (bool) $asset['verified'],
                'category_id' => !empty($asset['category_id']) ? (int) $asset['category_id'] : null,
                'category' => !empty($asset['category_name']) ? [
                    'name' => (string) $asset['category_name'],
                    'slug' => (string) ($asset['category_slug'] ?? ''),
                ] : null,
            ];
        }
        return [
            'id' => (int) $release['id'],
            'tag' => $tag,
            'version' => $this->versionFromTag($tag),
            'name' => (string) $release['name'],
            'body' => (string) $release['body'],
            'prerelease' => (bool) $release['prerelease'],
            'draft' => false,
            'published_at' => $release['published_at'],
            'html_url' => (string) $release['html_url'],
            'synced_at' => (string) $release['synced_at'],
            'assets' => $assets,
        ];
    }

    /**
     * GitHub Releases API 兼容格式（下载地址指向本站镜像）。
     *
     * @return array<string, mixed>
     */
    private function githubRelease(array $project, array $release): array
    {
        $slug = (string) $project['slug'];
        $tag = (string) $release['tag'];
        $tagSeg = rawurlencode($tag);
        $assets = [];
        $sourceUrl = null;
        foreach (SyncService::assetsForRelease((int) $release['id'], true) as $asset) {
            $filename = (string) $asset['filename'];
            $fileSeg = rawurlencode($filename);
            $localUrl = route_url('/download/' . rawurlencode($slug) . '/' . $tagSeg . '/' . $fileSeg);
            if (!empty($asset['is_source']) && $sourceUrl === null) {
                $sourceUrl = $localUrl;
            }
            $assets[] = [
                'id' => (int) $asset['id'],
                'name' => $filename,
                'size' => (int) $asset['size'],
                'content_type' => (string) $asset['content_type'],
                'digest' => 'sha256:' . (string) $asset['sha256'],
                'browser_download_url' => $localUrl,
                'url' => api_url('/api/v1/projects/' . rawurlencode($slug) . '/releases/' . $tagSeg),
                'created_at' => $release['published_at'],
                'updated_at' => $asset['synced_at'],
                'mirror_verified' => (bool) $asset['verified'],
                'github_url' => (string) $asset['github_url'],
                'category_id' => !empty($asset['category_id']) ? (int) $asset['category_id'] : null,
                'category' => !empty($asset['category_name']) ? [
                    'name' => (string) $asset['category_name'],
                    'slug' => (string) ($asset['category_slug'] ?? ''),
                ] : null,
            ];
        }
        return [
            'id' => (int) ($release['github_release_id'] ?: $release['id']),
            'tag_name' => $tag,
            'name' => (string) $release['name'],
            'body' => (string) $release['body'],
            'draft' => false,
            'prerelease' => (bool) $release['prerelease'],
            'published_at' => $release['published_at'],
            'html_url' => (string) $release['html_url'],
            'target_commitish' => (string) $release['target_commitish'],
            'assets' => $assets,
            'zipball_url' => $sourceUrl ?? (string) $release['zipball_url'],
            'tarball_url' => (string) $release['zipball_url'],
            'mirror' => [
                'provider' => 'origir-cc',
                'project' => $slug,
                'synced_at' => $release['synced_at'],
                'verified' => true,
                'api_url' => api_url('/api/v1/projects/' . rawurlencode($slug) . '/latest'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function meta(): array
    {
        return [
            'mirror' => 'origir-cc',
            'server' => base_url(),
            'server_time' => date('c'),
            'version' => CC_VERSION,
        ];
    }

    private function versionFromTag(string $tag): string
    {
        return (string) preg_replace('/^v/i', '', trim($tag));
    }
}
