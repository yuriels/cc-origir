<?php foreach (pull_flashes() as $flash): ?>
    <div class="flash flash-<?= e($flash['type'] ?? 'info') ?>" role="status">
        <?= icon(($flash['type'] ?? '') === 'error' ? 'alert' : (($flash['type'] ?? '') === 'success' ? 'check' : 'info')) ?>
        <span><?= e($flash['message'] ?? '') ?></span>
        <button type="button" class="flash-close" data-dismiss="flash" aria-label="关闭提示"><?= icon('x') ?></button>
    </div>
<?php endforeach; ?>
