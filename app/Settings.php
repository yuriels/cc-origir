<?php
declare(strict_types=1);

namespace Origir\CC;

final class Settings
{
    private static ?array $cache = null;

    public const DEFAULTS = [
        'site_name' => 'ORIGIR · CC',
        'site_url' => '',
        'site_description' => '面向国内网络环境的 GitHub Releases 更新检测与校验节点。',
        'github_token' => '',
        'sync_release_limit' => '10',
        'max_asset_mb' => '256',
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
