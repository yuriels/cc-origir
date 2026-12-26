<?php
/** @var array<int, array<string, mixed>> $items */
/** @var array<string, string> $allCategories */
$allCategories = $allCategories ?? [];
$totalPackages = 0;
foreach ($items as $item) {
    $totalPackages += count($item['assets']);
}
?>
<div class="page-shell station-shell">
    <header class="station-hero">
        <span class="eyebrow">UPDATE STATION</span>
        <h1>软件更新站</h1>
        <p>按项目与安装包分类查看最新版本，直接下载安装包，并使用同名 <code>.sha256</code> 文件核对哈希。哈希一致只说明文件与同步记录相符，不检查文件内容是否安全。</p>
        <div class="station-hero-meta">
            <span><i class="live-dot" aria-hidden="true"></i><?= count($items) ?> 个项目</span>
            <span><?= $totalPackages ?> 个安装包</span>
            <span><?= count($allCategories) ?> 个分类</span>
            <a class="text-link" href="<?= e(route_url('/')) ?>">查看发布索引<?= icon('arrow-right') ?></a>
        </div>
    </header>

    <?php if ($allCategories !== []): ?>
        <div class="station-filter" role="group" aria-label="按安装包分类筛选">
            <button type="button" class="station-filter-btn is-active" data-station-filter="all">全部</button>
            <?php foreach ($allCategories as $catSlug => $catName): ?>
                <button type="button" class="station-filter-btn" data-station-filter="<?= e((string) $catSlug) ?>"><?= e((string) $catName) ?></button>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($items === []): ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('layers') ?></span>
            <h3>更新站还没有可用项目</h3>
            <p>管理员添加项目并完成同步或后台上传更新包后，最新安装包会出现在这里。</p>
        </div>
    <?php else: ?>
        <div class="station-projects">
            <?php foreach ($items as $item): ?>
                <?php
                $project = $item['project'];
                $latest = $item['latest'];
                $assets = $item['assets'];
                $categories = $item['categories'];
                $slug = (string) $project['slug'];
                $projectUrl = route_url('/p/' . rawurlencode($slug));
                ?>
                <section class="panel station-project" data-station-project>
                    <div class="station-project-head">
                        <div>
                            <h2><a href="<?= e($projectUrl) ?>"><?= e($project['name']) ?></a></h2>
                            <p><?= e($project['description'] !== '' ? $project['description'] : '暂无项目描述。') ?></p>
                        </div>
                        <div class="station-project-meta">
                            <?php if ($latest !== null): ?>
                                <span class="version-chip"><?= e($latest['tag']) ?></span>
                                <span class="muted-note"><?= e(format_date($latest['published_at'] ?? $latest['synced_at'])) ?> 发布</span>
                            <?php else: ?>
                                <span class="tag tag-muted">暂无版本</span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($assets === []): ?>
                        <p class="muted-note">该版本暂无可下载的安装包。</p>
                    <?php else: ?>
                        <ul class="station-package-list">
                            <?php foreach ($assets as $asset): ?>
                                <?php
                                $filename = (string) $asset['filename'];
                                $dlUrl = api_url('/download/' . rawurlencode($slug) . '/' . rawurlencode((string) $latest['tag']) . '/' . rawurlencode($filename));
                                $catSlug = !empty($asset['category_slug']) ? (string) $asset['category_slug'] : '__none';
                                $catName = !empty($asset['category_name']) ? (string) $asset['category_name'] : '未分类';
                                ?>
                                <li class="station-package" data-package-category="<?= e($catSlug) ?>">
                                    <div class="station-package-main">
                                        <span class="tag tag-muted"><?= e($catName) ?></span>
                                        <strong class="station-package-name"><?= e($filename) ?></strong>
                                        <span class="station-package-meta"><?= e(format_bytes((int) $asset['size'])) ?> · SHA-256 <code><?= e(substr((string) $asset['sha256'], 0, 12)) ?>…</code></span>
                                    </div>
                                    <div class="station-package-actions">
                                        <a class="btn btn-primary btn-sm" href="<?= e($dlUrl) ?>" download><?= icon('download') ?>下载</a>
                                        <a class="btn btn-ghost btn-sm" href="<?= e($dlUrl . '.sha256') ?>" target="_blank" rel="noopener">.sha256</a>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <div class="station-project-foot">
                        <a class="text-link" href="<?= e($projectUrl) ?>">查看版本与更新说明<?= icon('arrow-right') ?></a>
                        <?php if ($categories !== []): ?>
                            <span class="station-category-tags">
                                <?php foreach ($categories as $category): ?>
                                    <span class="tag tag-muted"><?= e($category['name']) ?></span>
                                <?php endforeach; ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </section>
            <?php endforeach; ?>
        </div>
        <div class="search-empty" data-station-empty hidden>当前分类下没有可下载的安装包。</div>
    <?php endif; ?>
</div>
