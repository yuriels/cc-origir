<?php
$stats = $stats ?? \Origir\CC\SyncService::projectStats();
$projects = $projects ?? [];
$siteUrl = $siteUrl ?? base_url();
$host = parse_url($siteUrl, PHP_URL_HOST) ?: 'CC Relay';
$lastProject = null;
foreach ($projects as $p) {
    if (!empty($p['latest'])) {
        $lastProject = $p;
        break;
    }
}
$sampleSlug = $lastProject['slug'] ?? 'pixora';
$sampleTag = $lastProject['latest']['tag'] ?? 'v1.0.0';
?>
<section class="hero">
    <div class="hero-copy">
        <span class="eyebrow">ORIGIR RELEASE RELAY · <?= e($host) ?></span>
        <h1>把 GitHub Release，<br><span class="accent-text">搬进国内更新链路。</span></h1>
        <p class="hero-lead">ORIGIR · CC 是所有 ORIGIR 站点的统一更新中继站：从 GitHub Releases 同步版本与附件，在本地完成 SHA-256 校验，再通过国内节点提供稳定的版本检测、下载镜像与校验文件。</p>
        <div class="hero-actions">
            <a class="btn btn-primary btn-lg" href="#projects"><?= icon('layers') ?>查看发布索引</a>
            <a class="btn btn-ghost btn-lg" href="<?= e(route_url('/docs')) ?>"><?= icon('terminal') ?>API 文档</a>
        </div>
        <dl class="hero-meta">
            <div>
                <dt>节点状态</dt>
                <dd><span class="live-dot" aria-hidden="true"></span><?= $stats['error_projects'] > 0 ? '部分项目需处理' : '运行正常' ?></dd>
            </div>
            <div>
                <dt>最近同步</dt>
                <dd><?= e($stats['last_sync_at'] ? time_ago($stats['last_sync_at']) : '等待首次同步') ?></dd>
            </div>
            <div>
                <dt>更新源</dt>
                <dd>GitHub Releases</dd>
            </div>
        </dl>
    </div>

    <aside class="relay-console" aria-label="中继节点状态">
        <div class="console-head">
            <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            <span class="console-title">NODE // CC-01</span>
            <span class="console-badge">LIVE</span>
        </div>
        <div class="relay-orbit" aria-hidden="true">
            <div class="orbit-ring ring-a"></div>
            <div class="orbit-ring ring-b"></div>
            <div class="orbit-ring ring-c"></div>
            <div class="orbit-core"><?= brand_mark('orbit-mark') ?></div>
            <span class="orbit-node node-gh">GH</span>
            <span class="orbit-node node-cn">CN</span>
            <span class="orbit-node node-cdn">CDN</span>
            <div class="orbit-scan"></div>
        </div>
        <div class="console-readout">
            <div class="readout-row"><span>UPSTREAM</span><strong>github.com/releases</strong><i class="ok">SYNC</i></div>
            <div class="readout-row"><span>VERIFY</span><strong>SHA-256 / SIZE</strong><i class="ok">ON</i></div>
            <div class="readout-row"><span>ENDPOINT</span><strong>/api/v1/projects/<?= e($sampleSlug) ?>/latest</strong><i class="ok">200</i></div>
            <div class="readout-row"><span>LAST SYNC</span><strong><?= e($stats['last_sync_at'] ?? '—') ?></strong></div>
        </div>
        <div class="console-foot">
            <span><i class="live-dot"></i> 国内更新检测与校验节点</span>
            <span class="mono">v<?= e(CC_VERSION) ?></span>
        </div>
    </aside>
</section>

<section class="stat-strip" aria-label="节点统计">
    <div class="stat-cell">
        <span class="stat-label">同步项目</span>
        <strong class="stat-value"><?= e((string) $stats['projects']) ?></strong>
        <span class="stat-note">个 GitHub 仓库</span>
    </div>
    <div class="stat-cell">
        <span class="stat-label">发布版本</span>
        <strong class="stat-value"><?= e((string) $stats['releases']) ?></strong>
        <span class="stat-note">已索引 Releases</span>
    </div>
    <div class="stat-cell">
        <span class="stat-label">镜像文件</span>
        <strong class="stat-value"><?= e((string) $stats['assets']) ?></strong>
        <span class="stat-note">全部通过校验</span>
    </div>
    <div class="stat-cell">
        <span class="stat-label">分发总量</span>
        <strong class="stat-value"><?= e(format_bytes((int) $stats['bytes'])) ?></strong>
        <span class="stat-note">本地镜像占用</span>
    </div>
    <div class="stat-cell stat-cell-accent">
        <span class="stat-label">最近同步</span>
        <strong class="stat-value stat-value-sm"><?= e($stats['last_sync_at'] ? time_ago($stats['last_sync_at']) : '—') ?></strong>
        <span class="stat-note"><?= e($stats['last_sync_at'] ?? '等待管理员同步') ?></span>
    </div>
</section>

<section class="section" id="projects">
    <div class="section-head">
        <div>
            <span class="eyebrow">RELEASE INDEX</span>
            <h2>发布索引</h2>
            <p>每个项目的最新版本、校验信息与下载入口。所有镜像资产均已通过 SHA-256 与大小校验。</p>
        </div>
        <?php if ($projects): ?>
            <label class="search-box">
                <?= icon('search') ?>
                <input type="search" placeholder="搜索项目、仓库或版本号…" data-project-search aria-label="搜索项目">
                <kbd>/</kbd>
            </label>
        <?php endif; ?>
    </div>

    <?php if (!$projects): ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('layers') ?></span>
            <h3>等待第一个同步项目</h3>
            <p>管理员登录控制台后，添加 GitHub 仓库并点击“立即同步”，项目的 Releases、更新说明和附件就会出现在这里，并生成国内可用的检测 API。</p>
            <a class="btn btn-primary" href="<?= e(route_url('/admin/login')) ?>"><?= icon('lock') ?>进入发布控制台</a>
        </div>
    <?php else: ?>
        <div class="project-grid" data-project-list>
            <?php foreach ($projects as $i => $project): ?>
                <?php
                $latest = $project['latest'] ?? null;
                $tag = $latest['tag'] ?? '';
                $version = $tag !== '' ? preg_replace('/^v/i', '', $tag) : '';
                $searchText = strtolower($project['name'] . ' ' . $project['repo_full'] . ' ' . $project['slug'] . ' ' . $project['description'] . ' ' . $tag);
                $status = $project['last_sync_status'] ?? 'pending';
                ?>
                <article class="project-card" data-project-card data-search="<?= e($searchText) ?>">
                    <div class="project-card-top">
                        <span class="project-index">P-<?= e(str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT)) ?></span>
                        <?php if ($latest !== null): ?>
                            <span class="status-badge status-verified"><?= icon('shield') ?>已校验</span>
                        <?php elseif ($status === 'error'): ?>
                            <span class="status-badge status-error"><?= icon('alert') ?>同步异常</span>
                        <?php else: ?>
                            <span class="status-badge status-pending"><?= icon('clock') ?>待同步</span>
                        <?php endif; ?>
                    </div>
                    <div class="project-card-head">
                        <div>
                            <h3><?= e($project['name']) ?></h3>
                            <a class="repo-link" href="https://github.com/<?= e($project['repo_full']) ?>" target="_blank" rel="noopener noreferrer"><?= icon('github') ?><?= e($project['repo_full']) ?></a>
                        </div>
                        <?php if ($latest !== null): ?>
                            <span class="version-chip">v<?= e($version) ?></span>
                        <?php endif; ?>
                    </div>
                    <p class="project-desc"><?= e($project['description'] !== '' ? $project['description'] : '暂无项目描述。') ?></p>
                    <div class="project-facts">
                        <div><span>最新版本</span><strong><?= e($tag !== '' ? $tag : '—') ?></strong></div>
                        <div><span>镜像文件</span><strong><?= e((string) $project['latest_asset_count']) ?> 个 · <?= e(format_bytes((int) $project['latest_asset_bytes'])) ?></strong></div>
                        <div><span>同步时间</span><strong><?= e($latest !== null ? time_ago($latest['synced_at']) : '—') ?></strong></div>
                    </div>
                    <div class="project-card-actions">
                        <a class="btn btn-primary btn-sm" href="<?= e(route_url('/p/' . rawurlencode((string) $project['slug']))) ?>"><?= icon('arrow-right') ?>查看版本</a>
                        <a class="btn btn-ghost btn-sm" href="<?= e(api_url('/api/v1/projects/' . rawurlencode((string) $project['slug']) . '/latest')) ?>" target="_blank" rel="noopener"><?= icon('terminal') ?>latest API</a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
        <div class="search-empty" data-project-empty hidden>没有匹配的项目，试试其他关键词。</div>
    <?php endif; ?>
</section>

<section class="section relay-flow-section" aria-label="工作流程">
    <div class="section-head">
        <div>
            <span class="eyebrow">HOW IT WORKS</span>
            <h2>更新检测的国内第二源</h2>
            <p>客户端同时检测 GitHub Releases 与本站：GitHub 不可达时由本站提供版本与文件，同步后的 SHA-256 让两端校验结果一致。</p>
        </div>
    </div>
    <ol class="relay-steps">
        <li>
            <span class="step-no">01</span>
            <strong>同步 GitHub</strong>
            <p>后台或定时任务拉取仓库的 Releases、标签、更新说明与附件。</p>
        </li>
        <li>
            <span class="step-no">02</span>
            <strong>本地校验</strong>
            <p>下载后比对附件大小与 GitHub digest，并记录 SHA-256，不通过不发布。</p>
        </li>
        <li>
            <span class="step-no">03</span>
            <strong>国内检测</strong>
            <p>通过 <code>/api/v1/…/latest</code> 返回版本、下载地址与校验值，兼容 GitHub Releases 格式。</p>
        </li>
        <li>
            <span class="step-no">04</span>
            <strong>双端回退</strong>
            <p>站点以 GitHub 为主源、本站为国内镜像源，任一端可用即可完成检测与下载。</p>
        </li>
    </ol>
</section>

<section class="section api-preview" id="api">
    <div class="api-preview-copy">
        <span class="eyebrow">FOR DEVELOPERS</span>
        <h2>一个稳定、可校验的更新接口</h2>
        <p>统一 JSON 结构返回项目、版本与资产信息，并为已有 GitHub 更新检测逻辑提供兼容端点：把 API Base 指向本站即可在国内网络下工作。</p>
        <ul class="check-list">
            <li><?= icon('check') ?>统一规范化 API：项目列表、最新版本、全部版本、指定 Tag</li>
            <li><?= icon('check') ?>兼容 GitHub：<code>/repos/{owner}/{repo}/releases/latest</code></li>
            <li><?= icon('check') ?>每个资产附带 <code>sha256</code>、<code>size</code> 与 <code>.sha256</code> 校验文件</li>
            <li><?= icon('check') ?>下载支持断点续传（Range）、ETag 与长期缓存</li>
        </ul>
        <div class="hero-actions">
            <a class="btn btn-primary" href="<?= e(route_url('/docs')) ?>"><?= icon('terminal') ?>阅读 API 文档</a>
            <a class="btn btn-ghost" href="<?= e(route_url('/api/v1/health')) ?>" target="_blank" rel="noopener"><?= icon('activity') ?>健康检查 JSON</a>
        </div>
    </div>
    <div class="terminal-card">
        <div class="terminal-bar">
            <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            <span>GET /api/v1/projects/<?= e($sampleSlug) ?>/latest</span>
            <button type="button" class="copy-mini" data-copy-text="<?= e(api_url('/api/v1/projects/' . rawurlencode($sampleSlug) . '/latest')) ?>"><?= icon('copy') ?>复制</button>
        </div>
        <pre class="code-block"><code>{
  <span class="c-key">"ok"</span>: <span class="c-bool">true</span>,
  <span class="c-key">"data"</span>: {
    <span class="c-key">"project"</span>: { <span class="c-key">"slug"</span>: <span class="c-str">"<?= e($sampleSlug) ?>"</span>, <span class="c-key">"repo"</span>: <span class="c-str">"<?= e($lastProject['repo_full'] ?? 'owner/repo') ?>"</span> },
    <span class="c-key">"release"</span>: {
      <span class="c-key">"tag"</span>: <span class="c-str">"<?= e($sampleTag) ?>"</span>,
      <span class="c-key">"version"</span>: <span class="c-str">"<?= e($sampleTag !== '' ? preg_replace('/^v/i', '', $sampleTag) : '1.0.0') ?>"</span>,
      <span class="c-key">"assets"</span>: [{
        <span class="c-key">"name"</span>: <span class="c-str">"release.zip"</span>,
        <span class="c-key">"sha256"</span>: <span class="c-str">"…"</span>,
        <span class="c-key">"url"</span>: <span class="c-str">"<?= e($siteUrl) ?>/download/…"</span>,
        <span class="c-key">"checksum_url"</span>: <span class="c-str">"<?= e($siteUrl) ?>/download/…sha256"</span>
      }]
    }
  }
}</code></pre>
        <div class="terminal-foot">
            <span><i class="live-dot"></i> CORS 已开放 · 缓存 60s</span>
            <span class="mono">curl <?= e($siteUrl) ?>/api/v1/projects/<?= e($sampleSlug) ?>/latest</span>
        </div>
    </div>
</section>
