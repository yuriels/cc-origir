<?php
/** @var array<int, array<string, mixed>> $logs */
$logStatus = [
    'ok' => ['成功', 'status-verified', 'check'],
    'skipped' => ['无变化', 'status-pending', 'clock'],
    'partial' => ['部分异常', 'status-warn', 'alert'],
    'error' => ['失败', 'status-error', 'alert'],
];
?>
<section class="panel">
    <div class="panel-head">
        <div>
            <span class="eyebrow">SYNC LOG</span>
            <h2>同步与校验记录</h2>
            <p>保留最近 150 条记录。定时任务与手动同步的结果都会记录在这里。</p>
        </div>
        <a class="btn btn-ghost btn-sm" href="<?= e(route_url('/admin')) ?>"><?= icon('arrow-left') ?>返回控制台</a>
    </div>
    <?php if ($logs === []): ?>
        <div class="empty-state empty-state-compact">
            <span class="empty-icon"><?= icon('list') ?></span>
            <h3>暂无日志</h3>
            <p>同步或校验项目后，结果会显示在这里。</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table log-table">
                <thead>
                    <tr>
                        <th>时间</th>
                        <th>项目</th>
                        <th>状态</th>
                        <th>详情</th>
                        <th>版本</th>
                        <th>文件</th>
                        <th>流量</th>
                        <th>耗时</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($logs as $log): ?>
                        <?php
                        $st = (string) $log['status'];
                        [$label, $cls, $ico] = $logStatus[$st] ?? [$st, 'status-pending', 'clock'];
                        $hasProject = !empty($log['project_id']) && !empty($log['project_name']);
                        ?>
                        <tr>
                            <td class="nowrap mono-cell" title="<?= e((string) $log['created_at']) ?>"><?= e(format_datetime((string) $log['created_at'])) ?></td>
                            <td class="nowrap">
                                <?php if ($hasProject): ?>
                                    <a class="text-link" href="<?= e(route_url('/admin/projects/' . (int) $log['project_id'])) ?>"><?= e($log['project_name']) ?></a>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="status-badge <?= e($cls) ?>"><?= icon($ico) ?><?= e($label) ?></span></td>
                            <td class="log-message"><?= e($log['message'] !== '' ? $log['message'] : '—') ?></td>
                            <td class="mono-cell"><?= e((string) (int) $log['releases_count']) ?></td>
                            <td class="mono-cell"><?= e((string) (int) $log['assets_count']) ?></td>
                            <td class="mono-cell nowrap"><?= e(format_bytes((int) $log['bytes'])) ?></td>
                            <td class="mono-cell nowrap"><?= e(number_format(((int) $log['duration_ms']) / 1000, 1)) ?>s</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
