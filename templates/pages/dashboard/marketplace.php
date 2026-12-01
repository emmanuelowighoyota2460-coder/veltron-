<?php
/**
 * @var array $user
 * @var array $categories
 * @var array $wallet
 * @var string $search
 * @var array $summary
 * @var int $totalAvailable
 */
?>
<div class="page-head">
    <div>
        <h1>Services</h1>
        <p><?= (int) $totalAvailable ?> service(s) enabled for this platform's API plan. Availability is checked live.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/orders')) ?>"><i class="bi bi-receipt"></i> My orders</a>
        <a class="btn btn-primary" href="<?= e(url('/wallet')) ?>"><i class="bi bi-wallet2"></i> <?= e(money((int) $wallet['available_minor'])) ?> available</a>
    </div>
</div>

<?php if (!($summary['configured'] ?? false)): ?>
    <div class="alert alert-warning">
        <i class="bi bi-plug"></i>
        <div><strong>Provider API not configured.</strong> Catalogue information may be stale or empty until an administrator connects the API key. You cannot be charged while ordering is disabled.</div>
    </div>
<?php elseif (!($summary['can_write'] ?? false)): ?>
    <div class="alert alert-info">
        <i class="bi bi-info-circle"></i>
        <div>Read-only mode: the catalogue is visible but provider ordering is not enabled for this key. Contact support if you expected to place orders.</div>
    </div>
<?php endif; ?>

<form class="card card-pad-sm mb-3" method="get" action="<?= e(url('/marketplace')) ?>">
    <div class="items-center gap-2">
        <div class="table-search w-100">
            <i class="bi bi-search"></i>
            <input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search services or categories…" aria-label="Search services">
        </div>
        <button class="btn btn-outline" type="submit">Search</button>
        <?php if ($search !== ''): ?><a class="btn btn-ghost" href="<?= e(url('/marketplace')) ?>">Clear</a><?php endif; ?>
    </div>
</form>

<?php if ($categories === []): ?>
    <div class="card card-pad">
        <div class="empty">
            <div class="ei"><i class="bi bi-bag"></i></div>
            <h4><?= $search !== '' ? 'No services match that search' : 'No services available yet' ?></h4>
            <p><?= $search !== '' ? 'Try a different term or clear the search.' : 'Services appear once the provider catalogue is synchronised and the API plan includes them.' ?></p>
            <?php if ($search !== ''): ?><a class="btn btn-outline" href="<?= e(url('/marketplace')) ?>">Clear search</a><?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<?php foreach ($categories as $category): ?>
    <div class="mb-4">
        <div class="between mb-2">
            <div class="items-center gap-2">
                <span class="feature-icon" style="width:40px;height:40px;margin:0;"><i class="bi <?= e($category['icon'] ?: 'bi-grid') ?>"></i></span>
                <div>
                    <h2 style="font-size:1.15rem;margin:0;"><?= e($category['name']) ?></h2>
                    <p class="tiny muted mb-0"><?= e($category['description'] ?? '') ?></p>
                </div>
            </div>
            <span class="badge badge-muted"><?= count($category['services']) ?></span>
        </div>

        <div class="grid grid-3">
            <?php foreach ($category['services'] as $service): ?>
                <div class="service-card">
                    <div class="between" style="align-items:flex-start;">
                        <div class="service-icon"><i class="bi <?= e($service['category_icon'] ?: 'bi-grid') ?>"></i></div>
                        <?php if ((float) $service['discount_pct'] > 0): ?>
                            <span class="badge badge-success"><?= e(number_format((float) $service['discount_pct'], 0)) ?>% plan discount</span>
                        <?php endif; ?>
                    </div>
                    <h4><?= e($service['name']) ?></h4>
                    <p><?= e(mb_strimwidth((string) ($service['description'] ?? ''), 0, 110, '…')) ?></p>
                    <div class="service-meta">
                        <span class="price"><?= $service['pricing']['configured'] ? e(money((int) $service['pricing']['customer_minor'])) : 'Not priced' ?></span>
                        <a class="btn btn-sm btn-primary" href="<?= e(url('/marketplace/' . $service['slug'])) ?>">Open <i class="bi bi-arrow-right"></i></a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<div class="notice mt-2">
    <i class="bi bi-info-circle"></i>
    <span>Services are delivered by third-party providers. Veltron holds your payment in escrow and refunds it automatically if the provider rejects or fails the order.</span>
</div>
