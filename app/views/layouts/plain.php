<?php $siteName = $siteName ?? setting('site_name', CC_NAME); ?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="dark">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? $siteName, 'metaDescription' => 'ORIGIR · CC']) ?>
</head>
<body class="plain-body">
<?= partial('partials/icons') ?>
<main class="plain-main">
    <?= $content ?>
</main>
<script nonce="<?= e(csp_nonce()) ?>">window.CC = { csrf: '', routes: {} };</script>
<script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
</body>
</html>
