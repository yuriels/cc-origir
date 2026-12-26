<?php
/** @var bool $enabled */
/** @var string $stationName */
/** @var string $stationDescription */
/** @var bool $hasToken */
/** @var string $baseUrl */
/** @var string $manifestUrl */
/** @var string $projectUrlTemplate */
/** @var string $stationPageUrl */
/** @var array<string, mixed> $stats */
$displayName = $stationName !== '' ? $stationName : (string) setting('site_name', CC_NAME);
$publicProjects = (int) ($stats['projects'] ?? 0);
$publicReleases = (int) ($stats['releases'] ?? 0);
$publicAssets = (int) ($stats['assets'] ?? 0);
?>
<nav class="breadcrumb" aria-label="面包屑">
    <a href="<?= e(route_url('/admin')) ?>"><?= icon('arrow-left') ?>发布控制台</a>
    <span aria-hidden="true">/</span>
    <span>本站更新源</span>
</nav>

<header class="admin-project-head">
    <div class="admin-project-head-main">
        <div class="admin-project-title">
            <h2><?= e($displayName) ?></h2>
            <?php if ($enabled): ?>
                <span class="status-badge status-verified"><?= icon('check') ?>已开启</span>
            <?php else: ?>
                <span class="status-badge status-pending"><?= icon('clock') ?>已关闭</span>
            <?php endif; ?>
            <?php if ($hasToken): ?>
                <span class="status-badge status-warn"><?= icon('lock') ?>需要访问令牌</span>
            <?php else: ?>
                <span class="tag tag-muted">无需访问令牌</span>
            <?php endif; ?>
        </div>
        <div class="admin-project-repo">
            <?= icon('server') ?><span>本站作为更新源，供其他 ORIGIR · CC 站点添加后导入项目与安装包。</span>
        </div>
    </div>
    <div class="admin-project-head-actions">
        <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/station')) ?>" target="_blank" rel="noopener"><?= icon('external') ?>查看更新站页面</a>
    </div>
</header>

<div class="settings-layout">
    <form method="post" action="<?= e(route_url('/admin/station/update')) ?>" class="panel settings-panel">
        <?= \Origir\CC\Csrf::field() ?>
        <div class="panel-head">
            <div>
                <span class="eyebrow">STATION SERVICE</span>
                <h2>更新源服务设置</h2>
                <p>控制本站是否对外提供更新站接口（<code>/api/v1/station</code>）与公开更新站页面（<code>/station</code>），并可设置显示名称、描述与访问令牌。</p>
            </div>
        </div>
        <div class="form-stack">
            <label class="check-row">
                <input type="checkbox" name="station_enabled" value="1"<?= $enabled ? ' checked' : '' ?>>
                <span>
                    <strong>开启本站更新源服务</strong>
                    <em>关闭后，更新站接口返回 404，<code>/station</code> 页面不可访问，公开导航中的“更新站”入口也会隐藏；已同步到本站的安装包仍可通过下载链接访问。</em>
                </span>
            </label>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">更新源显示名称 <em>选填，最多 60 字；留空使用站点名称</em></span>
                    <span class="input-wrap"><input type="text" name="station_name" value="<?= e($stationName) ?>" maxlength="60" placeholder="<?= e((string) setting('site_name', CC_NAME)) ?>"></span>
                </label>
                <label class="field">
                    <span class="field-label">更新源描述 <em>选填，最多 200 字；留空使用站点描述</em></span>
                    <span class="input-wrap"><input type="text" name="station_description" value="<?= e($stationDescription) ?>" maxlength="200" placeholder="<?= e((string) setting('site_description', '')) ?>"></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">
                    访问令牌
                    <em><?= $hasToken ? '已配置 · 留空保持不变' : '未配置 · 任何人均可访问更新站接口' ?></em>
                </span>
                <span class="input-wrap"><?= icon('lock') ?><input type="password" name="station_token" placeholder="<?= $hasToken ? '••••••••••••••••（留空保持不变）' : '8–128 位字母、数字、下划线或连字符' ?>" autocomplete="off" spellcheck="false"></span>
            </label>
            <?php if ($hasToken): ?>
                <label class="check-row check-row-compact">
                    <input type="checkbox" name="clear_station_token" value="1">
                    <span><strong>清除已保存的访问令牌</strong><em>清除后其他站点无需令牌即可读取本站更新站接口</em></span>
                </label>
            <?php endif; ?>
            <div class="form-note-box">
                <strong>访问令牌的作用范围</strong>
                <p>配置令牌后，其他站点需要在本站后台“更新源”的上游访问令牌中填写相同值（请求头 <code>Authorization: Bearer &lt;令牌&gt;</code>），才能访问 <code>/api/v1/station</code> 与 <code>/api/v1/station/projects/{slug}</code>。令牌不会保护安装包下载链接、<code>/download/…</code> 路径与公开更新站页面；如果安装包本身不应被未授权访问，请不要开启更新站页面或使用其他访问控制。令牌保存在本站 SQLite 数据库的 <code>settings</code> 表中，表单不会回显。</p>
            </div>
            <div class="form-actions-between">
                <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存更新源设置</button>
                <span class="form-note">设置保存后立即生效，无需重启服务。</span>
            </div>
        </div>
    </form>

    <section class="panel">
        <div class="panel-head panel-head-compact">
            <div>
                <span class="eyebrow">CONNECTION INFO</span>
                <h2>接入信息</h2>
                <p>其他 ORIGIR · CC 站点在“更新源 → 添加更新源”中填写本站地址即可接入，系统会读取更新站清单并列出可导入项目。</p>
            </div>
        </div>
        <div class="endpoint-list">
            <div class="endpoint-item">
                <span class="method">BASE</span>
                <code><?= e($baseUrl) ?></code>
                <button type="button" class="copy-mini" data-copy-text="<?= e($baseUrl) ?>" data-toast="已复制本站地址"><?= icon('copy') ?></button>
            </div>
            <div class="endpoint-item">
                <span class="method">GET</span>
                <code><?= e($manifestUrl) ?></code>
                <button type="button" class="copy-mini" data-copy-text="<?= e($manifestUrl) ?>" data-toast="已复制清单地址"><?= icon('copy') ?></button>
            </div>
            <div class="endpoint-item">
                <span class="method">GET</span>
                <code><?= e($projectUrlTemplate) ?></code>
                <button type="button" class="copy-mini" data-copy-text="<?= e($projectUrlTemplate) ?>" data-toast="已复制项目详情地址模板"><?= icon('copy') ?></button>
            </div>
            <div class="endpoint-item">
                <span class="method">WEB</span>
                <code><?= e($stationPageUrl) ?></code>
                <button type="button" class="copy-mini" data-copy-text="<?= e($stationPageUrl) ?>" data-toast="已复制更新站页面地址"><?= icon('copy') ?></button>
            </div>
        </div>
        <dl class="meta-list">
            <div><dt>服务状态</dt><dd><?= $enabled ? '已开启' : '已关闭' ?></dd></div>
            <div><dt>访问令牌</dt><dd><?= $hasToken ? '已配置，接入方需填写相同令牌' : '未配置，公开访问' ?></dd></div>
            <div><dt>公开项目</dt><dd><?= $publicProjects ?> 个</dd></div>
            <div><dt>公开版本</dt><dd><?= $publicReleases ?> 个</dd></div>
            <div><dt>可下载安装包</dt><dd><?= $publicAssets ?> 个</dd></div>
            <div><dt>安装包总大小</dt><dd><?= e(format_bytes((int) ($stats['bytes'] ?? 0))) ?></dd></div>
        </dl>
        <?php if (!$enabled): ?>
            <div class="callout callout-info">
                <?= icon('info') ?>
                <div>更新源服务当前已关闭，上述接口会返回 404。在左侧“更新源服务设置”中勾选“开启本站更新源服务”并保存后即可恢复。</div>
            </div>
        <?php endif; ?>
    </section>
</div>
