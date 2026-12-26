<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;
use Throwable;

final class SyncService
{
    public static function token(): string
    {
        return GitHubClient::token();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function syncAll(): array
    {
        $projects = Database::fetchAll('SELECT * FROM projects WHERE enabled = 1 ORDER BY id ASC');
        $results = [];
        foreach ($projects as $project) {
            $results[] = self::syncProject((int) $project['id']);
        }
        return $results;
    }

    /**
     * 同步某个更新源下全部已启用的上游项目。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function syncSource(int $sourceId): array
    {
        $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$sourceId]);
        if ($source === null) {
            throw new RuntimeException('更新源不存在。');
        }
        $projects = Database::fetchAll(
            "SELECT * FROM projects WHERE source_type = 'station' AND source_id = ? AND enabled = 1 ORDER BY id ASC",
            [$sourceId]
        );
        $results = [];
        foreach ($projects as $project) {
            $results[] = self::syncProject((int) $project['id']);
        }
        if ($projects === []) {
            $now = date('Y-m-d H:i:s');
            Database::run(
                "UPDATE update_sources SET last_synced_at = ?, last_sync_status = 'ok', last_sync_error = NULL, updated_at = ? WHERE id = ?",
                [$now, $now, $sourceId]
            );
        }
        return $results;
    }

    /**
     * 从上游更新站同步单个项目。
     *
     * @param array<string, mixed> $project
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private static function syncStationProject(array $project, array $summary, float $started): array
    {
        $projectId = (int) $project['id'];
        $sourceId = (int) ($project['source_id'] ?? 0);
        $upstreamSlug = trim((string) ($project['upstream_slug'] ?? ''));
        $now = static fn (): string => date('Y-m-d H:i:s');
        try {
            $source = Database::fetch('SELECT * FROM update_sources WHERE id = ?', [$sourceId]);
            if ($source === null) {
                throw new RuntimeException('关联的更新源不存在。');
            }
            if (empty($source['enabled'])) {
                throw new RuntimeException('关联的更新源已停用。');
            }
            if ($upstreamSlug === '') {
                throw new RuntimeException('项目未设置上游项目标识。');
            }
            $base = rtrim((string) $source['base_url'], '/');
            $sourceToken = trim((string) ($source['api_token'] ?? ''));
            $response = StationClient::getJson($base . '/api/v1/station/projects/' . rawurlencode($upstreamSlug), 4 * 1024 * 1024, $sourceToken);
            if (empty($response['ok']) || !is_array($response['data'] ?? null)) {
                throw new RuntimeException('更新站返回的数据格式不正确。');
            }
            $data = $response['data'];
            $upstreamCategories = is_array($data['categories'] ?? null) ? $data['categories'] : [];
            $catMap = self::importCategories($projectId, $upstreamCategories);
            $limit = max(1, min(30, (int) setting('sync_release_limit', 10)));
            $maxBytes = max(1, min(2048, (int) setting('max_asset_mb', 256))) * 1024 * 1024;
            $includePre = !empty($project['include_prerelease']);
            $slug = (string) $project['slug'];
            $releases = [];
            foreach ((array) ($data['releases'] ?? []) as $release) {
                if (!is_array($release) || trim((string) ($release['tag'] ?? '')) === '') {
                    continue;
                }
                if (!$includePre && !empty($release['prerelease'])) {
                    continue;
                }
                $releases[] = $release;
            }
            $releases = array_slice($releases, 0, $limit);
            $errors = [];
            $releaseCount = 0;
            $assetCount = 0;
            $downloadedBytes = 0;

            foreach ($releases as $release) {
                $tag = trim((string) $release['tag']);
                $releaseId = self::upsertRelease($projectId, [
                    'tag_name' => $tag,
                    'name' => (string) ($release['name'] ?? $tag),
                    'body' => (string) ($release['body'] ?? ''),
                    'html_url' => '',
                    'target_commitish' => '',
                    'prerelease' => !empty($release['prerelease']),
                    'draft' => false,
                    'published_at' => is_string($release['published_at'] ?? null) ? $release['published_at'] : $now(),
                    'zipball_url' => '',
                ], $tag, $now());
                $releaseCount++;
                $tagDir = safe_segment($tag, 'release');
                $usedNames = [];
                $upstreamAssets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
                foreach ($upstreamAssets as $asset) {
                    if (!is_array($asset)) {
                        continue;
                    }
                    $origName = (string) ($asset['name'] ?? $asset['filename'] ?? 'asset.bin');
                    $existing = null;
                    try {
                        $filename = safe_filename($origName, 'asset.bin');
                        $filename = self::dedupeName($filename, $usedNames);
                        $usedNames[$filename] = true;
                        $url = (string) ($asset['download_url'] ?? '');
                        if ($url === '') {
                            throw new RuntimeException('缺少下载地址');
                        }
                        $upSize = (int) ($asset['size'] ?? 0);
                        $upSha = strtolower(trim((string) ($asset['sha256'] ?? '')));
                        if ($upSha !== '' && !preg_match('/^[0-9a-f]{64}$/', $upSha)) {
                            throw new RuntimeException('上游 SHA-256 格式无效');
                        }
                        $categoryId = null;
                        $upCat = $asset['category'] ?? null;
                        if (is_array($upCat)) {
                            if (isset($upCat['id']) && isset($catMap['id:' . (int) $upCat['id']])) {
                                $categoryId = $catMap['id:' . (int) $upCat['id']];
                            } elseif (isset($upCat['slug']) && isset($catMap['slug:' . $upCat['slug']])) {
                                $categoryId = $catMap['slug:' . $upCat['slug']];
                            }
                        }
                        $localPath = 'mirrors/' . $slug . '/' . $tagDir . '/' . $filename;
                        $fullPath = STORAGE_PATH . '/' . $localPath;
                        $existing = Database::fetch('SELECT * FROM assets WHERE release_id = ? AND filename = ?', [$releaseId, $filename]);
                        $sha = '';
                        $size = 0;
                        $download = true;
                        if ($existing !== null && (int) $existing['verified'] === 1
                            && (string) $existing['github_url'] === $url
                            && (string) $existing['local_path'] === $localPath
                            && is_file($fullPath)
                        ) {
                            $fileSize = (int) filesize($fullPath);
                            $sizeOk = $upSize <= 0 || $fileSize === $upSize;
                            $shaOk = $upSha === '' || hash_equals($upSha, (string) $existing['sha256']);
                            if ($sizeOk && $shaOk) {
                                $download = false;
                                $sha = (string) $existing['sha256'];
                                $size = $fileSize;
                            }
                        }
                        if ($download) {
                            if ($upSha === '') {
                                throw new RuntimeException('更新站未提供 SHA-256，无法校验文件');
                            }
                            Filesystem::ensureDir(dirname($fullPath));
                            $tmp = STORAGE_PATH . '/tmp/asset-' . bin2hex(random_bytes(6)) . '.part';
                            try {
                                $dl = StationClient::download($url, $tmp, $maxBytes, $sourceToken, $base);
                                if ($upSize > 0 && $dl['size'] !== $upSize) {
                                    throw new RuntimeException('文件大小与更新站记录不一致（' . $dl['size'] . ' ≠ ' . $upSize . '）');
                                }
                                if (!hash_equals($upSha, $dl['sha256'])) {
                                    throw new RuntimeException('SHA-256 与更新站记录不一致');
                                }
                                if (!@rename($tmp, $fullPath)) {
                                    if (!@copy($tmp, $fullPath)) {
                                        throw new RuntimeException('无法保存镜像文件');
                                    }
                                    @unlink($tmp);
                                }
                                $sha = $dl['sha256'];
                                $size = $dl['size'];
                                $downloadedBytes += $size;
                            } finally {
                                if (is_file($tmp)) {
                                    @unlink($tmp);
                                }
                            }
                        }
                        $contentType = trim((string) ($asset['content_type'] ?? ''));
                        self::upsertAsset($releaseId, [
                            'filename' => $filename,
                            'content_type' => $contentType !== '' ? $contentType : 'application/octet-stream',
                            'size' => $size,
                            'sha256' => $sha,
                            'github_url' => $url,
                            'local_path' => $localPath,
                            'is_source' => !empty($asset['source']) ? 1 : 0,
                            'verified' => 1,
                            'verified_at' => $now(),
                            'synced_at' => $now(),
                            'category_id' => $categoryId,
                        ]);
                        $assetCount++;
                    } catch (Throwable $e) {
                        if (is_array($existing)) {
                            Database::run('UPDATE assets SET verified = 0, verified_at = ? WHERE id = ?', [$now(), $existing['id']]);
                        }
                        $errors[] = $origName . '：' . $e->getMessage();
                        app_log('station asset sync failed', ['project' => $slug, 'tag' => $tag, 'asset' => $origName, 'error' => $e->getMessage()]);
                    }
                }
            }

            $status = $errors === [] ? 'ok' : 'partial';
            $message = $errors === []
                ? '同步完成：' . $releaseCount . ' 个版本，' . $assetCount . ' 个文件'
                : '部分资产未能镜像：' . implode('；', array_slice($errors, 0, 3));
            $nowStr = $now();
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$nowStr, $status, $errors === [] ? null : $message, $projectId]
            );
            Database::run(
                'UPDATE update_sources SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ?, updated_at = ? WHERE id = ?',
                [$nowStr, $status, $errors === [] ? null : $message, $nowStr, $sourceId]
            );
            self::log($projectId, $status, $message, $releaseCount, $assetCount, $downloadedBytes, $started);
            self::pruneLogs();
            $summary['status'] = $status;
            $summary['message'] = $message;
            $summary['releases'] = $releaseCount;
            $summary['assets'] = $assetCount;
            $summary['bytes'] = $downloadedBytes;
            return $summary;
        } catch (Throwable $e) {
            app_log('station project sync failed', ['project' => $project['slug'], 'error' => $e->getMessage()]);
            $nowStr = $now();
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$nowStr, 'error', $e->getMessage(), $projectId]
            );
            if ($sourceId > 0) {
                Database::run(
                    "UPDATE update_sources SET last_synced_at = ?, last_sync_status = 'error', last_sync_error = ?, updated_at = ? WHERE id = ?",
                    [$nowStr, $e->getMessage(), $nowStr, $sourceId]
                );
            }
            self::log($projectId, 'error', $e->getMessage(), 0, 0, 0, $started);
            $summary['status'] = 'error';
            $summary['message'] = $e->getMessage();
            return $summary;
        }
    }

    /**
     * 校验并规范化外部项目的在线检测清单地址；空字符串表示不启用在线检测。
     */
    public static function normalizeManifestUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (strlen($url) > 500 || preg_match('/[\x00-\x20\x7f]/', $url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('在线检测清单地址格式无效，需为 http:// 或 https:// 开头的完整地址。');
        }
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        if (!is_array($parts) || empty($parts['host']) || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('在线检测清单地址需以 http:// 或 https:// 开头。');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('在线检测清单地址不能包含账号信息。');
        }
        return $url;
    }

    /**
     * 外部项目：读取在线检测清单（JSON），发现版本与安装包后下载到本地镜像并核对大小与 SHA-256。
     *
     * 清单格式：单个版本对象，或 {"releases": [版本对象, ...]}；也支持顶层直接为版本对象数组。
     * 版本对象字段：version 或 tag（至少一个）、name、notes/body、published_at、prerelease，
     * assets: [{name, url, sha256, size?, category?, content_type?}]。
     *
     * @param array<string, mixed> $project
     * @param array<string, mixed> $summary
     * @return array<string, mixed>
     */
    private static function syncExternalProject(array $project, array $summary, float $started): array
    {
        $projectId = (int) $project['id'];
        $now = static fn (): string => date('Y-m-d H:i:s');
        $manifestUrl = trim((string) ($project['manifest_url'] ?? ''));
        if ($manifestUrl === '') {
            $message = '未配置在线检测清单，仅使用手动上传的安装包';
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = NULL WHERE id = ?',
                [$now(), 'ok', $projectId]
            );
            self::log($projectId, 'skipped', $message, 0, 0, 0, $started);
            $summary['status'] = 'ok';
            $summary['message'] = $message;
            return $summary;
        }
        try {
            try {
                $manifest = StationClient::getJson($manifestUrl, 4 * 1024 * 1024);
            } catch (Throwable $e) {
                throw new RuntimeException('读取在线检测清单失败：' . $e->getMessage());
            }
            if (array_key_exists('releases', $manifest)) {
                if (!is_array($manifest['releases'])) {
                    throw new RuntimeException('在线检测清单中的 releases 字段应为数组。');
                }
                $rawReleases = $manifest['releases'];
            } elseif (array_is_list($manifest)) {
                $rawReleases = $manifest;
            } else {
                $rawReleases = [$manifest];
            }
            $limit = max(1, min(30, (int) setting('sync_release_limit', 10)));
            $maxBytes = max(1, min(2048, (int) setting('max_asset_mb', 256))) * 1024 * 1024;
            $includePre = !empty($project['include_prerelease']);
            $slug = (string) $project['slug'];
            $releases = [];
            foreach ($rawReleases as $release) {
                if (!is_array($release)) {
                    continue;
                }
                if (!$includePre && !empty($release['prerelease'])) {
                    continue;
                }
                $releases[] = $release;
            }
            $releases = array_slice($releases, 0, $limit);

            $errors = [];
            $releaseCount = 0;
            $assetCount = 0;
            $downloadedBytes = 0;
            $categoryCache = [];
            foreach ($releases as $release) {
                $tag = trim((string) ($release['tag'] ?? ''));
                if ($tag === '') {
                    $version = trim((string) ($release['version'] ?? ''));
                    if ($version !== '') {
                        $tag = 'v' . ltrim($version, 'vV');
                    }
                }
                if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9._+-]{0,79}$~', $tag)) {
                    $errors[] = '清单包含无效的版本标识' . ($tag !== '' ? '：' . $tag : '（缺少 version 或 tag）');
                    continue;
                }
                $name = trim((string) ($release['name'] ?? ''));
                if ($name === '') {
                    $name = $tag;
                }
                $body = (string) ($release['notes'] ?? $release['body'] ?? '');
                $publishedAt = trim((string) ($release['published_at'] ?? ''));
                if ($publishedAt === '') {
                    $publishedAt = $now();
                }
                $publishedAt = mb_substr($publishedAt, 0, 64, 'UTF-8');
                $releaseId = self::upsertRelease($projectId, [
                    'name' => mb_substr($name, 0, 120, 'UTF-8'),
                    'body' => mb_substr($body, 0, 20000, 'UTF-8'),
                    'html_url' => '',
                    'prerelease' => !empty($release['prerelease']),
                    'draft' => false,
                    'published_at' => $publishedAt,
                    'zipball_url' => '',
                ], $tag, $now());
                $releaseCount++;
                $tagDir = safe_segment($tag, 'release');
                $usedNames = [];
                $upstreamAssets = $release['assets'] ?? [];
                if (!is_array($upstreamAssets)) {
                    $errors[] = $tag . '：assets 字段应为数组';
                    $upstreamAssets = [];
                }
                foreach ($upstreamAssets as $asset) {
                    if (!is_array($asset)) {
                        continue;
                    }
                    $origName = (string) ($asset['name'] ?? $asset['filename'] ?? 'asset.bin');
                    $existing = null;
                    try {
                        $filename = safe_filename($origName, 'asset.bin');
                        $filename = self::dedupeName($filename, $usedNames);
                        $usedNames[$filename] = true;
                        $url = trim((string) ($asset['url'] ?? $asset['download_url'] ?? ''));
                        if ($url === '') {
                            throw new RuntimeException('缺少下载地址');
                        }
                        $upSha = strtolower(trim((string) ($asset['sha256'] ?? '')));
                        $upSha = (string) preg_replace('~^sha256:~i', '', $upSha);
                        if (!preg_match('/^[0-9a-f]{64}$/', $upSha)) {
                            throw new RuntimeException('清单未提供有效的 SHA-256');
                        }
                        $upSize = (int) ($asset['size'] ?? 0);
                        $categoryId = null;
                        $catRaw = $asset['category'] ?? null;
                        $catName = '';
                        if (is_string($catRaw)) {
                            $catName = trim($catRaw);
                        } elseif (is_array($catRaw)) {
                            $catName = trim((string) ($catRaw['name'] ?? $catRaw['slug'] ?? ''));
                        }
                        if ($catName !== '') {
                            $catName = mb_substr($catName, 0, 40, 'UTF-8');
                            if (!array_key_exists($catName, $categoryCache)) {
                                $cat = Database::fetch('SELECT id FROM categories WHERE project_id = ? AND name = ?', [$projectId, $catName]);
                                if ($cat === null) {
                                    try {
                                        $cat = self::addCategory($projectId, $catName);
                                    } catch (Throwable $e) {
                                        $cat = Database::fetch('SELECT id FROM categories WHERE project_id = ? AND name = ?', [$projectId, $catName]);
                                    }
                                }
                                $categoryCache[$catName] = $cat !== null ? (int) $cat['id'] : null;
                            }
                            $categoryId = $categoryCache[$catName];
                        }
                        $localPath = 'mirrors/' . $slug . '/' . $tagDir . '/' . $filename;
                        $fullPath = STORAGE_PATH . '/' . $localPath;
                        $existing = Database::fetch('SELECT * FROM assets WHERE release_id = ? AND filename = ?', [$releaseId, $filename]);
                        $sha = '';
                        $size = 0;
                        $contentType = trim((string) ($asset['content_type'] ?? 'application/octet-stream'));
                        if ($contentType === '') {
                            $contentType = 'application/octet-stream';
                        }
                        $download = true;
                        if ($existing !== null && (int) $existing['verified'] === 1
                            && (string) $existing['github_url'] === $url
                            && (string) $existing['local_path'] === $localPath
                            && is_file($fullPath)
                        ) {
                            $fileSize = (int) filesize($fullPath);
                            $sizeOk = $upSize <= 0 || $fileSize === $upSize;
                            if ($sizeOk && hash_equals($upSha, (string) $existing['sha256'])) {
                                $download = false;
                                $sha = (string) $existing['sha256'];
                                $size = $fileSize;
                            }
                        }
                        if ($download) {
                            Filesystem::ensureDir(dirname($fullPath));
                            $tmp = STORAGE_PATH . '/tmp/asset-' . bin2hex(random_bytes(6)) . '.part';
                            try {
                                $dl = StationClient::download($url, $tmp, $maxBytes);
                                if ($upSize > 0 && $dl['size'] !== $upSize) {
                                    throw new RuntimeException('文件大小与清单记录不一致（' . $dl['size'] . ' ≠ ' . $upSize . '）');
                                }
                                if (!hash_equals($upSha, $dl['sha256'])) {
                                    throw new RuntimeException('SHA-256 与清单记录不一致');
                                }
                                if (!@rename($tmp, $fullPath)) {
                                    if (!@copy($tmp, $fullPath)) {
                                        throw new RuntimeException('无法保存镜像文件');
                                    }
                                    @unlink($tmp);
                                }
                                $sha = $dl['sha256'];
                                $size = $dl['size'];
                                $downloadedBytes += $size;
                                if ($contentType === 'application/octet-stream' && $dl['content_type'] !== '') {
                                    $contentType = $dl['content_type'];
                                }
                            } finally {
                                if (is_file($tmp)) {
                                    @unlink($tmp);
                                }
                            }
                        }
                        $assetData = [
                            'filename' => $filename,
                            'content_type' => $contentType,
                            'size' => $size,
                            'sha256' => $sha,
                            'github_url' => $url,
                            'local_path' => $localPath,
                            'is_source' => 0,
                            'verified' => 1,
                            'verified_at' => $now(),
                            'synced_at' => $now(),
                        ];
                        if ($categoryId !== null) {
                            $assetData['category_id'] = $categoryId;
                        }
                        self::upsertAsset($releaseId, $assetData);
                        $assetCount++;
                    } catch (Throwable $e) {
                        if (is_array($existing)) {
                            Database::run('UPDATE assets SET verified = 0, verified_at = ? WHERE id = ?', [$now(), $existing['id']]);
                        }
                        $errors[] = $origName . '：' . $e->getMessage();
                        app_log('external asset sync failed', ['project' => $slug, 'tag' => $tag, 'asset' => $origName, 'error' => $e->getMessage()]);
                    }
                }
            }

            $status = $errors === [] ? 'ok' : 'partial';
            if ($errors !== []) {
                $message = '部分安装包未能镜像：' . implode('；', array_slice($errors, 0, 3));
            } elseif ($releaseCount === 0) {
                $message = '在线检测清单中没有可用的版本';
            } else {
                $message = '在线检测完成：' . $releaseCount . ' 个版本，' . $assetCount . ' 个文件';
            }
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$now(), $status, $errors === [] ? null : $message, $projectId]
            );
            self::log($projectId, $status, $message, $releaseCount, $assetCount, $downloadedBytes, $started);
            self::pruneLogs();
            $summary['status'] = $status;
            $summary['message'] = $message;
            $summary['releases'] = $releaseCount;
            $summary['assets'] = $assetCount;
            $summary['bytes'] = $downloadedBytes;
            return $summary;
        } catch (Throwable $e) {
            app_log('external project sync failed', ['project' => $project['slug'], 'error' => $e->getMessage()]);
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$now(), 'error', $e->getMessage(), $projectId]
            );
            self::log($projectId, 'error', $e->getMessage(), 0, 0, 0, $started);
            $summary['status'] = 'error';
            $summary['message'] = $e->getMessage();
            return $summary;
        }
    }

    /**
     * @param array<int, mixed> $upstreamCategories
     * @return array<string, int>
     */
    private static function importCategories(int $projectId, array $upstreamCategories): array
    {
        $map = [];
        foreach ($upstreamCategories as $cat) {
            if (!is_array($cat)) {
                continue;
            }
            $name = trim((string) ($cat['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $slug = trim((string) ($cat['slug'] ?? ''));
            $local = null;
            if ($slug !== '') {
                $local = Database::fetch('SELECT * FROM categories WHERE project_id = ? AND slug = ?', [$projectId, $slug]);
            }
            if ($local === null) {
                $local = Database::fetch('SELECT * FROM categories WHERE project_id = ? AND name = ?', [$projectId, $name]);
            }
            if ($local === null) {
                try {
                    $local = self::addCategory($projectId, $name, $slug);
                } catch (Throwable $e) {
                    $local = Database::fetch('SELECT * FROM categories WHERE project_id = ? AND name = ?', [$projectId, $name]);
                }
            }
            if ($local === null) {
                continue;
            }
            if (isset($cat['id'])) {
                $map['id:' . (int) $cat['id']] = (int) $local['id'];
            }
            if ($slug !== '') {
                $map['slug:' . $slug] = (int) $local['id'];
            }
            $map['slug:' . (string) $local['slug']] = (int) $local['id'];
        }
        return $map;
    }

    /**
     * 更新站清单（供其他 ORIGIR · CC 实例作为上游更新源发现项目）。
     *
     * @return array<string, mixed>
     */
    public static function stationIndex(): array
    {
        $projects = self::projectsWithLatest(true);
        $items = [];
        foreach ($projects as $project) {
            $latest = $project['latest'] ?? null;
            $categories = [];
            foreach (self::categoriesFor((int) $project['id']) as $cat) {
                $categories[] = ['name' => (string) $cat['name'], 'slug' => (string) $cat['slug']];
            }
            $items[] = [
                'slug' => (string) $project['slug'],
                'name' => (string) $project['name'],
                'description' => (string) $project['description'],
                'homepage' => (string) $project['homepage'],
                'repo' => (string) $project['repo_full'],
                'source_type' => (string) ($project['source_type'] ?? 'github'),
                'release_count' => (int) $project['release_count'],
                'asset_count' => (int) $project['asset_count'],
                'asset_bytes' => (int) $project['asset_bytes'],
                'latest_tag' => is_array($latest) ? (string) $latest['tag'] : null,
                'latest_published_at' => is_array($latest) ? $latest['published_at'] : null,
                'updated_at' => is_array($latest) ? (string) $latest['synced_at'] : null,
                'url' => route_url('/p/' . rawurlencode((string) $project['slug'])),
                'station_url' => api_url('/api/v1/station/projects/' . rawurlencode((string) $project['slug'])),
                'categories' => $categories,
            ];
        }
        $stationName = trim((string) setting('station_name', ''));
        $stationDesc = trim((string) setting('station_description', ''));
        return [
            'station' => [
                'name' => $stationName !== '' ? $stationName : (string) setting('site_name', CC_NAME),
                'description' => $stationDesc !== '' ? $stationDesc : (string) setting('site_description', ''),
                'version' => CC_VERSION,
                'base_url' => base_url(),
                'generated_at' => date('c'),
                'requires_token' => trim((string) setting('station_token', '')) !== '',
            ],
            'projects' => $items,
        ];
    }

    /**
     * 更新站项目详情（含分类、版本与可下载资产）。
     *
     * @param array<string, mixed> $project
     * @return array<string, mixed>
     */
    public static function stationProjectDetail(array $project): array
    {
        $categories = [];
        foreach (self::categoriesFor((int) $project['id']) as $cat) {
            $categories[] = ['id' => (int) $cat['id'], 'name' => (string) $cat['name'], 'slug' => (string) $cat['slug']];
        }
        $slug = (string) $project['slug'];
        $releases = [];
        foreach (self::releasesFor((int) $project['id'], 30, true) as $release) {
            $assets = [];
            foreach (self::assetsForRelease((int) $release['id'], true) as $asset) {
                $filename = (string) $asset['filename'];
                $downloadUrl = api_url('/download/' . rawurlencode($slug) . '/' . rawurlencode((string) $release['tag']) . '/' . rawurlencode($filename));
                $category = null;
                if (!empty($asset['category_id']) && !empty($asset['category_name'])) {
                    $category = [
                        'id' => (int) $asset['category_id'],
                        'name' => (string) $asset['category_name'],
                        'slug' => (string) ($asset['category_slug'] ?? ''),
                    ];
                }
                $assets[] = [
                    'name' => $filename,
                    'size' => (int) $asset['size'],
                    'sha256' => (string) $asset['sha256'],
                    'content_type' => (string) $asset['content_type'],
                    'download_url' => $downloadUrl,
                    'checksum_url' => $downloadUrl . '.sha256',
                    'source' => (bool) $asset['is_source'],
                    'category' => $category,
                ];
            }
            $releases[] = [
                'id' => (int) $release['id'],
                'tag' => (string) $release['tag'],
                'name' => (string) $release['name'],
                'body' => (string) $release['body'],
                'prerelease' => (bool) $release['prerelease'],
                'published_at' => $release['published_at'],
                'synced_at' => (string) $release['synced_at'],
                'assets' => $assets,
            ];
        }
        return [
            'project' => [
                'slug' => $slug,
                'name' => (string) $project['name'],
                'description' => (string) $project['description'],
                'homepage' => (string) $project['homepage'],
                'repo' => (string) $project['repo_full'],
                'url' => route_url('/p/' . rawurlencode($slug)),
            ],
            'categories' => $categories,
            'releases' => $releases,
        ];
    }

    /**
     * 手动上传更新包：检查 ZIP 结构、大小与 SHA-256 后保存为指定版本的镜像资产。
     *
     * @return array{tag:string, filename:string, size:int, sha256:string, release_created:bool, replaced:bool}
     */
    public static function uploadPackage(
        int $projectId,
        string $tmpPath,
        string $originalName,
        string $tagInput,
        string $releaseName = '',
        string $releaseBody = '',
        ?string $expectedSha256 = null,
        ?int $categoryId = null
    ): array {
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if ($project === null) {
            throw new RuntimeException('项目不存在。');
        }
        $started = microtime(true);
        try {
            $result = self::performUpload($project, $tmpPath, $originalName, $tagInput, $releaseName, $releaseBody, $expectedSha256, $categoryId);
            $message = '手动上传：' . $result['filename'] . ' → ' . $result['tag'] . '（ZIP 结构检查通过，已记录 SHA-256）';
            self::log($projectId, 'ok', $message, $result['release_created'] ? 1 : 0, 1, $result['size'], $started);
            return $result;
        } catch (Throwable $e) {
            self::log($projectId, 'error', '手动上传失败：' . $e->getMessage(), 0, 0, 0, $started);
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $project
     * @return array{tag:string, filename:string, size:int, sha256:string, release_created:bool, replaced:bool}
     */
    private static function performUpload(
        array $project,
        string $tmpPath,
        string $originalName,
        string $tagInput,
        string $releaseName,
        string $releaseBody,
        ?string $expectedSha256,
        ?int $categoryId = null
    ): array {
        $tag = trim($tagInput);
        if (!preg_match('~^[A-Za-z0-9][A-Za-z0-9._+-]{0,79}$~', $tag)) {
            throw new RuntimeException('版本标签需以字母或数字开头，只能包含字母、数字、点、下划线、加号或连字符，长度不超过 80 个字符。');
        }
        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new RuntimeException('未收到上传文件或临时文件不可读。');
        }
        $size = (int) filesize($tmpPath);
        if ($size <= 0) {
            throw new RuntimeException('上传文件为空。');
        }
        $maxBytes = max(1, min(2048, (int) setting('max_asset_mb', 256))) * 1024 * 1024;
        if ($size > $maxBytes) {
            throw new RuntimeException('文件超过大小上限（当前上限 ' . format_bytes($maxBytes) . '）。');
        }

        $filename = safe_filename($originalName, 'package.zip');
        if (!preg_match('~\.zip$~i', $filename)) {
            throw new RuntimeException('仅支持上传 .zip 压缩包。');
        }
        $stem = pathinfo($filename, PATHINFO_FILENAME);
        if (!preg_match('/[A-Za-z0-9]/', $stem)) {
            $filename = safe_segment((string) $project['slug'], 'package') . '-' . safe_segment($tag, 'release') . '.zip';
        }

        $head = (string) @file_get_contents($tmpPath, false, null, 0, 4);
        if (!in_array($head, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
            throw new RuntimeException('文件不是有效的 ZIP 压缩包。');
        }
        if (class_exists(\ZipArchive::class)) {
            $zip = new \ZipArchive();
            $opened = $zip->open($tmpPath, \ZipArchive::CHECKCONS);
            if ($opened !== true) {
                throw new RuntimeException('ZIP 压缩包结构校验未通过，文件可能已损坏。');
            }
            $entries = (int) $zip->numFiles;
            $zip->close();
            if ($entries < 1) {
                throw new RuntimeException('ZIP 压缩包内没有文件。');
            }
        }

        $sha = hash_file('sha256', $tmpPath);
        if (!is_string($sha) || $sha === '') {
            throw new RuntimeException('无法计算上传文件的 SHA-256。');
        }
        $expected = null;
        if ($expectedSha256 !== null && trim($expectedSha256) !== '') {
            $expected = strtolower(preg_replace('~^sha256:~i', '', trim($expectedSha256)) ?? '');
            if (!preg_match('/^[0-9a-f]{64}$/', $expected)) {
                throw new RuntimeException('预期 SHA-256 格式不正确，应为 64 位十六进制。');
            }
            if (!hash_equals($expected, $sha)) {
                throw new RuntimeException('SHA-256 与填写的预期值不一致，已拒绝保存。');
            }
        }

        $slug = (string) $project['slug'];
        if ($categoryId !== null && $categoryId > 0) {
            $cat = Database::fetch('SELECT id FROM categories WHERE id = ? AND project_id = ?', [$categoryId, (int) $project['id']]);
            if ($cat === null) {
                throw new RuntimeException('所选分类不属于该项目。');
            }
            $categoryId = (int) $cat['id'];
        } else {
            $categoryId = null;
        }
        $tagDir = safe_segment($tag, 'release');
        $localPath = 'mirrors/' . $slug . '/' . $tagDir . '/' . $filename;
        $fullPath = STORAGE_PATH . '/' . $localPath;
        $now = date('Y-m-d H:i:s');

        Filesystem::ensureDir(dirname($fullPath));
        $staging = STORAGE_PATH . '/tmp/upload-' . bin2hex(random_bytes(6)) . '.part';
        if (!@copy($tmpPath, $staging)) {
            throw new RuntimeException('无法保存上传文件，请检查 storage/ 目录权限与磁盘空间。');
        }
        if (!@rename($staging, $fullPath)) {
            if (!@copy($staging, $fullPath)) {
                @unlink($staging);
                throw new RuntimeException('无法保存上传文件，请检查 storage/ 目录权限与磁盘空间。');
            }
            @unlink($staging);
        }

        $existingRelease = Database::fetch('SELECT * FROM releases WHERE project_id = ? AND tag = ?', [(int) $project['id'], $tag]);
        $releaseCreated = false;
        if ($existingRelease === null) {
            $name = trim($releaseName);
            if ($name === '') {
                $name = $tag;
            }
            $body = trim($releaseBody);
            $releaseId = Database::insert('releases', [
                'project_id' => (int) $project['id'],
                'github_release_id' => null,
                'tag' => $tag,
                'name' => mb_substr($name, 0, 120, 'UTF-8'),
                'body' => mb_substr($body, 0, 5000, 'UTF-8'),
                'html_url' => '',
                'target_commitish' => '',
                'prerelease' => 0,
                'draft' => 0,
                'published_at' => $now,
                'zipball_url' => '',
                'synced_at' => $now,
            ]);
            $releaseCreated = true;
        } else {
            $releaseId = (int) $existingRelease['id'];
        }
        $existingAsset = Database::fetch('SELECT id FROM assets WHERE release_id = ? AND filename = ?', [$releaseId, $filename]);

        self::upsertAsset($releaseId, [
            'filename' => $filename,
            'content_type' => 'application/zip',
            'size' => $size,
            'sha256' => $sha,
            'github_url' => '',
            'local_path' => $localPath,
            'is_source' => 0,
            'verified' => 1,
            'verified_at' => $now,
            'synced_at' => $now,
            'category_id' => $categoryId,
        ]);

        return [
            'tag' => $tag,
            'filename' => $filename,
            'size' => $size,
            'sha256' => $sha,
            'release_created' => $releaseCreated,
            'replaced' => $existingAsset !== null,
        ];
    }

    public static function scheduledSyncInterval(): int
    {
        return max(1, min(1440, (int) setting('auto_sync_interval', 15)));
    }

    /**
     * @return array{enabled:bool, interval:int, last_at:?string, last_result:string, next_at:?string, due:bool}
     */
    public static function scheduledSyncState(): array
    {
        $enabled = setting_on('auto_sync_enabled');
        $interval = self::scheduledSyncInterval();
        $lastAt = trim((string) setting('auto_sync_last_at', ''));
        $lastTs = $lastAt !== '' ? strtotime($lastAt) : false;
        if ($lastTs === false) {
            $lastTs = null;
        }
        $due = $enabled && ($lastTs === null || (time() - $lastTs) >= $interval * 60);
        $nextTs = null;
        if ($enabled) {
            $nextTs = $lastTs !== null ? $lastTs + $interval * 60 : time();
        }
        return [
            'enabled' => $enabled,
            'interval' => $interval,
            'last_at' => $lastTs !== null ? date('Y-m-d H:i:s', $lastTs) : null,
            'last_result' => (string) setting('auto_sync_last_result', ''),
            'next_at' => $nextTs !== null ? date('Y-m-d H:i:s', $nextTs) : null,
            'due' => $due,
        ];
    }

    public static function scheduledSyncDue(): bool
    {
        return self::scheduledSyncState()['due'];
    }

    /**
     * 执行到期的定时同步。未开启、未到期或已有任务在运行时返回 null。
     *
     * @return array<int, array<string, mixed>>|null
     */
    public static function runScheduledSyncIfDue(): ?array
    {
        if (!self::scheduledSyncDue()) {
            return null;
        }
        $lockDir = STORAGE_PATH . '/tmp';
        if (!is_dir($lockDir)) {
            @mkdir($lockDir, 0755, true);
        }
        $lock = @fopen($lockDir . '/auto-sync.lock', 'c');
        if ($lock === false) {
            return null;
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            return null;
        }
        try {
            // 取得锁后再次确认，避免并发请求重复执行。
            if (!self::scheduledSyncDue()) {
                return null;
            }
            Settings::setMany([
                'auto_sync_last_at' => date('Y-m-d H:i:s'),
                'auto_sync_last_result' => '正在同步…',
            ]);
            app_log('scheduled sync started');
            try {
                $results = self::syncAll();
            } catch (Throwable $e) {
                Settings::set('auto_sync_last_result', '执行失败：' . $e->getMessage());
                app_log('scheduled sync failed', ['error' => $e->getMessage()]);
                return null;
            }
            $ok = 0;
            $partial = 0;
            $failed = 0;
            $firstError = '';
            foreach ($results as $result) {
                if ($result['status'] === 'ok') {
                    $ok++;
                    continue;
                }
                if ($result['status'] === 'partial') {
                    $partial++;
                } else {
                    $failed++;
                }
                if ($firstError === '') {
                    $firstError = $result['name'] . '：' . $result['message'];
                }
            }
            if ($results === []) {
                $message = '没有启用的项目';
            } else {
                $message = '完成：' . $ok . ' 个正常，' . $partial . ' 个部分异常，' . $failed . ' 个失败';
                if ($firstError !== '') {
                    $message .= '（' . mb_strimwidth($firstError, 0, 120, '…', 'UTF-8') . '）';
                }
            }
            Settings::set('auto_sync_last_result', $message);
            app_log('scheduled sync finished', ['ok' => $ok, 'partial' => $partial, 'failed' => $failed]);
            return $results;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * 同步单个项目的 GitHub Releases 与附件到本地镜像，逐个文件计算并校验 SHA-256。
     *
     * @return array{project_id:int, slug:string, name:string, status:string, message:string, releases:int, assets:int, bytes:int}
     */
    public static function syncProject(int $projectId): array
    {
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if ($project === null) {
            throw new RuntimeException('项目不存在。');
        }
        $started = microtime(true);
        $now = static fn (): string => date('Y-m-d H:i:s');
        $summary = [
            'project_id' => (int) $project['id'],
            'slug' => (string) $project['slug'],
            'name' => (string) $project['name'],
            'status' => 'error',
            'message' => '',
            'releases' => 0,
            'assets' => 0,
            'bytes' => 0,
        ];
        $sourceType = (string) ($project['source_type'] ?? 'github');
        if ($sourceType === 'station') {
            return self::syncStationProject($project, $summary, $started);
        }
        if ($sourceType === 'external') {
            return self::syncExternalProject($project, $summary, $started);
        }

        try {
            $fetched = GitHubClient::fetchReleases(
                (string) $project['repo_owner'],
                (string) $project['repo_name'],
                $project['etag'] !== null && $project['etag'] !== '' ? (string) $project['etag'] : null
            );
            if ((int) $fetched['status'] === 304) {
                $needsRepair = (int) Database::value(
                    'SELECT COUNT(*) FROM assets a JOIN releases r ON r.id = a.release_id WHERE r.project_id = ? AND a.verified = 0',
                    [$projectId]
                ) > 0;
                if (!$needsRepair) {
                    $message = 'GitHub 返回 304，自上次同步以来没有变化';
                    Database::run(
                        'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = NULL WHERE id = ?',
                        [$now(), 'ok', $projectId]
                    );
                    self::log($projectId, 'skipped', $message, 0, 0, 0, $started);
                    $summary['status'] = 'ok';
                    $summary['message'] = $message;
                    return $summary;
                }
                // 存在未通过校验或缺失的镜像资产：忽略 ETag 重新拉取，以修复这些文件。
                $fetched = GitHubClient::fetchReleases(
                    (string) $project['repo_owner'],
                    (string) $project['repo_name'],
                    null
                );
            }

            $limit = max(1, min(30, (int) setting('sync_release_limit', 10)));
            $maxBytes = max(1, min(2048, (int) setting('max_asset_mb', 256))) * 1024 * 1024;
            $includePre = !empty($project['include_prerelease']);
            $mirrorSource = !empty($project['mirror_source']);
            $slug = (string) $project['slug'];

            $releases = [];
            foreach ($fetched['releases'] as $release) {
                if (!is_array($release) || !empty($release['draft'])) {
                    continue;
                }
                if (!$includePre && !empty($release['prerelease'])) {
                    continue;
                }
                $releases[] = $release;
            }
            $releases = array_slice($releases, 0, $limit);

            $errors = [];
            $releaseCount = 0;
            $assetCount = 0;
            $downloadedBytes = 0;

            foreach ($releases as $release) {
                $tag = trim((string) ($release['tag_name'] ?? ''));
                if ($tag === '') {
                    continue;
                }
                $releaseId = self::upsertRelease($projectId, $release, $tag, $now());
                $releaseCount++;
                $tagDir = safe_segment($tag, 'release');
                $upstreamAssets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
                $usedNames = [];

                if ($upstreamAssets !== []) {
                    foreach ($upstreamAssets as $asset) {
                        if (!is_array($asset)) {
                            continue;
                        }
                        $origName = (string) ($asset['name'] ?? 'asset.bin');
                        try {
                            $filename = safe_filename($origName, 'asset.bin');
                            $filename = self::dedupeName($filename, $usedNames);
                            $usedNames[$filename] = true;

                            $githubUrl = (string) ($asset['browser_download_url'] ?? '');
                            if ($githubUrl === '') {
                                throw new RuntimeException('缺少下载地址');
                            }
                            $upstreamSize = (int) ($asset['size'] ?? 0);
                            $digest = self::normalizeDigest($asset['digest'] ?? null);
                            $localPath = 'mirrors/' . $slug . '/' . $tagDir . '/' . $filename;
                            $fullPath = STORAGE_PATH . '/' . $localPath;
                            $existing = Database::fetch('SELECT * FROM assets WHERE release_id = ? AND filename = ?', [$releaseId, $filename]);

                            $sha = '';
                            $size = 0;
                            $contentType = (string) ($asset['content_type'] ?? 'application/octet-stream');
                            $download = true;
                            if ($existing !== null && (int) $existing['verified'] === 1
                                && (string) $existing['github_url'] === $githubUrl
                                && (string) $existing['local_path'] === $localPath
                                && is_file($fullPath)
                            ) {
                                $fileSize = (int) filesize($fullPath);
                                $sizeOk = $upstreamSize <= 0 || $fileSize === $upstreamSize;
                                $digestOk = $digest === null || hash_equals($digest, (string) $existing['sha256']);
                                if ($sizeOk && $digestOk) {
                                    $download = false;
                                    $sha = (string) $existing['sha256'];
                                    $size = $fileSize;
                                }
                            }
                            if ($download) {
                                Filesystem::ensureDir(dirname($fullPath));
                                $tmp = STORAGE_PATH . '/tmp/asset-' . bin2hex(random_bytes(6)) . '.part';
                                try {
                                    $dl = GitHubClient::download($githubUrl, $tmp, $maxBytes);
                                    if ($upstreamSize > 0 && $dl['size'] !== $upstreamSize) {
                                        throw new RuntimeException('文件大小与 GitHub 记录不一致（' . $dl['size'] . ' ≠ ' . $upstreamSize . '）');
                                    }
                                    if ($digest !== null && !hash_equals($digest, $dl['sha256'])) {
                                        throw new RuntimeException('SHA-256 与 GitHub digest 不一致');
                                    }
                                    if (!@rename($tmp, $fullPath)) {
                                        if (!@copy($tmp, $fullPath)) {
                                            throw new RuntimeException('无法保存镜像文件');
                                        }
                                        @unlink($tmp);
                                    }
                                    $sha = $dl['sha256'];
                                    $size = $dl['size'];
                                    $downloadedBytes += $size;
                                    if ($contentType === '' || $contentType === 'application/octet-stream') {
                                        $contentType = $dl['content_type'];
                                    }
                                } finally {
                                    if (is_file($tmp)) {
                                        @unlink($tmp);
                                    }
                                }
                            }
                            self::upsertAsset($releaseId, [
                                'filename' => $filename,
                                'content_type' => $contentType !== '' ? $contentType : 'application/octet-stream',
                                'size' => $size,
                                'sha256' => $sha,
                                'github_url' => $githubUrl,
                                'local_path' => $localPath,
                                'is_source' => 0,
                                'verified' => 1,
                                'verified_at' => $now(),
                                'synced_at' => $now(),
                            ]);
                            $assetCount++;
                        } catch (Throwable $e) {
                            if (isset($existing) && is_array($existing)) {
                                Database::run('UPDATE assets SET verified = 0, verified_at = ? WHERE id = ?', [$now(), $existing['id']]);
                            }
                            $errors[] = $origName . '：' . $e->getMessage();
                            app_log('asset sync failed', ['project' => $slug, 'tag' => $tag, 'asset' => $origName, 'error' => $e->getMessage()]);
                        }
                    }
                } elseif ($mirrorSource && !empty($release['zipball_url'])) {
                    try {
                        $filename = safe_filename((string) $project['repo_name'] . '-' . $tagDir . '-source.zip', 'source.zip');
                        $usedNames[$filename] = true;
                        $githubUrl = (string) $release['zipball_url'];
                        $localPath = 'mirrors/' . $slug . '/' . $tagDir . '/' . $filename;
                        $fullPath = STORAGE_PATH . '/' . $localPath;
                        $existing = Database::fetch('SELECT * FROM assets WHERE release_id = ? AND filename = ?', [$releaseId, $filename]);
                        $sha = '';
                        $size = 0;
                        $download = true;
                        if ($existing !== null && (int) $existing['verified'] === 1
                            && (string) $existing['github_url'] === $githubUrl
                            && (string) $existing['local_path'] === $localPath
                            && is_file($fullPath)
                        ) {
                            $fileSize = (int) filesize($fullPath);
                            $fileHash = hash_file('sha256', $fullPath);
                            if ($fileSize === (int) $existing['size'] && is_string($fileHash) && hash_equals((string) $existing['sha256'], strtolower($fileHash))) {
                                $download = false;
                                $sha = (string) $existing['sha256'];
                                $size = $fileSize;
                            }
                        }
                        if ($download) {
                            Filesystem::ensureDir(dirname($fullPath));
                            $tmp = STORAGE_PATH . '/tmp/asset-' . bin2hex(random_bytes(6)) . '.part';
                            try {
                                $dl = GitHubClient::download($githubUrl, $tmp, $maxBytes);
                                if (!@rename($tmp, $fullPath)) {
                                    if (!@copy($tmp, $fullPath)) {
                                        throw new RuntimeException('无法保存源码包');
                                    }
                                    @unlink($tmp);
                                }
                                $sha = $dl['sha256'];
                                $size = $dl['size'];
                                $downloadedBytes += $size;
                            } finally {
                                if (is_file($tmp)) {
                                    @unlink($tmp);
                                }
                            }
                        }
                        self::upsertAsset($releaseId, [
                            'filename' => $filename,
                            'content_type' => 'application/zip',
                            'size' => $size,
                            'sha256' => $sha,
                            'github_url' => $githubUrl,
                            'local_path' => $localPath,
                            'is_source' => 1,
                            'verified' => 1,
                            'verified_at' => $now(),
                            'synced_at' => $now(),
                        ]);
                        $assetCount++;
                    } catch (Throwable $e) {
                        if (isset($existing) && is_array($existing)) {
                            Database::run('UPDATE assets SET verified = 0, verified_at = ? WHERE id = ?', [$now(), $existing['id']]);
                        }
                        $errors[] = '源码包：' . $e->getMessage();
                        app_log('source sync failed', ['project' => $slug, 'tag' => $tag, 'error' => $e->getMessage()]);
                    }
                }
            }

            $status = $errors === [] ? 'ok' : 'partial';
            $message = $errors === []
                ? '同步完成：' . $releaseCount . ' 个版本，' . $assetCount . ' 个文件'
                : '部分资产未能镜像：' . implode('；', array_slice($errors, 0, 3));
            Database::run(
                'UPDATE projects SET etag = ?, last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$status === 'ok' ? $fetched['etag'] : null, $now(), $status, $errors === [] ? null : $message, $projectId]
            );
            self::log($projectId, $status, $message, $releaseCount, $assetCount, $downloadedBytes, $started);
            self::pruneLogs();

            $summary['status'] = $status;
            $summary['message'] = $message;
            $summary['releases'] = $releaseCount;
            $summary['assets'] = $assetCount;
            $summary['bytes'] = $downloadedBytes;
            return $summary;
        } catch (Throwable $e) {
            app_log('project sync failed', ['project' => $project['slug'], 'error' => $e->getMessage()]);
            Database::run(
                'UPDATE projects SET last_synced_at = ?, last_sync_status = ?, last_sync_error = ? WHERE id = ?',
                [$now(), 'error', $e->getMessage(), $projectId]
            );
            self::log($projectId, 'error', $e->getMessage(), 0, 0, 0, $started);
            $summary['status'] = 'error';
            $summary['message'] = $e->getMessage();
            return $summary;
        }
    }

    /**
     * 校验项目下全部镜像文件是否存在、大小与 SHA-256 是否一致。
     *
     * @return array{ok:int, failed:int, errors:array<int,string>, message:string}
     */
    public static function verifyProject(int $projectId): array
    {
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if ($project === null) {
            throw new RuntimeException('项目不存在。');
        }
        $started = microtime(true);
        $assets = Database::fetchAll(
            'SELECT a.*, r.tag FROM assets a JOIN releases r ON r.id = a.release_id WHERE r.project_id = ? ORDER BY a.id ASC',
            [$projectId]
        );
        $ok = 0;
        $failed = 0;
        $errors = [];
        $now = date('Y-m-d H:i:s');
        foreach ($assets as $asset) {
            $full = STORAGE_PATH . '/' . ltrim((string) $asset['local_path'], '/');
            $valid = false;
            $reason = '';
            if (!is_file($full)) {
                $reason = '镜像文件缺失';
            } elseif ((int) filesize($full) !== (int) $asset['size']) {
                $reason = '文件大小不一致';
            } else {
                $hash = hash_file('sha256', $full);
                if (!is_string($hash) || !hash_equals((string) $asset['sha256'], strtolower($hash))) {
                    $reason = 'SHA-256 不一致';
                } else {
                    $valid = true;
                }
            }
            if ($valid) {
                $ok++;
                Database::run('UPDATE assets SET verified = 1, verified_at = ? WHERE id = ?', [$now, $asset['id']]);
            } else {
                $failed++;
                $errors[] = $asset['tag'] . '/' . $asset['filename'] . '：' . $reason;
                Database::run('UPDATE assets SET verified = 0, verified_at = ? WHERE id = ?', [$now, $asset['id']]);
            }
        }
        $message = $failed === 0
            ? '校验完成：' . $ok . ' 个镜像文件与本地记录一致'
            : '校验发现 ' . $failed . ' 个异常：' . implode('；', array_slice($errors, 0, 3));
        self::log($projectId, $failed === 0 ? 'ok' : 'error', $message, 0, $ok, 0, $started);
        return ['ok' => $ok, 'failed' => $failed, 'errors' => $errors, 'message' => $message];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function verifyAll(): array
    {
        $projects = Database::fetchAll('SELECT * FROM projects ORDER BY id ASC');
        $results = [];
        foreach ($projects as $project) {
            $res = self::verifyProject((int) $project['id']);
            $res['project_id'] = (int) $project['id'];
            $res['slug'] = (string) $project['slug'];
            $res['name'] = (string) $project['name'];
            $results[] = $res;
        }
        return $results;
    }

    public static function deleteProjectFiles(array $project): void
    {
        $dir = STORAGE_PATH . '/mirrors/' . safe_segment((string) $project['slug'], 'project');
        Filesystem::deleteTree($dir);
    }

    /**
     * 最新正式版本。项目开启 include_prerelease 时会包含最新预发布。
     *
     * @return array<string, mixed>|null
     */
    public static function latestRelease(array $project): ?array
    {
        $sql = 'SELECT * FROM releases WHERE project_id = ? AND draft = 0';
        if (empty($project['include_prerelease'])) {
            $sql .= ' AND prerelease = 0';
        }
        $sql .= ' ORDER BY COALESCE(published_at, synced_at) DESC, id DESC LIMIT 1';
        return Database::fetch($sql, [$project['id']]);
    }

    public static function releaseByTag(int $projectId, string $tag): ?array
    {
        return Database::fetch('SELECT * FROM releases WHERE project_id = ? AND tag = ? AND draft = 0', [$projectId, $tag]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function releasesFor(int $projectId, ?int $limit = null, bool $includePrerelease = true): array
    {
        $sql = 'SELECT * FROM releases WHERE project_id = ? AND draft = 0';
        if (!$includePrerelease) {
            $sql .= ' AND prerelease = 0';
        }
        $sql .= ' ORDER BY COALESCE(published_at, synced_at) DESC, id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, min(100, $limit));
        }
        return Database::fetchAll($sql, [$projectId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function assetsForRelease(int $releaseId, bool $verifiedOnly = true): array
    {
        $sql = 'SELECT a.*, c.name AS category_name, c.slug AS category_slug
                FROM assets a LEFT JOIN categories c ON c.id = a.category_id
                WHERE a.release_id = ?';
        if ($verifiedOnly) {
            $sql .= ' AND a.verified = 1';
        }
        $sql .= ' ORDER BY a.is_source ASC, a.filename ASC';
        return Database::fetchAll($sql, [$releaseId]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function categoriesFor(int $projectId): array
    {
        return Database::fetchAll('SELECT * FROM categories WHERE project_id = ? ORDER BY sort_order ASC, id ASC', [$projectId]);
    }

    /**
     * @param array<int, array<string, mixed>> $categories
     * @return array<int, array<string, mixed>>|null
     */
    public static function categoryInList(array $categories, ?int $categoryId): ?array
    {
        if ($categoryId === null || $categoryId <= 0) {
            return null;
        }
        foreach ($categories as $category) {
            if ((int) $category['id'] === $categoryId) {
                return $category;
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function addCategory(int $projectId, string $name, string $slugInput = ''): array
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name, 'UTF-8') > 40) {
            throw new RuntimeException('分类名称需为 1–40 个字符。');
        }
        $existing = Database::fetch('SELECT id FROM categories WHERE project_id = ? AND name = ?', [$projectId, $name]);
        if ($existing !== null) {
            throw new RuntimeException('该分类名称已存在。');
        }
        $base = $slugInput !== '' ? slugify($slugInput, '') : slugify($name, '');
        if ($base === '') {
            $base = 'category';
        }
        $slug = $base;
        for ($i = 2; $i < 100; $i++) {
            $taken = Database::fetch('SELECT id FROM categories WHERE project_id = ? AND slug = ?', [$projectId, $slug]);
            if ($taken === null) {
                break;
            }
            $slug = $base . '-' . $i;
        }
        $sort = (int) Database::value('SELECT COALESCE(MAX(sort_order), 0) FROM categories WHERE project_id = ?', [$projectId]) + 1;
        $id = Database::insert('categories', [
            'project_id' => $projectId,
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $sort,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $row = Database::fetch('SELECT * FROM categories WHERE id = ?', [$id]);
        return $row ?? ['id' => $id, 'project_id' => $projectId, 'name' => $name, 'slug' => $slug, 'sort_order' => $sort];
    }

    public static function deleteCategory(int $projectId, int $categoryId): bool
    {
        $row = Database::fetch('SELECT id FROM categories WHERE id = ? AND project_id = ?', [$categoryId, $projectId]);
        if ($row === null) {
            return false;
        }
        Database::run(
            'UPDATE assets SET category_id = NULL WHERE category_id = ? AND release_id IN (SELECT id FROM releases WHERE project_id = ?)',
            [$categoryId, $projectId]
        );
        Database::run('DELETE FROM categories WHERE id = ? AND project_id = ?', [$categoryId, $projectId]);
        return true;
    }

    public static function setAssetCategory(int $projectId, int $assetId, ?int $categoryId): bool
    {
        $asset = Database::fetch(
            'SELECT a.id FROM assets a JOIN releases r ON r.id = a.release_id WHERE a.id = ? AND r.project_id = ?',
            [$assetId, $projectId]
        );
        if ($asset === null) {
            return false;
        }
        if ($categoryId !== null && $categoryId > 0) {
            $cat = Database::fetch('SELECT id FROM categories WHERE id = ? AND project_id = ?', [$categoryId, $projectId]);
            if ($cat === null) {
                throw new RuntimeException('所选分类不属于该项目。');
            }
        } else {
            $categoryId = null;
        }
        Database::run('UPDATE assets SET category_id = ? WHERE id = ?', [$categoryId, $assetId]);
        return true;
    }

    public static function findEnabledProjectBySlug(string $slug): ?array
    {
        return Database::fetch('SELECT * FROM projects WHERE slug = ? AND enabled = 1', [$slug]);
    }

    public static function findEnabledProjectByRepo(string $owner, string $repo): ?array
    {
        $full = $owner . '/' . $repo;
        return Database::fetch('SELECT * FROM projects WHERE repo_full = ? COLLATE NOCASE AND enabled = 1', [$full]);
    }

    /**
     * 下载用的资产查询：必须属于启用项目的已验证资产。
     *
     * @return array<string, mixed>|null
     */
    public static function findDownloadAsset(string $slug, string $tag, string $filename): ?array
    {
        return Database::fetch(
            'SELECT a.*, r.tag, r.project_id, p.slug, p.name AS project_name
             FROM assets a
             JOIN releases r ON r.id = a.release_id
             JOIN projects p ON p.id = r.project_id
             WHERE p.slug = ? AND p.enabled = 1 AND r.tag = ? AND a.filename = ? AND a.verified = 1 AND r.draft = 0
             LIMIT 1',
            [$slug, $tag, $filename]
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function projectStats(): array
    {
        $projects = (int) Database::value('SELECT COUNT(*) FROM projects WHERE enabled = 1');
        $totalProjects = (int) Database::value('SELECT COUNT(*) FROM projects');
        $releases = (int) Database::value(
            'SELECT COUNT(*) FROM releases r JOIN projects p ON p.id = r.project_id WHERE p.enabled = 1 AND r.draft = 0'
        );
        $assets = (int) Database::value(
            'SELECT COUNT(*) FROM assets a JOIN releases r ON r.id = a.release_id JOIN projects p ON p.id = r.project_id WHERE p.enabled = 1 AND r.draft = 0 AND a.verified = 1'
        );
        $bytes = (int) Database::value(
            'SELECT COALESCE(SUM(a.size), 0) FROM assets a JOIN releases r ON r.id = a.release_id JOIN projects p ON p.id = r.project_id WHERE p.enabled = 1 AND r.draft = 0 AND a.verified = 1'
        );
        $lastSync = Database::value('SELECT MAX(last_synced_at) FROM projects');
        $errors = (int) Database::value("SELECT COUNT(*) FROM projects WHERE last_sync_status IN ('error', 'partial')");
        return [
            'projects' => $projects,
            'total_projects' => $totalProjects,
            'releases' => $releases,
            'assets' => $assets,
            'bytes' => $bytes,
            'last_sync_at' => $lastSync !== null ? (string) $lastSync : null,
            'error_projects' => $errors,
        ];
    }

    /**
     * 项目列表（带最新版本与统计），用于公开展示页和管理台。
     *
     * @return array<int, array<string, mixed>>
     */
    public static function projectsWithLatest(bool $enabledOnly = true): array
    {
        $sql = 'SELECT p.*,
                    (SELECT COUNT(*) FROM releases r WHERE r.project_id = p.id AND r.draft = 0 AND (p.include_prerelease = 1 OR r.prerelease = 0)) AS release_count,
                    (SELECT COUNT(*) FROM assets a JOIN releases r ON r.id = a.release_id WHERE r.project_id = p.id AND a.verified = 1) AS asset_count,
                    (SELECT COALESCE(SUM(a.size), 0) FROM assets a JOIN releases r ON r.id = a.release_id WHERE r.project_id = p.id AND a.verified = 1) AS asset_bytes
                FROM projects p';
        if ($enabledOnly) {
            $sql .= ' WHERE p.enabled = 1';
        }
        $sql .= ' ORDER BY p.id ASC';
        $projects = Database::fetchAll($sql);
        foreach ($projects as &$project) {
            $latest = self::latestRelease($project);
            $project['latest'] = $latest;
            $project['latest_asset_count'] = $latest !== null
                ? (int) Database::value('SELECT COUNT(*) FROM assets WHERE release_id = ? AND verified = 1', [$latest['id']])
                : 0;
            $project['latest_asset_total'] = $latest !== null
                ? (int) Database::value('SELECT COUNT(*) FROM assets WHERE release_id = ?', [$latest['id']])
                : 0;
            $project['latest_asset_bytes'] = $latest !== null
                ? (int) Database::value('SELECT COALESCE(SUM(size), 0) FROM assets WHERE release_id = ? AND verified = 1', [$latest['id']])
                : 0;
        }
        unset($project);
        return $projects;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function recentLogs(int $limit = 12, ?int $projectId = null): array
    {
        $sql = 'SELECT l.*, p.name AS project_name, p.slug AS project_slug
                FROM sync_logs l LEFT JOIN projects p ON p.id = l.project_id';
        $params = [];
        if ($projectId !== null) {
            $sql .= ' WHERE l.project_id = ?';
            $params[] = $projectId;
        }
        $sql .= ' ORDER BY l.id DESC LIMIT ' . max(1, min(500, $limit));
        return Database::fetchAll($sql, $params);
    }

    private static function upsertRelease(int $projectId, array $release, string $tag, string $now): int
    {
        $data = [
            'project_id' => $projectId,
            'github_release_id' => isset($release['id']) ? (int) $release['id'] : 0,
            'tag' => $tag,
            'name' => (string) ($release['name'] ?? $tag),
            'body' => (string) ($release['body'] ?? ''),
            'html_url' => (string) ($release['html_url'] ?? ''),
            'target_commitish' => is_string($release['target_commitish'] ?? null) ? (string) $release['target_commitish'] : '',
            'prerelease' => !empty($release['prerelease']) ? 1 : 0,
            'draft' => !empty($release['draft']) ? 1 : 0,
            'published_at' => is_string($release['published_at'] ?? null) ? (string) $release['published_at'] : null,
            'zipball_url' => (string) ($release['zipball_url'] ?? ''),
            'synced_at' => $now,
        ];
        $existing = Database::fetch('SELECT id FROM releases WHERE project_id = ? AND tag = ?', [$projectId, $tag]);
        if ($existing !== null) {
            $id = (int) $existing['id'];
            Database::run(
                'UPDATE releases SET github_release_id = ?, name = ?, body = ?, html_url = ?, target_commitish = ?, prerelease = ?, draft = ?, published_at = ?, zipball_url = ?, synced_at = ? WHERE id = ?',
                [
                    $data['github_release_id'], $data['name'], $data['body'], $data['html_url'], $data['target_commitish'],
                    $data['prerelease'], $data['draft'], $data['published_at'], $data['zipball_url'], $data['synced_at'], $id,
                ]
            );
            return $id;
        }
        return Database::insert('releases', $data);
    }

    private static function upsertAsset(int $releaseId, array $data): void
    {
        $columns = ['release_id', 'filename', 'content_type', 'size', 'sha256', 'github_url', 'local_path', 'is_source', 'verified', 'verified_at', 'synced_at'];
        $params = [
            $releaseId, $data['filename'], $data['content_type'], $data['size'], $data['sha256'], $data['github_url'],
            $data['local_path'], $data['is_source'], $data['verified'], $data['verified_at'], $data['synced_at'],
        ];
        $updates = [
            'content_type = excluded.content_type',
            'size = excluded.size',
            'sha256 = excluded.sha256',
            'github_url = excluded.github_url',
            'local_path = excluded.local_path',
            'is_source = excluded.is_source',
            'verified = excluded.verified',
            'verified_at = excluded.verified_at',
            'synced_at = excluded.synced_at',
        ];
        if (array_key_exists('category_id', $data)) {
            $columns[] = 'category_id';
            $params[] = $data['category_id'];
            $updates[] = 'category_id = excluded.category_id';
        }
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        Database::run(
            'INSERT INTO assets (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ')
             ON CONFLICT(release_id, filename) DO UPDATE SET ' . implode(', ', $updates),
            $params
        );
    }

    private static function normalizeDigest(mixed $digest): ?string
    {
        if (!is_string($digest) || $digest === '') {
            return null;
        }
        if (preg_match('/^sha256:([0-9a-f]{64})$/i', trim($digest), $m)) {
            return strtolower($m[1]);
        }
        return null;
    }

    /**
     * @param array<string, bool> $used
     */
    private static function dedupeName(string $filename, array $used): string
    {
        if (!isset($used[$filename])) {
            return $filename;
        }
        $ext = pathinfo($filename, PATHINFO_EXTENSION);
        $stem = $ext !== '' ? substr($filename, 0, -strlen($ext) - 1) : $filename;
        for ($i = 2; $i < 1000; $i++) {
            $candidate = $stem . '-' . $i . ($ext !== '' ? '.' . $ext : '');
            if (!isset($used[$candidate])) {
                return $candidate;
            }
        }
        return $stem . '-' . bin2hex(random_bytes(3)) . ($ext !== '' ? '.' . $ext : '');
    }

    private static function log(int $projectId, string $status, string $message, int $releases, int $assets, int $bytes, float $started): void
    {
        Database::insert('sync_logs', [
            'project_id' => $projectId,
            'status' => $status,
            'message' => $message,
            'releases_count' => $releases,
            'assets_count' => $assets,
            'bytes' => $bytes,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    private static function pruneLogs(): void
    {
        Database::run('DELETE FROM sync_logs WHERE id NOT IN (SELECT id FROM sync_logs ORDER BY id DESC LIMIT 500)');
    }
}
