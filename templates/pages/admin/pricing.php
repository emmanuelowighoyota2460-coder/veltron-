<?php
/**
 * @var array $services
 * @var float $defaultMargin
 */
?>
<div class="page-head">
    <div>
        <h1>Pricing &amp; margins</h1>
        <p>Customer price = provider cost − plan discount + margin % + fixed fee. Prices are never taken from the browser.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/admin/services')) ?>">Services</a>
        <a class="btn btn-outline" href="<?= e(url('/admin/api')) ?>">API plan</a>
    </div>
</div>

<div class="notice mb-3">
    <i class="bi bi-info-circle"></i>
    <span>Default margin for new services is <strong><?= e(number_format($defaultMargin, 2)) ?>%</strong>. Cost is entered per service from the provider's published price. Changes apply to future orders only.</span>
</div>

<?php if ($services === []): ?>
    <div class="card card-pad"><div class="empty"><div class="ei"><i class="bi bi-tags"></i></div><h4>No services to price</h4><p>Synchronise the provider catalogue first, then set a cost and margin for each service.</p><a class="btn btn-primary" href="<?= e(url('/admin/api')) ?>">Open API management</a></div></div>
<?php else: ?>
    <div class="grid grid-2">
        <?php foreach ($services as $service): ?>
            <?php $pricing = $service['pricing']; ?>
            <div class="card card-pad">
                <div class="between mb-2">
                    <div>
                        <h3 style="font-size:1rem;margin-bottom:2px;"><?= e($service['name']) ?></h3>
                        <p class="tiny muted mb-0 mono"><?= e($service['provider_slug']) ?> · <?= e($service['category_name'] ?? 'Uncategorised') ?></p>
                    </div>
                    <span class="badge <?= $pricing['configured'] ? 'badge-success' : 'badge-warning' ?>">
                        <?= $pricing['configured'] ? 'Priced' : 'Not priced' ?>
                    </span>
                </div>

                <div class="grid grid-3" style="gap:8px;margin-bottom:14px;">
                    <div><div class="tiny muted">Provider cost</div><div class="strong mono"><?= e(money((int) $pricing['cost_minor'])) ?></div></div>
                    <div><div class="tiny muted">Discount</div><div class="strong mono"><?= e(number_format((float) $pricing['discount_pct'], 1)) ?>%</div></div>
                    <div><div class="tiny muted">Customer price</div><div class="strong mono"><?= e(money((int) $pricing['customer_minor'])) ?></div></div>
                </div>

                <form method="post" action="<?= e(url('/admin/pricing/' . $service['id'])) ?>">
                    <?= csrf_field() ?>
                    <div class="grid grid-3" style="gap:8px;">
                        <div class="field" style="margin-bottom:8px;">
                            <label class="label" for="cost-<?= (int) $service['id'] ?>">Cost (USD)</label>
                            <input class="input" type="number" step="0.01" min="0" id="cost-<?= (int) $service['id'] ?>" name="cost"
                                   value="<?= e(number_format((int) $pricing['cost_minor'] / 100, 2, '.', '')) ?>" required>
                        </div>
                        <div class="field" style="margin-bottom:8px;">
                            <label class="label" for="margin-<?= (int) $service['id'] ?>">Margin %</label>
                            <input class="input" type="number" step="0.01" min="0" max="500" id="margin-<?= (int) $service['id'] ?>" name="margin"
                                   value="<?= e(number_format((float) $pricing['margin_pct'], 2, '.', '')) ?>" required>
                        </div>
                        <div class="field" style="margin-bottom:8px;">
                            <label class="label" for="fee-<?= (int) $service['id'] ?>">Fixed fee</label>
                            <input class="input" type="number" step="0.01" min="0" id="fee-<?= (int) $service['id'] ?>" name="fee" value="0.00">
                        </div>
                    </div>
                    <button class="btn btn-sm btn-primary" type="submit">Save pricing</button>
                </form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
