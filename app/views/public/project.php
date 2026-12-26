<?php
/** @var array<string, mixed> $project */
/** @var array<int, array<string, mixed>> $releases */
/** @var string|null $latestTag */
/** @var string $apiLatest */
/** @var string $apiReleases */
/** @var string $githubMirror */
$slug = (string) $project['slug'];
$latest = null;
foreach ($releases as $rel) {
    if ($latestTag !== null && $rel['tag'] === $latestTag) {
        $latest = $rel;
        break;
    }
}
if ($latest === null && $releases !== []) {
    $latest = $releases[0];
    $latestTag = (string) $latest['tag'];
}
$latestAssets = $latest['assets'] ?? [];
$latestVerifiedCount = 0;
foreach ($latestAssets as $asset) {
    if ((int) ($asset['verified'] ?? 0) === 1) {
        $latestVerifiedCount++;
    }
}
$latestAllVerified = $latestAssets !== [] && $latestVerifiedCount === count($latestAssets);
?>
<div class="page-shell">
    <nav class="breadcrumb" aria-label="面包屑">
        <a href="<?= e(route_url('/')) ?>"><?= icon('arrow-left') ?>发布索引</a>
        <span aria-hidden="true">/</span>
        <span><?= e($project['name']) ?></span>
    </nav>

    <header class="project-hero">
        <div class="project-hero-main">
            <span class="eyebrow">PROJECT // <?= e(strtoupper($slug)) ?></span>
            <h1><?= e($project['name']) ?></h1>
            <p class="project-hero-desc"><?= e($project['description'] !== '' ? $project['description'] : '该项目尚未填写描述。') ?></p>
            <div class="project-hero-links">
                <?php $sourceType = (string) ($project['source_type'] ?? 'github'); ?>
                <?php if ($sourceType === 'station'): ?>
                    <span class="chip-link"><?= icon('link') ?>来自更新源</span>
                <?php elseif ($sourceType === 'external'): ?>
                    <span class="chip-link"><?= icon('server') ?>外部项目</span>
                <?php else: ?>
                    <a class="chip-link" href="https://github.com/<?= e($project['repo_full']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('github') ?><?= e($project['repo_full']) ?><?= icon('arrow-up-right') ?></a>
                <?php endif; ?>
                <?php if (!empty($project['homepage'])): ?>
                    <a class="chip-link" href="<?= e($project['homepage']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('link') ?>项目主页<?= icon('arrow-up-right') ?></a>
                <?php endif; ?>
            </div>
        </div>
        <div class="project-hero-card">
            <span class="stat-label">最新版本</span>
            <strong class="project-hero-version"><?= e($latestTag ?? '—') ?></strong>
            <?php if ($latest !== null): ?>
                <span class="project-hero-date"><?= e(format_date($latest['published_at'] ?? $latest['synced_at'])) ?> 发布 · <?= count($latest['assets']) ?> 个文件</span>
            <?php else: ?>
                <span class="project-hero-date">等待首次同步</span>
            <?php endif; ?>
            <?php if ($latestAllVerified): ?>
                <span class="status-badge status-verified"><?= icon('check') ?>SHA-256 已记录</span>
            <?php elseif ($latest !== null): ?>
                <span class="status-badge status-pending"><?= icon('clock') ?>部分文件待核对</span>
            <?php else: ?>
                <span class="status-badge status-pending"><?= icon('clock') ?>等待同步</span>
            <?php endif; ?>
        </div>
    </header>

    <div class="project-layout">
        <div class="project-main">
            <?php if ($releases === []): ?>
                <div class="empty-state empty-state-compact">
                    <span class="empty-icon"><?= icon('clock') ?></span>
                    <h3>版本尚未同步</h3>
                    <p>管理员完成同步后，这里会列出该项目的 GitHub Releases、更新说明与镜像下载。</p>
                </div>
            <?php else: ?>
                <?php if ($latest !== null): ?>
                    <section class="panel release-latest">
                        <div class="panel-head">
                            <div>
                                <span class="eyebrow">LATEST RELEASE</span>
                                <h2><?= e($latest['name'] !== '' ? $latest['name'] : $latest['tag']) ?></h2>
                            </div>
                            <div class="release-badges">
                                <span class="version-chip"><?= e($latest['tag']) ?></span>
                                <?php if ((int) $latest['prerelease'] === 1): ?><span class="tag tag-warn">预发布</span><?php endif; ?>
                            </div>
                        </div>
                        <div class="release-meta-row">
                            <span><?= icon('clock') ?><?= e(format_datetime($latest['published_at'] ?? $latest['synced_at'])) ?></span>
                            <span><?= icon('refresh') ?>同步于 <?= e(format_datetime($latest['synced_at'])) ?></span>
                            <?php if (!empty($latest['html_url'])): ?>
                                <a href="<?= e($latest['html_url']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('github') ?>在 GitHub 查看<?= icon('arrow-up-right') ?></a>
                            <?php endif; ?>
                        </div>
                        <?php if (trim((string) $latest['body']) !== ''): ?>
                            <div class="release-notes"><?= nl2br(e($latest['body'])) ?></div>
                        <?php else: ?>
                            <p class="muted-note">该版本没有填写更新说明。</p>
                        <?php endif; ?>

                        <div class="assets-block">
                            <div class="assets-head">
                                <h3>镜像文件 <span class="count"><?= count($latest['assets']) ?></span></h3>
                                <span class="assets-hint"><?= icon('shield') ?>下载后可对照 .sha256 文件核对哈希</span>
                            </div>
                            <?php if ($latest['assets'] === []): ?>
                                <p class="muted-note">该版本在同步时没有可用的附件。</p>
                            <?php else: ?>
                                <ul class="asset-list">
                                    <?php foreach ($latest['assets'] as $asset): ?>
                                        <?= partial('partials/asset-item', ['asset' => $asset, 'slug' => $slug, 'tag' => (string) $latest['tag']]) ?>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </section>
                <?php endif; ?>

                <?php if (count($releases) > 1): ?>
                    <section class="release-history">
                        <div class="section-head section-head-tight">
                            <div>
                                <span class="eyebrow">RELEASE HISTORY</span>
                                <h2>历史版本</h2>
                                <p>共 <?= count($releases) ?> 个已同步版本，点击展开查看更新说明与文件。</p>
                            </div>
                        </div>
                        <div class="history-list">
                            <?php foreach ($releases as $rel): ?>
                                <?php if ($latest !== null && $rel['id'] === $latest['id']) { continue; } ?>
                                <details class="release-details">
                                    <summary>
                                        <span class="release-summary-main">
                                            <strong><?= e($rel['tag']) ?></strong>
                                            <span><?= e($rel['name'] !== '' ? $rel['name'] : '未命名版本') ?></span>
                                        </span>
                                        <span class="release-summary-meta">
                                            <?php if ((int) $rel['prerelease'] === 1): ?><span class="tag tag-warn">预发布</span><?php endif; ?>
                                            <span><?= e(format_date($rel['published_at'] ?? $rel['synced_at'])) ?></span>
                                            <span class="count"><?= count($rel['assets']) ?> 个文件</span>
                                            <?= icon('plus', 'details-plus') ?>
                                        </span>
                                    </summary>
                                    <div class="release-details-body">
                                        <?php if (trim((string) $rel['body']) !== ''): ?>
                                            <div class="release-notes"><?= nl2br(e($rel['body'])) ?></div>
                                        <?php endif; ?>
                                        <?php if ($rel['assets'] === []): ?>
                                            <p class="muted-note">该版本没有可用的镜像附件。</p>
                                        <?php else: ?>
                                            <ul class="asset-list">
                                                <?php foreach ($rel['assets'] as $asset): ?>
                                                    <?= partial('partials/asset-item', ['asset' => $asset, 'slug' => $slug, 'tag' => (string) $rel['tag']]) ?>
                                                <?php endforeach; ?>
                                            </ul>
                                        <?php endif; ?>
                                    </div>
                                </details>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <aside class="project-side">
            <div class="panel side-panel">
                <div class="panel-head panel-head-compact">
                    <div>
                        <span class="eyebrow">UPDATE CHECK API</span>
                        <h3>更新检测接口</h3>
                    </div>
                </div>
                <div class="endpoint-list">
                    <div class="endpoint-item">
                        <span class="method">GET</span>
                        <code><?= e($apiLatest) ?></code>
                        <button type="button" class="copy-mini" data-copy-text="<?= e($apiLatest) ?>" data-toast="已复制接口地址"><?= icon('copy') ?></button>
                    </div>
                    <div class="endpoint-item">
                        <span class="method">GET</span>
                        <code><?= e($apiReleases) ?></code>
                        <button type="button" class="copy-mini" data-copy-text="<?= e($apiReleases) ?>" data-toast="已复制接口地址"><?= icon('copy') ?></button>
                    </div>
                </div>
                <a class="btn btn-primary btn-block" href="<?= e($apiLatest) ?>" target="_blank" rel="noopener"><?= icon('terminal') ?>查看最新版本 JSON</a>
            </div>

            <div class="panel side-panel">
                <div class="panel-head panel-head-compact">
                    <div>
                        <span class="eyebrow">GITHUB COMPAT</span>
                        <h3>GitHub 兼容端点</h3>
                    </div>
                </div>
                <p class="side-note">已有的 GitHub Releases 更新检测逻辑，可将 API 基址改为本站。</p>
                <div class="endpoint-list">
                    <div class="endpoint-item">
                        <span class="method">GET</span>
                        <code><?= e($githubMirror) ?></code>
                        <button type="button" class="copy-mini" data-copy-text="<?= e($githubMirror) ?>" data-toast="已复制接口地址"><?= icon('copy') ?></button>
                    </div>
                </div>
            </div>

            <div class="panel side-panel verify-panel">
                <div class="panel-head panel-head-compact">
                    <div>
                        <span class="eyebrow">VERIFY</span>
                        <h3>如何校验下载</h3>
                    </div>
                </div>
                <ol class="verify-steps">
                    <li>下载文件与同名的 <code>.sha256</code> 校验文件。</li>
                    <li>比对本地计算的 SHA-256 与校验文件内容，或读取响应头 <code>X-Checksum-Sha256</code>。</li>
                    <li>结果不一致时，请不要解压或运行，重新下载后再核对。</li>
                </ol>
                <div class="code-inline-block"><code>sha256sum -c release.zip.sha256</code></div>
                <p class="side-note">哈希比对用于确认文件与同步时记录的内容一致，不检查文件内容是否安全，也不能替代对发布来源的信任判断。如有疑问，请对照 GitHub 原始发布页。</p>
            </div>
        </aside>
    </div>
</div>
