<?php
/** @var array<string, mixed> $values */
/** @var bool $hasToken */
/** @var array<int, array<string, mixed>> $syncLogs */
/** @var array{enabled:bool, interval:int, last_at:?string, last_result:string, next_at:?string, due:bool} $schedule */
$schedule = $schedule ?? [
    'enabled' => false,
    'interval' => 15,
    'last_at' => null,
    'last_result' => '',
    'next_at' => null,
    'due' => false,
];
?>
<div class="settings-layout">
    <form method="post" action="<?= e(route_url('/admin/settings/update')) ?>" class="panel settings-panel">
        <?= \Origir\CC\Csrf::field() ?>
        <div class="panel-head">
            <div>
                <span class="eyebrow">SITE</span>
                <h2 id="site">站点信息</h2>
                <p>站点名称显示在页头、SEO 标题与公开页；站点地址用于生成 API、下载链接与校验文件地址。</p>
            </div>
        </div>
        <div class="form-stack">
            <div class="field-row">
                <label class="field">
                    <span class="field-label">站点名称</span>
                    <span class="input-wrap"><input type="text" name="site_name" value="<?= e($values['site_name']) ?>" maxlength="60" required></span>
                </label>
                <label class="field">
                    <span class="field-label">站点地址 <em>填写实际访问地址，例如 https://cc.example.com</em></span>
                    <span class="input-wrap"><input type="url" name="site_url" value="<?= e($values['site_url']) ?>" required spellcheck="false"></span>
                </label>
            </div>
            <label class="field">
                <span class="field-label">站点描述 <em>选填，最多 200 字</em></span>
                <span class="input-wrap"><input type="text" name="site_description" value="<?= e($values['site_description']) ?>" maxlength="200"></span>
            </label>

            <div class="field-divider" id="github"><span>GitHub 同步</span></div>
            <label class="field">
                <span class="field-label">
                    GitHub Token
                    <em><?= $hasToken ? '已配置 · 留空保持不变' : '未配置 · 匿名访问 GitHub API 每小时仅 60 次' ?></em>
                </span>
                <span class="input-wrap"><?= icon('lock') ?><input type="password" name="github_token" placeholder="<?= $hasToken ? '••••••••••••••••（留空保持不变）' : 'ghp_ 或 github_pat_ 开头的只读 Token' ?>" autocomplete="off" spellcheck="false"></span>
            </label>
            <?php if ($hasToken): ?>
                <label class="check-row check-row-compact">
                    <input type="checkbox" name="clear_github_token" value="1">
                    <span><strong>清除已保存的 Token</strong><em>下一次同步将改为匿名请求 GitHub API</em></span>
                </label>
            <?php endif; ?>
            <div class="form-note-box">
                <strong>Token 权限建议</strong>
                <p>经典 Token 勾选 <code>public_repo</code>（仅读取公开仓库时也可不勾选任何 scope，但额度提升较少）；Fine-grained Token 只需对目标仓库授予 <code>Contents: Read-only</code> 与 <code>Metadata: Read-only</code>。Token 保存在本站 SQLite 数据库的 <code>settings</code> 表中，表单不会回显；请限制 <code>storage/</code> 目录与数据库文件的访问权限。</p>
            </div>
            <div class="field-row">
                <label class="field">
                    <span class="field-label">每个项目同步的版本数 <em>1–30，默认 10</em></span>
                    <span class="input-wrap"><input type="number" name="sync_release_limit" value="<?= e((string) $values['sync_release_limit']) ?>" min="1" max="30" required></span>
                </label>
                <label class="field">
                    <span class="field-label">单文件大小上限（MB） <em>1–2048，默认 256</em></span>
                    <span class="input-wrap"><input type="number" name="max_asset_mb" value="<?= e((string) $values['max_asset_mb']) ?>" min="1" max="2048" required></span>
                </label>
            </div>
            <div class="form-actions-between">
                <button type="submit" class="btn btn-primary"><?= icon('check') ?>保存设置</button>
                <span class="form-note">调整版本数或大小上限后，重新同步对应项目即可生效。</span>
            </div>
        </div>
    </form>

    <div class="stack-col">
        <section class="panel" id="schedule">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">SCHEDULE</span>
                    <h2>定时同步</h2>
                </div>
            </div>
            <p class="side-note">开启后，站点在有页面访问时检查是否到达间隔，并在页面响应返回后于后台同步全部启用项目。适合无法配置服务器计划任务的环境；文件较多或同步耗时较长时，建议改用下方命令行。</p>
            <form method="post" action="<?= e(route_url('/admin/settings/schedule')) ?>" class="form-stack">
                <?= \Origir\CC\Csrf::field() ?>
                <label class="check-row check-row-compact">
                    <input type="checkbox" name="auto_sync_enabled" value="1"<?= $schedule['enabled'] ? ' checked' : '' ?>>
                    <span><strong>开启自动定时同步</strong><em>关闭后不会自动触发，仍可手动同步或使用命令行</em></span>
                </label>
                <label class="field">
                    <span class="field-label">同步间隔（分钟） <em>1–1440，默认 15</em></span>
                    <span class="input-wrap"><input type="number" name="auto_sync_interval" value="<?= e((string) $schedule['interval']) ?>" min="1" max="1440" required></span>
                </label>
                <dl class="meta-list">
                    <div><dt>上次定时同步</dt><dd><?= e($schedule['last_at'] ? format_datetime($schedule['last_at']) : '尚未执行') ?></dd></div>
                    <div><dt>上次结果</dt><dd><?= e($schedule['last_result'] !== '' ? $schedule['last_result'] : '—') ?></dd></div>
                    <div><dt>下次执行</dt><dd><?= e(!$schedule['enabled'] ? '未开启' : ($schedule['due'] ? '下次页面访问时' : format_datetime($schedule['next_at']))) ?></dd></div>
                </dl>
                <button type="submit" class="btn btn-primary btn-sm"><?= icon('check') ?>保存定时设置</button>
            </form>
            <div class="field-divider"><span>命令行（可选）</span></div>
            <p class="side-note">也可把下方命令加入服务器 crontab（宝塔面板：计划任务 → Shell 脚本）。<code>--due</code> 会遵循上方开关与间隔，仅到期时执行。</p>
            <div class="code-card code-card-sm">
                <div class="terminal-bar">
                    <span class="console-dots" aria-hidden="true"><i></i><i></i><i></i></span>
                    <span>crontab</span>
                    <button type="button" class="copy-mini" data-copy-text="*/15 * * * * /usr/bin/php <?= e(ROOT_PATH) ?>/bin/sync.php --due >> <?= e(STORAGE_PATH) ?>/logs/cron.log 2>&amp;1" data-toast="已复制定时任务"><?= icon('copy') ?>复制</button>
                </div>
                <pre class="code-block"><code>*/15 * * * * /usr/bin/php <?= e(ROOT_PATH) ?>/bin/sync.php --due &gt;&gt; <?= e(STORAGE_PATH) ?>/logs/cron.log 2&gt;&amp;1</code></pre>
            </div>
            <p class="side-note">仅校验文件（不拉取 GitHub）：<code>php bin/sync.php --verify</code>；仅同步指定项目：<code>php bin/sync.php pixora</code>。如站点位于子目录，命令相同。</p>
        </section>

        <section class="panel">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">LATEST LOGS</span>
                    <h2>最近同步</h2>
                </div>
                <a class="text-link" href="<?= e(route_url('/admin/logs')) ?>">全部<?= icon('arrow-right') ?></a>
            </div>
            <?php if ($syncLogs === []): ?>
                <p class="muted-note">暂无记录。</p>
            <?php else: ?>
                <ul class="log-list">
                    <?php foreach ($syncLogs as $log): ?>
                        <li class="log-item">
                            <span class="log-dot <?= $log['status'] === 'ok' ? 'is-ok' : ($log['status'] === 'partial' ? 'is-warn' : ($log['status'] === 'skipped' ? 'is-idle' : 'is-error')) ?>" aria-hidden="true"></span>
                            <div class="log-main">
                                <strong><?= e($log['project_name'] ?? '已删除项目') ?></strong>
                                <p><?= e($log['message']) ?></p>
                            </div>
                            <time><?= e(time_ago((string) $log['created_at'])) ?></time>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="panel">
            <div class="panel-head panel-head-compact">
                <div>
                    <span class="eyebrow">ACCESS</span>
                    <h2>管理员账号</h2>
                </div>
            </div>
            <dl class="meta-list">
                <div><dt>用户名</dt><dd><?= e($admin['username'] ?? 'admin') ?></dd></div>
                <div><dt>版本</dt><dd>ORIGIR · CC <?= e(CC_VERSION) ?></dd></div>
                <div><dt>PHP</dt><dd><?= e(PHP_VERSION) ?></dd></div>
            </dl>
        </section>
    </div>
</div>

<section class="panel settings-panel" id="password">
    <div class="panel-head">
        <div>
            <span class="eyebrow">SECURITY</span>
            <h2>修改管理员密码</h2>
            <p>修改成功后当前会话会保留；其他已登录会话不受影响。新密码至少 10 位，建议混合大小写字母、数字与符号。</p>
        </div>
    </div>
    <form method="post" action="<?= e(route_url('/admin/settings/password')) ?>" class="form-stack">
        <?= \Origir\CC\Csrf::field() ?>
        <div class="field-row field-row-3">
            <label class="field">
                <span class="field-label">当前密码</span>
                <span class="input-wrap"><?= icon('lock') ?><input type="password" name="current_password" required autocomplete="current-password"></span>
            </label>
            <label class="field">
                <span class="field-label">新密码 <em>至少 10 位</em></span>
                <span class="input-wrap"><?= icon('lock') ?><input type="password" name="new_password" minlength="10" maxlength="72" required autocomplete="new-password"></span>
            </label>
            <label class="field">
                <span class="field-label">确认新密码</span>
                <span class="input-wrap"><?= icon('lock') ?><input type="password" name="new_password_confirm" minlength="10" maxlength="72" required autocomplete="new-password"></span>
            </label>
        </div>
        <div class="form-actions-between">
            <button type="submit" class="btn btn-primary"><?= icon('shield') ?>更新密码</button>
        </div>
    </form>
</section>
