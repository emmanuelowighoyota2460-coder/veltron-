<?php
/**
 * @var array $user
 * @var array $service
 * @var array|null $action
 * @var array $required
 * @var string|null $reason
 * @var array $wallet
 * @var string $idempotencyKey
 * @var array $recentOrders
 */
$price = $service['pricing'];
$canOrder = $reason === null && $price['configured'] && $required !== [];
$inputType = static function (string $field): array {
    $lower = strtolower($field);
    if (str_contains($lower, 'email')) {
        return ['email', 'you@example.com'];
    }
    if (str_contains($lower, 'phone') || str_contains($lower, 'number') || str_contains($lower, 'msisdn')) {
        return ['tel', '+1 555 000 0000'];
    }
    if (str_contains($lower, 'url') || str_contains($lower, 'link')) {
        return ['url', 'https://'];
    }
    if (str_contains($lower, 'quantity') || str_contains($lower, 'amount') || str_contains($lower, 'count')) {
        return ['number', '1'];
    }
    return ['text', ''];
};
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1">
            <a class="link small" href="<?= e(url('/marketplace')) ?>"><i class="bi bi-arrow-left"></i> Marketplace</a>
            <span class="badge badge-muted"><?= e($service['category_name'] ?? 'Service') ?></span>
        </div>
        <h1><?= e($service['name']) ?></h1>
        <p><?= e($service['description'] ?? '') ?></p>
    </div>
    <div class="page-actions">
        <?php if ($price['configured']): ?>
            <span class="pill"><i class="bi bi-tag"></i> <?= e(money((int) $price['customer_minor'])) ?></span>
        <?php endif; ?>
        <span class="badge <?= $service['is_available'] ? 'badge-success' : 'badge-danger' ?>">
            <?= $service['is_available'] ? 'Available' : 'Unavailable' ?>
        </span>
    </div>
</div>

<?php if ($reason !== null): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i><div><?= e($reason) ?></div></div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:1.25fr 1fr;gap:18px;align-items:start;">
    <div class="card card-pad">
        <h3 style="font-size:1.08rem;">Order details</h3>
        <p class="small muted">Complete the fields the provider requires to fulfil this service.</p>

        <form method="post" action="<?= e(url('/marketplace/' . $service['slug'] . '/purchase')) ?>" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="idempotency_key" value="<?= e($idempotencyKey) ?>">
            <?php if ($action !== null): ?>
                <input type="hidden" name="action" value="<?= e((string) ($action['path'] ?? '')) ?>">
            <?php endif; ?>

            <?php if ($required === []): ?>
                <div class="notice"><i class="bi bi-info-circle"></i><span>This service does not expose any order fields in the provider catalogue, so it cannot be ordered from the platform yet.</span></div>
            <?php else: ?>
                <?php foreach ($required as $field): ?>
                    <?php [$type, $placeholder] = $inputType((string) $field); ?>
                    <div class="field">
                        <label class="label" for="f-<?= e($field) ?>">
                            <?= e(ucwords(str_replace(['_', '-'], ' ', (string) $field))) ?> <span class="req">*</span>
                        </label>
                        <?php if (str_contains(strtolower((string) $field), 'note') || str_contains(strtolower((string) $field), 'message')): ?>
                            <textarea class="textarea" id="f-<?= e($field) ?>" name="<?= e($field) ?>" required rows="3"><?= e(old((string) $field)) ?></textarea>
                        <?php else: ?>
                            <input class="input" type="<?= e($type) ?>" id="f-<?= e($field) ?>" name="<?= e($field) ?>"
                                   value="<?= e(old((string) $field)) ?>" placeholder="<?= e($placeholder) ?>" required
                                   <?= $type === 'number' ? 'min="1" step="1"' : '' ?>>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>

            <div class="divider"></div>

            <div class="between mb-2">
                <div>
                    <div class="stat-label">Order total</div>
                    <div class="stat-value" style="font-size:1.25rem;">
                        <?= $price['configured'] ? e(money((int) $price['customer_minor'])) : 'Pricing unavailable' ?>
                    </div>
                </div>
                <div class="text-right">
                    <div class="stat-label">Available balance</div>
                    <div class="strong"><?= e(money((int) $wallet['available_minor'])) ?></div>
                </div>
            </div>

            <?php if ($price['configured'] && (int) $price['customer_minor'] > (int) $wallet['available_minor']): ?>
                <div class="alert alert-warning"><i class="bi bi-wallet2"></i><div>Your available balance is lower than this order total. <a class="link" href="<?= e(url('/add-funds')) ?>">Add funds</a> first.</div></div>
            <?php endif; ?>

            <button class="btn btn-primary btn-block btn-lg" type="submit" <?= $canOrder ? '' : 'disabled' ?>>
                <i class="bi bi-shield-lock"></i> Confirm and pay from wallet
            </button>
            <p class="tiny muted center mt-2 mb-0">
                Funds are held in escrow before the provider is contacted. A failed order is refunded automatically.
            </p>
        </form>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Service information</h3><p class="card-sub">From the live provider catalogue</p></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Provider slug</span></div><div class="list-side"><strong class="mono"><?= e($service['provider_slug']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>In platform plan</span></div><div class="list-side"><?= (int) $service['in_plan'] === 1 ? status_badge('included') : status_badge('not_in_plan') ?></div></div>
                    <div class="list-row"><div class="list-main"><span>Provider availability</span></div><div class="list-side"><?= (int) $service['available'] === 1 ? status_badge('active') : status_badge('unavailable') ?></div></div>
                    <div class="list-row"><div class="list-main"><span>Key scope granted</span></div><div class="list-side"><?= (int) $service['key_has_scope'] === 1 ? status_badge('active') : status_badge('missing') ?></div></div>
                    <?php if ((float) $service['discount_pct'] > 0): ?>
                        <div class="list-row"><div class="list-main"><span>Plan discount</span></div><div class="list-side"><strong><?= e(number_format((float) $service['discount_pct'], 1)) ?>%</strong></div></div>
                    <?php endif; ?>
                    <div class="list-row"><div class="list-main"><span>Last synced</span></div><div class="list-side"><strong class="small"><?= e(dt($service['last_synced_at'])) ?></strong></div></div>
                </div>
                <?php if ($service['scopes_list'] !== []): ?>
                    <div class="chip-list mt-2">
                        <?php foreach ($service['scopes_list'] as $scope): ?><span class="chip mono tiny"><?= e((string) $scope) ?></span><?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Your recent orders</h3><p class="card-sub">For this service</p></div></div>
            <div class="card-body">
                <?php if ($recentOrders === []): ?>
                    <p class="small muted mb-0">You have not ordered this service yet.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($recentOrders as $order): ?>
                            <a class="list-row" href="<?= e(url('/orders/' . $order['id'])) ?>" style="color:inherit;">
                                <div class="list-main"><strong class="mono">#<?= (int) $order['id'] ?></strong><span><?= e(dt($order['created_at'], 'd M Y H:i')) ?></span></div>
                                <div class="list-side"><strong><?= e(money((int) $order['amount_minor'])) ?></strong><?= status_badge((string) $order['status']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
