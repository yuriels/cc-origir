<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;

final class Filesystem
{
    public static function ensureDir(string $dir): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('无法创建目录：' . $dir);
        }
    }

    public static function deleteTree(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        $items = @scandir($path);
        if (is_array($items)) {
            foreach ($items as $item) {
                if ($item === '.' || $item === '..') {
                    continue;
                }
                self::deleteTree($path . '/' . $item);
            }
        }
        @rmdir($path);
    }

    public static function isWritablePath(string $path): bool
    {
        if (file_exists($path)) {
            return is_writable($path);
        }
        $parent = dirname($path);
        while ($parent !== '' && !file_exists($parent)) {
            $next = dirname($parent);
            if ($next === $parent) {
                break;
            }
            $parent = $next;
        }
        return is_dir($parent) && is_writable($parent);
    }
}
