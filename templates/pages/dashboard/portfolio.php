<?php
/**
 * @var array $user
 * @var array $portfolios
 * @var array|null $selected
 * @var array|null $summary
 * @var array $transactions
 * @var int|null $limit
 * @var string $currency
 */
$assetTypes = ['crypto' => 'Crypto', 'stock' => 'Stock', 'etf' => 'ETF', 'commodity' => 'Commodity', 'cash' => 'Cash'];
?>
<div class="page-head">
    <div>
        <h1>Portfolio</h1>
        <p>Manually recorded holdings. Veltron does not hold or custody these assets.</p>
    </div>
    <div class="page-actions">
        <?php if ($limit !== null): ?>
            <span class="pill"><i class="bi bi-layers"></i> <?= count($portfolios) ?> / <?= (int) $limit ?> portfolios</span>
        <?php endif; ?>
        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createPortfolio">
            <i class="bi bi-plus-lg"></i> New portfolio
        </button>
    </div>
</div>

<?php if ($portfolios === []): ?>
    <div class="card card-pad">
        <div class="empty">
            <div class="ei"><i class="bi bi-pie-chart"></i></div>
            <h4>Create your first portfolio</h4>
            <p>Track holdings you already own by recording purchases. Values use live market prices where available.</p>
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createPortfolio">Create portfolio</button>
        </div>
    </div>
<?php else: ?>
    <div class="chip-list mb-3">
        <?php foreach ($portfolios as $portfolio): ?>
            <a class="chip <?= (int) $portfolio['id'] === (int) ($selected['id'] ?? 0) ? 'active' : '' ?>"
               href="<?= e(url('/portfolio?portfolio=' . $portfolio['id'])) ?>">
                <?= e($portfolio['name']) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if ($selected !== null && $summary !== null): ?>
        <div class="stat-grid mb-3">
            <div class="stat-card">
                <div class="stat-top"><span class="stat-label">Market value</span><span class="stat-icon blue"><i class="bi bi-graph-up"></i></span></div>
                <div class="stat-value"><?= e(money((int) $summary['market_value_minor'])) ?></div>
                <div class="stat-note"><?= $summary['priced'] ? 'Live prices applied' : 'Prices unavailable — showing cost basis only' ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-top"><span class="stat-label">Cost basis</span><span class="stat-icon amber"><i class="bi bi-cash-stack"></i></span></div>
                <div class="stat-value"><?= e(money((int) $summary['cost_basis_minor'])) ?></div>
                <div class="stat-note">Recorded acquisition cost</div>
            </div>
            <div class="stat-card">
                <div class="stat-top"><span class="stat-label">Unrealised P/L</span><span class="stat-icon <?= (int) $summary['unrealized_minor'] >= 0 ? 'green' : 'red' ?>"><i class="bi bi-activity"></i></span></div>
                <div class="stat-value <?= (int) $summary['unrealized_minor'] >= 0 ? 'delta-up' : 'delta-down' ?>">
                    <?= (int) $summary['unrealized_minor'] >= 0 ? '+' : '' ?><?= e(money((int) $summary['unrealized_minor'])) ?>
                </div>
                <div class="stat-note">Not a realised gain or loss</div>
            </div>
            <div class="stat-card">
                <div class="stat-top"><span class="stat-label">Assets</span><span class="stat-icon cyan"><i class="bi bi-collection"></i></span></div>
                <div class="stat-value"><?= count($summary['assets']) ?></div>
                <div class="stat-note"><?= e($selected['base_currency']) ?> base currency</div>
            </div>
        </div>

        <div class="grid" style="grid-template-columns:1.6fr 1fr;gap:18px;align-items:start;">
            <div class="card">
                <div class="card-head">
                    <div><h3 class="card-title"><?= e($selected['name']) ?></h3><p class="card-sub"><?= e($selected['description'] ?: 'Holdings and recorded transactions') ?></p></div>
                    <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#addAsset"><i class="bi bi-plus"></i> Add asset</button>
                </div>
                <div class="card-body">
                    <?php if ($summary['assets'] === []): ?>
                        <p class="small muted mb-0">No assets recorded yet. Add an asset to start tracking value.</p>
                    <?php else: ?>
                        <div class="table-wrap">
                            <table class="table">
                                <thead><tr><th>Asset</th><th>Quantity</th><th>Cost</th><th>Value</th><th>P/L</th><th></th></tr></thead>
                                <tbody>
                                <?php foreach ($summary['assets'] as $asset): ?>
                                    <?php $positive = (int) $asset['unrealized_minor'] >= 0; ?>
                                    <tr>
                                        <td>
                                            <div class="cell-main"><?= e($asset['symbol']) ?></div>
                                            <div class="cell-sub"><?= e($asset['name']) ?> · <?= e(ucfirst((string) $asset['asset_type'])) ?></div>
                                        </td>
                                        <td class="mono"><?= e(rtrim(rtrim(number_format((float) $asset['quantity'], 8, '.', ''), '0'), '.')) ?></td>
                                        <td class="mono"><?= e(money((int) $asset['cost_basis_minor'])) ?></td>
                                        <td class="mono"><?= e(money((int) $asset['market_value_minor'])) ?></td>
                                        <td class="<?= $positive ? 'delta-up' : 'delta-down' ?>">
                                            <?= $positive ? '+' : '' ?><?= e(money((int) $asset['unrealized_minor'])) ?>
                                            <div class="cell-sub"><?= e(number_format((float) $asset['unrealized_pct'], 2)) ?>%</div>
                                        </td>
                                        <td class="text-right">
                                            <button class="btn btn-sm btn-outline" type="button"
                                                    data-bs-toggle="modal" data-bs-target="#sell-<?= (int) $asset['id'] ?>">Sell</button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card">
                <div class="card-head"><div><h3 class="card-title">Recent activity</h3><p class="card-sub">Recorded buy and sell entries</p></div></div>
                <div class="card-body">
                    <?php if ($transactions === []): ?>
                        <p class="small muted mb-0">No transactions recorded.</p>
                    <?php else: ?>
                        <div class="list">
                            <?php foreach ($transactions as $transaction): ?>
                                <div class="list-row">
                                    <span class="ic <?= $transaction['type'] === 'buy' ? 'in' : 'out' ?>">
                                        <i class="bi bi-<?= $transaction['type'] === 'buy' ? 'cart-plus' : 'cart-dash' ?>"></i>
                                    </span>
                                    <div class="list-main">
                                        <strong><?= e(ucfirst((string) $transaction['type'])) ?> <?= e($transaction['symbol'] ?? '') ?></strong>
                                        <span><?= e(rtrim(rtrim(number_format((float) $transaction['quantity'], 8, '.', ''), '0'), '.')) ?> @ <?= e(money((int) $transaction['price_minor'])) ?></span>
                                    </div>
                                    <div class="list-side"><span><?= e(dt($transaction['executed_at'], 'd M')) ?></span></div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php foreach (($summary['assets'] ?? []) as $asset): ?>
        <div class="modal fade" id="sell-<?= (int) $asset['id'] ?>" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog"><div class="modal-content">
                <form method="post" action="<?= e(url('/portfolio/' . $selected['id'] . '/assets/' . $asset['id'] . '/sell')) ?>">
                    <?= csrf_field() ?>
                    <div class="modal-header"><h5 class="modal-title">Sell <?= e($asset['symbol']) ?></h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
                    <div class="modal-body">
                        <p class="small muted">Held: <?= e(rtrim(rtrim(number_format((float) $asset['quantity'], 8, '.', ''), '0'), '.')) ?> <?= e($asset['symbol']) ?>. This records a sale for tracking only; no real trade is executed.</p>
                        <div class="field">
                            <label class="label" for="qty-<?= (int) $asset['id'] ?>">Quantity</label>
                            <input class="input" type="number" step="0.00000001" min="0.00000001" id="qty-<?= (int) $asset['id'] ?>" name="quantity" required>
                        </div>
                        <div class="field">
                            <label class="label" for="price-<?= (int) $asset['id'] ?>">Sale price per unit (<?= e($currency) ?>)</label>
                            <input class="input" type="number" step="0.01" min="0" id="price-<?= (int) $asset['id'] ?>" name="price" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline" type="button" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-primary" type="submit">Record sale</button>
                    </div>
                </form>
            </div></div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<div class="modal fade" id="createPortfolio" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="post" action="<?= e(url('/portfolio/create')) ?>">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title">New portfolio</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="field"><label class="label" for="p-name">Name</label><input class="input" id="p-name" name="name" required maxlength="120" placeholder="Long-term holdings"></div>
                <div class="field"><label class="label" for="p-desc">Description</label><textarea class="textarea" id="p-desc" name="description" maxlength="500" rows="2"></textarea></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" type="button" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit">Create portfolio</button>
            </div>
        </form>
    </div></div>
</div>

<?php if ($selected !== null): ?>
    <div class="modal fade" id="addAsset" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog"><div class="modal-content">
            <form method="post" action="<?= e(url('/portfolio/' . $selected['id'] . '/assets')) ?>">
                <?= csrf_field() ?>
                <div class="modal-header"><h5 class="modal-title">Add asset to <?= e($selected['name']) ?></h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="field"><label class="label" for="symbol">Symbol</label><input class="input" id="symbol" name="symbol" required maxlength="20" placeholder="BTC"></div>
                        <div class="field"><label class="label" for="asset_type">Asset type</label>
                            <select class="select" id="asset_type" name="asset_type">
                                <?php foreach ($assetTypes as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="field"><label class="label" for="asset-name">Asset name</label><input class="input" id="asset-name" name="name" maxlength="120" placeholder="Bitcoin"></div>
                    <div class="form-grid">
                        <div class="field"><label class="label" for="quantity">Quantity</label><input class="input" type="number" step="0.00000001" min="0.00000001" id="quantity" name="quantity" required placeholder="0.25"></div>
                        <div class="field"><label class="label" for="price">Price per unit (<?= e($currency) ?>)</label><input class="input" type="number" step="0.01" min="0" id="price" name="price" required placeholder="42000.00"></div>
                    </div>
                    <div class="notice"><i class="bi bi-info-circle"></i><span>This records a holding you already own. It does not buy the asset and no wallet funds are moved.</span></div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary" type="submit">Add asset</button>
                </div>
            </form>
        </div></div>
    </div>
<?php endif; ?>
