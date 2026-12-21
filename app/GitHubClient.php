<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;

final class GitHubClient
{
    private const DEFAULT_HOSTS = [
        'api.github.com',
        'github.com',
        'codeload.github.com',
        'objects.githubusercontent.com',
        'release-assets.githubusercontent.com',
        'github-releases.githubusercontent.com',
        'raw.githubusercontent.com',
    ];

    public static function token(): string
    {
        return trim((string) setting('github_token', ''));
    }

    public static function apiBase(): string
    {
        $custom = trim((string) config('github_api_base', ''));
        return rtrim($custom !== '' ? $custom : 'https://api.github.com', '/');
    }

    /**
     * @return array{status:int, etag:?string, releases:array<int,array>, rate:array<string,string>}
     */
    public static function fetchReleases(string $owner, string $repo, ?string $etag = null): array
    {
        $url = self::apiBase() . '/repos/' . rawurlencode($owner) . '/' . rawurlencode($repo) . '/releases?per_page=30';
        $headers = [
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
            'User-Agent: ORIGIR-CC/' . CC_VERSION,
        ];
        $token = self::token();
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($etag !== null && $etag !== '') {
            $headers[] = 'If-None-Match: ' . $etag;
        }
        $response = self::requestWithRedirects($url, $headers, 5 * 1024 * 1024, 20, 8, null);
        $status = (int) $response['status'];
        $headersOut = $response['headers'];
        $body = (string) $response['body'];
        $rate = [];
        foreach (['x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset'] as $key) {
            if (isset($headersOut[$key])) {
                $rate[$key] = (string) $headersOut[$key];
            }
        }
        if ($status === 304) {
            return ['status' => 304, 'etag' => $etag, 'releases' => [], 'rate' => $rate];
        }
        $data = json_decode($body, true);
        if ($status < 200 || $status >= 300) {
            $message = is_array($data) && isset($data['message']) ? (string) $data['message'] : '';
            if ($status === 404) {
                throw new RuntimeException('GitHub 仓库不存在或无权访问：' . $owner . '/' . $repo);
            }
            if ($status === 403 || $status === 429) {
                if (stripos($message, 'rate limit') !== false) {
                    $reset = isset($headersOut['x-ratelimit-reset']) ? (int) $headersOut['x-ratelimit-reset'] : 0;
                    $suffix = $reset > 0 ? '（约 ' . date('H:i', $reset) . ' 重置）' : '';
                    $hint = self::token() === '' ? '，可在后台设置中配置 GitHub Token 提高额度' : '';
                    throw new RuntimeException('GitHub API 速率受限' . $suffix . $hint . '。');
                }
                throw new RuntimeException('GitHub API 拒绝请求（HTTP ' . $status . '）' . ($message !== '' ? '：' . $message : ''));
            }
            throw new RuntimeException('GitHub API 返回异常状态（HTTP ' . $status . '）' . ($message !== '' ? '：' . $message : ''));
        }
        if (!is_array($data)) {
            throw new RuntimeException('GitHub Releases 返回了无法解析的数据。');
        }
        $newEtag = isset($headersOut['etag']) ? (string) $headersOut['etag'] : null;
        return ['status' => 200, 'etag' => $newEtag, 'releases' => array_values($data), 'rate' => $rate];
    }

    /**
     * 下载文件到目标路径，并返回大小、SHA-256 与响应类型。
     *
     * @return array{size:int, sha256:string, content_type:string, url:string}
     */
    public static function download(string $url, string $destination, int $maxBytes): array
    {
        $token = self::token();
        $headers = ['User-Agent: ORIGIR-CC/' . CC_VERSION, 'Accept: application/octet-stream'];
        $response = self::requestWithRedirects($url, $headers, $maxBytes, 600, 15, $destination, $token);
        if ((int) $response['status'] !== 200) {
            throw new RuntimeException('下载失败（HTTP ' . (int) $response['status'] . '）。');
        }
        clearstatcache(true, $destination);
        if (!is_file($destination)) {
            throw new RuntimeException('下载文件未写入成功。');
        }
        $size = (int) filesize($destination);
        if ($size <= 0) {
            throw new RuntimeException('下载文件为空。');
        }
        $sha = hash_file('sha256', $destination);
        if (!is_string($sha)) {
            throw new RuntimeException('无法计算文件 SHA-256。');
        }
        $type = (string) ($response['headers']['content-type'] ?? 'application/octet-stream');
        return ['size' => $size, 'sha256' => strtolower($sha), 'content_type' => $type, 'url' => (string) $response['url']];
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string, url:string}
     */
    private static function requestWithRedirects(string $url, array $headers, int $maxBytes, int $timeout, int $connectTimeout, ?string $saveTo, string $downloadToken = ''): array
    {
        $current = $url;
        for ($hop = 0; $hop <= 5; $hop++) {
            self::assertAllowedUrl($current);
            $hopHeaders = $headers;
            if ($downloadToken !== '' && self::shouldSendToken($current)) {
                $hopHeaders[] = 'Authorization: Bearer ' . $downloadToken;
            }
            $result = function_exists('curl_init')
                ? self::curlOnce($current, $hopHeaders, $maxBytes, $timeout, $connectTimeout, $saveTo)
                : self::streamOnce($current, $hopHeaders, $maxBytes, $timeout, $saveTo);
            $status = (int) $result['status'];
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = (string) ($result['headers']['location'] ?? '');
                if ($location === '') {
                    throw new RuntimeException('下载地址返回了无效的重定向。');
                }
                $current = self::resolveUrl($current, $location);
                continue;
            }
            $result['url'] = $current;
            return $result;
        }
        throw new RuntimeException('下载地址重定向次数过多。');
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    private static function curlOnce(string $url, array $headers, int $maxBytes, int $timeout, int $connectTimeout, ?string $saveTo): array
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('无法初始化网络请求。');
        }
        $responseHeaders = [];
        $status = 0;
        $buffer = '';
        $received = 0;
        $tooBig = false;
        $file = null;
        if ($saveTo !== null) {
            $file = @fopen($saveTo, 'wb');
            if (!is_resource($file)) {
                curl_close($ch);
                throw new RuntimeException('无法写入临时文件，请检查 storage/ 权限。');
            }
        }
        $writeFn = static function ($handle, string $data) use (&$buffer, &$received, &$tooBig, $file, $maxBytes): int {
            $len = strlen($data);
            $received += $len;
            if ($received > $maxBytes) {
                $tooBig = true;
                return 0;
            }
            if (is_resource($file)) {
                $written = fwrite($file, $data);
                return $written === false ? 0 : $written;
            }
            $buffer .= $data;
            return $len;
        };
        $headerFn = static function ($handle, string $line) use (&$responseHeaders, &$status): int {
            $length = strlen($line);
            $trimmed = trim($line);
            if ($trimmed === '') {
                return $length;
            }
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $trimmed, $m)) {
                $status = (int) $m[1];
                $responseHeaders = [];
                return $length;
            }
            $pos = strpos($trimmed, ':');
            if ($pos !== false) {
                $responseHeaders[strtolower(trim(substr($trimmed, 0, $pos)))] = trim(substr($trimmed, $pos + 1));
            }
            return $length;
        };
        $options = [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_WRITEFUNCTION => $writeFn,
            CURLOPT_HEADERFUNCTION => $headerFn,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => array_merge($headers, ['Expect:']),
            CURLOPT_USERAGENT => 'ORIGIR-CC/' . CC_VERSION,
        ];
        if (defined('CURLOPT_PROTOCOLS')) {
            $options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTP | CURLPROTO_HTTPS;
        }
        curl_setopt_array($ch, $options);
        $ok = curl_exec($ch);
        $error = curl_error($ch);
        $infoStatus = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if (is_resource($file)) {
            fclose($file);
        }
        if ($tooBig) {
            throw new RuntimeException('文件超过允许的大小上限（' . format_bytes($maxBytes) . '）。');
        }
        if ($ok === false) {
            throw new RuntimeException('网络请求失败：' . ($error !== '' ? $error : '连接超时'));
        }
        return ['status' => $status > 0 ? $status : $infoStatus, 'headers' => $responseHeaders, 'body' => $buffer];
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    private static function streamOnce(string $url, array $headers, int $maxBytes, int $timeout, ?string $saveTo): array
    {
        if (!filter_var((string) ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
            throw new RuntimeException('服务器未启用 cURL 扩展且禁用了 allow_url_fopen，无法访问 GitHub。');
        }
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'ignore_errors' => true,
                'follow_location' => 0,
                'max_redirects' => 0,
                'timeout' => $timeout,
                'protocol_version' => 1.1,
            ],
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);
        $fp = @fopen($url, 'rb', false, $context);
        if (!is_resource($fp)) {
            $last = error_get_last();
            $message = is_array($last) && !empty($last['message']) ? preg_replace('~^fopen\([^)]*\):\s*~', '', (string) $last['message']) : '连接超时';
            throw new RuntimeException('网络请求失败：' . ($message ?: '请检查服务器网络连接'));
        }
        $rawHeaders = $http_response_header ?? [];
        $status = 0;
        $responseHeaders = [];
        foreach ($rawHeaders as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            if (preg_match('~^HTTP/\S+\s+(\d{3})~i', $line, $m)) {
                $status = (int) $m[1];
                $responseHeaders = [];
                continue;
            }
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $responseHeaders[strtolower(trim(substr($line, 0, $pos)))] = trim(substr($line, $pos + 1));
            }
        }
        $file = null;
        if ($saveTo !== null) {
            $file = @fopen($saveTo, 'wb');
            if (!is_resource($file)) {
                fclose($fp);
                throw new RuntimeException('无法写入临时文件，请检查 storage/ 权限。');
            }
        }
        $buffer = '';
        $received = 0;
        try {
            while (!feof($fp)) {
                $chunk = fread($fp, 8192);
                if ($chunk === false) {
                    break;
                }
                if ($chunk === '') {
                    $meta = stream_get_meta_data($fp);
                    if (!empty($meta['timed_out'])) {
                        throw new RuntimeException('网络请求超时，请稍后重试。');
                    }
                    break;
                }
                $received += strlen($chunk);
                if ($received > $maxBytes) {
                    throw new RuntimeException('文件超过允许的大小上限（' . format_bytes($maxBytes) . '）。');
                }
                if (is_resource($file)) {
                    if (fwrite($file, $chunk) === false) {
                        throw new RuntimeException('写入下载文件失败，请检查磁盘空间。');
                    }
                } else {
                    $buffer .= $chunk;
                }
            }
        } finally {
            fclose($fp);
            if (is_resource($file)) {
                fclose($file);
            }
        }
        return ['status' => $status, 'headers' => $responseHeaders, 'body' => $buffer];
    }

    private static function assertAllowedUrl(string $url): void
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('下载地址格式无效。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('下载地址格式无效。');
        }
        $extra = self::extraHosts();
        $allowed = array_values(array_unique(array_merge(self::DEFAULT_HOSTS, $extra)));
        if (!in_array($host, $allowed, true)) {
            throw new RuntimeException('不允许访问的域名：' . $host);
        }
        if ($scheme === 'https') {
            return;
        }
        if (!in_array($host, ['127.0.0.1', 'localhost'], true) || !in_array($host, $extra, true)) {
            throw new RuntimeException('下载地址必须使用 HTTPS。');
        }
    }

    private static function shouldSendToken(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $apiHost = strtolower((string) parse_url(self::apiBase(), PHP_URL_HOST));
        return in_array($host, ['api.github.com', 'github.com', $apiHost], true);
    }

    /**
     * @return array<int, string>
     */
    private static function extraHosts(): array
    {
        $extra = config('github_extra_hosts', []);
        if (!is_array($extra)) {
            return [];
        }
        $hosts = [];
        foreach ($extra as $host) {
            if (is_string($host) && trim($host) !== '') {
                $hosts[] = strtolower(trim($host));
            }
        }
        return array_values(array_unique($hosts));
    }

    private static function resolveUrl(string $base, string $location): string
    {
        if (preg_match('~^https?://~i', $location)) {
            return $location;
        }
        $parts = parse_url($base);
        $scheme = (string) ($parts['scheme'] ?? 'https');
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':' . (int) $parts['port'] : '';
        if (str_starts_with($location, '//')) {
            return $scheme . ':' . $location;
        }
        $origin = $scheme . '://' . $host . $port;
        if (str_starts_with($location, '/')) {
            return $origin . $location;
        }
        $path = (string) ($parts['path'] ?? '/');
        $dir = rtrim(substr($path, 0, (int) strrpos($path, '/') + 1), '/');
        return $origin . ($dir === '' ? '' : $dir) . '/' . $location;
    }
}
