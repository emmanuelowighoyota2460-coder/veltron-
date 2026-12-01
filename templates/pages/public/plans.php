<?php
/** @var array $plans */
/** @var array|null $currentPlan */
$currentSlug = (string) ($currentPlan['plan_slug'] ?? ($authUser !== null ? 'free' : ''));
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Subscription plans</span>
        <h1>Choose the level of platform tooling you need</h1>
        <p class="lead" style="max-width:760px;">
            Veltron plans control platform features only: analytics depth, portfolio and savings limits, exports and support.
            They do not grant or imply provider API service entitlements.
        </p>
        <?php if ($currentSlug !== ''): ?>
            <span class="pill mt-1"><span class="pill-dot"></span> Your current plan: <?= e(ucfirst($currentSlug)) ?></span>
        <?php endif; ?>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <?php if ($plans === []): ?>
            <div class="card card-pad"><div class="empty"><div class="ei"><i class="bi bi-stars"></i></div><h4>Plans are not configured</h4><p>An administrator needs to seed or create subscription plans.</p></div></div>
        <?php endif; ?>

        <div class="price-grid" style="grid-template-columns:repeat(<?= max(1, min(4, count($plans))) ?>, minmax(0,1fr));">
            <?php foreach ($plans as $index => $plan): ?>
                <?php $isCurrent = $currentSlug === $plan['slug']; ?>
                <div class="price-card <?= $index === 1 ? 'featured' : '' ?>" style="<?= $isCurrent ? 'border-color:var(--success);' : '' ?>">
                    <?php if ($isCurrent): ?><span class="badge badge-success" style="position:absolute;top:18px;right:18px;">Current</span><?php endif; ?>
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

                    <?php if ($authUser === null): ?>
                        <a class="btn btn-primary btn-block" href="<?= e(url('/register')) ?>">Create an account</a>
                    <?php elseif ($isCurrent): ?>
                        <a class="btn btn-outline btn-block" href="<?= e(url('/subscriptions')) ?>">Manage subscription</a>
                    <?php else: ?>
                        <form method="post" action="<?= e(url('/subscriptions/' . $plan['slug'] . '/subscribe')) ?>">
                            <?= csrf_field() ?>
                            <button class="btn <?= $index === 1 ? 'btn-primary' : 'btn-outline' ?> btn-block" type="submit">
                                <?= (int) $plan['price_minor'] === 0 ? 'Switch to Free' : 'Subscribe — $' . e(number_format((int) $plan['price_minor'] / 100, 2)) . '/' . e($plan['interval']) ?>
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="grid grid-3 mt-4">
            <div class="card card-pad-sm"><h4>Charged from your wallet</h4><p class="small muted mb-0">No card is stored by Veltron. Plan fees are debited from your internal balance through the ledger.</p></div>
            <div class="card card-pad-sm"><h4>Cancel any time</h4><p class="small muted mb-0">Cancelling stops renewal and returns your account to the Free plan at the end of the billing period.</p></div>
            <div class="card card-pad-sm"><h4>Separate from the API plan</h4><p class="small muted mb-0">Provider service availability is decided by the platform's Tudowebs plan, not by your Veltron plan.</p></div>
        </div>
    </div>
</section>
