<?php
declare(strict_types=1);

/**
 * 命令行同步：适合宝塔 / cron 定时任务。
 * 用法：
 *   php bin/sync.php           同步全部启用项目
 *   php bin/sync.php pixora    只同步指定 slug
 *   php bin/sync.php --verify  只校验本地镜像文件
 *   php bin/sync.php --due     按后台“定时同步”设置执行（未启用或未到期则跳过）
 */

if (PHP_SAPI !== 'cli') {
    exit("仅支持命令行运行。\n");
}

require dirname(__DIR__) . '/app/bootstrap.php';

if (!is_installed()) {
    fwrite(STDERR, "尚未安装，请先在浏览器完成 /setup。\n");
    exit(1);
}

use Origir\CC\Database;
use Origir\CC\SyncService;

$args = array_slice($argv, 1);
$verifyOnly = in_array('--verify', $args, true);
$dueOnly = in_array('--due', $args, true);
$slug = null;
foreach ($args as $arg) {
    if ($arg !== '' && !str_starts_with($arg, '--')) {
        $slug = $arg;
        break;
    }
}

if ($verifyOnly) {
    $projects = $slug !== null
        ? array_filter([Database::fetch('SELECT * FROM projects WHERE slug = ?', [$slug])])
        : Database::fetchAll('SELECT * FROM projects ORDER BY id ASC');
    if ($projects === []) {
        fwrite(STDERR, "没有找到项目。\n");
        exit(1);
    }
    $failed = 0;
    foreach ($projects as $project) {
        $res = SyncService::verifyProject((int) $project['id']);
        $failed += $res['failed'];
        echo '[' . $project['slug'] . '] ' . $res['message'] . "\n";
    }
    exit($failed > 0 ? 2 : 0);
}

if ($dueOnly) {
    $results = SyncService::runScheduledSyncIfDue();
    if ($results === null) {
        echo "未开启定时同步、尚未到期，或已有同步任务正在运行，本次跳过。\n";
        exit(0);
    }
} elseif ($slug !== null) {
    $project = Database::fetch('SELECT * FROM projects WHERE slug = ?', [$slug]);
    if ($project === null) {
        fwrite(STDERR, "未找到项目：{$slug}\n");
        exit(1);
    }
    $results = [SyncService::syncProject((int) $project['id'])];
} else {
    $results = SyncService::syncAll();
}
if ($results === []) {
    echo "没有启用的项目，请先在后台添加 GitHub 仓库。\n";
    exit(0);
}
$exit = 0;
foreach ($results as $res) {
    echo '[' . $res['slug'] . '] ' . $res['status'] . ' · ' . $res['message'];
    if ($res['status'] !== 'error') {
        echo ' · 版本 ' . $res['releases'] . ' · 文件 ' . $res['assets'] . ' · 下载 ' . format_bytes((int) $res['bytes']);
    }
    echo "\n";
    if ($res['status'] === 'error') {
        $exit = 2;
    }
}
exit($exit);
