<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;
use Throwable;

/**
 * 系统自身在线更新：从 GitHub Releases 检查新版本、校验并覆盖程序文件。
 */
final class SystemUpdater
{
    private const CACHE_TTL = 600;
    private const MAX_PACKAGE_BYTES = 256 * 1024 * 1024;

    /**
     * @return array<string, mixed>
     */
    public static function check(bool $force = false): array
    {
        $cached = json_decode((string) setting('system_update_cache', ''), true);
        if (!$force && is_array($cached) && isset($cached['checked_at_ts'])
            && (time() - (int) $cached['checked_at_ts']) < self::CACHE_TTL
            && array_key_exists('has_update', $cached)
        ) {
            return $cached;
        }
        $result = [
            'current' => CC_VERSION,
            'latest' => null,
            'has_update' => false,
            'release' => null,
            'message' => '',
            'error' => null,
            'checked_at' => date('c'),
            'checked_at_ts' => time(),
        ];
        try {
            [$owner, $repo] = self::repo();
            $fetched = GitHubClient::fetchReleases($owner, $repo, null);
            $best = null;
            $bestVersion = null;
            foreach ($fetched['releases'] as $release) {
                if (!is_array($release) || !empty($release['draft'])) {
                    continue;
                }
                $tag = trim((string) ($release['tag_name'] ?? ''));
                $version = (string) preg_replace('/^v/i', '', $tag);
                if (!preg_match('/^\d+(\.\d+){1,3}([-+][0-9A-Za-z.-]+)?$/', $version)) {
                    continue;
                }
                if ($best === null || version_compare($version, (string) $bestVersion, '>')) {
                    $best = $release;
                    $bestVersion = $version;
                }
            }
            if ($best === null) {
                $result['message'] = '发布仓库暂时没有可用的版本标签。';
            } else {
                $asset = self::pickAsset($best, (string) $bestVersion);
                $hasUpdate = version_compare((string) $bestVersion, CC_VERSION, '>');
                $result['latest'] = (string) $bestVersion;
                $result['has_update'] = $hasUpdate;
                $result['message'] = $hasUpdate ? '' : '当前已是最新版本。';
                $result['release'] = [
                    'version' => (string) $bestVersion,
                    'tag' => (string) $best['tag_name'],
                    'name' => (string) ($best['name'] ?? $best['tag_name']),
                    'body' => (string) ($best['body'] ?? ''),
                    'published_at' => $best['published_at'] ?? null,
                    'html_url' => (string) ($best['html_url'] ?? ''),
                    'asset' => $asset !== null ? [
                        'name' => (string) ($asset['name'] ?? ''),
                        'size' => (int) ($asset['size'] ?? 0),
                        'digest' => self::normalizeDigest($asset['digest'] ?? null),
                        'download_url' => (string) ($asset['browser_download_url'] ?? ''),
                    ] : null,
                ];
            }
        } catch (Throwable $e) {
            $result['error'] = $e->getMessage();
        }
        if ($result['error'] === null) {
            Settings::set('system_update_cache', (string) json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
        return $result;
    }

    /**
     * 下载、校验并应用新版本，保留 config/ 与 storage/；失败时回滚。
     *
     * @return array{from:string, to:string, backup:string, backup_path:string, sha256:string, mode:string}
     */
    public static function apply(): array
    {
        $check = self::check(true);
        if (!empty($check['error'])) {
            throw new RuntimeException((string) $check['error']);
        }
        if (empty($check['has_update']) || !is_array($check['release'] ?? null)) {
            throw new RuntimeException('当前没有可用的新版本。');
        }
        $release = $check['release'];
        $asset = $release['asset'] ?? null;
        if (!is_array($asset) || (string) ($asset['download_url'] ?? '') === '') {
            throw new RuntimeException('该版本发布中没有可下载的 ZIP 更新包。');
        }
        self::assertZipAvailable();
        $tmpZip = STORAGE_PATH . '/tmp/system-update-' . bin2hex(random_bytes(5)) . '.zip';
        try {
            $dl = GitHubClient::download((string) $asset['download_url'], $tmpZip, self::MAX_PACKAGE_BYTES);
            if ((int) ($asset['size'] ?? 0) > 0 && $dl['size'] !== (int) $asset['size']) {
                throw new RuntimeException('更新包大小与发布记录不一致。');
            }
            if (!empty($asset['digest']) && !hash_equals((string) $asset['digest'], $dl['sha256'])) {
                throw new RuntimeException('更新包 SHA-256 与发布记录不一致。');
            }
            return self::applyPackage($tmpZip, 'online');
        } finally {
            if (is_file($tmpZip)) {
                @unlink($tmpZip);
            }
        }
    }

    /**
     * 应用管理员手动上传的 ZIP 更新包；结构检查、备份、替换与回滚流程与在线更新一致。
     *
     * @return array{from:string, to:string, backup:string, backup_path:string, sha256:string, mode:string}
     */
    public static function applyUploaded(string $uploadedPath, string $originalName = ''): array
    {
        self::assertZipAvailable();
        if (!is_file($uploadedPath) || !is_readable($uploadedPath)) {
            throw new RuntimeException('未收到上传文件或临时文件不可读。');
        }
        $size = (int) filesize($uploadedPath);
        if ($size <= 0) {
            throw new RuntimeException('上传的更新包为空。');
        }
        if ($size > self::MAX_PACKAGE_BYTES) {
            throw new RuntimeException('更新包超过大小上限（' . format_bytes(self::MAX_PACKAGE_BYTES) . '）。');
        }
        $head = (string) @file_get_contents($uploadedPath, false, null, 0, 4);
        if (!in_array($head, ["PK\x03\x04", "PK\x05\x06", "PK\x07\x08"], true)) {
            throw new RuntimeException('上传的文件不是有效的 ZIP 压缩包。');
        }
        $originalName = trim($originalName) !== '' ? $originalName : 'system-update.zip';
        if (!preg_match('~\.zip$~i', $originalName)) {
            throw new RuntimeException('仅支持上传 .zip 更新包。');
        }
        Filesystem::ensureDir(STORAGE_PATH . '/tmp');
        $tmpZip = STORAGE_PATH . '/tmp/system-upload-' . bin2hex(random_bytes(5)) . '.zip';
        if (!@copy($uploadedPath, $tmpZip)) {
            throw new RuntimeException('无法保存上传的更新包，请检查 storage/ 目录权限与磁盘空间。');
        }
        try {
            return self::applyPackage($tmpZip, 'upload');
        } finally {
            if (is_file($tmpZip)) {
                @unlink($tmpZip);
            }
        }
    }

    /**
     * @return array{from:string, to:string, backup:string, backup_path:string, sha256:string, mode:string}
     */
    private static function applyPackage(string $tmpZip, string $mode): array
    {
        $workDir = STORAGE_PATH . '/tmp/system-update-' . bin2hex(random_bytes(5));
        $backupPath = '';
        try {
            Filesystem::ensureDir($workDir);
            $zip = new \ZipArchive();
            if ($zip->open($tmpZip, \ZipArchive::CHECKCONS) !== true) {
                throw new RuntimeException('更新包不是有效的 ZIP 压缩包。');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || str_starts_with($name, '\\') || preg_match('~^[A-Za-z]:~', $name)) {
                    $zip->close();
                    throw new RuntimeException('更新包内包含不安全的路径。');
                }
            }
            if (!$zip->extractTo($workDir)) {
                $zip->close();
                throw new RuntimeException('无法解压更新包，请检查磁盘空间。');
            }
            $zip->close();

            $root = $workDir;
            if (!is_file($root . '/app/bootstrap.php') && is_file($root . '/cc-origir/app/bootstrap.php')) {
                $root .= '/cc-origir';
            }
            foreach (['app/bootstrap.php', 'app/Application.php', 'public/index.php', 'bin/sync.php'] as $required) {
                if (!is_file($root . '/' . $required)) {
                    throw new RuntimeException('更新包缺少必要文件：' . $required);
                }
            }
            $boot = (string) file_get_contents($root . '/app/bootstrap.php');
            if (!preg_match("~define\\('CC_VERSION',\\s*'([^']+)'\\)~", $boot, $m)) {
                throw new RuntimeException('无法识别更新包版本。');
            }
            $pkgVersion = $m[1];
            if (!version_compare($pkgVersion, CC_VERSION, '>')) {
                throw new RuntimeException('更新包版本（v' . $pkgVersion . '）不高于当前版本 v' . CC_VERSION . '。');
            }

            $backupDir = STORAGE_PATH . '/backups';
            Filesystem::ensureDir($backupDir);
            $backupName = 'system-v' . CC_VERSION . '-' . date('Ymd-His') . '.zip';
            $backupPath = $backupDir . '/' . $backupName;
            self::createBackup($backupPath);

            $targets = ['app', 'bin', 'dev', 'public'];
            $files = ['README.md'];
            try {
                foreach ($targets as $dir) {
                    if (!is_dir($root . '/' . $dir)) {
                        continue;
                    }
                    Filesystem::deleteTree(ROOT_PATH . '/' . $dir);
                    self::copyTree($root . '/' . $dir, ROOT_PATH . '/' . $dir);
                }
                foreach ($files as $file) {
                    if (is_file($root . '/' . $file)) {
                        @copy($root . '/' . $file, ROOT_PATH . '/' . $file);
                    }
                }
            } catch (Throwable $e) {
                foreach ($targets as $dir) {
                    Filesystem::deleteTree(ROOT_PATH . '/' . $dir);
                }
                $restore = new \ZipArchive();
                if ($restore->open($backupPath) === true) {
                    for ($i = 0; $i < $restore->numFiles; $i++) {
                        $entry = (string) $restore->getNameIndex($i);
                        if ($entry === '' || str_contains($entry, '..') || str_starts_with($entry, '/') || str_starts_with($entry, '\\')) {
                            continue;
                        }
                        try {
                            @$restore->extractTo(ROOT_PATH, $entry);
                        } catch (Throwable $ignore) {
                            // 单个条目恢复失败时继续恢复其余文件
                        }
                    }
                    $restore->close();
                }
                throw new RuntimeException('写入更新文件失败，已尝试回滚：' . $e->getMessage());
            }
            Settings::set('system_update_cache', '');
            $sha = hash_file('sha256', $tmpZip);
            $sha = is_string($sha) ? $sha : '';
            app_log('system update applied', [
                'mode' => $mode,
                'from' => CC_VERSION,
                'to' => $pkgVersion,
                'backup' => 'storage/backups/' . $backupName,
                'sha256' => $sha,
            ]);
            return [
                'from' => CC_VERSION,
                'to' => $pkgVersion,
                'backup' => 'storage/backups/' . $backupName,
                'backup_path' => $backupPath,
                'sha256' => $sha,
                'mode' => $mode,
            ];
        } finally {
            if (is_dir($workDir)) {
                Filesystem::deleteTree($workDir);
            }
        }
    }

    private static function assertZipAvailable(): void
    {
        if (!class_exists(\ZipArchive::class)) {
            throw new RuntimeException('服务器缺少 zip 扩展，无法解压更新包。');
        }
    }

    /**
     * @return array{0:string, 1:string}
     */
    private static function repo(): array
    {
        $repo = trim((string) setting('system_update_repo', 'yuriels/cc-origir'));
        if ($repo === '') {
            $repo = 'yuriels/cc-origir';
        }
        if (!preg_match('~^([A-Za-z0-9_.-]{1,64})/([A-Za-z0-9_.-]{1,100})$~', $repo, $m)) {
            throw new RuntimeException('系统更新仓库格式应为 owner/repo。');
        }
        return [$m[1], $m[2]];
    }

    /**
     * @param array<string, mixed> $release
     * @return array<string, mixed>|null
     */
    private static function pickAsset(array $release, string $version): ?array
    {
        $assets = is_array($release['assets'] ?? null) ? $release['assets'] : [];
        $zips = [];
        foreach ($assets as $asset) {
            if (!is_array($asset)) {
                continue;
            }
            $name = (string) ($asset['name'] ?? '');
            $url = (string) ($asset['browser_download_url'] ?? '');
            if ($url !== '' && preg_match('~\.zip$~i', $name)) {
                $zips[] = $asset;
            }
        }
        if ($zips === []) {
            return null;
        }
        $exact = 'cc-origir-' . $version . '.zip';
        foreach ($zips as $zip) {
            if (strcasecmp((string) $zip['name'], $exact) === 0) {
                return $zip;
            }
        }
        foreach ($zips as $zip) {
            if (stripos((string) $zip['name'], 'cc-origir') !== false) {
                return $zip;
            }
        }
        return $zips[0];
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

    private static function createBackup(string $path): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('无法创建备份文件。');
        }
        foreach (['app', 'bin', 'dev', 'public', 'README.md'] as $target) {
            $full = ROOT_PATH . '/' . $target;
            if (is_file($full)) {
                $zip->addFile($full, $target);
                continue;
            }
            if (!is_dir($full)) {
                continue;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($full, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->isFile()) {
                    $relPath = str_replace('\\', '/', substr((string) $file->getPathname(), strlen(ROOT_PATH) + 1));
                    $zip->addFile((string) $file->getPathname(), $relPath);
                }
            }
        }
        $zip->close();
        if (!is_file($path)) {
            throw new RuntimeException('备份文件未生成。');
        }
    }

    private static function copyTree(string $src, string $dst): void
    {
        if (is_file($src)) {
            Filesystem::ensureDir(dirname($dst));
            if (!@copy($src, $dst)) {
                throw new RuntimeException('无法复制文件：' . $dst);
            }
            return;
        }
        if (!is_dir($src)) {
            return;
        }
        Filesystem::ensureDir($dst);
        foreach (scandir($src) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::copyTree($src . '/' . $item, $dst . '/' . $item);
        }
    }
}
