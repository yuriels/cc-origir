<?php
declare(strict_types=1);

namespace Origir\CC;

final class RateLimiter
{
    public static function hits(string $bucket): int
    {
        $row = Database::fetch('SELECT hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
        if ($row === null || (int) $row['reset_at'] < time()) {
            return 0;
        }
        return (int) $row['hits'];
    }

    public static function hit(string $bucket, int $windowSeconds): int
    {
        $now = time();
        $row = Database::fetch('SELECT hits, reset_at FROM rate_limits WHERE bucket = ?', [$bucket]);
        if ($row === null || (int) $row['reset_at'] < $now) {
            Database::run(
                'INSERT INTO rate_limits (bucket, hits, reset_at) VALUES (?, 1, ?) ON CONFLICT(bucket) DO UPDATE SET hits = 1, reset_at = excluded.reset_at',
                [$bucket, $now + $windowSeconds]
            );
            return 1;
        }
        Database::run('UPDATE rate_limits SET hits = hits + 1 WHERE bucket = ?', [$bucket]);
        return (int) $row['hits'] + 1;
    }

    public static function clear(string $bucket): void
    {
        Database::run('DELETE FROM rate_limits WHERE bucket = ?', [$bucket]);
    }
}
