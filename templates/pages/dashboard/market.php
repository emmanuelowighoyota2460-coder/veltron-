<?php
/**
 * @var array $user
 * @var array $coins
 * @var array $watchlist
 * @var string $search
 * @var array $meta
 * @var string $attribution
 * @var float $totalMarketCap
 */
$watchSymbols = array_map(static fn (array $w): string => (string) $w['symbol'], $watchlist);
$featured = $coins[0] ?? null;
?>
<div class="page-head">
    <div>
        <h1>Crypto Markets</h1>
        <p><?= e($attribution) ?></p>
    </div>
    <div class="page-actions">
        <?php if (!empty($meta['fetched_at'])): ?>
            <span class="pill"><i class="bi bi-clock-history"></i> Updated <?= e(dt((string) $meta['fetched_at'], 'H:i')) ?></span>
        <?php endif; ?>
        <?php if (!empty($meta['stale'])): ?><span class="badge badge-warning">Cached snapshot</span><?php endif; ?>
    </div>
</div>

<?php if (!empty($meta['message'])): ?>
    <div class="alert alert-warning"><i class="bi bi-exclamation-triangle"></i><div><?= e((string) $meta['message']) ?></div></div>
<?php endif; ?>

<div class="grid mb-3" style="grid-template-columns:1fr 1fr 1fr;gap:14px;">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Tracked market cap</span><span class="stat-icon blue"><i class="bi bi-globe2"></i></span></div>
        <div class="stat-value">$<?= e(number_format($totalMarketCap / 1e9, 2)) ?>B</div>
        <div class="stat-note">Across <?= count($coins) ?> listed assets</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Watchlist</span><span class="stat-icon cyan"><i class="bi bi-star"></i></span></div>
        <div class="stat-value"><?= count($watchlist) ?></div>
        <div class="stat-note">Assets you follow</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Custody</span><span class="stat-icon amber"><i class="bi bi-safe2"></i></span></div>
        <div class="stat-value" style="font-size:1.05rem;">Not offered</div>
        <div class="stat-note">Veltron does not hold crypto</div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.7fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <form class="table-toolbar" method="get" action="<?= e(url('/crypto')) ?>">
            <div class="filters">
                <div class="table-search">
                    <i class="bi bi-search"></i>
                    <input class="input" type="search" name="q" value="<?= e($search) ?>" placeholder="Search by name or symbol" aria-label="Search markets">
                </div>
                <button class="btn btn-outline" type="submit">Search</button>
                <?php if ($search !== ''): ?><a class="btn btn-ghost" href="<?= e(url('/crypto')) ?>">Clear</a><?php endif; ?>
            </div>
        </form>

        <?php if ($featured !== null): ?>
            <div class="card-body" style="padding-bottom:0;">
                <div class="between mb-2">
                    <div class="items-center gap-2">
                        <?php if (!empty($featured['image'])): ?><img class="coin-icon" src="<?= e($featured['image']) ?>" alt="" width="34" height="34" loading="lazy"><?php endif; ?>
                        <div>
                            <div class="strong"><?= e($featured['name']) ?> (<?= e($featured['symbol']) ?>)</div>
                            <div class="tiny muted">$<?= e(number_format((float) $featured['price'], (float) $featured['price'] < 1 ? 6 : 2)) ?></div>
                        </div>
                    </div>
                    <select class="select" style="width:auto;" data-market-range aria-label="Chart range">
                        <option value="1">24 hours</option>
                        <option value="7" selected>7 days</option>
                        <option value="30">30 days</option>
                        <option value="90">90 days</option>
                    </select>
                </div>
                <div class="chart-box sm">
                    <canvas data-market-chart="<?= e($featured['id']) ?>"></canvas>
                    <div id="marketChartSpinner" class="hidden" style="position:absolute;inset:0;display:grid;place-items:center;">
                        <span class="spinner" style="border-color:rgba(36,107,253,.25);border-top-color:#246BFD;"></span>
                    </div>
                </div>
                <p class="tiny muted mt-1">Chart data by CoinGecko. Informational only — no trading or custody is offered.</p>
            </div>
        <?php endif; ?>

        <?php if ($coins === []): ?>
            <div class="empty">
                <div class="ei"><i class="bi bi-graph-up"></i></div>
                <h4>No market data</h4>
                <p><?= e((string) ($meta['message'] ?? 'The market data provider did not return any assets.')) ?></p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>#</th><th>Asset</th><th>Price</th><th>24h</th><th>Volume</th><th>Watch</th></tr></thead>
                    <tbody>
                    <?php foreach ($coins as $index => $coin): ?>
                        <?php $up = ($coin['change_24h'] ?? 0) >= 0; ?>
                        <tr>
                            <td class="muted tiny"><?= $index + 1 ?></td>
                            <td>
                                <div class="items-center gap-1">
                                    <?php if (!empty($coin['image'])): ?><img class="coin-icon" src="<?= e($coin['image']) ?>" alt="" width="28" height="28" loading="lazy"><?php endif; ?>
                                    <div>
                                        <div class="cell-main"><?= e($coin['symbol']) ?></div>
                                        <div class="cell-sub"><?= e($coin['name']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="mono">$<?= e(number_format((float) $coin['price'], (float) $coin['price'] < 1 ? 6 : 2)) ?></td>
                            <td class="<?= $up ? 'delta-up' : 'delta-down' ?>"><?= $up ? '+' : '' ?><?= e(number_format((float) $coin['change_24h'], 2)) ?>%</td>
                            <td class="mono tiny">$<?= e(number_format((float) $coin['volume'] / 1e6, 1)) ?>M</td>
                            <td>
                                <?php if (in_array((string) $coin['symbol'], $watchSymbols, true)): ?>
                                    <form method="post" action="<?= e(url('/crypto/watch/' . $coin['symbol'] . '/remove')) ?>">
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-ghost" type="submit" title="Remove from watchlist"><i class="bi bi-star-fill" style="color:var(--warning);"></i></button>
                                    </form>
                                <?php else: ?>
                                    <form method="post" action="<?= e(url('/crypto/watch')) ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="symbol" value="<?= e($coin['symbol']) ?>">
                                        <input type="hidden" name="coin_id" value="<?= e($coin['id']) ?>">
                                        <button class="btn btn-sm btn-ghost" type="submit" title="Add to watchlist"><i class="bi bi-star"></i></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div>
        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Your watchlist</h3><p class="card-sub">Assets you follow</p></div></div>
            <div class="card-body">
                <?php if ($watchlist === []): ?>
                    <p class="small muted mb-0">Add assets with the star button to build a watchlist.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($watchlist as $item): ?>
                            <?php
                            $match = null;
                            foreach ($coins as $coin) {
                                if ($coin['symbol'] === $item['symbol']) { $match = $coin; break; }
                            }
                            ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-star"></i></span>
                                <div class="list-main">
                                    <strong><?= e($item['symbol']) ?></strong>
                                    <span><?= $match !== null ? '$' . e(number_format((float) $match['price'], (float) $match['price'] < 1 ? 6 : 2)) : 'Price unavailable' ?></span>
                                </div>
                                <div class="list-side">
                                    <?php if ($match !== null): ?>
                                        <strong class="<?= ((float) $match['change_24h']) >= 0 ? 'delta-up' : 'delta-down' ?>">
                                            <?= ((float) $match['change_24h']) >= 0 ? '+' : '' ?><?= e(number_format((float) $match['change_24h'], 2)) ?>%
                                        </strong>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="notice mt-2"><i class="bi bi-shield-exclamation"></i><span>Market information is provided by a third party and may be delayed. It is not investment advice, and Veltron Digital does not custody or trade digital assets.</span></div>
    </div>
</div>
