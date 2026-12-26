<?php
/** @var array<string, mixed> $asset */
/** @var string $slug */
/** @var string $tag */
$filename = (string) $asset['filename'];
$encodedSlug = rawurlencode($slug);
$encodedTag = rawurlencode($tag);
$encodedName = rawurlencode($filename);
$downloadUrl = api_url('/download/' . $encodedSlug . '/' . $encodedTag . '/' . $encodedName);
$checksumUrl = $downloadUrl . '.sha256';
$isVerified = (int) ($asset['verified'] ?? 0) === 1;
?>
<li class="asset-item">
    <span class="asset-icon" aria-hidden="true"><?= icon(!empty($asset['is_source']) ? 'file' : 'box') ?></span>
    <div class="asset-info">
        <div class="asset-title-row">
            <strong class="asset-name"><?= e($filename) ?></strong>
            <?php if (!empty($asset['is_source'])): ?><span class="tag tag-muted">源码包</span><?php endif; ?>
            <?php if (!empty($asset['category_name'])): ?><span class="tag tag-muted"><?= e($asset['category_name']) ?></span><?php endif; ?>
            <?php if ($isVerified): ?>
                <span class="tag tag-ok"><?= icon('check') ?>SHA-256 已记录</span>
            <?php else: ?>
                <span class="tag tag-warn">待核对</span>
            <?php endif; ?>
        </div>
        <div class="asset-meta">
            <span><?= e(format_bytes((int) $asset['size'])) ?></span>
            <span class="asset-hash" title="<?= e($asset['sha256']) ?>">SHA-256 <?= e(substr((string) $asset['sha256'], 0, 16)) ?>…</span>
            <button type="button" class="copy-inline" data-copy-text="<?= e($asset['sha256']) ?>" data-toast="已复制 SHA-256"><?= icon('copy') ?>复制哈希</button>
        </div>
    </div>
    <div class="asset-actions">
        <a class="btn btn-primary btn-sm" href="<?= e($downloadUrl) ?>" download><?= icon('download') ?>下载</a>
        <a class="btn btn-ghost btn-sm" href="<?= e($checksumUrl) ?>" target="_blank" rel="noopener" title="下载 .sha256 校验文件">.sha256</a>
    </div>
</li>
