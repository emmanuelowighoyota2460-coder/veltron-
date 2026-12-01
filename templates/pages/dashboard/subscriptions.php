<?php
/**
 * @var array $user
 * @var array $plans
 * @var array $current
 * @var array $wallet
 * @var array $history
 */
$currentSlug = (string) ($current['plan_slug'] ?? 'free');
$subscription = $current['subscription'] ?? null;
$planName = (string) ($current['plan']['name'] ?? 'Free');
?>
<div class="page-head">
    <div>
        <h1>Subscriptions</h1>
        <p>Platform feature entitlements. Separate from the provider API plan.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/plans')) ?>">Compare plans</a>
        <a class="btn btn-primary" href="<?= e(url('/add-funds')) ?>"><i class="bi bi-wallet2"></i> <?= e(money((int) $wallet['available_minor'])) ?> available</a>
    </div>
</div>

<div class="card mb-3" style="background:linear-gradient(135deg,#101B35,#16294D);color:#fff;border-color:rgba(255,255,255,.08);">
    <div class="card-pad">
        <div class="between" style="align-items:flex-start;">
            <div>
                <div class="tiny" style="letter-spacing:.12em;text-transform:uppercase;color:#93A9CC;">Current plan</div>
                <h2 style="color:#fff;margin:4px 0 6px;"><?= e($planName) ?></h2>
                <p class="small" style="color:#A9BAD6;margin:0;">
                    <?php if ($subscription !== null): ?>
                        Status <?= e((string) $subscription['status']) ?>
                        <?php if (!empty($subscription['ends_at'])): ?> &middot; renews/ends <?= e(dt((string) $subscription['ends_at'], 'd M Y')) ?><?php endif; ?>
                        &middot; <?= !empty($subscription['auto_renew']) ? 'auto-renew on' : 'auto-renew off' ?>
                    <?php else: ?>
                        Free plan — no billing.
                    <?php endif; ?>
                </p>
            </div>
            <div class="text-right">
                <div style="font-family:var(--display);font-size:1.6rem;">
                    <?= (int) ($current['plan']['price_minor'] ?? 0) === 0 ? 'Free' : '$' . e(number_format((int) $current['plan']['price_minor'] / 100, 2)) ?>
                </div>
                <div class="tiny" style="color:#93A9CC;">
                    <?= (int) ($current['plan']['price_minor'] ?? 0) > 0 ? 'per ' . e((string) ($current['plan']['interval'] ?? 'month')) : 'no charge' ?>
                </div>
            </div>
        </div>

        <?php if ($subscription !== null && (string) $subscription['status'] !== 'cancelled'): ?>
            <form method="post" action="<?= e(url('/subscriptions/cancel')) ?>" class="mt-2" data-confirm="Cancel renewal? Your account returns to the Free plan at the end of the period.">
                <?= csrf_field() ?>
                <button class="btn btn-sm" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.2);" type="submit">Cancel renewal</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="price-grid" style="grid-template-columns:repeat(<?= max(1, min(4, count($plans))) ?>,minmax(0,1fr));">
    <?php foreach ($plans as $plan): ?>
        <?php $isCurrent = $currentSlug === $plan['slug']; ?>
        <div class="price-card" style="<?= $isCurrent ? 'border-color:var(--success);' : '' ?>">
            <?php if ($isCurrent): ?><span class="badge badge-success" style="position:absolute;top:18px;right:18px;">Active</span><?php endif; ?>
            <h3><?= e($plan['name']) ?></h3>
            <p class="price-desc"><?= e($plan['description'] ?? '') ?></p>
            <div class="price">
                <?= (int) $plan['price_minor'] === 0 ? 'Free' : '$' . e(number_format((int) $plan['price_minor'] / 100, 2)) ?>
                <?php if ((int) $plan['price_minor'] > 0): ?><small>/<?= e($plan['interval']) ?></small><?php endif; ?>
            </div>
            <ul class="feature-list">
                <?php foreach ($plan['features'] as $feature): ?>
                    <li><i class="bi bi-check2"></i> <?= e($feature['label']) ?><?= $feature['limit_value'] !== null ? ' <span class="muted">(' . (int) $feature['limit_value'] . ')</span>' : '' ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ($isCurrent): ?>
                <button class="btn btn-outline btn-block" type="button" disabled>Current plan</button>
            <?php else: ?>
                <form method="post" action="<?= e(url('/subscriptions/' . $plan['slug'] . '/subscribe')) ?>"
                      data-confirm="Subscribe to <?= e($plan['name']) ?>? The fee is charged from your wallet immediately.">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary btn-block" type="submit">
                        <?= (int) $plan['price_minor'] === 0 ? 'Switch to Free' : 'Subscribe' ?>
                    </button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="card mt-3">
    <div class="card-head"><div><h3 class="card-title">Billing history</h3><p class="card-sub">Plan changes recorded on your account</p></div></div>
    <div class="card-body">
        <?php if ($history === []): ?>
            <p class="small muted mb-0">No subscription history yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Plan</th><th>Status</th><th>Started</th><th>Ends</th><th>Trial ends</th></tr></thead>
                    <tbody>
                    <?php foreach ($history as $entry): ?>
                        <tr>
                            <td class="cell-main"><?= e($entry['plan_name']) ?></td>
                            <td><?= status_badge((string) $entry['status']) ?></td>
                            <td class="nowrap"><?= e(dt($entry['starts_at'], 'd M Y')) ?></td>
                            <td class="nowrap"><?= e(dt($entry['ends_at'], 'd M Y')) ?></td>
                            <td class="nowrap"><?= e(dt($entry['trial_ends_at'], 'd M Y')) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<p class="tiny muted mt-2">Provider service availability is determined by the platform's Tudowebs API plan, never by your Veltron plan.</p>
