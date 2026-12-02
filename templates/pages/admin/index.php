<?php
/**
 * @var array $totals
 * @var array $overview
 * @var array $series
 * @var array $api
 * @var array $recentOrders
 * @var array $recentUsers
 * @var int $pendingDeposits
 * @var int $pendingWithdrawals
 */
$seriesLabels = array_map(static fn (array $row): string => date('M', strtotime($row['month'] . '-01')), $series);
$seriesRevenue = array_map(static fn (array $row): float => round(((int) $row['revenue']) / 100, 2), $series);
$seriesOrders = array_map(static fn (array $row): int => (int) $row['transactions'], $series);

$revenueMonth = (int) ($overview['revenue_minor'] ?? 0);
$ordersMonth = (int) ($overview['orders_total'] ?? 0);
$newUsersMonth = (int) ($overview['new_users'] ?? 0);
$marginMonth = $revenueMonth - (int) ($overview['provider_cost_minor'] ?? 0);

$attention = [
    ['Deposits to review', (int) $pendingDeposits, '/admin/deposits', 'bi-arrow-down-circle'],
    ['Withdrawals to review', (int) $pendingWithdrawals, '/admin/withdrawals', 'bi-arrow-up-circle'],
    ['Open support tickets', (int) ($totals['open_tickets'] ?? 0), '/admin/support', 'bi-life-preserver'],
    ['Failed webhooks', (int) ($totals['failed_webhooks'] ?? 0), '/admin/webhooks', 'bi-broadcast'],
    ['API errors (24h)', (int) ($totals['api_errors_24h'] ?? 0), '/admin/logs', 'bi-exclamation-triangle'],
];
$attentionTotal = array_sum(array_column($attention, 1));
?>
<div class="admin-hero">
    <div class="admin-hero-main">
        <span class="admin-hero-eyebrow"><span class="live-dot"></span> Operational &middot; <?= e(date('F Y')) ?></span>
        <h1>Platform overview</h1>
        <p>Live operational and financial position across customers, wallets and the service catalogue.</p>

        <div class="admin-hero-metrics">
            <div><span>Revenue this month</span><strong><?= e(money($revenueMonth)) ?></strong></div>
            <div><span>Orders this month</span><strong><?= number_format($ordersMonth) ?></strong></div>
            <div><span>New customers</span><strong><?= number_format($newUsersMonth) ?></strong></div>
            <div><span>Wallet liability</span><strong><?= e(money((int) ($totals['wallet_liability_minor'] ?? 0))) ?></strong></div>
        </div>

        <div class="admin-hero-actions">
            <a class="btn btn-light" href="<?= e(url('/admin/analytics')) ?>"><i class="bi bi-graph-up"></i> Open analytics</a>
            <a class="btn btn-outline" href="<?= e(url('/admin/api')) ?>"><i class="bi bi-plug"></i> API status</a>
        </div>
    </div>

    <aside class="admin-hero-side">
        <h3>Needs attention</h3>
        <?php foreach ($attention as [$label, $count, $path, $icon]): ?>
            <a class="admin-side-row" href="<?= e(url($path)) ?>">
                <i class="bi <?= e($icon) ?>"></i>
                <span><?= e($label) ?></span>
                <strong class="<?= $count === 0 ? 'zero' : '' ?>"><?= number_format($count) ?></strong>
            </a>
        <?php endforeach; ?>
        <div class="admin-side-note">
            <?= $attentionTotal === 0
                ? '<i class="bi bi-check2-circle"></i> Queue is clear.'
                : '<i class="bi bi-info-circle"></i> ' . number_format($attentionTotal) . ' item(s) need a decision.' ?>
        </div>
    </aside>
</div>

<?php if ($pendingDeposits > 0 || $pendingWithdrawals > 0): ?>
    <div class="alert alert-warning mt-3">
        <i class="bi bi-exclamation-triangle"></i>
        <div>
            <strong>Items need review.</strong>
            <?= (int) $pendingDeposits ?> pending deposit(s) and <?= (int) $pendingWithdrawals ?> withdrawal request(s).
            <a class="link" href="<?= e(url('/admin/deposits')) ?>">Review deposits</a> &middot;
            <a class="link" href="<?= e(url('/admin/withdrawals')) ?>">Review withdrawals</a>
        </div>
    </div>
<?php endif; ?>

<div class="admin-kpi-grid mt-3">
    <div class="kpi-card">
        <div class="kpi-head"><span class="kpi-label">Registered customers</span><span class="stat-icon blue"><i class="bi bi-people"></i></span></div>
        <div class="kpi-value"><?= number_format((int) ($totals['users'] ?? 0)) ?></div>
        <div class="kpi-foot"><span class="up"><i class="bi bi-check2-circle"></i> <?= number_format((int) ($totals['active_users'] ?? 0)) ?></span> active accounts</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span class="kpi-label">Customer liability</span><span class="stat-icon cyan"><i class="bi bi-wallet2"></i></span></div>
        <div class="kpi-value"><?= e(money((int) ($totals['wallet_liability_minor'] ?? 0))) ?></div>
        <div class="kpi-foot">Held in customer wallets</div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span class="kpi-label">Revenue (month)</span><span class="stat-icon green"><i class="bi bi-cash-stack"></i></span></div>
        <div class="kpi-value"><?= e(money($revenueMonth)) ?></div>
        <div class="kpi-foot">Gross margin <span class="up"><?= e(money($marginMonth)) ?></span></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-head"><span class="kpi-label">Orders (month)</span><span class="stat-icon amber"><i class="bi bi-receipt"></i></span></div>
        <div class="kpi-value"><?= number_format($ordersMonth) ?></div>
        <div class="kpi-foot"><span class="up"><?= number_format((int) ($totals['completed_orders'] ?? 0)) ?></span> completed all time</div>
    </div>
</div>

<div class="grid admin-graph-grid mt-3">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Revenue vs provider cost</h3><p class="card-sub">Last six months &middot; <?= array_sum($seriesOrders) ?> ledger transaction(s)</p></div><a class="link small" href="<?= e(url('/admin/transactions')) ?>">Ledger</a></div>
        <div class="card-body">
            <?php if ($series === []): ?>
                <p class="small muted mb-0">No settled orders yet.</p>
            <?php else: ?>
                <div class="chart-box">
                    <canvas data-chart="bar" data-label="Settled revenue" data-currency="USD"
                            data-labels='<?= json_encode($seriesLabels, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                            data-values='<?= json_encode($seriesRevenue) ?>'></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">API integration</h3><p class="card-sub">Provider connection state</p></div><a class="link small" href="<?= e(url('/admin/api')) ?>">Manage</a></div>
        <div class="card-body">
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Key configured</span></div><div class="list-side"><?= $api['configured'] ? status_badge('active') : status_badge('missing') ?></div></div>
                <div class="list-row"><div class="list-main"><span>Write access</span></div><div class="list-side"><?= $api['can_write'] ? status_badge('enabled') : status_badge('read_only') ?></div></div>
                <div class="list-row"><div class="list-main"><span>Plan</span></div><div class="list-side"><strong><?= e($api['plan_name'] ?: 'Unknown') ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Services available</span></div><div class="list-side"><strong><?= (int) $api['services_available'] ?> / <?= (int) $api['services_total'] ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Last sync</span></div><div class="list-side"><strong class="small"><?= e($api['last_synced'] ?: 'Never') ?></strong></div></div>
            </div>
            <?php if (!$api['configured']): ?>
                <a class="btn btn-primary btn-block mt-2" href="<?= e(url('/admin/api')) ?>">Connect the API</a>
            <?php elseif ($api['plan'] === null): ?>
                <a class="btn btn-outline btn-block mt-2" href="<?= e(url('/admin/api')) ?>">Synchronise plan</a>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid admin-split-grid mt-3">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Recent orders</h3><p class="card-sub">Latest marketplace activity</p></div><a class="link small" href="<?= e(url('/admin/orders')) ?>">All orders</a></div>
        <div class="card-body">
            <?php if ($recentOrders === []): ?>
                <p class="small muted mb-0">No orders yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentOrders as $order): ?>
                        <a class="list-row" href="<?= e(url('/admin/orders/' . $order['id'])) ?>" style="color:inherit;">
                            <span class="ic"><i class="bi bi-bag-check"></i></span>
                            <div class="list-main">
                                <strong><?= e($order['service_name']) ?></strong>
                                <span><?= e($order['user_name']) ?> &middot; <?= e(dt($order['created_at'], 'd M H:i')) ?></span>
                            </div>
                            <div class="list-side"><strong><?= e(money((int) $order['amount_minor'])) ?></strong><?= status_badge((string) $order['status']) ?></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">New customers</h3><p class="card-sub">Latest registrations</p></div><a class="link small" href="<?= e(url('/admin/users')) ?>">All users</a></div>
        <div class="card-body">
            <?php if ($recentUsers === []): ?>
                <p class="small muted mb-0">No customers yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentUsers as $customer): ?>
                        <a class="list-row" href="<?= e(url('/admin/users/' . $customer['id'])) ?>" style="color:inherit;">
                            <span class="avatar sm"><?= e(user_initials($customer['name'])) ?></span>
                            <div class="list-main"><strong><?= e($customer['name']) ?></strong><span><?= e($customer['email']) ?></span></div>
                            <div class="list-side"><?= status_badge((string) $customer['status']) ?><span><?= e(dt($customer['created_at'], 'd M')) ?></span></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="admin-quick-grid mt-3">
    <a class="qa" href="<?= e(url('/admin/users')) ?>"><span class="ic"><i class="bi bi-people"></i></span><span><strong>Customers</strong><span>Accounts &amp; verification</span></span></a>
    <a class="qa" href="<?= e(url('/admin/deposits')) ?>"><span class="ic"><i class="bi bi-arrow-down-circle"></i></span><span><strong>Deposits</strong><span><?= (int) $pendingDeposits ?> awaiting review</span></span></a>
    <a class="qa" href="<?= e(url('/admin/withdrawals')) ?>"><span class="ic"><i class="bi bi-arrow-up-circle"></i></span><span><strong>Withdrawals</strong><span><?= (int) $pendingWithdrawals ?> awaiting review</span></span></a>
    <a class="qa" href="<?= e(url('/admin/support')) ?>"><span class="ic"><i class="bi bi-life-preserver"></i></span><span><strong>Support</strong><span>Open tickets</span></span></a>
    <a class="qa" href="<?= e(url('/admin/logs')) ?>"><span class="ic"><i class="bi bi-journal-text"></i></span><span><strong>Audit log</strong><span>Security events</span></span></a>
    <a class="qa" href="<?= e(url('/admin/health')) ?>"><span class="ic"><i class="bi bi-activity"></i></span><span><strong>Health</strong><span>System checks</span></span></a>
</div>
