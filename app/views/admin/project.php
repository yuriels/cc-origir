<?php
/** @var array<string, mixed> $project */
/** @var array<int, array<string, mixed>> $releases */
/** @var array<int, array<string, mixed>> $logs */
/** @var string $publicUrl */
/** @var string $apiLatest */
/** @var int $uploadLimit */
/** @var string $uploadTag */
/** @var array<int, array<string, mixed>> $categories */
$id = (int) $project['id'];
$uploadTag = $uploadTag ?? '';
$categories = $categories ?? [];
$isStation = ($project['source_type'] ?? 'github') === 'station';
$isExternal = ($project['source_type'] ?? 'github') === 'external';
$manifestUrlValue = trim((string) ($project['manifest_url'] ?? ''));
$slug = (string) $project['slug'];
$apiReleases = api_url('/api/v1/projects/' . rawurlencode($slug) . '/releases');
$githubLatest = api_url('/repos/' . $project['repo_owner'] . '/' . $project['repo_name'] . '/releases/latest');
$status = (string) $project['last_sync_status'];
$statusMap = [
    'ok' => ['已同步', 'status-verified', 'check'],
    'partial' => ['部分异常', 'status-warn', 'alert'],
    'error' => ['同步失败', 'status-error', 'alert'],
    'pending' => ['待同步', 'status-pending', 'clock'],
];
[$statusText, $statusClass, $statusIcon] = $statusMap[$status] ?? [$status, 'status-pending', 'clock'];
?>
<nav class="breadcrumb" aria-label="面包屑">
    <a href="<?= e(route_url('/admin')) ?>"><?= icon('arrow-left') ?>发布控制台</a>
    <span aria-hidden="true">/</span>
    <span><?= e($project['name']) ?></span>
</nav>

<header class="admin-project-head">
    <div class="admin-project-head-main">
        <div class="admin-project-title">
            <h2><?= e($project['name']) ?></h2>
            <span class="status-badge <?= e($statusClass) ?>"><?= icon($statusIcon) ?><?= e($statusText) ?></span>
            <?php if (empty($project['enabled'])): ?><span class="tag tag-muted">公开页已停用</span><?php endif; ?>
        </div>
        <div class="admin-project-repo">
            <?php if ($isStation): ?>
                <?= icon('link') ?>更新源 #<?= e((string) $project['source_id']) ?> · <?= e((string) ($project['upstream_slug'] ?? '')) ?>
            <?php elseif ($isExternal): ?>
                <?= icon('server') ?>外部项目 · <?= $manifestUrlValue !== '' ? '在线检测 + 手动上传' : '手动上传' ?>
            <?php else: ?>
                <?= icon('github') ?><?= e($project['repo_full']) ?>
            <?php endif; ?>
            <span class="dot-sep">·</span>
            <code>/p/<?= e($slug) ?></code>
        </div>
        <?php if (!empty($project['last_sync_error'])): ?>
            <p class="admin-project-error"><?= icon('alert') ?>最近一次同步：<?= e($project['last_sync_error']) ?></p>
        <?php endif; ?>
    </div>
    <div class="admin-project-head-actions">
        <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/sync')) ?>" data-loading-form>
            <?= \Origir\CC\Csrf::field() ?>
            <button type="submit" class="btn btn-primary btn-sm"><?= icon('refresh') ?><span data-loading-label="<?= $isExternal ? '检测中…' : '同步中…' ?>"><?= $isExternal ? '检测更新' : '立即同步' ?></span></button>
        </form>
        <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/verify')) ?>" data-loading-form>
            <?= \Origir\CC\Csrf::field() ?>
            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('shield') ?><span data-loading-label="校验中…">校验文件</span></button>
        </form>
        <a class="btn btn-ghost btn-sm" href="<?= e($publicUrl) ?>" target="_blank" rel="noopener"><?= icon('external') ?>公开页</a>
    </div>
</header>

<div class="admin-two-col admin-two-col-wide">
    <section class="panel">
        <div class="panel-head">
            <div>
                <span class="eyebrow">SETTINGS</span>
                <h2>项目设置</h2>
                <p><?= $isExternal ? '外部项目不绑定 GitHub：可手动上传安装包，或填写在线检测清单地址自动发现新版本。项目标识创建后不可修改。' : '仓库与 Slug 创建后不可修改；如需更换仓库，请删除后重新添加。' ?></p>
            </div>
        </div>
        <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/update')) ?>" class="form-stack">
            <?= \Origir\CC\Csrf::field() ?>
            <div class="field-row">
                <label class="field">
                    <span class="field-label"><?= $isExternal ? '项目类型' : '仓库' ?> <em>只读</em></span>
                    <span class="input-wrap"><input type="text" value="<?= e($isExternal ? '外部项目（手动上传 / 在线检测）' : $project['repo_full']) ?>" disabled></span>
                </label>
                <label class="field">
                    <span class="field-label">URL Slug <em>只读</em></span>
                    <span class="input-wrap"><input type="text" value="<?= e($slug) ?>" disabled></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">显示名称</span>
                <span class="input-wrap"><input type="text" name="name" value="<?= e($project['name']) ?>" maxlength="60" required></span>
            </label>
            <label class="field">
                <span class="field-label">项目描述</span>
                <span class="input-wrap"><textarea name="description" rows="3" maxlength="300"><?= e($project['description']) ?></textarea></span>
            </label>
            <label class="field">
                <span class="field-label">项目主页 <em>选填</em></span>
                <span class="input-wrap"><input type="url" name="homepage" value="<?= e($project['homepage']) ?>" placeholder="https://example.com" spellcheck="false"></span>
            </label>
            <?php if ($isExternal): ?>
                <label class="field">
                    <span class="field-label">在线检测清单地址 <em>选填；填写公开 JSON 清单地址后，“检测更新”会读取清单并下载新版本安装包</em></span>
                    <span class="input-wrap"><?= icon('link') ?><input type="url" name="manifest_url" value="<?= e($manifestUrlValue) ?>" maxlength="500" placeholder="https://example.com/demo-manifest.json" spellcheck="false"></span>
                </label>
                <details class="form-note-box">
                    <summary><strong>在线检测清单格式（JSON）</strong></summary>
                    <p>清单可返回单个版本对象，或用 <code>releases</code> 数组返回多个版本。每个安装包必须提供 <code>sha256</code>；<code>category</code> 会按名称自动归类到项目分类。示例：</p>
                    <pre class="code-block"><code>{
  "version": "1.2.0",
  "tag": "v1.2.0",
  "notes": "更新说明（选填）",
  "assets": [
    {
      "name": "DemoApp-1.2.0.zip",
      "url": "https://example.com/downloads/DemoApp-1.2.0.zip",
      "sha256": "64 位十六进制 SHA-256",
      "size": 123456,
      "category": "Windows"
    }
  ]
}</code></pre>
                </details>
            <?php endif; ?>
            <div class="check-group">
                <label class="check-row">
                    <input type="checkbox" name="enabled" value="1"<?= !empty($project['enabled']) ? ' checked' : '' ?>>
                    <span><strong>启用项目</strong><em>启用后公开页、API 与下载链接可用；停用后对外一律 404，但镜像文件保留</em></span>
                </label>
                <label class="check-row">
                    <input type="checkbox" name="include_prerelease" value="1"<?= !empty($project['include_prerelease']) ? ' checked' : '' ?>>
                    <span><strong>包含预发布版本</strong><em>同步 prerelease 版本，并允许 latest 返回预发布版本</em></span>
                </label>
                <?php if (!$isExternal && !$isStation): ?>
                    <label class="check-row">
                        <input type="checkbox" name="mirror_source" value="1"<?= !empty($project['mirror_source']) ? ' checked' : '' ?>>
                        <span><strong>镜像源码包</strong><em>Release 没有附件时，回退镜像 GitHub 自动生成的源码 zip</em></span>
                    </label>
                <?php endif; ?>
            </div>
            <div class="form-actions-between">
                <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存设置</button>
            </div>
        </form>
    </section>

    <div class="stack-col">
        <section class="panel" id="categories">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">CATEGORIES</span>
                    <h2>安装包分类</h2>
                </div>
            </div>
            <p class="side-note">为项目自定义安装包分类（如 Windows、macOS、Linux 或 客户端、插件、资源包），可在上传或版本列表中为安装包指定分类；公开页、更新站与 API 会按分类展示。</p>
            <?php if ($categories === []): ?>
                <p class="muted-note">还没有分类。添加后可在下方上传表单和版本列表中分配。</p>
            <?php else: ?>
                <ul class="category-list">
                    <?php foreach ($categories as $category): ?>
                        <li class="category-item">
                            <span class="category-name"><?= e($category['name']) ?> <code><?= e($category['slug']) ?></code></span>
                            <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/categories/' . (int) $category['id'] . '/delete')) ?>" data-confirm="确定删除分类「<?= e($category['name']) ?>」吗？相关安装包会变为未分类。">
                                <?= \Origir\CC\Csrf::field() ?>
                                <button type="submit" class="icon-btn" title="删除分类" aria-label="删除分类 <?= e($category['name']) ?>"><?= icon('trash') ?></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
            <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/categories/create')) ?>" class="form-stack">
                <?= \Origir\CC\Csrf::field() ?>
                <div class="field-row">
                    <label class="field">
                        <span class="field-label">分类名称 <em>1–40 个字符</em></span>
                        <span class="input-wrap"><input type="text" name="name" maxlength="40" placeholder="如 Windows" required></span>
                    </label>
                    <label class="field">
                        <span class="field-label">标识 Slug <em>选填，用于筛选与 API</em></span>
                        <span class="input-wrap"><input type="text" name="slug" maxlength="40" placeholder="如 windows" autocomplete="off" spellcheck="false"></span>
                    </label>
                </div>
                <button type="submit" class="btn btn-ghost btn-sm"><?= icon('plus') ?>添加分类</button>
            </form>
        </section>

        <section class="panel">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">ENDPOINTS</span>
                    <h2>对外地址</h2>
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
                <div class="endpoint-item">
                    <span class="method">GET</span>
                    <code><?= e($githubLatest) ?></code>
                    <button type="button" class="copy-mini" data-copy-text="<?= e($githubLatest) ?>" data-toast="已复制接口地址"><?= icon('copy') ?></button>
                </div>
                <div class="endpoint-item">
                    <span class="method">WEB</span>
                    <code><?= e($publicUrl) ?></code>
                    <button type="button" class="copy-mini" data-copy-text="<?= e($publicUrl) ?>" data-toast="已复制地址"><?= icon('copy') ?></button>
                </div>
            </div>
            <dl class="meta-list">
                <div><dt>最近同步</dt><dd><?= e(format_datetime($project['last_synced_at'])) ?></dd></div>
                <div><dt>最近状态</dt><dd><?= e($statusText) ?></dd></div>
                <div><dt>创建时间</dt><dd><?= e(format_datetime($project['created_at'])) ?></dd></div>
            </dl>
        </section>

        <section class="panel danger-zone">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">DANGER ZONE</span>
                    <h2>删除项目</h2>
                </div>
            </div>
            <p class="side-note">删除后，该项目的版本记录、校验信息以及 <code>storage/mirrors/<?= e($slug) ?>/</code> 下的全部镜像文件都会被永久移除，无法恢复。</p>
            <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/delete')) ?>" data-confirm="确定删除项目「<?= e($project['name']) ?>」及全部镜像文件吗？此操作不可恢复。">
                <?= \Origir\CC\Csrf::field() ?>
                <button type="submit" class="btn btn-danger btn-sm"><?= icon('trash') ?>删除项目与镜像</button>
            </form>
        </section>
    </div>
</div>

<section class="panel" id="upload">
    <div class="panel-head">
        <div>
            <span class="eyebrow">MANUAL UPLOAD</span>
            <h2>手动上传更新包</h2>
            <p>上传 ZIP 压缩包作为指定版本的镜像文件。保存前会自动检查 ZIP 结构、计算 SHA-256，并按大小上限校验；如填写了预期 SHA-256，只有一致时才会保存。</p>
        </div>
    </div>
    <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/upload')) ?>" enctype="multipart/form-data" class="form-stack" data-loading-form>
        <?= \Origir\CC\Csrf::field() ?>
        <div class="field-row">
            <label class="field">
                <span class="field-label">版本标签 <em>必填，如 v1.2.0；不存在时会新建版本记录</em></span>
                <span class="input-wrap"><input type="text" name="tag" value="<?= e($uploadTag) ?>" maxlength="80" placeholder="v1.0.0" required autocomplete="off" spellcheck="false" list="upload-tags"></span>
            </label>
            <label class="field">
                <span class="field-label">版本名称 <em>选填，仅新建版本时使用</em></span>
                <span class="input-wrap"><input type="text" name="name" maxlength="120" placeholder="默认使用版本标签"></span>
            </label>
        </div>
        <datalist id="upload-tags">
            <?php foreach ($releases as $release): ?>
                <option value="<?= e($release['tag']) ?>"></option>
            <?php endforeach; ?>
        </datalist>
        <div class="field-row">
            <label class="field">
                <span class="field-label">安装包分类 <em>选填，可在版本列表中随时调整</em></span>
                <span class="input-wrap">
                    <select name="category_id">
                        <option value="">未分类</option>
                        <?php foreach ($categories as $category): ?>
                            <option value="<?= (int) $category['id'] ?>"><?= e($category['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </span>
            </label>
            <label class="field">
                <span class="field-label">预期 SHA-256 <em>选填；填写后上传文件的 SHA-256 必须与此一致</em></span>
                <span class="input-wrap"><input type="text" name="sha256" maxlength="64" placeholder="64 位十六进制，可留空" autocomplete="off" spellcheck="false"></span>
            </label>
        </div>
        <div class="field">
            <span class="field-label">ZIP 更新包 <em>仅支持 .zip，最大 <?= e(format_bytes((int) $uploadLimit)) ?>，支持拖拽</em></span>
            <div class="upload-dropzone" data-dropzone>
                <input class="upload-dropzone-input" type="file" name="package" accept=".zip,application/zip" required data-dropzone-input>
                <span class="upload-dropzone-icon"><?= icon('upload') ?></span>
                <strong>拖拽 ZIP 压缩包到此处，或点击选择文件</strong>
                <span class="upload-dropzone-hint">松开鼠标即可选择；提交后自动检查 ZIP 结构并计算 SHA-256</span>
                <em class="upload-dropzone-name" data-dropzone-name>尚未选择文件</em>
            </div>
        </div>
        <label class="field">
            <span class="field-label">更新说明 <em>选填，仅新建版本时使用</em></span>
            <span class="input-wrap"><textarea name="notes" rows="2" maxlength="5000" placeholder="该版本的更新内容…"></textarea></span>
        </label>
        <div class="form-actions-between">
            <button type="submit" class="btn btn-primary"><?= icon('upload') ?><span data-loading-label="上传并校验中…">上传并校验</span></button>
            <span class="form-note">同名文件会替换旧文件；<?php if ($isExternal): ?>下次在线检测命中同名文件时，会以清单中的文件为准。<?php elseif ($isStation): ?>下次从更新源同步时，同名资产可能被上游文件覆盖。<?php else: ?>下次从 GitHub 同步时，同名资产可能被上游文件覆盖。<?php endif; ?>大小上限同时受 PHP upload_max_filesize / post_max_size 限制。</span>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">RELEASES</span>
            <h2><?= $isExternal ? '版本与安装包' : '已同步版本' ?></h2>
            <p>共 <?= count($releases) ?> 个版本。同步或上传核对未通过的文件不会对外提供下载。</p>
        </div>
        <a class="text-link" href="<?= e(route_url('/admin/logs')) ?>">查看同步日志<?= icon('arrow-right') ?></a>
    </div>
    <?php if ($releases === []): ?>
        <div class="empty-state empty-state-compact">
            <span class="empty-icon"><?= icon('clock') ?></span>
            <h3>还没有版本</h3>
            <p><?php if ($isExternal): ?>在上方手动上传安装包，或配置在线检测清单地址后点击“检测更新”。<?php elseif ($isStation): ?>点击上方“立即同步”从更新源拉取版本与安装包。<?php else: ?>点击上方“立即同步”从 GitHub 拉取 Releases 与附件。首次同步会下载全部文件，耗时取决于文件大小与网络。<?php endif; ?></p>
        </div>
    <?php else: ?>
        <div class="admin-release-list">
            <?php foreach ($releases as $release): ?>
                <article class="admin-release">
                    <header class="admin-release-head">
                        <div class="admin-release-title">
                            <strong><?= e($release['tag']) ?></strong>
                            <span><?= e($release['name'] !== '' ? $release['name'] : '未命名版本') ?></span>
                            <?php if ((int) $release['prerelease'] === 1): ?><span class="tag tag-warn">预发布</span><?php endif; ?>
                            <?php if ((int) $release['draft'] === 1): ?><span class="tag tag-muted">草稿</span><?php endif; ?>
                        </div>
                        <div class="admin-release-meta">
                            <span><?= e(format_date($release['published_at'] ?? $release['synced_at'])) ?></span>
                            <?php if (!empty($release['html_url'])): ?>
                                <a class="text-link" href="<?= e($release['html_url']) ?>" target="_blank" rel="noopener noreferrer">GitHub<?= icon('arrow-up-right') ?></a>
                            <?php endif; ?>
                        </div>
                    </header>
                    <?php if (trim((string) $release['body']) !== ''): ?>
                        <p class="admin-release-body"><?= e(mb_strimwidth(trim((string) $release['body']), 0, 240, '…', 'UTF-8')) ?></p>
                    <?php endif; ?>
                    <?php if ($release['assets'] === []): ?>
                        <p class="muted-note">该版本没有可用的镜像文件。</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="data-table asset-table">
                                <thead>
                                    <tr><th>文件</th><th>大小</th><th>分类</th><th>SHA-256</th><th>状态</th><th></th></tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($release['assets'] as $asset): ?>
                                        <?php
                                        $verified = (int) $asset['verified'] === 1;
                                        $dlUrl = api_url('/download/' . rawurlencode($slug) . '/' . rawurlencode((string) $release['tag']) . '/' . rawurlencode((string) $asset['filename']));
                                        $assetCategory = !empty($asset['category_id']) ? (int) $asset['category_id'] : 0;
                                        ?>
                                        <tr>
                                            <td>
                                                <span class="file-cell"><?= icon(!empty($asset['is_source']) ? 'file' : 'box') ?><span><?= e($asset['filename']) ?><?php if (!empty($asset['is_source'])): ?><span class="tag tag-muted">源码包</span><?php endif; ?></span></span>
                                            </td>
                                            <td class="mono-cell"><?= e(format_bytes((int) $asset['size'])) ?></td>
                                            <td>
                                                <form method="post" action="<?= e(route_url('/admin/projects/' . $id . '/assets/' . (int) $asset['id'] . '/category')) ?>" class="inline-category-form">
                                                    <?= \Origir\CC\Csrf::field() ?>
                                                    <select name="category_id" aria-label="安装包分类">
                                                        <option value="">未分类</option>
                                                        <?php foreach ($categories as $category): ?>
                                                            <option value="<?= (int) $category['id'] ?>"<?= $assetCategory === (int) $category['id'] ? ' selected' : '' ?>><?= e($category['name']) ?></option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                    <button type="submit" class="btn btn-ghost btn-sm">保存</button>
                                                </form>
                                            </td>
                                            <td>
                                                <span class="hash-cell">
                                                    <code title="<?= e($asset['sha256']) ?>"><?= e(substr((string) $asset['sha256'], 0, 12)) ?>…</code>
                                                    <button type="button" class="copy-mini" data-copy-text="<?= e($asset['sha256']) ?>" data-toast="已复制 SHA-256"><?= icon('copy') ?></button>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($verified): ?>
                                                    <span class="status-badge status-verified"><?= icon('check') ?>本地复算一致</span>
                                                <?php else: ?>
                                                    <span class="status-badge status-error"><?= icon('alert') ?>复算不一致</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="cell-actions">
                                                <?php if ($verified): ?>
                                                    <a class="icon-btn" href="<?= e($dlUrl) ?>" title="下载镜像" aria-label="下载 <?= e($asset['filename']) ?>"><?= icon('download') ?></a>
                                                    <a class="icon-btn" href="<?= e($dlUrl . '.sha256') ?>" target="_blank" rel="noopener" title="校验文件" aria-label="查看 <?= e($asset['filename']) ?> 校验文件"><?= icon('file') ?></a>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
