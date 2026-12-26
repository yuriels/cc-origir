<?php
$siteName = $siteName ?? setting('site_name', CC_NAME);
$activeNav = $activeNav ?? 'dashboard';
$admin = $admin ?? (\Origir\CC\Auth::admin() ?? ['username' => 'admin']);
$initial = mb_strtoupper(mb_substr((string) ($admin['username'] ?? 'A'), 0, 1, 'UTF-8'), 'UTF-8');
$jsConfig = [
    'csrf' => \Origir\CC\Csrf::token(),
    'routes' => ['dashboard' => route_url('/admin')],
];
$navItems = [
    ['key' => 'dashboard', 'label' => '发布控制台', 'href' => route_url('/admin'), 'icon' => 'activity'],
    ['key' => 'sources', 'label' => '更新源', 'href' => route_url('/admin/sources'), 'icon' => 'link'],
    ['key' => 'station', 'label' => '本站更新源', 'href' => route_url('/admin/station'), 'icon' => 'server'],
    ['key' => 'logs', 'label' => '同步日志', 'href' => route_url('/admin/logs'), 'icon' => 'list'],
    ['key' => 'settings', 'label' => '系统设置', 'href' => route_url('/admin/settings'), 'icon' => 'settings'],
    ['key' => 'system', 'label' => '系统更新', 'href' => route_url('/admin/system'), 'icon' => 'refresh'],
];
$topbarTitles = [
    'dashboard' => ['发布控制台', '同步 GitHub Releases 与更新源，记录文件大小与 SHA-256，并提供镜像下载。'],
    'sources' => ['更新源', '添加其他 ORIGIR · CC 更新站作为上游，导入并同步其项目与安装包。'],
    'station' => ['本站更新源', '管理本站作为更新源服务的开关、名称、访问令牌与接入信息。'],
    'logs' => ['同步日志', '查看全部同步、校验与错误记录。'],
    'settings' => ['系统设置', '站点地址、GitHub Token、同步参数、定时同步与管理员密码。'],
    'system' => ['系统更新', '检查 cc-origir 新版本并进行在线更新，保留 config/ 与 storage/。'],
];
$topbar = $topbarTitles[$activeNav] ?? $topbarTitles['dashboard'];
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="dark">
<head>
    <?= partial('partials/head', ['pageTitle' => $pageTitle ?? ('发布控制台 · ' . $siteName), 'metaDescription' => 'ORIGIR · CC 管理控制台']) ?>
</head>
<body class="admin-body">
<?= partial('partials/icons') ?>
<a class="skip-link" href="#admin-main">跳到主要内容</a>
<div class="cc-backdrop" aria-hidden="true"></div>
<div class="admin-shell">
    <aside class="admin-side">
        <a class="brand admin-brand" href="<?= e(route_url('/admin')) ?>"><?= brand_html('brand') ?></a>
        <span class="admin-side-label">PUBLISH CONSOLE</span>
        <nav class="admin-nav" aria-label="控制台导航">
            <?php foreach ($navItems as $item): ?>
                <a class="admin-nav-item<?= $activeNav === $item['key'] ? ' is-active' : '' ?>" href="<?= e($item['href']) ?>">
                    <?= icon($item['icon']) ?><span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
            <a class="admin-nav-item" href="<?= e(route_url('/')) ?>" target="_blank" rel="noopener">
                <?= icon('external') ?><span>查看公开站</span>
            </a>
        </nav>
        <div class="admin-side-foot">
            <div class="admin-user">
                <span class="avatar" aria-hidden="true"><?= e($initial) ?></span>
                <div>
                    <strong><?= e($admin['username'] ?? 'admin') ?></strong>
                    <span>管理员</span>
                </div>
            </div>
            <div class="admin-user-actions">
                <button type="button" class="icon-btn theme-toggle" data-theme-toggle aria-label="切换深浅色" title="切换深浅色">
                    <span class="theme-icon-sun"><?= icon('sun') ?></span>
                    <span class="theme-icon-moon"><?= icon('moon') ?></span>
                </button>
                <form method="post" action="<?= e(route_url('/admin/logout')) ?>">
                    <?= \Origir\CC\Csrf::field() ?>
                    <button type="submit" class="icon-btn" aria-label="退出登录" title="退出登录"><?= icon('logout') ?></button>
                </form>
            </div>
        </div>
    </aside>

    <main class="admin-main" id="admin-main">
        <header class="admin-topbar">
            <div>
                <h1><?= e($topbarTitle ?? $topbar[0]) ?></h1>
                <p><?= e($topbarSubtitle ?? $topbar[1]) ?></p>
            </div>
            <div class="admin-topbar-actions">
                <button type="button" class="icon-btn nav-toggle admin-nav-toggle" data-admin-nav-toggle aria-label="打开菜单" aria-expanded="false"><?= icon('menu') ?></button>
            </div>
        </header>
        <div class="flash-stack" aria-live="polite"><?= partial('partials/flashes') ?></div>
        <div class="admin-content"><?= $content ?></div>
    </main>
</div>
<div id="toast-stack" class="toast-stack" aria-live="polite"></div>
<script nonce="<?= e(csp_nonce()) ?>">window.CC = <?= json_encode($jsConfig, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<script src="<?= e(asset_url('js/app.js')) ?>" defer></script>
</body>
</html>
