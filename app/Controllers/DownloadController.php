<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\SyncService;

final class DownloadController
{
    public function download(string $slug, string $tag, string $filename): void
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $isChecksum = str_ends_with($filename, '.sha256');
        $assetName = $isChecksum ? substr($filename, 0, -7) : $filename;
        $asset = SyncService::findDownloadAsset($slug, $tag, $assetName);
        if ($asset === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('Access-Control-Allow-Origin: *');
            echo "Not Found\n";
            exit;
        }
        $full = STORAGE_PATH . '/' . ltrim((string) $asset['local_path'], '/');
        if (!is_file($full)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            header('Access-Control-Allow-Origin: *');
            echo "Mirror file missing\n";
            exit;
        }
        $realStorage = realpath(STORAGE_PATH);
        $realFile = realpath($full);
        if ($realStorage === false || $realFile === false || !str_starts_with(str_replace('\\', '/', $realFile), rtrim(str_replace('\\', '/', $realStorage), '/') . '/mirrors/')) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo "Forbidden\n";
            exit;
        }

        if ($isChecksum) {
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: public, max-age=31536000, immutable');
            header('Access-Control-Allow-Origin: *');
            header('X-Checksum-Sha256: ' . $asset['sha256']);
            $body = $asset['sha256'] . '  ' . $asset['filename'] . "\n";
            header('Content-Length: ' . strlen($body));
            if ($method !== 'HEAD') {
                echo $body;
            }
            exit;
        }

        $size = (int) filesize($full);
        $sha = (string) $asset['sha256'];
        $name = (string) $asset['filename'];
        if (!preg_match('/^[A-Za-z0-9._+-]+$/', $name)) {
            $name = 'download.bin';
        }
        $start = 0;
        $end = $size - 1;
        $partial = false;
        $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
        if ($range !== '') {
            if (!preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) || ($m[1] === '' && $m[2] === '')) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
            if ($m[1] === '') {
                $suffix = (int) $m[2];
                $start = max(0, $size - $suffix);
                $end = $size - 1;
            } else {
                $start = (int) $m[1];
                $end = $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
            }
            if ($start > $end || $start >= $size) {
                http_response_code(416);
                header('Content-Range: bytes */' . $size);
                exit;
            }
            $partial = true;
        }
        $length = $end - $start + 1;

        if (($method === 'GET') && isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim((string) $_SERVER['HTTP_IF_NONE_MATCH']) === '"' . $sha . '"') {
            http_response_code(304);
            header('ETag: "' . $sha . '"');
            header('Cache-Control: public, max-age=31536000, immutable');
            exit;
        }

        http_response_code($partial ? 206 : 200);
        header('Content-Type: ' . ((string) $asset['content_type'] ?: 'application/octet-stream'));
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . $length);
        header('Accept-Ranges: bytes');
        header('ETag: "' . $sha . '"');
        header('X-Checksum-Sha256: ' . $sha);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Expose-Headers: Content-Length, Content-Range, X-Checksum-Sha256, ETag');
        if ($partial) {
            header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
        }
        if ($method === 'HEAD') {
            exit;
        }
        $fp = @fopen($full, 'rb');
        if (!is_resource($fp)) {
            exit;
        }
        fseek($fp, $start);
        $remaining = $length;
        while ($remaining > 0 && !feof($fp)) {
            $chunk = fread($fp, (int) min(65536, $remaining));
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            $remaining -= strlen($chunk);
            @flush();
        }
        fclose($fp);
        exit;
    }
}
