<?php
/**
 * @var array $overview
 * @var string $from
 * @var string $to
 * @var array $series
 * @var array $popularity
 * @var array $totals
 */
$labels = array_map(static fn (array $row): string => date('M Y', strtotime($row['month'] . '-01')), $series);
$values = array_map(static fn (array $row): float => round(((int) $row['revenue']) / 100, 2), $series);
$orderStatuses = [];
foreach ($overview['orders'] as $row) {
    $orderStatuses[(string) $row['status']] = (int) $row['count'];
}
?>
<div class="page-head">
    <div>
        <h1>Analytics</h1>
        <p>Platform performance from <?= e(dt($from, 'd M Y')) ?> to <?= e(dt($to, 'd M Y')) ?>.</p>
    </div>
    <div class="page-actions">
        <form method="get" action="<?= e(url('/admin/analytics')) ?>" class="items-center gap-1">
            <input class="input" type="date" name="from" value="<?= e($from) ?>" aria-label="From" style="height:40px;">
            <input class="input" type="date" name="to" value="<?= e($to) ?>" aria-label="To" style="height:40px;">
            <button class="btn btn-outline" type="submit">Apply</button>
        </form>
    </div>
</div>

<div class="stat-grid mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Revenue</span><span class="stat-icon green"><i class="bi bi-cash-stack"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['revenue_minor'])) ?></div>
        <div class="stat-note">Settled order revenue</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Provider cost</span><span class="stat-icon amber"><i class="bi bi-receipt"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['provider_cost_minor'])) ?></div>
        <div class="stat-note">Cost of completed orders</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Gross margin</span><span class="stat-icon blue"><i class="bi bi-graph-up-arrow"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['margin_minor'])) ?></div>
        <div class="stat-note"><?= (int) $overview['revenue_minor'] > 0 ? e(number_format(($overview['margin_minor'] / max(1, $overview['revenue_minor'])) * 100, 1)) : '0.0' ?>% of revenue</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Average order</span><span class="stat-icon cyan"><i class="bi bi-bag-check"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['average_order_minor'])) ?></div>
        <div class="stat-note"><?= (int) $overview['orders_total'] ?> orders in range</div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Revenue trend</h3><p class="card-sub">Last six months</p></div></div>
        <div class="card-body">
            <div class="chart-box">
                <canvas data-chart="line" data-label="Settled revenue" data-currency="USD"
                        data-labels='<?= json_encode($labels, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                        data-values='<?= json_encode($values) ?>'></canvas>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Order mix</h3><p class="card-sub">Status distribution</p></div></div>
        <div class="card-body">
            <?php if ($orderStatuses === []): ?>
                <p class="small muted mb-0">No orders in this period.</p>
            <?php else: ?>
                <div class="chart-box sm">
                    <canvas data-doughnut='<?= json_encode(array_values($orderStatuses)) ?>'
                            data-labels='<?= json_encode(array_map(static fn ($s) => ucfirst((string) $s), array_keys($orderStatuses)), JSON_HEX_APOS | JSON_HEX_QUOT) ?>'></canvas>
                </div>
            <?php endif; ?>
            <div class="list mt-2">
                <div class="list-row"><div class="list-main"><span>New customers</span></div><div class="list-side"><strong><?= (int) $overview['new_users'] ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Active customers</span></div><div class="list-side"><strong><?= (int) $overview['active_users'] ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Deposits</span></div><div class="list-side"><strong><?= e(money((int) $overview['deposits_minor'])) ?></strong></div></div>
            </div>
        </div>
    </div>
</div>

<div class="grid mt-3" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Service popularity</h3><p class="card-sub">All-time order volume</p></div></div>
        <div class="card-body">
            <?php if ($popularity === []): ?>
                <p class="small muted mb-0">No orders recorded.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Service</th><th>Orders</th><th class="text-right">Revenue</th></tr></thead>
                        <tbody>
                        <?php foreach ($popularity as $row): ?>
                            <tr>
                                <td class="cell-main"><?= e($row['service_name']) ?></td>
                                <td><?= (int) $row['orders'] ?></td>
                                <td class="text-right mono"><?= e(money((int) $row['revenue'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Subscriptions</h3><p class="card-sub">Active plans in range</p></div></div>
        <div class="card-body">
            <?php if ($overview['subscriptions'] === []): ?>
                <p class="small muted mb-0">No active subscriptions.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($overview['subscriptions'] as $row): ?>
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-stars"></i></span>
                            <div class="list-main"><strong><?= e($row['name']) ?></strong><span>Active subscriptions</span></div>
                            <div class="list-side"><strong><?= (int) $row['count'] ?></strong></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <hr>
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Total revenue (all time)</span></div><div class="list-side"><strong><?= e(money((int) $totals['revenue_minor'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Wallet liability</span></div><div class="list-side"><strong><?= e(money((int) $totals['wallet_liability_minor'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Open tickets</span></div><div class="list-side"><strong><?= (int) $totals['open_tickets'] ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Failed webhooks</span></div><div class="list-side"><strong><?= (int) $totals['failed_webhooks'] ?></strong></div></div>
            </div>
        </div>
    </div>
</div>
