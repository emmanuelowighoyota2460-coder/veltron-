<?php
/** @var array $plans */
/** @var array $categories */
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Pricing</span>
        <h1>Transparent platform pricing, provider costs included</h1>
        <p class="lead" style="max-width:760px;">
            Service prices are the provider cost, adjusted for your plan discount, plus the Veltron platform margin.
            Subscription plans below are for platform features only — they never change which provider services your API plan includes.
        </p>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="section-head">
            <h2>How service pricing works</h2>
            <p class="lead">Every listing shows the exact amount that will be deducted from your wallet. No hidden totals, no surprise currency conversion.</p>
        </div>
        <div class="steps">
            <div class="step"><div class="step-num">1</div><h4>Provider cost</h4><p>The live cost published by the provider for that service or product.</p></div>
            <div class="step"><div class="step-num">2</div><h4>Plan discount</h4><p>Any discount attached to the service on the active provider plan is applied first.</p></div>
            <div class="step"><div class="step-num">3</div><h4>Veltron margin</h4><p>A configurable margin and fixed fee funds platform operations and support.</p></div>
            <div class="step"><div class="step-num">4</div><h4>Confirmation</h4><p>The final amount is shown before you confirm. A provider price change refunds instead of charging more.</p></div>
        </div>
    </div>
</section>

<section class="section" style="background:var(--surface);border-top:1px solid var(--border);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <div class="section-head center">
            <span class="eyebrow">Subscriptions</span>
            <h2>Platform plans</h2>
            <p class="lead">Fees are charged from your wallet. Cancel any time — your account returns to the Free plan at the end of the period.</p>
        </div>

        <div class="price-grid" style="grid-template-columns:repeat(<?= max(1, min(4, count($plans))) ?>, minmax(0,1fr));">
            <?php foreach ($plans as $index => $plan): ?>
                <div class="price-card <?= $index === 1 ? 'featured' : '' ?>">
                    <h3><?= e($plan['name']) ?></h3>
                    <p class="price-desc"><?= e($plan['description'] ?? '') ?></p>
                    <div class="price">
                        <?= (int) $plan['price_minor'] === 0 ? 'Free' : '$' . e(number_format((int) $plan['price_minor'] / 100, 2)) ?>
                        <?php if ((int) $plan['price_minor'] > 0): ?><small>/<?= e($plan['interval']) ?></small><?php endif; ?>
                    </div>
                    <?php if ((int) $plan['trial_days'] > 0): ?>
                        <span class="badge badge-info mt-1"><?= (int) $plan['trial_days'] ?>-day trial on first activation</span>
                    <?php endif; ?>
                    <ul class="feature-list">
                        <?php foreach ($plan['features'] as $feature): ?>
                            <li><i class="bi bi-check2"></i> <?= e($feature['label']) ?><?= $feature['limit_value'] !== null ? ' <span class="muted">(' . (int) $feature['limit_value'] . ')</span>' : '' ?></li>
                        <?php endforeach; ?>
                    </ul>
                    <a class="btn <?= $index === 1 ? 'btn-primary' : 'btn-outline' ?> btn-block" href="<?= e(url($authUser !== null ? '/subscriptions' : '/register')) ?>">
                        <?= (int) $plan['price_minor'] === 0 ? 'Start free' : 'Choose ' . $plan['name'] ?>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <div class="grid grid-2 gap-4">
            <div class="card card-pad">
                <h3 style="font-size:1.1rem;">What is included in every account</h3>
                <ul class="feature-list" style="margin-top:16px;">
                    <li><i class="bi bi-check2"></i> Internal wallet with double-entry ledger and references</li>
                    <li><i class="bi bi-check2"></i> Marketplace access to enabled services</li>
                    <li><i class="bi bi-check2"></i> Order tracking with status timeline</li>
                    <li><i class="bi bi-check2"></i> Transaction history and CSV export</li>
                    <li><i class="bi bi-check2"></i> Two-factor authentication and session management</li>
                    <li><i class="bi bi-check2"></i> Support tickets and in-app notifications</li>
                </ul>
            </div>
            <div class="card card-pad">
                <h3 style="font-size:1.1rem;">Service categories currently published</h3>
                <?php if ($categories === []): ?>
                    <div class="notice mt-2"><i class="bi bi-info-circle"></i><span>No services are published yet. Pricing becomes visible after the catalogue is synchronised.</span></div>
                <?php else: ?>
                    <div class="chip-list mt-2">
                        <?php foreach ($categories as $category): ?>
                            <span class="chip"><?= e($category['name']) ?> · <?= count($category['services']) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <hr>
                <p class="small muted mb-0">Provider services may be withdrawn or repriced at any time. The price shown at confirmation is the price that applies to that order.</p>
            </div>
        </div>
    </div>
</section>
