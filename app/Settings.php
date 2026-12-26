<?php
declare(strict_types=1);

namespace Origir\CC;

final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'site_name' => 'ORIGIR · CC',
        'site_url' => '',
        'site_description' => 'GitHub Releases 同步、版本检测接口与下载镜像服务。',
        'github_token' => '',
        'sync_release_limit' => '10',
        'max_asset_mb' => '256',
        'auto_sync_enabled' => '0',
        'auto_sync_interval' => '15',
        'auto_sync_last_at' => '',
        'auto_sync_last_result' => '',
        'system_update_repo' => 'yuriels/cc-origir',
        'system_update_cache' => '',
        'station_enabled' => '1',
        'station_name' => '',
        'station_description' => '',
        'station_token' => '',
    ];

    public static function all(): array
    {
        if (self::$cache === null) {
            $rows = Database::fetchAll('SELECT key, value FROM settings');
            $values = [];
            foreach ($rows as $row) {
                $values[$row['key']] = $row['value'];
            }
            self::$cache = $values;
        }
        return self::$cache;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $all = self::all();
        if (array_key_exists($key, $all)) {
            return $all[$key];
        }
        if ($default !== null) {
            return $default;
        }
        return self::DEFAULTS[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        Database::run(
            'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
            [$key, (string) $value]
        );
        self::all();
        self::$cache[$key] = (string) $value;
    }

    public static function setMany(array $values): void
    {
        Database::transaction(static function () use ($values): void {
            foreach ($values as $key => $value) {
                Database::run(
                    'INSERT INTO settings (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value',
                    [$key, (string) $value]
                );
            }
        });
        self::refresh();
    }

    public static function refresh(): void
    {
        self::$cache = null;
    }
}
