<?php
/**
 * @var array $events
 * @var array $counts
 * @var bool $configured
 */
?>
<div class="page-head">
    <div>
        <h1>Webhooks</h1>
        <p>Every inbound provider event is signature-verified before processing. Replays are rejected by event ID.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/admin/settings')) ?>">Secrets &amp; settings</a>
    </div>
</div>

<?php if (!$configured): ?>
    <div class="alert alert-warning">
        <i class="bi bi-exclamation-triangle"></i>
        <div><strong>Signing secret not configured.</strong> Set <span class="mono">TUDOWEBS_WEBHOOK_SECRET</span> in the environment to the secret shown on the provider webhook endpoint. Until then every webhook is rejected.</div>
    </div>
<?php endif; ?>

<div class="stat-grid mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Processed</span><span class="stat-icon green"><i class="bi bi-check2-circle"></i></span></div>
        <div class="stat-value"><?= (int) ($counts['processed'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Failed</span><span class="stat-icon red"><i class="bi bi-x-circle"></i></span></div>
        <div class="stat-value"><?= (int) ($counts['failed'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Ignored</span><span class="stat-icon amber"><i class="bi bi-slash-circle"></i></span></div>
        <div class="stat-value"><?= (int) ($counts['ignored'] ?? 0) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Endpoint</span><span class="stat-icon blue"><i class="bi bi-link-45deg"></i></span></div>
        <div class="stat-value" style="font-size:.9rem;word-break:break-all;"><?= e(url('/webhooks/tudowebs')) ?></div>
    </div>
</div>

<div class="card">
    <div class="card-head"><div><h3 class="card-title">Event log</h3><p class="card-sub">Latest 60 events</p></div></div>
    <div class="card-body">
        <?php if ($events === []): ?>
            <div class="empty" style="padding:26px 10px;"><div class="ei"><i class="bi bi-broadcast"></i></div><h4>No webhook events</h4><p>Register the endpoint above in the provider dashboard to start receiving order and wallet events.</p></div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Event</th><th>Provider event ID</th><th>Signature</th><th>Status</th><th>Received</th><th>Error</th></tr></thead>
                    <tbody>
                    <?php foreach ($events as $event): ?>
                        <tr>
                            <td class="cell-main mono small"><?= e($event['event']) ?></td>
                            <td class="mono tiny"><?= e($event['event_id']) ?></td>
                            <td><?= (int) $event['signature_valid'] === 1 ? status_badge('verified') : status_badge('invalid') ?></td>
                            <td><?= status_badge((string) $event['status']) ?></td>
                            <td class="nowrap"><?= e(dt($event['received_at'], 'd M Y H:i')) ?></td>
                            <td class="cell-sub"><?= e(mb_strimwidth((string) ($event['error'] ?? '—'), 0, 40, '…')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="notice mt-2"><i class="bi bi-shield-check"></i><span>Signature = HMAC-SHA256(secret, timestamp + "." + raw body). Timestamps older than a few minutes are rejected to prevent replay attacks.</span></div>
