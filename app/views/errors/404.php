<section class="error-page">
    <span class="error-code">404</span>
    <h1>页面不存在</h1>
    <p>你访问的地址没有对应的页面。</p>
    <div class="hero-actions">
        <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/setup')) ?>"><?= icon('arrow-left') ?>返回首页</a>
    </div>
</section>
