<?php
/** @var string $baseUrl */
/** @var string $exampleSlug */
$slug = $exampleSlug !== '' ? $exampleSlug : 'pixora';
$latestUrl = $baseUrl . '/api/v1/projects/' . rawurlencode($slug) . '/latest';
?>
<div class="page-shell docs-shell">
    <header class="docs-hero">
        <span class="eyebrow">DOCUMENTATION // API v1</span>
        <h1>更新检测与校验 API</h1>
        <p>本站为所有 ORIGIR 站点提供统一更新中继：从 GitHub Releases 同步版本与附件、在服务端完成 SHA-256 校验，再以国内可访问的 JSON 接口与下载镜像对外提供服务。</p>
        <div class="docs-hero-meta">
            <span><i class="live-dot"></i>API Base</span>
            <code data-copy-text="<?= e($baseUrl) ?>" data-toast="已复制 API Base"><?= e($baseUrl) ?></code>
            <button type="button" class="copy-mini" data-copy-text="<?= e($baseUrl) ?>" data-toast="已复制 API Base"><?= icon('copy') ?>复制</button>
        </div>
    </header>

    <div class="docs-layout">
        <nav class="docs-toc" aria-label="文档目录">
            <span class="block-label">目录</span>
            <a href="#start">快速开始</a>
            <a href="#endpoints">规范化 API</a>
            <a href="#latest">最新版本响应</a>
            <a href="#download">下载与校验</a>
            <a href="#github">GitHub 兼容端点</a>
            <a href="#client">双源检测建议</a>
            <a href="#errors">错误约定</a>
        </nav>

        <div class="docs-body">
            <section class="docs-section" id="start">
                <h2>快速开始</h2>
                <p>所有接口均为只读 <code>GET</code>，无需鉴权；响应带 <code>Access-Control-Allow-Origin: *</code>，可从任意站点或客户端直接调用。API 响应默认缓存 60 秒，健康检查不缓存。</p>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>Shell</span>
                        <button type="button" class="copy-mini" data-copy-text="curl -s <?= e($latestUrl) ?>" data-toast="已复制命令"><?= icon('copy') ?>复制</button>
                    </div>
                    <pre class="code-block"><code>curl -s <?= e($latestUrl) ?></code></pre>
                </div>
                <div class="callout callout-info">
                    <?= icon('info') ?>
                    <div>国内站点建议把本站配置为「镜像检测源」：先请求 GitHub Releases，失败或超时后请求本站；两边的版本号与资产 SHA-256 应当一致。</div>
                </div>
            </section>

            <section class="docs-section" id="endpoints">
                <h2>规范化 API</h2>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr><th>方法</th><th>路径</th><th>说明</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/health</code></td><td>节点健康状态、项目与同步统计</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects</code></td><td>全部启用项目及其最新版本摘要</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}</code></td><td>单个项目详情（含最近 20 个版本）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/latest</code></td><td>最新正式版或最新版本（项目可开启预发布）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/releases</code></td><td>版本列表，支持 <code>?limit=1..50</code>（默认 20）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/releases/{tag}</code></td><td>指定 Tag 的版本详情</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/…</code> 以外的 GitHub 兼容路径见下文</td><td><code>/repos/{owner}/{repo}/releases…</code></td></tr>
                        </tbody>
                    </table>
                </div>
                <h3>响应包裹格式</h3>
                <p>除 GitHub 兼容端点外，所有接口返回统一结构：成功为 <code>{"ok": true, "data": …}</code>，失败为 <code>{"ok": false, "error": "说明"}</code> 并带对应 HTTP 状态码。</p>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>GET /api/v1/health</span>
                    </div>
                    <pre class="code-block"><code>{
  <span class="c-key">"ok"</span>: <span class="c-bool">true</span>,
  <span class="c-key">"service"</span>: <span class="c-str">"origir-cc"</span>,
  <span class="c-key">"version"</span>: <span class="c-str">"<?= e(CC_VERSION) ?>"</span>,
  <span class="c-key">"time"</span>: <span class="c-str">"2026-01-01T12:00:00+08:00"</span>,
  <span class="c-key">"data"</span>: {
    <span class="c-key">"status"</span>: <span class="c-str">"ok"</span>,
    <span class="c-key">"projects"</span>: <span class="c-num">3</span>,
    <span class="c-key">"releases"</span>: <span class="c-num">18</span>,
    <span class="c-key">"assets"</span>: <span class="c-num">26</span>,
    <span class="c-key">"bytes"</span>: <span class="c-num">104857600</span>,
    <span class="c-key">"last_sync_at"</span>: <span class="c-str">"2026-01-01 12:00:00"</span>,
    <span class="c-key">"error_projects"</span>: <span class="c-num">0</span>
  }
}</code></pre>
                </div>
            </section>

            <section class="docs-section" id="latest">
                <h2>最新版本响应</h2>
                <p><code>GET /api/v1/projects/{slug}/latest</code> 是更新检测最常用的接口。返回项目信息、最新版本的 <code>tag</code> / <code>version</code>、更新说明以及已校验的资产列表。每个资产包含可直接下载的国内镜像地址 <code>url</code>、校验文件地址 <code>checksum_url</code> 与 <code>sha256</code>。</p>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>GET /api/v1/projects/<?= e($slug) ?>/latest</span>
                        <button type="button" class="copy-mini" data-copy-text="<?= e($latestUrl) ?>" data-toast="已复制接口地址"><?= icon('copy') ?>复制</button>
                    </div>
                    <pre class="code-block"><code>{
  <span class="c-key">"ok"</span>: <span class="c-bool">true</span>,
  <span class="c-key">"data"</span>: {
    <span class="c-key">"project"</span>: {
      <span class="c-key">"slug"</span>: <span class="c-str">"<?= e($slug) ?>"</span>,
      <span class="c-key">"name"</span>: <span class="c-str">"Pixora"</span>,
      <span class="c-key">"repo"</span>: <span class="c-str">"owner/repo"</span>,
      <span class="c-key">"url"</span>: <span class="c-str">"<?= e($baseUrl) ?>/p/<?= e($slug) ?>"</span>
    },
    <span class="c-key">"release"</span>: {
      <span class="c-key">"tag"</span>: <span class="c-str">"v1.2.0"</span>,
      <span class="c-key">"version"</span>: <span class="c-str">"1.2.0"</span>,
      <span class="c-key">"name"</span>: <span class="c-str">"Pixora 1.2.0"</span>,
      <span class="c-key">"prerelease"</span>: <span class="c-bool">false</span>,
      <span class="c-key">"published_at"</span>: <span class="c-str">"2026-01-01T04:00:00Z"</span>,
      <span class="c-key">"synced_at"</span>: <span class="c-str">"2026-01-01 12:00:00"</span>,
      <span class="c-key">"assets"</span>: [
        {
          <span class="c-key">"name"</span>: <span class="c-str">"pixora-1.2.0.zip"</span>,
          <span class="c-key">"size"</span>: <span class="c-num">1394301</span>,
          <span class="c-key">"sha256"</span>: <span class="c-str">"e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"</span>,
          <span class="c-key">"url"</span>: <span class="c-str">"<?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip"</span>,
          <span class="c-key">"checksum_url"</span>: <span class="c-str">"<?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip.sha256"</span>,
          <span class="c-key">"verified"</span>: <span class="c-bool">true</span>
        }
      ]
    },
    <span class="c-key">"meta"</span>: { <span class="c-key">"mirror"</span>: <span class="c-str">"origir-cc"</span>, <span class="c-key">"server"</span>: <span class="c-str">"<?= e($baseUrl) ?>"</span> }
  }
}</code></pre>
                </div>
                <div class="field-notes">
                    <div><code>tag</code><span>原始 Git 标签，如 <code>v1.2.0</code></span></div>
                    <div><code>version</code><span>去掉前缀 v 后的语义化版本号，便于版本比较</span></div>
                    <div><code>prerelease</code><span>是否预发布；项目未开启预发布时，latest 只返回正式版</span></div>
                    <div><code>source: true</code><span>该资产是同步时回退镜像的 GitHub 源码 zipball（release 无附件时）</span></div>
                </div>
            </section>

            <section class="docs-section" id="download">
                <h2>下载与校验</h2>
                <p>下载地址格式：<code>/download/{slug}/{tag}/{filename}</code>。仅当项目启用、版本非草稿、资产校验通过时提供文件，其余情况返回 <code>404</code>。</p>
                <ul class="doc-list">
                    <li><strong>校验文件：</strong>在原地址后追加 <code>.sha256</code>，返回 <code>&lt;sha256&gt;  &lt;filename&gt;\n</code> 文本，可直接交给 <code>sha256sum -c</code>。</li>
                    <li><strong>响应头：</strong>所有文件响应携带 <code>X-Checksum-Sha256</code> 与强 <code>ETag</code>（值为文件 SHA-256），并已通过 CORS 暴露。</li>
                    <li><strong>断点续传：</strong>支持单段 <code>Range: bytes=start-end</code>；越界返回 <code>416</code>。支持 <code>HEAD</code> 预检。</li>
                    <li><strong>缓存：</strong>同一 Tag 下的文件名视为不可变内容，返回 <code>Cache-Control: public, max-age=31536000, immutable</code>；带匹配的 <code>If-None-Match</code> 返回 <code>304</code>。</li>
                    <li><strong>校验流程：</strong>下载器必须在解压或安装前计算 SHA-256 并与 <code>sha256</code> / <code>.sha256</code> / 响应头比对，不一致时丢弃文件。</li>
                </ul>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>校验示例</span>
                        <button type="button" class="copy-mini" data-copy-text="curl -fSLO <?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip&#10;curl -fSLO <?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip.sha256&#10;sha256sum -c pixora-1.2.0.zip.sha256" data-toast="已复制命令"><?= icon('copy') ?>复制</button>
                    </div>
                    <pre class="code-block"><code>curl -fSLO <?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip
curl -fSLO <?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip.sha256
sha256sum -c pixora-1.2.0.zip.sha256</code></pre>
                </div>
            </section>

            <section class="docs-section" id="github">
                <h2>GitHub 兼容端点</h2>
                <p>为了让已有的 GitHub Releases 检测逻辑无需改写解析代码即可切换国内源，本站提供以下兼容接口。返回结构与 GitHub Releases API 对齐，但资产里的 <code>browser_download_url</code> 指向本站镜像，并额外提供 <code>digest</code>（<code>sha256:…</code>）与 <code>mirror</code> 字段。</p>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr><th>方法</th><th>路径</th><th>说明</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><span class="method">GET</span></td><td><code>/repos/{owner}/{repo}/releases/latest</code></td><td>最新版本，返回单个 release 对象</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/repos/{owner}/{repo}/releases</code></td><td>最多 30 个已同步版本，返回数组</td></tr>
                        </tbody>
                    </table>
                </div>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>GET /repos/{owner}/{repo}/releases/latest</span>
                    </div>
                    <pre class="code-block"><code>{
  <span class="c-key">"tag_name"</span>: <span class="c-str">"v1.2.0"</span>,
  <span class="c-key">"name"</span>: <span class="c-str">"Pixora 1.2.0"</span>,
  <span class="c-key">"draft"</span>: <span class="c-bool">false</span>,
  <span class="c-key">"prerelease"</span>: <span class="c-bool">false</span>,
  <span class="c-key">"published_at"</span>: <span class="c-str">"2026-01-01T04:00:00Z"</span>,
  <span class="c-key">"assets"</span>: [
    {
      <span class="c-key">"name"</span>: <span class="c-str">"pixora-1.2.0.zip"</span>,
      <span class="c-key">"size"</span>: <span class="c-num">1394301</span>,
      <span class="c-key">"digest"</span>: <span class="c-str">"sha256:e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855"</span>,
      <span class="c-key">"browser_download_url"</span>: <span class="c-str">"<?= e($baseUrl) ?>/download/<?= e($slug) ?>/v1.2.0/pixora-1.2.0.zip"</span>,
      <span class="c-key">"mirror_verified"</span>: <span class="c-bool">true</span>
    }
  ],
  <span class="c-key">"mirror"</span>: { <span class="c-key">"provider"</span>: <span class="c-str">"origir-cc"</span>, <span class="c-key">"project"</span>: <span class="c-str">"<?= e($slug) ?>"</span>, <span class="c-key">"verified"</span>: <span class="c-bool">true</span> }
}</code></pre>
                </div>
                <div class="callout callout-info">
                    <?= icon('info') ?>
                    <div>兼容端点只返回本站已镜像的版本（最多 30 个），不支持分页参数；未收录的仓库或尚未同步时返回 GitHub 风格的 <code>{"message":"Not Found"}</code> 与 404。</div>
                </div>
            </section>

            <section class="docs-section" id="client">
                <h2>双源检测建议</h2>
                <p>后续所有站点的更新检测统一采用「GitHub 主源 + 自建国内镜像源」：两端并行或按顺序检测，选择版本号更高的一方；版本相同时优先使用国内镜像下载，并在下载完成后强制校验 SHA-256。</p>
                <div class="code-card">
                    <div class="terminal-bar">
                        <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span>伪代码 // 双源更新检测</span>
                    </div>
                    <pre class="code-block"><code><span class="c-key">const</span> sources = [
  <span class="c-str">'https://api.github.com/repos/OWNER/REPO/releases/latest'</span>,
  <span class="c-str">'<?= e($baseUrl) ?>/repos/OWNER/REPO/releases/latest'</span>,
];

<span class="c-key">const</span> results = await Promise.allSettled(sources.map(fetchJson));
<span class="c-key">const</span> releases = results.filter(ok).map(readRelease);
<span class="c-key">if</span> (releases.length === 0) <span class="c-key">throw</span> <span class="c-key">new</span> Error(<span class="c-str">'所有更新源均不可用'</span>);

<span class="c-comment">// 取版本号最高的检测结果</span>
<span class="c-key">const</span> target = releases.sort(bySemverDesc)[0];
<span class="c-key">const</span> asset = pickAsset(target, <span class="c-str">'pixora.zip'</span>);

<span class="c-comment">// 下载后强制校验（GitHub digest 或镜像 sha256）</span>
<span class="c-key">const</span> expected = asset.sha256 ?? asset.digest?.replace(<span class="c-str">'sha256:'</span>, <span class="c-str">''</span>);
<span class="c-key">if</span> (expected &amp;&amp; sha256(file) !== expected) <span class="c-key">throw</span> <span class="c-key">new</span> Error(<span class="c-str">'校验失败'</span>);</code></pre>
                </div>
                <h3>源码安装 / 站点更新器接入</h3>
                <p>PHP 站点更新器可以复用本站 GitHub 兼容端点：把 GitHub API 基址替换为 <code><?= e($baseUrl) ?></code>，保持 <code>/repos/{owner}/{repo}/releases/latest</code> 路径不变，即可在国内网络下完成版本检测；备份、覆盖更新与回滚逻辑无需改动。下载时优先使用 <code>browser_download_url</code>，并以 <code>digest</code> 或响应头 <code>X-Checksum-Sha256</code> 校验完整性。</p>
            </section>

            <section class="docs-section" id="errors">
                <h2>错误约定</h2>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr><th>状态码</th><th>场景</th><th>响应</th></tr>
                        </thead>
                        <tbody>
                            <tr><td><code>200</code></td><td>请求成功</td><td><code>{"ok":true,"data":…}</code></td></tr>
                            <tr><td><code>404</code></td><td>项目未启用、版本/资产不存在或尚未同步</td><td><code>{"ok":false,"error":"…"}</code></td></tr>
                            <tr><td><code>405</code></td><td>使用了除 GET / HEAD / OPTIONS 以外的方法</td><td><code>{"ok":false,"error":"…"}</code></td></tr>
                            <tr><td><code>500</code></td><td>服务器内部错误</td><td><code>{"ok":false,"error":"…"}</code></td></tr>
                            <tr><td><code>503</code></td><td>站点尚未完成安装</td><td><code>{"ok":false,"error":"…"}</code></td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="docs-foot">需要新的端点或字段？在控制台完成项目同步后，可先通过 <code>/api/v1/projects/{slug}</code> 查看完整结构；本站与 GitHub 同步字段保持一一对应。</p>
            </section>
        </div>
    </div>
</div>
