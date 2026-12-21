<?php
$siteName = setting('site_name', CC_NAME);
$pageTitle = $pageTitle ?? $siteName;
$metaDescription = $metaDescription ?? (string) setting('site_description', '面向国内网络环境的 GitHub Releases 更新检测与校验节点。');
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($metaDescription) ?>">
<meta name="theme-color" content="#0B0C0D">
<link rel="icon" href="<?= e(asset_url('favicon.svg')) ?>" type="image/svg+xml">
<link rel="preload" href="<?= e(asset_url('fonts/space-grotesk-var-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="<?= e(asset_url('fonts/jetbrains-mono-var-latin.woff2')) ?>" as="font" type="font/woff2" crossorigin>
<script nonce="<?= e(csp_nonce()) ?>">
(function () {
    try {
        var stored = localStorage.getItem('origir-cc-theme');
        var theme = stored || (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark');
        document.documentElement.dataset.theme = theme === 'light' ? 'light' : 'dark';
    } catch (err) {
        document.documentElement.dataset.theme = 'dark';
    }
})();
</script>
<link rel="stylesheet" href="<?= e(asset_url('css/style.css')) ?>">
