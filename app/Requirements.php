<?php
declare(strict_types=1);

namespace Origir\CC;

final class Requirements
{
    /**
     * @return array<int, array{label:string, detail:string, ok:bool, required:bool, hint:string}>
     */
    public static function checks(): array
    {
        $configWritable = Filesystem::isWritablePath(CONFIG_PATH);
        $storageWritable = Filesystem::isWritablePath(STORAGE_PATH);
        $http = function_exists('curl_init') || filter_var((string) ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN);
        return [
            [
                'label' => 'PHP 8.2 或更高版本',
                'detail' => '当前 ' . PHP_VERSION,
                'ok' => version_compare(PHP_VERSION, '8.2.0', '>='),
                'required' => true,
                'hint' => '请在主机面板或 PHP-FPM 中切换到 PHP 8.2 / 8.3 / 8.4。',
            ],
            [
                'label' => 'PDO SQLite 扩展',
                'detail' => extension_loaded('pdo_sqlite') ? '已启用' : '未启用',
                'ok' => extension_loaded('pdo_sqlite'),
                'required' => true,
                'hint' => '用于保存项目、版本与校验记录；安装 php-sqlite3 / pdo_sqlite 扩展即可。',
            ],
            [
                'label' => 'Mbstring 扩展',
                'detail' => extension_loaded('mbstring') ? '已启用' : '未启用',
                'ok' => extension_loaded('mbstring'),
                'required' => false,
                'hint' => '非必需，启用后中文文本长度校验更准确。',
            ],
            [
                'label' => 'HTTP 客户端（cURL 或 allow_url_fopen）',
                'detail' => function_exists('curl_init') ? 'cURL 已启用' : (ini_get('allow_url_fopen') ? '将使用流式请求' : '均不可用'),
                'ok' => $http,
                'required' => true,
                'hint' => '同步 GitHub Releases 与下载附件需要能发起 HTTPS 请求，推荐启用 curl 扩展。',
            ],
            [
                'label' => 'config/ 可写',
                'detail' => CONFIG_PATH,
                'ok' => $configWritable,
                'required' => true,
                'hint' => '安装时需要写入 config/config.php 与 install.lock。',
            ],
            [
                'label' => 'storage/ 可写',
                'detail' => STORAGE_PATH,
                'ok' => $storageWritable,
                'required' => true,
                'hint' => '用于保存 SQLite 数据库、日志、临时文件与镜像资产。',
            ],
        ];
    }

    public static function failures(): array
    {
        return array_values(array_filter(self::checks(), static fn (array $c): bool => !$c['ok'] && $c['required']));
    }
}
