<?php
declare(strict_types=1);

namespace Origir\CC;

use PDO;

final class Schema
{
    public const VERSION = 1;

    public static function migrate(PDO $pdo): void
    {
        $statements = [
            "CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS admins (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS projects (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                slug TEXT NOT NULL UNIQUE,
                repo_owner TEXT NOT NULL,
                repo_name TEXT NOT NULL,
                repo_full TEXT NOT NULL UNIQUE COLLATE NOCASE,
                name TEXT NOT NULL,
                description TEXT NOT NULL DEFAULT '',
                homepage TEXT NOT NULL DEFAULT '',
                enabled INTEGER NOT NULL DEFAULT 1,
                include_prerelease INTEGER NOT NULL DEFAULT 0,
                mirror_source INTEGER NOT NULL DEFAULT 1,
                etag TEXT,
                last_synced_at TEXT,
                last_sync_status TEXT NOT NULL DEFAULT 'pending',
                last_sync_error TEXT,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS releases (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
                github_release_id INTEGER,
                tag TEXT NOT NULL,
                name TEXT NOT NULL DEFAULT '',
                body TEXT NOT NULL DEFAULT '',
                html_url TEXT NOT NULL DEFAULT '',
                target_commitish TEXT NOT NULL DEFAULT '',
                prerelease INTEGER NOT NULL DEFAULT 0,
                draft INTEGER NOT NULL DEFAULT 0,
                published_at TEXT,
                zipball_url TEXT NOT NULL DEFAULT '',
                synced_at TEXT NOT NULL,
                UNIQUE(project_id, tag)
            )",
            "CREATE TABLE IF NOT EXISTS assets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                release_id INTEGER NOT NULL REFERENCES releases(id) ON DELETE CASCADE,
                filename TEXT NOT NULL,
                content_type TEXT NOT NULL DEFAULT 'application/octet-stream',
                size INTEGER NOT NULL DEFAULT 0,
                sha256 TEXT NOT NULL DEFAULT '',
                github_url TEXT NOT NULL DEFAULT '',
                local_path TEXT NOT NULL DEFAULT '',
                is_source INTEGER NOT NULL DEFAULT 0,
                verified INTEGER NOT NULL DEFAULT 0,
                verified_at TEXT,
                synced_at TEXT NOT NULL,
                UNIQUE(release_id, filename)
            )",
            "CREATE TABLE IF NOT EXISTS sync_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                project_id INTEGER REFERENCES projects(id) ON DELETE SET NULL,
                status TEXT NOT NULL,
                message TEXT NOT NULL DEFAULT '',
                releases_count INTEGER NOT NULL DEFAULT 0,
                assets_count INTEGER NOT NULL DEFAULT 0,
                bytes INTEGER NOT NULL DEFAULT 0,
                duration_ms INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL
            )",
            "CREATE TABLE IF NOT EXISTS rate_limits (
                bucket TEXT PRIMARY KEY,
                hits INTEGER NOT NULL DEFAULT 0,
                reset_at INTEGER NOT NULL
            )",
            "CREATE INDEX IF NOT EXISTS idx_releases_project ON releases (project_id, published_at DESC, id DESC)",
            "CREATE INDEX IF NOT EXISTS idx_assets_release ON assets (release_id, verified)",
            "CREATE INDEX IF NOT EXISTS idx_sync_logs_created ON sync_logs (created_at DESC, id DESC)",
        ];
        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }
        $pdo->exec('PRAGMA user_version = ' . self::VERSION);
    }
}
