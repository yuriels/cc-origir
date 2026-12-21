<div class="page-shell">
    <section class="error-page">
        <span class="error-code">404</span>
        <h1>这一页不在发布索引里</h1>
        <p>链接可能已经失效，或者对应项目尚未启用。返回首页查看全部已同步的项目与版本，或直接阅读 API 文档。</p>
        <div class="hero-actions">
            <a class="btn btn-primary" href="<?= e(route_url('/')) ?>"><?= icon('arrow-left') ?>返回发布索引</a>
            <a class="btn btn-ghost" href="<?= e(route_url('/docs')) ?>"><?= icon('terminal') ?>API 文档</a>
        </div>
    </section>
</div>
