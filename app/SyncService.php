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
        ?string $expectedSha256 = null
    ): array {
        $project = Database::fetch('SELECT * FROM projects WHERE id = ?', [$projectId]);
        if ($project === null) {
            throw new RuntimeException('项目不存在。');
        }
        $started = microtime(true);
        try {
            $result = self::performUpload($project, $tmpPath, $originalName, $tagInput, $releaseName, $releaseBody, $expectedSha256);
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
        ?string $expectedSha256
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
        $sql = 'SELECT * FROM assets WHERE release_id = ?';
        if ($verifiedOnly) {
            $sql .= ' AND verified = 1';
        }
        $sql .= ' ORDER BY is_source ASC, filename ASC';
        return Database::fetchAll($sql, [$releaseId]);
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
        Database::run(
            'INSERT INTO assets (release_id, filename, content_type, size, sha256, github_url, local_path, is_source, verified, verified_at, synced_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT(release_id, filename) DO UPDATE SET
                content_type = excluded.content_type,
                size = excluded.size,
                sha256 = excluded.sha256,
                github_url = excluded.github_url,
                local_path = excluded.local_path,
                is_source = excluded.is_source,
                verified = excluded.verified,
                verified_at = excluded.verified_at,
                synced_at = excluded.synced_at',
            [
                $releaseId, $data['filename'], $data['content_type'], $data['size'], $data['sha256'], $data['github_url'],
                $data['local_path'], $data['is_source'], $data['verified'], $data['verified_at'], $data['synced_at'],
            ]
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
