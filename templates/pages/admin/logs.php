<?php
/**
 * @var array $logs
 * @var array $apiLogs
 * @var array $pagination
 */
?>
<div class="page-head">
    <div>
        <h1>Security &amp; audit logs</h1>
        <p>Every privileged action is recorded with the actor, IP address and metadata.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/admin/api/logs')) ?>">Full API log</a>
        <a class="btn btn-outline" href="<?= e(url('/admin/webhooks')) ?>">Webhooks</a>
    </div>
</div>

<div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Audit trail</h3><p class="card-sub">Administrative and security events</p></div></div>
        <div class="card-body">
            <?php if ($logs === []): ?>
                <p class="small muted mb-0">No audit entries yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($logs as $log): ?>
                        <div class="list-row" style="align-items:flex-start;">
                            <span class="ic"><i class="bi bi-journal-text"></i></span>
                            <div class="list-main">
                                <strong class="mono small"><?= e($log['action']) ?></strong>
                                <span><?= e($log['name'] ?? 'System') ?> · <?= e((string) ($log['entity'] ?? '')) ?><?= $log['entity_id'] !== null ? ' #' . e((string) $log['entity_id']) : '' ?></span>
                                <span class="tiny muted"><?= e(dt($log['created_at'])) ?> · <?= e((string) ($log['ip_address'] ?? '—')) ?></span>
                                <?php if (!empty($log['meta'])): ?>
                                    <div class="code-block mt-1" style="max-height:100px;"><?= e(mb_strimwidth((string) $log['meta'], 0, 260, '…')) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?= \App\Core\View::partial('pagination', ['pagination' => $pagination]) ?>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">API activity</h3><p class="card-sub">Latest 20 provider calls</p></div></div>
        <div class="card-body">
            <?php if ($apiLogs === []): ?>
                <p class="small muted mb-0">No API calls logged yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($apiLogs as $call): ?>
                        <div class="list-row">
                            <span class="ic <?= (int) $call['status_code'] >= 400 ? 'out' : 'in' ?>"><i class="bi bi-plug"></i></span>
                            <div class="list-main">
                                <strong class="mono small"><?= e($call['method']) ?> <?= e($call['endpoint']) ?></strong>
                                <span><?= (int) $call['status_code'] ?> · <?= (int) $call['duration_ms'] ?>ms<?= $call['error_code'] ? ' · ' . e((string) $call['error_code']) : '' ?></span>
                            </div>
                            <div class="list-side"><span><?= e(dt($call['created_at'], 'd M H:i')) ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
