<?php
/** @var array $categories */
/** @var bool $catalogReady */
$total = 0;
foreach ($categories as $category) {
    $total += count($category['services']);
}
?>
<section class="section-sm" style="background:var(--surface);border-bottom:1px solid var(--border);">
    <div class="container-vd">
        <span class="eyebrow">Digital services</span>
        <h1>Everything the platform is authorised to sell, in one place</h1>
        <p class="lead" style="max-width:720px;">
            Service listings are generated from the live provider catalogue. Only services included in the active API plan,
            switched on by the provider and permitted by the API key scope are published here.
        </p>
        <div class="items-center gap-2 mt-2">
            <span class="pill"><span class="pill-dot"></span> <?= (int) $total ?> services live</span>
            <span class="pill"><?= count($categories) ?> categories</span>
            <?php if (!$catalogReady): ?><span class="badge badge-warning">Catalogue not synchronised</span><?php endif; ?>
        </div>
    </div>
</section>

<section class="section">
    <div class="container-vd">
        <?php if ($categories === []): ?>
            <div class="card card-pad">
                <div class="empty">
                    <div class="ei"><i class="bi bi-plug"></i></div>
                    <h4>No services are published yet</h4>
                    <p>The provider catalogue has not been synchronised for this platform, or the active API plan does not include any services. Administrators can connect the API key and run a sync from <span class="mono">Admin → API management</span>.</p>
                    <a class="btn btn-outline" href="<?= e(url('/contact')) ?>">Ask about availability</a>
                </div>
            </div>
        <?php endif; ?>

        <?php foreach ($categories as $category): ?>
            <div class="mb-4">
                <div class="between mb-2">
                    <div class="items-center gap-2">
                        <span class="feature-icon" style="width:42px;height:42px;margin:0;">
                            <i class="bi <?= e($category['icon'] ?: 'bi-grid') ?>"></i>
                        </span>
                        <div>
                            <h2 style="font-size:1.3rem;margin:0;"><?= e($category['name']) ?></h2>
                            <p class="tiny muted mb-0"><?= e($category['description'] ?? '') ?></p>
                        </div>
                    </div>
                    <span class="badge badge-muted"><?= count($category['services']) ?> service(s)</span>
                </div>

                <div class="grid grid-3">
                    <?php foreach ($category['services'] as $service): ?>
                        <div class="service-card">
                            <div class="service-icon"><i class="bi <?= e($service['category_icon'] ?: 'bi-grid') ?>"></i></div>
                            <h4><?= e($service['name']) ?></h4>
                            <p><?= e(mb_strimwidth((string) ($service['description'] ?? ''), 0, 110, '…')) ?></p>
                            <?php if (!empty($service['writer_action']['required'])): ?>
                                <div class="chip-list mb-2">
                                    <?php foreach (array_slice($service['writer_action']['required'], 0, 3) as $field): ?>
                                        <span class="chip"><?= e(str_replace('_', ' ', (string) $field)) ?></span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <div class="service-meta">
                                <span><?= $service['pricing']['configured'] ? e(money((int) $service['pricing']['customer_minor'])) : 'Live pricing' ?></span>
                                <a class="btn btn-sm btn-primary" href="<?= e(url('/marketplace/' . $service['slug'])) ?>">
                                    <?= $authUser !== null ? 'Order' : 'View' ?> <i class="bi bi-arrow-right"></i>
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<section class="section-tight" style="background:var(--surface);border-top:1px solid var(--border);">
    <div class="container-vd">
        <div class="cta-band">
            <h2>Sign in to see live prices for your account</h2>
            <p>Prices include plan discounts and platform margin. Your exact total is confirmed before any charge is made.</p>
            <div class="cta-row">
                <a class="btn btn-primary btn-lg" href="<?= e(url('/register')) ?>">Create an account</a>
                <a class="btn btn-light btn-lg" href="<?= e(url('/login')) ?>">Sign in</a>
            </div>
        </div>
    </div>
</section>
