<?php
/**
 * @var array $order
 * @var array $history
 * @var array $items
 * @var array $refunds
 * @var array|null $requestPayload
 * @var array|null $responsePayload
 */
$mask = static function (array|null $payload): string {
    if ($payload === null) {
        return '{}';
    }
    $sensitive = ['code', 'password', 'token', 'secret', 'api_key', 'otp'];
    $safe = [];
    foreach ($payload as $key => $value) {
        $redact = false;
        foreach ($sensitive as $needle) {
            if (str_contains(strtolower((string) $key), $needle)) { $redact = true; break; }
        }
        $safe[$key] = $redact ? '••••••' : $value;
    }
    return json_encode($safe, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
};
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1"><a class="link small" href="<?= e(url('/admin/orders')) ?>"><i class="bi bi-arrow-left"></i> Orders</a></div>
        <h1>Order #<?= (int) $order['id'] ?></h1>
        <p><?= e($order['name']) ?> &middot; <span class="mono"><?= e($order['email']) ?></span></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) $order['status']) ?>
        <a class="btn btn-outline" href="<?= e(url('/admin/users/' . $order['user_id'])) ?>"><i class="bi bi-person"></i> Customer</a>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.2fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Order</h3><p class="card-sub mono"><?= e($order['uuid']) ?></p></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Service</span></div><div class="list-side"><strong><?= e($order['service_name']) ?> <span class="mono cell-sub">(<?= e($order['service_slug']) ?>)</span></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Action</span></div><div class="list-side"><strong class="mono small"><?= e($order['action']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Amount charged</span></div><div class="list-side"><strong><?= e(money((int) $order['amount_minor'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Provider cost</span></div><div class="list-side"><strong><?= e(money((int) $order['provider_cost_minor'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Margin</span></div><div class="list-side"><strong><?= e(money((int) $order['amount_minor'] - (int) $order['provider_cost_minor'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Provider order ID</span></div><div class="list-side"><strong class="mono small"><?= e($order['provider_order_id'] ?: '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Idempotency key</span></div><div class="list-side"><strong class="mono tiny"><?= e($order['idempotency_key']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Created</span></div><div class="list-side"><strong><?= e(dt($order['created_at'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Completed</span></div><div class="list-side"><strong><?= e(dt($order['completed_at'])) ?></strong></div></div>
                </div>

                <?php if (!empty($order['error_code']) || !empty($order['error_message'])): ?>
                    <div class="alert alert-danger mt-2 mb-0">
                        <i class="bi bi-exclamation-octagon"></i>
                        <div><strong><?= e((string) $order['error_code']) ?></strong><br><?= e((string) $order['error_message']) ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Request payload</h3><p class="card-sub">Sensitive fields masked</p></div></div>
            <div class="card-body"><div class="code-block"><?= e($mask($requestPayload)) ?></div></div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Provider response</h3><p class="card-sub">As received from the API</p></div></div>
            <div class="card-body"><div class="code-block"><?= e($mask($responsePayload)) ?></div></div>
        </div>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Timeline</h3><p class="card-sub">Status transitions</p></div></div>
            <div class="card-body">
                <?php if ($history === []): ?>
                    <p class="small muted mb-0">No history recorded.</p>
                <?php else: ?>
                    <div class="timeline">
                        <?php foreach ($history as $index => $event): ?>
                            <div class="tick <?= $index === count($history) - 1 ? 'active' : 'done' ?>">
                                <strong><?= e($event['from_status'] ? $event['from_status'] . ' → ' : '') ?><?= e($event['to_status']) ?></strong>
                                <span><?= e(dt($event['created_at'])) ?> &middot; <?= e($event['actor']) ?></span>
                                <?php if (!empty($event['note'])): ?><div class="small muted"><?= e($event['note']) ?></div><?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Inputs</h3><p class="card-sub">Customer-supplied values</p></div></div>
            <div class="card-body">
                <?php if ($items === []): ?>
                    <p class="small muted mb-0">No inputs recorded.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($items as $item): ?>
                            <div class="list-row">
                                <div class="list-main"><span><?= e(ucwords(str_replace('_', ' ', (string) $item['label']))) ?></span></div>
                                <div class="list-side"><strong class="small"><?= e(mb_strimwidth((string) ($item['value'] ?? '—'), 0, 60, '…')) ?></strong></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Refunds</h3><p class="card-sub">Ledger reversals</p></div></div>
            <div class="card-body">
                <?php if ($refunds === []): ?>
                    <p class="small muted mb-0">No refunds recorded for this order.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($refunds as $refund): ?>
                            <div class="list-row">
                                <div class="list-main"><strong><?= e(money((int) $refund['amount_minor'])) ?></strong><span><?= e($refund['reason'] ?? '') ?></span></div>
                                <div class="list-side"><?= status_badge((string) $refund['status']) ?><span><?= e(dt($refund['created_at'], 'd M Y')) ?></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
