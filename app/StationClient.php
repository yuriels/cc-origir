<?php
declare(strict_types=1);

namespace Origir\CC;

use RuntimeException;

/**
 * 其他 ORIGIR · CC 更新站（上游更新源）的 HTTP 客户端。
 */
final class StationClient
{
    public static function normalizeBaseUrl(string $url): string
    {
        $url = rtrim(trim($url), '/');
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RuntimeException('更新站地址格式无效。');
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('更新站地址格式无效。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('更新站地址需以 http:// 或 https:// 开头。');
        }
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('更新站地址不能包含查询参数、锚点或账号信息。');
        }
        return $url;
    }

    /**
     * @return array<string, mixed>
     */
    public static function getJson(string $url, int $maxBytes = 4 * 1024 * 1024, string $token = ''): array
    {
        $response = self::request($url, ['Accept: application/json', 'User-Agent: ORIGIR-CC/' . CC_VERSION], $maxBytes, 20, null, $token);
        $status = (int) $response['status'];
        $data = json_decode((string) $response['body'], true);
        if ($status !== 200) {
            $message = is_array($data) && isset($data['error']) ? (string) $data['error'] : '';
            throw new RuntimeException('更新站返回异常状态（HTTP ' . $status . '）' . ($message !== '' ? '：' . $message : ''));
        }
        if (!is_array($data)) {
            throw new RuntimeException('更新站返回了无法解析的数据。');
        }
        return $data;
    }

    /**
     * 下载安装包。访问令牌只会随发往 $tokenScopeUrl 同源（协议、主机、端口一致）的请求发送，
     * 因此即使上游给出的下载地址或重定向指向其他域名，也不会携带令牌。
     *
     * @return array{size:int, sha256:string, content_type:string, url:string}
     */
    public static function download(string $url, string $destination, int $maxBytes, string $token = '', string $tokenScopeUrl = ''): array
    {
        $response = self::request($url, ['User-Agent: ORIGIR-CC/' . CC_VERSION, 'Accept: application/octet-stream'], $maxBytes, 600, $destination, $token, $tokenScopeUrl);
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
    private static function request(string $url, array $headers, int $maxBytes, int $timeout, ?string $saveTo, string $token = '', string $tokenScopeUrl = ''): array
    {
        $current = $url;
        $tokenOrigin = $token !== '' ? self::originOf($tokenScopeUrl !== '' ? $tokenScopeUrl : $url) : '';
        for ($hop = 0; $hop <= 5; $hop++) {
            self::assertUrl($current);
            $hopHeaders = $headers;
            if ($token !== '' && $tokenOrigin !== '' && self::originOf($current) === $tokenOrigin) {
                $hopHeaders[] = 'Authorization: Bearer ' . $token;
            }
            $result = function_exists('curl_init')
                ? self::curlOnce($current, $hopHeaders, $maxBytes, $timeout, $saveTo)
                : self::streamOnce($current, $hopHeaders, $maxBytes, $timeout, $saveTo);
            $status = (int) $result['status'];
            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $location = (string) ($result['headers']['location'] ?? '');
                if ($location === '') {
                    throw new RuntimeException('更新站返回了无效的重定向。');
                }
                $current = self::resolveUrl($current, $location);
                continue;
            }
            $result['url'] = $current;
            return $result;
        }
        throw new RuntimeException('更新站重定向次数过多。');
    }

    /**
     * @param array<int, string> $headers
     * @return array{status:int, headers:array<string,string>, body:string}
     */
    private static function curlOnce(string $url, array $headers, int $maxBytes, int $timeout, ?string $saveTo): array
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
            CURLOPT_CONNECTTIMEOUT => 10,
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
            throw new RuntimeException('服务器未启用 cURL 扩展且禁用了 allow_url_fopen，无法访问更新站。');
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
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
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

    private static function assertUrl(string $url): void
    {
        if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)) {
            throw new RuntimeException('更新站地址格式无效。');
        }
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException('更新站地址格式无效。');
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || !in_array($scheme, ['http', 'https'], true)) {
            throw new RuntimeException('更新站地址格式无效。');
        }
    }

    /**
     * 规范化来源为 scheme://host:port，用于判断是否可以携带访问令牌。
     */
    private static function originOf(string $url): string
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            return '';
        }
        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($scheme === '' || $host === '') {
            return '';
        }
        $port = (int) ($parts['port'] ?? 0);
        if ($port === 0) {
            $port = $scheme === 'https' ? 443 : 80;
        }
        return $scheme . '://' . $host . ':' . $port;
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
