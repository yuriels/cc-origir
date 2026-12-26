<?php
$siteName = $siteName ?? setting('site_name', CC_NAME);
$activeNav = $activeNav ?? '';
$isAdmin = class_exists(\Origir\CC\Auth::class) && is_installed() && \Origir\CC\Auth::check();
$stationEnabled = !is_installed() || setting_on('station_enabled', true);
$jsConfig = [
    'csrf' => is_installed() ? \Origir\CC\Csrf::token() : '',
    'routes' => ['home' => route_url('/'), 'docs' => route_url('/docs')],
];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="dark">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => $metaDescription ?? '']) ?>
</head>
<body class="site-body">
<?= partial('partials/icons') ?>
<a class="skip-link" href="#main">跳到主要内容</a>
<div class="cc-backdrop" aria-hidden="true"></div>
<header class="site-header">
    <a class="brand" href="<?= e(route_url('/')) ?>" aria-label="<?= e($siteName) ?> 首页"><?= brand_html('brand') ?></a>
    <nav class="site-nav" aria-label="主导航" data-site-nav>
        <a class="nav-link<?= $activeNav === 'home' ? ' is-active' : '' ?>" href="<?= e(route_url('/')) ?>">发布索引</a>
        <?php if ($stationEnabled): ?>
            <a class="nav-link<?= $activeNav === 'station' ? ' is-active' : '' ?>" href="<?= e(route_url('/station')) ?>">更新站</a>
        <?php endif; ?>
        <a class="nav-link<?= $activeNav === 'docs' ? ' is-active' : '' ?>" href="<?= e(route_url('/docs')) ?>">API 文档</a>
        <a class="nav-link" href="<?= e(route_url('/api/v1/health')) ?>" target="_blank" rel="noopener">节点状态</a>
        <a class="nav-link" href="<?= e($isAdmin ? route_url('/admin') : route_url('/admin/login')) ?>"><?= $isAdmin ? '控制台' : '管理登录' ?></a>
    </nav>
    <div class="header-tools">
        <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
            <span class="theme-icon-sun"><?= icon('sun') ?></span>
            <span class="theme-icon-moon"><?= icon('moon') ?></span>
        </button>
        <button type="button" class="icon-btn nav-toggle" data-nav-toggle aria-label="打开导航" aria-expanded="false"><?= icon('menu') ?></button>
    </div>
</header>

<main id="main" class="site-main">
    <?= $content ?>
</main>

<footer class="site-footer">
    <div class="footer-main">
        <div class="footer-brand">
            <?= brand_html('brand brand-footer') ?>
            <p>从 GitHub Releases 同步版本与附件，提供版本检测接口、下载镜像与 .sha256 校验文件。</p>
        </div>
        <div class="footer-cols">
            <div>
                <span class="footer-label">索引</span>
                <a href="<?= e(route_url('/')) ?>">发布索引</a>
                <?php if ($stationEnabled): ?>
                    <a href="<?= e(route_url('/station')) ?>">更新站</a>
                <?php endif; ?>
                <a href="<?= e(route_url('/docs')) ?>">API 文档</a>
                <a href="<?= e(route_url('/api/v1/health')) ?>">健康检查</a>
            </div>
            <div>
                <span class="footer-label">控制台</span>
                <a href="<?= e($isAdmin ? route_url('/admin') : route_url('/admin/login')) ?>"><?= $isAdmin ? '发布控制台' : '管理员登录' ?></a>
                <a href="<?= e(route_url('/api/v1/projects')) ?>">项目列表 API</a>
            </div>
            <div>
                <span class="footer-label">来源</span>
                <a href="https://github.com/" target="_blank" rel="noopener noreferrer"><?= icon('github') ?> GitHub Releases</a>
                <span class="footer-mono"><?= e(parse_url(base_url(), PHP_URL_HOST) ?: 'CC Relay') ?></span>
            </div>
        </div>
    </div>
    <div class="footer-bottom">
        <span>© <?= date('Y') ?> ORIGIR · CC — Release Relay</span>
        <span class="footer-mono">MIRRORED FROM GITHUB · SHA-256 CHECKSUMS</span>
    </div>
</footer>

<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.CC = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
</body>
</html>
