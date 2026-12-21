<?php
$siteName = $siteName ?? setting('site_name', CC_NAME);
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="dark">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => 'ORIGIR · CC']) ?>
</head>
<body class="auth-body">
<?= partial('partials/icons') ?>
<div class="cc-backdrop" aria-hidden="true"></div>
<header class="auth-top">
    <a class="brand" href="<?= e(is_installed() ? route_url('/') : install_url('/setup')) ?>"><?= brand_html('brand') ?></a>
    <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
        <span class="theme-icon-sun"><?= icon('sun') ?></span>
        <span class="theme-icon-moon"><?= icon('moon') ?></span>
    </button>
</header>
<main class="auth-main">
    <div class="flash-stack" aria-live="polite"><?= partial('partials/flashes') ?></div>
    <?= $content ?>
</main>
<script nonce="<?= e(csp_nonce()) ?>">window.CC = { csrf: <?= json_encode(\Origir\CC\Csrf::token()) ?>, routes: {} };</script>
<script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
</body>
</html>
