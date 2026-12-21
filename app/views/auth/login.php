<?php $error = $error ?? null; ?>
<section class="auth-card">
    <div class="auth-card-head">
        <span class="eyebrow">ADMIN // ACCESS</span>
        <h1>发布控制台登录</h1>
        <p>管理同步的 GitHub 仓库、触发同步与校验，并查看全部镜像资产。</p>
    </div>
    <?php if ($error): ?>
        <div class="callout callout-error callout-inline"><?= icon('alert') ?><span><?= e($error) ?></span></div>
    <?php endif; ?>
    <form method="post" action="<?= e(route_url('/admin/login')) ?>" class="form-stack">
        <?= \Origir\CC\Csrf::field() ?>
        <label class="field">
            <span class="field-label">管理员用户名</span>
            <span class="input-wrap"><?= icon('user') ?><input type="text" name="username" value="<?= e($username ?? '') ?>" required autocomplete="username" autofocus></span>
        </label>
        <label class="field">
            <span class="field-label">密码</span>
            <span class="input-wrap"><?= icon('lock') ?><input type="password" name="password" required autocomplete="current-password"></span>
        </label>
        <button type="submit" class="btn btn-primary btn-block"><?= icon('arrow-right') ?>登录控制台</button>
    </form>
    <div class="auth-card-foot">
        <a href="<?= e(route_url('/')) ?>" class="text-link"><?= icon('arrow-left') ?>返回发布索引</a>
        <a href="<?= e(route_url('/docs')) ?>" class="text-link">查看 API 文档</a>
    </div>
</section>
