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
        <p>本站提供 GitHub Releases 更新中继：从 GitHub 同步版本与附件，记录文件大小与 SHA-256，并通过 JSON 接口与下载镜像对外提供服务。</p>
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
                    <div>可将本站配置为备用检测源：先请求 GitHub Releases，失败或超时后请求本站；建议核对两边的版本号与资产 SHA-256 是否一致。</div>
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
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/station</code></td><td>更新站清单：站点信息、公开项目与分类，供其他 ORIGIR · CC 站点作为更新源接入</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/station/projects/{slug}</code></td><td>更新站项目详情：分类、版本与安装包下载地址</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}</code></td><td>单个项目详情（含最近 20 个版本）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/latest</code></td><td>最新正式版或最新版本（项目可开启预发布）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/releases</code></td><td>版本列表，支持 <code>?limit=1..50</code>（默认 20）</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/projects/{slug}/releases/{tag}</code></td><td>指定 Tag 的版本详情</td></tr>
                            <tr><td><span class="method">GET</span></td><td><code>/api/v1/…</code> 以外的 GitHub 兼容路径见下文</td><td><code>/repos/{owner}/{repo}/releases…</code></td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="form-note">更新站接口可在后台“本站更新源”中开启或关闭；关闭后返回 404。启用访问令牌后，请求需携带 <code>Authorization: Bearer &lt;令牌&gt;</code>，缺失或错误返回 401。令牌只保护上述两个更新站 JSON 接口，不保护安装包下载链接与更新站页面。外部项目（手动上传或 JSON 在线检测清单）与其他项目使用相同的检测与下载接口。</p>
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
                <p><code>GET /api/v1/projects/{slug}/latest</code> 是更新检测常用的接口。返回项目信息、最新版本的 <code>tag</code> / <code>version</code>、更新说明以及可下载的资产列表。每个资产包含可从本站下载的地址 <code>url</code>、校验文件地址 <code>checksum_url</code> 与 <code>sha256</code>。</p>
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
                    <div><code>category</code><span>安装包所属分类（<code>name</code> / <code>slug</code>），未分类时为 <code>null</code></span></div>
                </div>
            </section>

            <section class="docs-section" id="download">
                <h2>下载与校验</h2>
                <p>下载地址格式：<code>/download/{slug}/{tag}/{filename}</code>。仅当项目启用、版本非草稿且资产在同步时核对通过（<code>verified</code> 为 <code>true</code>）时提供文件，其余情况返回 <code>404</code>。</p>
                <ul class="doc-list">
                    <li><strong>校验文件：</strong>在原地址后追加 <code>.sha256</code>，返回 <code>&lt;sha256&gt;  &lt;filename&gt;\n</code> 文本，可直接交给 <code>sha256sum -c</code>。</li>
                    <li><strong>响应头：</strong>所有文件响应携带 <code>X-Checksum-Sha256</code> 与强 <code>ETag</code>（值为文件 SHA-256），并已通过 CORS 暴露。</li>
                    <li><strong>断点续传：</strong>支持单段 <code>Range: bytes=start-end</code>；越界返回 <code>416</code>。支持 <code>HEAD</code> 预检。</li>
                    <li><strong>缓存：</strong>同一 Tag 下的文件名视为不可变内容，返回 <code>Cache-Control: public, max-age=31536000, immutable</code>；带匹配的 <code>If-None-Match</code> 返回 <code>304</code>。</li>
                    <li><strong>校验流程：</strong>建议下载器在解压或安装前计算 SHA-256，并与 <code>sha256</code> / <code>.sha256</code> / 响应头比对，不一致时丢弃文件。</li>
                </ul>
                <div class="callout callout-info">
                    <?= icon('info') ?>
                    <div>SHA-256 只能说明文件与同步时记录的内容一致，不检查文件内容是否安全。如果本站记录本身被篡改，或上游发布的文件有问题，哈希比对无法发现。安全要求较高的场景，请同时参考 GitHub 原始发布页或维护者提供的签名。</div>
                </div>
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
                <p>已按 GitHub Releases 字段解析的检测逻辑，可将请求基址改为本站。返回结构与 GitHub Releases API 对齐，但资产里的 <code>browser_download_url</code> 指向本站镜像，并额外提供 <code>digest</code>（<code>sha256:…</code>）与 <code>mirror</code> 字段。</p>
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
                <p>建议更新检测采用「GitHub 主源 + 本站镜像源」：两端并行或按顺序检测，选择版本号更高的一方；版本相同时可从本站镜像下载，下载后核对 SHA-256。哈希一致只说明文件与记录相符，不构成对文件安全性的判断。</p>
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

<span class="c-comment">// 下载后核对哈希（GitHub digest 或镜像 sha256）</span>
<span class="c-key">const</span> expected = asset.sha256 ?? asset.digest?.replace(<span class="c-str">'sha256:'</span>, <span class="c-str">''</span>);
<span class="c-key">if</span> (expected &amp;&amp; sha256(file) !== expected) <span class="c-key">throw</span> <span class="c-key">new</span> Error(<span class="c-str">'校验失败'</span>);</code></pre>
                </div>
                <h3>源码安装 / 站点更新器接入</h3>
                <p>PHP 站点更新器可以复用本站 GitHub 兼容端点：把 GitHub API 基址替换为 <code><?= e($baseUrl) ?></code>，保持 <code>/repos/{owner}/{repo}/releases/latest</code> 路径不变，即可通过本站路径完成版本检测；原有的备份、覆盖更新与回滚逻辑可保持不变。下载时优先使用 <code>browser_download_url</code>，并用 <code>digest</code> 或响应头 <code>X-Checksum-Sha256</code> 比对文件哈希。</p>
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
