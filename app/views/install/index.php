<?php
$old = $old ?? [];
$errors = $errors ?? [];
$failures = $failures ?? [];
?>
<section class="auth-card install-card">
    <div class="auth-card-head">
        <span class="eyebrow">SETUP // CC-01</span>
        <h1>部署更新中继站</h1>
        <p>约 1 分钟完成初始化。安装向导会创建管理员账号、SQLite 数据库，并锁定安装入口。</p>
    </div>

    <?php if ($errors): ?>
        <div class="callout callout-error">
            <?= icon('alert') ?>
            <div>
                <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div class="install-checks">
        <span class="block-label">环境检查</span>
        <ul>
            <?php foreach ($checks as $check): ?>
                <li class="<?= $check['ok'] ? 'is-ok' : ($check['required'] ? 'is-fail' : 'is-warn') ?>">
                    <?= icon($check['ok'] ? 'check' : 'alert') ?>
                    <div>
                        <strong><?= e($check['label']) ?></strong>
                        <span><?= e($check['detail']) ?></span>
                        <?php if (!$check['ok']): ?><small><?= e($check['hint']) ?></small><?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <form method="post" action="<?= e(install_url('/setup')) ?>" class="form-stack">
        <?= \Origir\CC\Csrf::field() ?>
        <label class="field">
            <span class="field-label">站点名称</span>
            <span class="input-wrap"><input type="text" name="site_name" value="<?= e(old($old, 'site_name', CC_NAME)) ?>" maxlength="60" required></span>
        </label>
        <label class="field">
            <span class="field-label">站点地址 <em>用于生成 API 与下载链接</em></span>
            <span class="input-wrap"><input type="url" name="site_url" value="<?= e(old($old, 'site_url')) ?>" placeholder="https://cc.example.com" required spellcheck="false"></span>
        </label>
        <label class="field">
            <span class="field-label">站点描述 <em>选填，显示在首页与 SEO</em></span>
            <span class="input-wrap"><input type="text" name="site_description" value="<?= e(old($old, 'site_description')) ?>" maxlength="200"></span>
        </label>
        <div class="field-divider"><span>管理员账号</span></div>
        <label class="field">
            <span class="field-label">用户名 <em>3–20 位字母、数字或下划线</em></span>
            <span class="input-wrap"><input type="text" name="username" value="<?= e(old($old, 'username', 'admin')) ?>" maxlength="20" required autocomplete="username"></span>
        </label>
        <div class="field-row">
            <label class="field">
                <span class="field-label">密码 <em>至少 10 位</em></span>
                <span class="input-wrap"><input type="password" name="password" minlength="10" maxlength="72" required autocomplete="new-password"></span>
            </label>
            <label class="field">
                <span class="field-label">确认密码</span>
                <span class="input-wrap"><input type="password" name="password_confirm" minlength="10" maxlength="72" required autocomplete="new-password"></span>
            </label>
        </div>
        <button type="submit" class="btn btn-primary btn-block"<?= $failures ? ' disabled' : '' ?>><?= icon('server') ?>完成安装并进入控制台</button>
        <p class="form-note">安装前请确保站点根目录指向 <code>public/</code>，且 <code>config/</code>、<code>storage/</code> 对 PHP 运行用户可写。</p>
    </form>
</section>
