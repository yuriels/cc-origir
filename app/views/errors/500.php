<section class="error-page">
    <span class="error-code">500</span>
    <h1>服务器内部错误</h1>
    <p>请求处理失败，错误已写入日志。请稍后重试；如果问题持续，请检查 <code>storage/logs/app.log</code>。</p>
    <?php if (!empty($detail)): ?>
        <div class="code-inline-block"><code><?= e($detail) ?></code></div>
    <?php endif; ?>
    <div class="hero-actions">
        <a class="btn btn-primary" href="<?= e(is_installed() ? route_url('/') : install_url('/setup')) ?>"><?= icon('arrow-left') ?>返回首页</a>
    </div>
</section>
