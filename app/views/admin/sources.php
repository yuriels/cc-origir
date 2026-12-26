<?php
/** @var array<int, array<string, mixed>> $sources */
$statusLabels = [
    'ok' => ['正常', 'status-verified'],
    'partial' => ['部分异常', 'status-warn'],
    'error' => ['同步失败', 'status-error'],
    'pending' => ['待同步', 'status-pending'],
];
?>
<nav class="breadcrumb" aria-label="面包屑">
    <a href="<?= e(route_url('/admin')) ?>"><?= icon('arrow-left') ?>发布控制台</a>
    <span aria-hidden="true">/</span>
    <span>更新源</span>
</nav>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">ADD SOURCE</span>
            <h2>添加更新源</h2>
            <p>填写另一个 ORIGIR · CC 站点的站点地址（如 <code>https://cc.example.com</code>）。系统会验证其更新站清单，验证通过后即可导入上游项目并同步安装包。</p>
        </div>
    </div>
    <form method="post" action="<?= e(route_url('/admin/sources/create')) ?>" class="form-stack" data-loading-form>
        <?= \Origir\CC\Csrf::field() ?>
        <div class="field-row">
            <label class="field">
                <span class="field-label">更新源名称 <em>选填，默认使用域名</em></span>
                <span class="input-wrap"><input type="text" name="name" maxlength="60" placeholder="如 主站更新源"></span>
            </label>
            <label class="field">
                <span class="field-label">更新站地址 <em>需以 http:// 或 https:// 开头，不要带路径参数</em></span>
                <span class="input-wrap"><input type="url" name="base_url" required placeholder="https://cc.example.com" spellcheck="false"></span>
            </label>
        </div>
        <label class="field">
            <span class="field-label">上游访问令牌 <em>选填；如对方站点开启了访问令牌，请填写相同值</em></span>
            <span class="input-wrap"><?= icon('lock') ?><input type="password" name="api_token" placeholder="8–128 位字母、数字、下划线或连字符" autocomplete="off" spellcheck="false"></span>
        </label>
        <div class="form-actions-between">
            <button type="submit" class="btn btn-primary"><?= icon('plus') ?><span data-loading-label="正在验证更新站…">添加并验证</span></button>
            <span class="form-note">本站的更新站服务可在 <a class="text-link" href="<?= e(route_url('/admin/station')) ?>">本站更新源</a> 中开启、关闭或配置访问令牌。</span>
        </div>
    </form>
</section>

<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">SOURCES</span>
            <h2>已添加的更新源</h2>
            <p>共 <?= count($sources) ?> 个更新源。进入更新源可查看上游项目、导入并同步。</p>
        </div>
    </div>
    <?php if ($sources === []): ?>
        <div class="empty-state empty-state-compact">
            <span class="empty-icon"><?= icon('link') ?></span>
            <h3>还没有更新源</h3>
            <p>在上方填写另一个 ORIGIR · CC 站点的地址，添加后即可从中导入项目。</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr><th>名称</th><th>地址</th><th>已导入项目</th><th>最近同步</th><th></th></tr>
                </thead>
                <tbody>
                    <?php foreach ($sources as $source): ?>
                        <?php
                        $st = (string) $source['last_sync_status'];
                        [$stText, $stClass] = $statusLabels[$st] ?? [$st, 'status-pending'];
                        $srcUrl = route_url('/admin/sources/' . (int) $source['id']);
                        ?>
                        <tr>
                            <td>
                                <strong><?= e($source['name']) ?></strong>
                                <div>
                                    <span class="status-badge <?= e($stClass) ?>"><?= e($stText) ?></span>
                                    <?php if (trim((string) ($source['api_token'] ?? '')) !== ''): ?>
                                        <span class="tag tag-muted"><?= icon('lock') ?>需要令牌</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($source['last_sync_error'])): ?>
                                    <p class="muted-note"><?= e(mb_strimwidth((string) $source['last_sync_error'], 0, 120, '…', 'UTF-8')) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="mono-cell"><a class="text-link" href="<?= e($source['base_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($source['base_url']) ?></a></td>
                            <td class="mono-cell"><?= (int) $source['project_count'] ?></td>
                            <td class="nowrap"><?= e($source['last_synced_at'] ? format_datetime((string) $source['last_synced_at']) : '尚未同步') ?></td>
                            <td class="cell-actions">
                                <a class="btn btn-ghost btn-sm" href="<?= e($srcUrl) ?>"><?= icon('settings') ?>管理</a>
                                <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/sync')) ?>" data-loading-form>
                                    <?= \Origir\CC\Csrf::field() ?>
                                    <button type="submit" class="btn btn-primary btn-sm"<?= (int) $source['project_count'] === 0 ? ' disabled' : '' ?>><?= icon('refresh') ?><span data-loading-label="同步中…">同步</span></button>
                                </form>
                                <form method="post" action="<?= e(route_url('/admin/sources/' . (int) $source['id'] . '/delete')) ?>" data-confirm="确定删除更新源「<?= e($source['name']) ?>」吗？">
                                    <?= \Origir\CC\Csrf::field() ?>
                                    <button type="submit" class="icon-btn" title="删除更新源" aria-label="删除更新源 <?= e($source['name']) ?>"><?= icon('trash') ?></button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
