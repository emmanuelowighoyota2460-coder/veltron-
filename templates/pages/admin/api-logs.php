<?php
/**
 * @var array $logs
 * @var int $page
 * @var int $pages
 * @var int $total
 */
?>
<div class="page-head">
    <div>
        <h1>API logs</h1>
        <p><?= number_format($total) ?> outbound provider request(s) recorded.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/admin/api')) ?>">API management</a></div>
</div>

<div class="card">
    <?php if ($logs === []): ?>
        <div class="empty"><div class="ei"><i class="bi bi-plug"></i></div><h4>No API calls yet</h4><p>Provider requests are logged automatically once the API is configured.</p></div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Time</th><th>Method</th><th>Endpoint</th><th>Status</th><th>Duration</th><th>Request ID</th><th>Error</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="nowrap"><?= e(dt($log['created_at'], 'd M Y H:i:s')) ?></td>
                        <td><span class="badge badge-muted"><?= e($log['method']) ?></span></td>
                        <td class="mono tiny"><?= e($log['endpoint']) ?></td>
                        <td>
                            <span class="badge <?= (int) $log['status_code'] >= 500 ? 'badge-danger' : ((int) $log['status_code'] >= 400 ? 'badge-warning' : 'badge-success') ?>">
                                <?= (int) $log['status_code'] ?>
                            </span>
                        </td>
                        <td class="mono tiny"><?= (int) $log['duration_ms'] ?> ms</td>
                        <td class="mono tiny"><?= e((string) ($log['request_id'] ?? '—')) ?></td>
                        <td class="cell-sub"><?= e((string) ($log['error_code'] ?? '')) ?><?= $log['message'] ? ' · ' . e(mb_strimwidth((string) $log['message'], 0, 40, '…')) : '' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\View::partial('pagination', ['page' => $page, 'pages' => $pages, 'base' => '/admin/api/logs']) ?>
    <?php endif; ?>
</div>
