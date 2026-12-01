<?php
/**
 * @var array $plans
 * @var array $activeSubscriptions
 */
$counts = [];
foreach ($activeSubscriptions as $row) {
    $counts[(string) $row['name']] = (int) $row['count'];
}
?>
<div class="page-head">
    <div>
        <h1>Subscription plans</h1>
        <p>Veltron entitlements are separate from the provider API plan. Feature rows define what each plan unlocks.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/admin/analytics')) ?>">Subscription analytics</a></div>
</div>

<div class="grid grid-3 mb-3">
    <?php foreach ($plans as $plan): ?>
        <div class="stat-card">
            <div class="stat-top"><span class="stat-label"><?= e($plan['name']) ?></span><span class="stat-icon blue"><i class="bi bi-stars"></i></span></div>
            <div class="stat-value" style="font-size:1.3rem;"><?= $counts[$plan['name']] ?? 0 ?></div>
            <div class="stat-note">Active subscription(s)</div>
        </div>
    <?php endforeach; ?>
</div>

<div class="grid grid-2">
    <?php foreach ($plans as $plan): ?>
        <div class="card card-pad">
            <div class="between mb-2">
                <div>
                    <h3 style="font-size:1.05rem;margin-bottom:2px;"><?= e($plan['name']) ?></h3>
                    <p class="tiny muted mb-0 mono"><?= e($plan['slug']) ?> · <?= count($plan['features']) ?> feature(s)</p>
                </div>
                <?= (int) $plan['is_active'] === 1 ? status_badge('active') : status_badge('inactive') ?>
            </div>

            <form method="post" action="<?= e(url('/admin/plans/' . $plan['id'])) ?>">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field">
                        <label class="label" for="price-<?= (int) $plan['id'] ?>">Price</label>
                        <input class="input" type="number" step="0.01" min="0" id="price-<?= (int) $plan['id'] ?>" name="price"
                               value="<?= e(number_format((int) $plan['price_minor'] / 100, 2, '.', '')) ?>" required>
                    </div>
                    <div class="field">
                        <label class="label" for="interval-<?= (int) $plan['id'] ?>">Billing interval</label>
                        <select class="select" id="interval-<?= (int) $plan['id'] ?>" name="interval">
                            <option value="month" <?= $plan['interval'] === 'month' ? 'selected' : '' ?>>Monthly</option>
                            <option value="year" <?= $plan['interval'] === 'year' ? 'selected' : '' ?>>Yearly</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="trial-<?= (int) $plan['id'] ?>">Trial days</label>
                        <input class="input" type="number" min="0" max="90" id="trial-<?= (int) $plan['id'] ?>" name="trial_days" value="<?= (int) $plan['trial_days'] ?>" required>
                    </div>
                    <div class="field" style="display:flex;align-items:flex-end;">
                        <label class="switch"><input type="checkbox" name="is_active" value="1" <?= (int) $plan['is_active'] === 1 ? 'checked' : '' ?>><span class="track"></span> Plan active</label>
                    </div>
                </div>
                <button class="btn btn-primary btn-sm" type="submit">Save plan</button>
            </form>

            <hr>
            <div class="chip-list">
                <?php foreach ($plan['features'] as $feature): ?>
                    <span class="chip tiny"><?= e($feature['label']) ?><?= $feature['limit_value'] !== null ? ' · ' . (int) $feature['limit_value'] : '' ?></span>
                <?php endforeach; ?>
            </div>
            <p class="tiny muted mt-2 mb-0">Feature entitlements are seeded from <span class="mono">DatabaseSeeder</span> and can be extended in <span class="mono">subscription_features</span>.</p>
        </div>
    <?php endforeach; ?>
</div>
