<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;
use Throwable;

final class Installer
{
    /**
     * @return array{admin_id:int}
     */
    public static function install(array $site, string $username, string $password): array
    {
        $configFile = CONFIG_PATH . '/config.php';
        $lockFile = CONFIG_PATH . '/install.lock';
        if (is_file($configFile) || is_file($lockFile)) {
            throw new RuntimeException('系统已经安装，或存在未清理的安装文件。');
        }
        foreach ([
            CONFIG_PATH,
            STORAGE_PATH,
            STORAGE_PATH . '/logs',
            STORAGE_PATH . '/mirrors',
            STORAGE_PATH . '/tmp',
        ] as $dir) {
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new RuntimeException('无法创建目录：' . $dir);
            }
        }
        if (!is_writable(CONFIG_PATH) || !is_writable(STORAGE_PATH)) {
            throw new RuntimeException('config/ 或 storage/ 目录不可写，请检查权限。');
        }

        $dbFile = STORAGE_PATH . '/cc.sqlite';
        $tmpDb = STORAGE_PATH . '/.install-' . bin2hex(random_bytes(6)) . '.sqlite';
        $tmpConfig = CONFIG_PATH . '/.config-' . bin2hex(random_bytes(6)) . '.php';
        try {
            $adminId = (static function () use ($tmpDb, $site, $username, $password): int {
                $pdo = Database::connect($tmpDb, false);
                Schema::migrate($pdo);
                $now = date('Y-m-d H:i:s');
                $stmt = $pdo->prepare('INSERT INTO admins (username, password_hash, created_at) VALUES (?, ?, ?)');
                $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $now]);
                $adminId = (int) $pdo->lastInsertId();
                $settings = array_merge(Settings::DEFAULTS, [
                    'site_name' => $site['site_name'],
                    'site_url' => $site['site_url'],
                    'site_description' => $site['site_description'],
                ]);
                $stmt = $pdo->prepare('INSERT INTO settings (key, value) VALUES (?, ?)');
                foreach ($settings as $key => $value) {
                    $stmt->execute([$key, (string) $value]);
                }
                return $adminId;
            })();

            foreach (['-wal', '-shm'] as $suffix) {
                @unlink($dbFile . $suffix);
            }
            if (!@rename($tmpDb, $dbFile)) {
                throw new RuntimeException('无法写入数据库文件，请检查 storage/ 目录权限。');
            }
            $config = [
                'app_key' => bin2hex(random_bytes(32)),
                'debug' => false,
                'timezone' => 'Asia/Shanghai',
                'base_path' => app_base_path(),
                'pretty_urls' => true,
                'db_path' => 'storage/cc.sqlite',
            ];
            $content = "<?php\n// 由 ORIGIR · CC 安装向导自动生成于 " . date('Y-m-d H:i:s') . "\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($tmpConfig, $content, LOCK_EX) === false) {
                throw new RuntimeException('无法写入配置文件，请检查 config/ 目录权限。');
            }
            @chmod($tmpConfig, 0640);
            if (!@rename($tmpConfig, $configFile)) {
                throw new RuntimeException('无法保存配置文件，请检查 config/ 目录权限。');
            }
            if (@file_put_contents($lockFile, date('c') . PHP_EOL, LOCK_EX) === false) {
                @unlink($configFile);
                throw new RuntimeException('无法写入安装锁文件，请检查 config/ 目录权限。');
            }
            @chmod($lockFile, 0640);
            @chmod($dbFile, 0660);

            $storageHtaccess = STORAGE_PATH . '/.htaccess';
            if (!is_file($storageHtaccess)) {
                @file_put_contents($storageHtaccess, "Require all denied\nDeny from all\n");
            }
            return ['admin_id' => $adminId];
        } catch (Throwable $e) {
            foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpConfig] as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
            if ($e instanceof RuntimeException) {
                throw $e;
            }
            throw new RuntimeException('安装失败：' . $e->getMessage(), 0, $e);
        }
    }
}
