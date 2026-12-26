<?php
/** @var array<string, mixed> $source */
/** @var array<int, array<string, mixed>> $projects */
/** @var array<string, array<string, mixed>> $imported */
/** @var array<string, mixed>|null $manifest */
/** @var string|null $error */
$statusLabels = [
    'ok' => ['正常', 'status-verified'],
    'partial' => ['部分异常', 'status-warn'],
    'error' => ['同步失败', 'status-error'],
    'pending' => ['待同步', 'status-pending'],
];
$st = (string) $source['last_sync_status'];
[$stText, $stClass] = $statusLabels[$st] ?? [$st, 'status-pending'];
$upstreamProjects = is_array($manifest['projects'] ?? null) ? $manifest['projects'] : [];
?>
<nav class="breadcrumb" aria-label="面包屑">
    <a href="<?= e(route_url('/admin/sources')) ?>"><?= icon('arrow-left') ?>更新源</a>
    <span aria-hidden="true">/</span>
    <span><?= e($source['name']) ?></span>
</nav>

<header class="admin-project-head">
    <div class="admin-project-head-main">
        <div class="admin-project-title">
            <h2><?= e($source['name']) ?></h2>
            <span class="status-badge <?= e($stClass) ?>"><?= e($stText) ?></span>
        </div>
        <div class="admin-project-repo">
            <?= icon('link') ?><a class="text-link" href="<?= e($source['base_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($source['base_url']) ?></a>
            <span class="dot-sep">·</span>
            <span>更新站清单 <code><?= e($source['base_url']) ?>/api/v1/station</code></span>
        </div>
        <?php if (!empty($source['last_sync_error'])): ?>
            <p class="admin-project-error"><?= icon('alert') ?>最近一次同步：<?= e($source['last_sync_error']) ?></p>
        <?php endif; ?>
    </div>
    <div class="admin-project-head-actions">
        <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/sync')) ?>" data-loading-form>
            <?= \Origir\CC\Csrf::field() ?>
            <button type="submit" class="btn btn-primary btn-sm"<?= $projects === [] ? ' disabled' : '' ?>><?= icon('refresh') ?><span data-loading-label="同步中…">同步已导入项目</span></button>
        </form>
        <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/delete')) ?>" data-confirm="确定删除更新源「<?= e($source['name']) ?>」吗？有关联项目时需先删除项目。">
            <?= \Origir\CC\Csrf::field() ?>
            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('trash') ?>删除更新源</button>
        </form>
    </div>
</header>

<section class="panel">
    <div class="panel-head panel-head-compact">
        <div>
            <span class="eyebrow">UPSTREAM ACCESS</span>
            <h2>上游访问令牌</h2>
            <p>如上游站点在“本站更新源”中开启了访问令牌，请在此填写相同令牌。令牌仅随请求发送到该更新源域名，不会展示给前台访客。</p>
        </div>
    </div>
    <?php $hasSourceToken = trim((string) ($source['api_token'] ?? '')) !== ''; ?>
    <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/token')) ?>" class="form-stack">
        <?= \Origir\CC\Csrf::field() ?>
        <label class="field">
            <span class="field-label">
                访问令牌
                <em><?= $hasSourceToken ? '已配置 · 留空保持不变' : '未配置 · 请求上游时不携带令牌' ?></em>
            </span>
            <span class="input-wrap"><?= icon('lock') ?><input type="password" name="api_token" placeholder="<?= $hasSourceToken ? '••••••••••••••••（留空保持不变）' : '8–128 位字母、数字、下划线或连字符' ?>" autocomplete="off" spellcheck="false"></span>
        </label>
        <?php if ($hasSourceToken): ?>
            <label class="check-row check-row-compact">
                <input type="checkbox" name="clear_api_token" value="1">
                <span><strong>清除已保存的令牌</strong><em>清除后将不再携带访问令牌请求上游</em></span>
            </label>
        <?php endif; ?>
        <div class="form-actions-between">
            <button type="submit" class="btn btn-ghost btn-sm"><?= icon('check') ?>保存令牌</button>
            <span class="form-note">更新令牌后，重新读取上游清单或同步项目即可验证是否有效。</span>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">UPSTREAM PROJECTS</span>
            <h2>上游更新站项目</h2>
            <p>从上游更新站读取到的公开项目。点击“导入并同步”会在本站创建关联项目，并从上游同步版本、分类与安装包。</p>
        </div>
    </div>
    <?php if ($error !== null): ?>
        <div class="callout callout-error">
            <?= icon('alert') ?>
            <div>无法读取更新站清单：<?= e($error) ?></div>
        </div>
    <?php elseif ($upstreamProjects === []): ?>
        <p class="muted-note">上游更新站暂时没有公开项目。</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>项目</th><th>上游 Slug</th><th>最新版本</th><th>分类</th><th>状态</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($upstreamProjects as $upProject): ?>
                        <?php
                        $upSlug = (string) ($upProject['slug'] ?? '');
                        if ($upSlug === '') {
                            continue;
                        }
                        $isImported = isset($imported[$upSlug]);
                        $cats = is_array($upProject['categories'] ?? null) ? $upProject['categories'] : [];
                        ?>
                        <tr>
                            <td>
                                <strong><?= e((string) ($upProject['name'] ?? $upSlug)) ?></strong>
                                <?php if (!empty($upProject['description'])): ?>
                                    <p class="muted-note"><?= e(mb_strimwidth((string) $upProject['description'], 0, 90, '…', 'UTF-8')) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="mono-cell"><?= e($upSlug) ?></td>
                            <td class="mono-cell"><?= e((string) ($upProject['latest_tag'] ?? '—')) ?></td>
                            <td>
                                <?php if ($cats !== []): ?>
                                    <?php foreach ($cats as $cat): ?><span class="tag tag-muted"><?= e((string) ($cat['name'] ?? '')) ?></span> <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isImported): ?>
                                    <span class="status-badge status-verified"><?= icon('check') ?>已导入</span>
                                <?php else: ?>
                                    <span class="status-badge status-pending"><?= icon('clock') ?>未导入</span>
                                <?php endif; ?>
                            </td>
                            <td class="cell-actions">
                                <?php if ($isImported): ?>
                                    <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/admin/projects/' . (int) $imported[$upSlug]['id'])) ?>"><?= icon('settings') ?>管理项目</a>
                                <?php else: ?>
                                    <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/import')) ?>" data-loading-form>
                                        <?= \Origir\CC\Csrf::field() ?>
                                        <input type="hidden" name="upstream_slug" value="<?= e($upSlug) ?>">
                                        <button type="submit" class="btn btn-primary btn-sm"><?= icon('download') ?><span data-loading-label="导入并同步中…">导入并同步</span></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">IMPORTED</span>
            <h2>本站已导入项目</h2>
            <p>共 <?= count($projects) ?> 个关联项目。上游更新后会随“同步全部”或定时同步自动更新。</p>
        </div>
    </div>
    <?php if ($projects === []): ?>
        <p class="muted-note">还没有导入项目。</p>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>项目</th><th>本站 Slug</th><th>上游 Slug</th><th>最新版本</th><th>最近同步</th><th>状态</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($projects as $project): ?>
                        <?php
                        $pst = (string) $project['last_sync_status'];
                        [$pstText, $pstClass] = $statusLabels[$pst] ?? [$pst, 'status-pending'];
                        $latestTag = (string) \Origir\CC\Database::value(
                            'SELECT tag FROM releases WHERE project_id = ? AND draft = 0 ORDER BY COALESCE(published_at, synced_at) DESC, id DESC LIMIT 1',
                            [(int) $project['id']]
                        );
                        ?>
                        <tr>
                            <td><strong><?= e($project['name']) ?></strong><?php if (empty($project['enabled'])): ?> <span class="tag tag-muted">已停用</span><?php endif; ?></td>
                            <td class="mono-cell"><?= e($project['slug']) ?></td>
                            <td class="mono-cell"><?= e($project['upstream_slug']) ?></td>
                            <td class="mono-cell"><?= e($latestTag !== '' ? $latestTag : '—') ?></td>
                            <td class="nowrap"><?= e($project['last_synced_at'] ? time_ago((string) $project['last_synced_at']) : '尚未同步') ?></td>
                            <td><span class="status-badge <?= e($pstClass) ?>"><?= e($pstText) ?></span></td>
                            <td class="cell-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/admin/projects/' . (int) $project['id'])) ?>"><?= icon('settings') ?>管理</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
