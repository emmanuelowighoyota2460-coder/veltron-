<?php
/**
 * @var array $user
 * @var array $order
 * @var array $history
 * @var array $items
 * @var array $response
 * @var array|null $refund
 */
$sensitiveKeys = ['code', 'password', 'token', 'api_key', 'secret', 'otp'];
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1">
            <a class="link small" href="<?= e(url('/orders')) ?>"><i class="bi bi-arrow-left"></i> My orders</a>
        </div>
        <h1>Order #<?= (int) $order['id'] ?></h1>
        <p class="mono small"><?= e($order['uuid']) ?></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) $order['status']) ?>
        <?php if (!in_array($order['status'], ['completed', 'failed', 'refunded'], true)): ?>
            <a class="btn btn-outline" href="<?= e(url('/support')) ?>"><i class="bi bi-life-preserver"></i> Get help</a>
        <?php endif; ?>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.25fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Order summary</h3><p class="card-sub">Charged from your wallet on confirmation</p></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Service</span></div><div class="list-side"><strong><?= e($order['service_name']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Amount charged</span></div><div class="list-side"><strong><?= e(money((int) $order['amount_minor'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Currency</span></div><div class="list-side"><strong><?= e($order['currency']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Provider order reference</span></div><div class="list-side"><strong class="mono"><?= e($order['provider_order_id'] ?: 'Pending') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Created</span></div><div class="list-side"><strong><?= e(dt($order['created_at'])) ?></strong></div></div>
                    <?php if (!empty($order['completed_at'])): ?>
                        <div class="list-row"><div class="list-main"><span>Completed</span></div><div class="list-side"><strong><?= e(dt($order['completed_at'])) ?></strong></div></div>
                    <?php endif; ?>
                </div>

                <?php if (!empty($order['error_message'])): ?>
                    <div class="alert alert-danger mb-0 mt-2"><i class="bi bi-exclamation-octagon"></i><div>
                        <strong><?= e((string) ($order['error_code'] ?? 'Order failed')) ?></strong><br>
                        <?= e($order['error_message']) ?>
                    </div></div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Status history</h3><p class="card-sub">Recorded server-side</p></div></div>
            <div class="card-body">
                <?php if ($history === []): ?>
                    <p class="small muted mb-0">No status history recorded.</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $index => $event): ?>
                            <div class="tick <?= $index === count($history) - 1 ? 'active' : 'done' ?>">
                                <strong><?= e(ucfirst((string) $event['to_status'])) ?></strong>
                                <span><?= e(dt($event['created_at'])) ?> &middot; <?= e($event['actor']) ?></span>
                                <?php if (!empty($event['note'])): ?><div class="small muted"><?= e($event['note']) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($response)): ?>
            <div class="card">
                <div class="card-head"><div><h3 class="card-title">Provider response</h3><p class="card-sub">Credential fields are masked</p></div></div>
                <div class="card-body">
                    <div class="code-block"><?php
                        $safe = [];
                        foreach ($response as $key => $value) {
                            $redact = false;
                            foreach ($sensitiveKeys as $needle) {
                                if (str_contains(strtolower((string) $key), $needle)) { $redact = true; break; }
                            }
                            $safe[$key] = $redact ? '••••••' : $value;
                        }
                        echo e(json_encode($safe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}');
                    ?></div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Order inputs</h3><p class="card-sub">Data submitted to the provider</p></div></div>
            <div class="card-body">
                <?php if ($items === []): ?>
                    <p class="small muted mb-0">No additional inputs were required.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($items as $item): ?>
                            <div class="list-row">
                                <div class="list-main"><span><?= e(ucwords(str_replace('_', ' ', (string) $item['label']))) ?></span></div>
                                <div class="list-side"><strong class="small"><?= e(mb_strimwidth((string) ($item['value'] ?? '—'), 0, 48, '…')) ?></strong></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($refund !== null): ?>
            <div class="card mb-2">
                <div class="card-head"><div><h3 class="card-title">Refund</h3><p class="card-sub">Returned to your wallet</p></div></div>
                <div class="card-body">
                    <div class="list">
                        <div class="list-row"><div class="list-main"><span>Amount</span></div><div class="list-side"><strong class="amount-in"><?= e(money((int) $refund['amount_minor'])) ?></strong></div></div>
                        <div class="list-row"><div class="list-main"><span>Status</span></div><div class="list-side"><?= status_badge((string) $refund['status']) ?></div></div>
                        <div class="list-row"><div class="list-main"><span>Reason</span></div><div class="list-side"><strong class="small"><?= e($refund['reason'] ?? 'Provider failure') ?></strong></div></div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="notice"><i class="bi bi-shield-check"></i><span>Never share credentials shown in the provider response with anyone. Veltron support will never ask for them.</span></div>
    </div>
</div>
