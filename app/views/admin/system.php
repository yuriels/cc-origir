<?php
/** @var array<string, mixed> $check */
$release = is_array($check['release'] ?? null) ? $check['release'] : null;
$asset = is_array($release['asset'] ?? null) ? $release['asset'] : null;
$hasUpdate = !empty($check['has_update']);
$error = $check['error'] ?? null;
$repo = (string) setting('system_update_repo', 'yuriels/cc-origir');
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">SYSTEM UPDATE</span>
            <h2>系统版本更新</h2>
            <p>从发布仓库 <code><?= e($repo) ?></code> 的 GitHub Releases 检查 cc-origir 新版本，下载并核对大小与 SHA-256 后可一键在线更新。</p>
        </div>
        <div class="panel-actions">
            <form method="post" action="<?= e(route_url('/admin/system/check')) ?>" data-loading-form>
                <?= \Origir\CC\Csrf::field() ?>
                <button type="submit" class="btn btn-ghost btn-sm"><?= icon('refresh') ?><span data-loading-label="检查中…">检查更新</span></button>
            </form>
            <?php if ($hasUpdate && $asset !== null): ?>
                <form method="post" action="<?= e(route_url('/admin/system/update')) ?>" data-confirm="确定在线更新到 v<?= e((string) $check['latest']) ?> 吗？程序文件将先备份到 storage/backups/，config/ 与 storage/ 会保留。" data-loading-form>
                    <?= \Origir\CC\Csrf::field() ?>
                    <button type="submit" class="btn btn-primary btn-sm"><?= icon('upload') ?><span data-loading-label="下载并更新中…">立即在线更新</span></button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($error !== null && $error !== ''): ?>
        <div class="callout callout-error">
            <?= icon('alert') ?>
            <div>检查更新失败：<?= e((string) $error) ?></div>
        </div>
    <?php endif; ?>

    <dl class="meta-list">
        <div><dt>当前版本</dt><dd>v<?= e(CC_VERSION) ?></dd></div>
        <div><dt>最新版本</dt><dd><?= e($check['latest'] !== null ? 'v' . $check['latest'] : '未获取到') ?></dd></div>
        <div><dt>检查时间</dt><dd><?= e(format_datetime(date('Y-m-d H:i:s', (int) ($check['checked_at_ts'] ?? time())))) ?></dd></div>
        <div><dt>更新状态</dt><dd><?= $hasUpdate ? '发现新版本' : e((string) (($check['message'] ?? '') !== '' ? $check['message'] : '当前已是最新版本。')) ?></dd></div>
    </dl>

    <?php if ($release !== null): ?>
        <div class="field-divider"><span>最新发布 v<?= e((string) $release['version']) ?></span></div>
        <dl class="meta-list">
            <div><dt>发布名称</dt><dd><?= e((string) ($release['name'] ?? '')) ?></dd></div>
            <div><dt>发布时间</dt><dd><?= e(format_datetime($release['published_at'] ?? null)) ?></dd></div>
            <div><dt>更新包</dt><dd><?= $asset !== null ? e((string) $asset['name'] . ' · ' . format_bytes((int) $asset['size'])) : '发布中未附带 ZIP 更新包' ?></dd></div>
            <div><dt>发布页</dt><dd><?php if (!empty($release['html_url'])): ?><a class="text-link" href="<?= e((string) $release['html_url']) ?>" target="_blank" rel="noopener noreferrer">在 GitHub 查看<?= icon('arrow-up-right') ?></a><?php else: ?>—<?php endif; ?></dd></div>
        </dl>
        <?php if ($asset !== null): ?>
            <p class="form-note">更新包 SHA-256：<code><?= e((string) ($asset['digest'] ?? '发布未提供 digest，仅核对大小与版本号')) ?></code></p>
        <?php endif; ?>
        <?php if (trim((string) ($release['body'] ?? '')) !== ''): ?>
            <div class="release-notes"><?= nl2br(e((string) $release['body'])) ?></div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="form-note-box">
        <strong>在线更新说明</strong>
        <p>更新时会下载发布中的 ZIP 更新包，核对文件大小与 GitHub 提供的 SHA-256 digest，确认版本号高于当前版本后，将当前的 <code>app/</code>、<code>bin/</code>、<code>dev/</code>、<code>public/</code> 与 <code>README.md</code> 备份到 <code>storage/backups/</code>，再替换为更新包内容；<code>config/</code> 与 <code>storage/</code> 不会被覆盖。写入过程异常时会尝试从备份回滚。建议更新前自行额外备份数据库文件。</p>
    </div>
</section>
