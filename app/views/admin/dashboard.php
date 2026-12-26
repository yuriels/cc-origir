<?php
/** @var array<int, array<string, mixed>> $projects */
/** @var array<string, mixed> $stats */
/** @var array<int, array<string, mixed>> $logs */
/** @var int|null $diskFree */
/** @var bool $tokenConfigured */
$statusLabels = [
    'ok' => ['已同步', 'status-verified'],
    'partial' => ['部分异常', 'status-warn'],
    'error' => ['同步失败', 'status-error'],
    'pending' => ['待同步', 'status-pending'],
];
?>
<?php if (!$tokenConfigured): ?>
    <div class="callout callout-info">
        <?= icon('info') ?>
        <div>
            尚未配置 GitHub Token。匿名访问 GitHub API 每小时仅 60 次，建议在
            <a href="<?= e(route_url('/admin/settings')) ?>#github">系统设置</a> 中填写只读 Token（public_repo 即可，或 fine-grained 只读 Releases 权限）以提升同步额度。
        </div>
    </div>
<?php endif; ?>
<?php if (!empty($schedule['enabled'])): ?>
    <div class="callout callout-info">
        <?= icon('clock') ?>
        <div>
            自动定时同步已开启：每 <?= e((string) $schedule['interval']) ?> 分钟一次，上次定时同步：<?= e($schedule['last_at'] ? format_datetime($schedule['last_at']) . '（' . time_ago($schedule['last_at']) . '）' : '尚未执行') ?>。
            <a href="<?= e(route_url('/admin/settings')) ?>#schedule">调整定时设置</a>
        </div>
    </div>
<?php endif; ?>

<section class="admin-stats" aria-label="节点统计">
    <div class="admin-stat">
        <span class="stat-label">启用项目</span>
        <strong><?= e((string) $stats['projects']) ?><?php if ((int) $stats['total_projects'] > (int) $stats['projects']): ?><small> / <?= e((string) $stats['total_projects']) ?></small><?php endif; ?></strong>
        <span class="stat-note">已启用项目</span>
    </div>
    <div class="admin-stat">
        <span class="stat-label">发布版本</span>
        <strong><?= e((string) $stats['releases']) ?></strong>
        <span class="stat-note">已入库 Releases</span>
    </div>
    <div class="admin-stat">
        <span class="stat-label">镜像文件</span>
        <strong><?= e((string) $stats['assets']) ?></strong>
        <span class="stat-note">已记录 SHA-256</span>
    </div>
    <div class="admin-stat">
        <span class="stat-label">镜像占用</span>
        <strong><?= e(format_bytes((int) $stats['bytes'])) ?></strong>
        <span class="stat-note"><?= $diskFree !== null ? '磁盘剩余 ' . e(format_bytes($diskFree)) : '本地存储' ?></span>
    </div>
    <div class="admin-stat<?= $stats['error_projects'] > 0 ? ' is-warn' : '' ?>">
        <span class="stat-label">最近同步</span>
        <strong class="admin-stat-time"><?= e($stats['last_sync_at'] ? time_ago($stats['last_sync_at']) : '—') ?></strong>
        <span class="stat-note"><?= $stats['error_projects'] > 0 ? e((string) $stats['error_projects']) . ' 个项目需处理' : '全部正常' ?></span>
    </div>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">PROJECTS</span>
            <h2>同步项目</h2>
            <p>从 GitHub Releases 拉取版本、说明和附件，记录文件大小与 SHA-256，并提供镜像下载。</p>
        </div>
        <div class="panel-actions">
            <form method="post" action="<?= e(route_url('/admin/sync-all')) ?>" data-loading-form>
                <?= \Origir\CC\Csrf::field() ?>
                <button type="submit" class="btn btn-primary btn-sm"<?= $projects === [] ? ' disabled' : '' ?>><?= icon('refresh') ?><span data-loading-label="同步中…">同步全部</span></button>
            </form>
            <form method="post" action="<?= e(route_url('/admin/verify-all')) ?>" data-loading-form>
                <?= \Origir\CC\Csrf::field() ?>
                <button type="submit" class="btn btn-ghost btn-sm"<?= $projects === [] ? ' disabled' : '' ?>><?= icon('shield') ?><span data-loading-label="校验中…">校验全部</span></button>
            </form>
        </div>
    </div>

    <?php if ($projects === []): ?>
        <div class="empty-state empty-state-compact">
            <span class="empty-icon"><?= icon('layers') ?></span>
            <h3>还没有同步项目</h3>
            <p>在下方添加第一个 GitHub 仓库，例如 <code>owner/repo</code>，然后点击“立即同步”。</p>
        </div>
    <?php else: ?>
        <div class="admin-project-list">
            <?php foreach ($projects as $project): ?>
                <?php
                $status = (string) $project['last_sync_status'];
                [$statusText, $statusClass] = $statusLabels[$status] ?? [$status, 'status-pending'];
                $latest = $project['latest'] ?? null;
                ?>
                <article class="admin-project-row<?= empty($project['enabled']) ? ' is-disabled' : '' ?>">
                    <div class="admin-project-main">
                        <div class="admin-project-title">
                            <h3><?= e($project['name']) ?></h3>
                            <?php if (empty($project['enabled'])): ?><span class="tag tag-muted">已停用</span><?php endif; ?>
                            <span class="status-badge <?= e($statusClass) ?>">
                                <?= icon($status === 'ok' ? 'check' : ($status === 'pending' ? 'clock' : 'alert')) ?><?= e($statusText) ?>
                            </span>
                        </div>
                        <div class="admin-project-repo">
                            <?php $sourceType = (string) ($project['source_type'] ?? 'github'); ?>
                            <?php if ($sourceType === 'station'): ?>
                                <?= icon('link') ?>更新源 #<?= e((string) $project['source_id']) ?> · <?= e((string) ($project['upstream_slug'] ?? '')) ?>
                            <?php elseif ($sourceType === 'external'): ?>
                                <?= icon('server') ?>外部项目 · <?= trim((string) ($project['manifest_url'] ?? '')) !== '' ? '在线检测 + 手动上传' : '手动上传' ?>
                            <?php else: ?>
                                <?= icon('github') ?><?= e($project['repo_full']) ?>
                            <?php endif; ?>
                            <span class="dot-sep">·</span>
                            <code>/p/<?= e($project['slug']) ?></code>
                        </div>
                        <?php if (!empty($project['last_sync_error'])): ?>
                            <p class="admin-project-error"><?= icon('alert') ?><?= e($project['last_sync_error']) ?></p>
                        <?php endif; ?>
                    </div>
                    <dl class="admin-project-facts">
                        <div><dt>最新版本</dt><dd><?= e($latest['tag'] ?? '—') ?></dd></div>
                        <div><dt>版本 / 文件</dt><dd><?= e((string) $project['release_count']) ?> / <?= e((string) $project['asset_count']) ?></dd></div>
                        <div><dt>镜像大小</dt><dd><?= e(format_bytes((int) $project['asset_bytes'])) ?></dd></div>
                        <div><dt>最近同步</dt><dd title="<?= e((string) ($project['last_synced_at'] ?? '')) ?>"><?= e($project['last_synced_at'] ? time_ago((string) $project['last_synced_at']) : '尚未同步') ?></dd></div>
                    </dl>
                    <div class="admin-project-actions">
                        <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/admin/projects/' . $project['id'])) ?>"><?= icon('settings') ?>管理</a>
                        <form method="post" action="<?= e(route_url('/admin/projects/' . $project['id'] . '/sync')) ?>" data-loading-form>
                            <?= \Origir\CC\Csrf::field() ?>
                            <button type="submit" class="btn btn-primary btn-sm"><?= icon('refresh') ?><span data-loading-label="同步中…"><?= ($project['source_type'] ?? '') === 'external' ? '检测更新' : '立即同步' ?></span></button>
                        </form>
                        <a class="icon-btn" href="<?= e(route_url('/p/' . rawurlencode((string) $project['slug']))) ?>" target="_blank" rel="noopener" title="查看公开页" aria-label="查看 <?= e($project['name']) ?> 公开页"><?= icon('external') ?></a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<div class="admin-two-col">
    <section class="panel" id="add-project">
        <div class="panel-head">
            <div>
                <span class="eyebrow">ADD PROJECT</span>
                <h2>添加 GitHub 仓库</h2>
                <p>只需填写仓库地址，其余信息可留空并使用默认值。没有 GitHub 仓库？可<a class="text-link" href="<?= e(route_url('/admin/station')) ?>#external-project">添加外部项目</a>。</p>
            </div>
        </div>
        <form method="post" action="<?= e(route_url('/admin/projects/create')) ?>" class="form-stack">
            <?= \Origir\CC\Csrf::field() ?>
            <label class="field">
                <span class="field-label">GitHub 仓库 <em>owner/repo 或完整仓库链接</em></span>
                <span class="input-wrap"><?= icon('github') ?><input type="text" name="repo" placeholder="owner/repo" required autocomplete="off" spellcheck="false"></span>
            </label>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">URL Slug <em>选填，默认取仓库名</em></span>
                    <span class="input-wrap"><input type="text" name="slug" placeholder="pixora" maxlength="50" pattern="[A-Za-z0-9\-_]+" autocomplete="off" spellcheck="false"></span>
                </label>
                <label class="field">
                    <span class="field-label">显示名称 <em>选填，默认取仓库名</em></span>
                    <span class="input-wrap"><input type="text" name="name" placeholder="Pixora" maxlength="60"></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">项目描述 <em>选填，显示在首页与公开页</em></span>
                <span class="input-wrap"><textarea name="description" rows="2" maxlength="300" placeholder="一句话介绍这个项目…"></textarea></span>
            </label>
            <label class="field">
                <span class="field-label">项目主页 <em>选填</em></span>
                <span class="input-wrap"><input type="url" name="homepage" placeholder="https://example.com" spellcheck="false"></span>
            </label>
            <div class="check-group">
                <label class="check-row">
                    <input type="checkbox" name="mirror_source" value="1" checked>
                    <span><strong>镜像源码包</strong><em>Release 没有附件时，把 GitHub 自动生成的源码 zip 同步到本地镜像</em></span>
                </label>
                <label class="check-row">
                    <input type="checkbox" name="include_prerelease" value="1">
                    <span><strong>包含预发布版本</strong><em>同步 prerelease，并允许 /latest 返回预发布版本</em></span>
                </label>
            </div>
            <button type="submit" class="btn btn-primary"><?= icon('plus') ?>添加项目</button>
        </form>
    </section>

    <section class="panel">
        <div class="panel-head">
            <div>
                <span class="eyebrow">RECENT ACTIVITY</span>
                <h2>最近同步记录</h2>
            </div>
            <a class="text-link" href="<?= e(route_url('/admin/logs')) ?>">全部日志<?= icon('arrow-right') ?></a>
        </div>
        <?php if ($logs === []): ?>
            <p class="muted-note">还没有同步记录。添加项目并点击“立即同步”后会在这里显示结果。</p>
        <?php else: ?>
            <ul class="log-list">
                <?php
                $logMap = [
                    'ok' => ['成功', 'status-verified', 'is-ok'],
                    'skipped' => ['无变化', 'status-pending', 'is-idle'],
                    'partial' => ['部分异常', 'status-warn', 'is-warn'],
                    'error' => ['失败', 'status-error', 'is-error'],
                ];
                ?>
                <?php foreach ($logs as $log): ?>
                    <?php
                    $st = (string) $log['status'];
                    [$logText, $cls, $dotClass] = $logMap[$st] ?? [$st, 'status-pending', 'is-idle'];
                    ?>
                    <li class="log-item">
                        <span class="log-dot <?= e($dotClass) ?>" aria-hidden="true"></span>
                        <div class="log-main">
                            <strong><?= e($log['project_name'] ?? '已删除项目') ?> <span class="log-status <?= e($cls) ?>"><?= e($logText) ?></span></strong>
                            <p><?= e($log['message']) ?></p>
                        </div>
                        <time title="<?= e((string) $log['created_at']) ?>"><?= e(time_ago((string) $log['created_at'])) ?></time>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
