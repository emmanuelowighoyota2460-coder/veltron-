<?php
/**
 * @var array $user
 * @var array $overview
 * @var array $chart
 * @var string $from
 * @var string $to
 * @var array $wallet
 * @var bool $advanced
 */
$statusCounts = [];
foreach ($overview['orders'] as $row) {
    $statusCounts[(string) $row['status']] = (int) $row['count'];
}
$chartLabels = array_column($chart, 'month');
$chartSpend = array_column($chart, 'spend');
$chartDeposits = array_column($chart, 'deposits');
?>
<div class="page-head">
    <div>
        <h1>Analytics</h1>
        <p>Spending, deposits and service performance between <?= e(dt($from, 'd M Y')) ?> and <?= e(dt($to, 'd M Y')) ?>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/analytics/export?format=csv&from=' . urlencode($from) . '&to=' . urlencode($to))) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
        <a class="btn btn-outline" href="<?= e(url('/analytics/export?format=pdf&from=' . urlencode($from) . '&to=' . urlencode($to))) ?>"><i class="bi bi-filetype-pdf"></i> PDF</a>
    </div>
</div>

<form class="card card-pad-sm mb-3" method="get" action="<?= e(url('/analytics')) ?>">
    <div class="items-center gap-2">
        <div><label class="label" for="from" style="margin-bottom:4px;">From</label><input class="input" type="date" id="from" name="from" value="<?= e($from) ?>" style="height:40px;"></div>
        <div><label class="label" for="to" style="margin-bottom:4px;">To</label><input class="input" type="date" id="to" name="to" value="<?= e($to) ?>" style="height:40px;"></div>
        <div style="align-self:flex-end;"><button class="btn btn-outline" type="submit"><i class="bi bi-funnel"></i> Apply</button></div>
        <div style="align-self:flex-end;margin-left:auto;" class="tiny muted">Wallet balance <strong><?= e(money((int) $wallet['balance_minor'])) ?></strong></div>
    </div>
</form>

<div class="stat-grid mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Total spend</span><span class="stat-icon blue"><i class="bi bi-cart"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['spend_minor'])) ?></div>
        <div class="stat-note">Completed and processing orders</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Deposits</span><span class="stat-icon green"><i class="bi bi-arrow-down-left"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['deposits_minor'])) ?></div>
        <div class="stat-note">Confirmed gateway deposits</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Refunds</span><span class="stat-icon amber"><i class="bi bi-arrow-counterclockwise"></i></span></div>
        <div class="stat-value"><?= e(money((int) $overview['refunds_minor'])) ?></div>
        <div class="stat-note">Returned to your wallet</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Net movement</span><span class="stat-icon cyan"><i class="bi bi-activity"></i></span></div>
        <div class="stat-value <?= (int) $overview['net_minor'] >= 0 ? 'delta-up' : 'delta-down' ?>"><?= e(money((int) $overview['net_minor'])) ?></div>
        <div class="stat-note">Deposits − spend + refunds</div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Monthly movement</h3><p class="card-sub">Spend compared with deposits</p></div></div>
        <div class="card-body">
            <?php if ($chart === []): ?>
                <p class="small muted mb-0">No ledger activity in this period.</p>
            <?php else: ?>
                <div class="chart-box">
                    <canvas data-chart="bar" data-label="Spend" data-label-2="Deposits" data-currency="<?= e($wallet['currency']) ?>"
                            data-labels='<?= json_encode($chartLabels, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                            data-values='<?= json_encode($chartSpend) ?>'
                            data-values-2='<?= json_encode($chartDeposits) ?>'></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Orders by status</h3><p class="card-sub"><?= (int) $overview['orders_total'] ?> orders in range</p></div></div>
        <div class="card-body">
            <?php if ($statusCounts === []): ?>
                <p class="small muted mb-0">No orders in this period.</p>
            <?php else: ?>
                <div class="chart-box sm">
                    <canvas data-doughnut='<?= json_encode(array_values($statusCounts)) ?>'
                            data-labels='<?= json_encode(array_map(static fn ($s) => ucfirst((string) $s), array_keys($statusCounts)), JSON_HEX_APOS | JSON_HEX_QUOT) ?>'></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid mt-3" style="grid-template-columns:1.4fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Spending by service</h3><p class="card-sub">Where your budget went</p></div></div>
        <div class="card-body">
            <?php if ($overview['by_service'] === []): ?>
                <p class="small muted mb-0">No service spending in this period.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Service</th><th>Orders</th><th class="text-right">Amount</th></tr></thead>
                        <tbody>
                        <?php foreach ($overview['by_service'] as $service): ?>
                            <tr>
                                <td class="cell-main"><?= e($service['service_name']) ?></td>
                                <td><?= (int) $service['count'] ?></td>
                                <td class="text-right mono"><?= e(money((int) $service['amount'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card card-pad">
        <h3 style="font-size:1.05rem;">Advanced analytics</h3>
        <?php if ($advanced): ?>
            <p class="small muted">Your plan includes advanced reporting.</p>
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Savings tracked</span></div><div class="list-side"><strong><?= e(money((int) $overview['savings_minor'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Spend per order</span></div><div class="list-side"><strong><?= e(money((int) $overview['orders_total'] > 0 ? (int) round($overview['spend_minor'] / $overview['orders_total']) : 0)) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Export formats</span></div><div class="list-side"><strong>CSV &amp; PDF</strong></div></div>
            </div>
        <?php else: ?>
            <div class="notice mt-2"><i class="bi bi-lock"></i><span>Advanced analytics, including PDF reporting and deeper breakdowns, are part of Pro and above.</span></div>
            <a class="btn btn-primary btn-block mt-2" href="<?= e(url('/subscriptions')) ?>">Upgrade plan</a>
        <?php endif; ?>
    </div>
</div>
