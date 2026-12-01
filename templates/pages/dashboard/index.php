<?php
/**
 * @var array $user
 * @var array $wallet
 * @var array $overview
 * @var array $orderCounts
 * @var array $recentTransactions
 * @var array $recentOrders
 * @var array $portfolio
 * @var int $savingsTotal
 * @var array $subscription
 * @var array $notifications
 * @var int $unread
 * @var array $market
 * @var array $chart
 * @var string $marketAttribution
 */
$unverified = empty($user['email_verified_at']);
$planName = (string) ($subscription['plan']['name'] ?? 'Free');
$chartLabels = array_column($chart, 'month');
$chartSpend = array_column($chart, 'spend');
$chartDeposits = array_column($chart, 'deposits');
$firstName = explode(' ', trim((string) $user['name']))[0] ?? 'there';
?>
<?php if ($unverified): ?>
    <div class="alert alert-warning">
        <i class="bi bi-envelope-exclamation"></i>
        <div>
            <strong>Verify your email address.</strong>
            Deposits and marketplace orders are locked until you confirm your email.
            <a class="link" href="<?= e(url('/verify-email')) ?>">Resend the link</a>.
        </div>
    </div>
<?php endif; ?>

<div class="page-head">
    <div>
        <h1>Good to see you, <?= e($firstName) ?></h1>
        <p>Here is what is happening across your wallet, orders and portfolio.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/transactions')) ?>"><i class="bi bi-arrow-left-right"></i> Transactions</a>
        <a class="btn btn-primary" href="<?= e(url('/add-funds')) ?>"><i class="bi bi-plus-circle"></i> Add funds</a>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.35fr 1fr;gap:18px;align-items:start;">
    <div class="balance-card">
        <div class="bc-label">Total wallet balance</div>
        <div class="bc-value"><?= e(money((int) $wallet['balance_minor'])) ?></div>
        <div class="bc-sub">Internal ledger balance &middot; <?= e($wallet['currency']) ?></div>

        <div class="balance-split">
            <div><span>Available</span><strong><?= e(money((int) $wallet['available_minor'])) ?></strong></div>
            <div><span>On hold</span><strong><?= e(money((int) $wallet['pending_minor'])) ?></strong></div>
            <div><span>Saved</span><strong><?= e(money($savingsTotal)) ?></strong></div>
        </div>

        <div class="balance-actions">
            <a class="btn btn-light btn-sm" href="<?= e(url('/add-funds')) ?>"><i class="bi bi-plus-lg"></i> Add funds</a>
            <a class="btn btn-sm" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.18);" href="<?= e(url('/wallet')) ?>">Wallet details</a>
        </div>
    </div>

    <div class="stack">
        <div class="card card-pad-sm">
            <div class="between">
                <div>
                    <div class="stat-label">30-day spend</div>
                    <div class="stat-value"><?= e(money((int) $overview['spend_minor'])) ?></div>
                </div>
                <div class="text-right">
                    <div class="stat-label">Deposits</div>
                    <div class="stat-value" style="font-size:1.1rem;color:var(--success);"><?= e(money((int) $overview['deposits_minor'])) ?></div>
                </div>
            </div>
            <div class="tiny muted mt-1">Net movement <?= e(money((int) $overview['net_minor'])) ?> across <?= (int) $overview['orders_total'] ?> order(s).</div>
        </div>

        <div class="card card-pad-sm">
            <div class="between">
                <div>
                    <div class="stat-label">Portfolio value</div>
                    <div class="stat-value"><?= e(money((int) $portfolio['value_minor'])) ?></div>
                </div>
                <span class="badge <?= ((int) $portfolio['unrealized_minor']) >= 0 ? 'badge-success' : 'badge-danger' ?>">
                    <?= ((int) $portfolio['unrealized_minor']) >= 0 ? '+' : '' ?><?= e(money((int) $portfolio['unrealized_minor'])) ?>
                </span>
            </div>
            <div class="tiny muted mt-1">Manually recorded holdings &middot; cost basis <?= e(money((int) $portfolio['cost_minor'])) ?></div>
        </div>

        <div class="card card-pad-sm">
            <div class="between">
                <div>
                    <div class="stat-label">Current plan</div>
                    <div class="stat-value" style="font-size:1.15rem;"><?= e($planName) ?></div>
                </div>
                <a class="btn btn-sm btn-outline" href="<?= e(url('/subscriptions')) ?>">Manage</a>
            </div>
        </div>
    </div>
</div>

<div class="stat-grid mt-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Pending orders</span><span class="stat-icon amber"><i class="bi bi-hourglass-split"></i></span></div>
        <div class="stat-value"><?= (int) ($orderCounts['pending'] ?? 0) ?></div>
        <div class="stat-note">Awaiting provider response</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Processing</span><span class="stat-icon blue"><i class="bi bi-arrow-repeat"></i></span></div>
        <div class="stat-value"><?= (int) ($orderCounts['processing'] ?? 0) ?></div>
        <div class="stat-note">Provider is fulfilling</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Completed</span><span class="stat-icon green"><i class="bi bi-check2-circle"></i></span></div>
        <div class="stat-value"><?= (int) ($orderCounts['completed'] ?? 0) ?></div>
        <div class="stat-note">Delivered orders</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Failed / refunded</span><span class="stat-icon red"><i class="bi bi-x-circle"></i></span></div>
        <div class="stat-value"><?= (int) ($orderCounts['failed'] ?? 0) + (int) ($orderCounts['refunded'] ?? 0) ?></div>
        <div class="stat-note">Funds returned to your balance</div>
    </div>
</div>

<div class="quick-actions mt-3">
    <a class="qa" href="<?= e(url('/marketplace')) ?>"><span class="ic"><i class="bi bi-bag"></i></span><span><strong>Buy a service</strong><span>Browse catalogue</span></span></a>
    <a class="qa" href="<?= e(url('/savings')) ?>"><span class="ic"><i class="bi bi-piggy-bank"></i></span><span><strong>Savings goals</strong><span><?= e(money($savingsTotal)) ?> saved</span></span></a>
    <a class="qa" href="<?= e(url('/crypto')) ?>"><span class="ic"><i class="bi bi-currency-bitcoin"></i></span><span><strong>Markets</strong><span>Live prices</span></span></a>
    <a class="qa" href="<?= e(url('/support')) ?>"><span class="ic"><i class="bi bi-life-preserver"></i></span><span><strong>Support</strong><span>Open a ticket</span></span></a>
</div>

<div class="grid mt-3" style="grid-template-columns:1.5fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head">
            <div>
                <h3 class="card-title">Wallet movement</h3>
                <p class="card-sub">Deposits against spending, by month</p>
            </div>
            <a class="link small" href="<?= e(url('/analytics')) ?>">Full analytics</a>
        </div>
        <div class="card-body">
            <?php if ($chart === []): ?>
                <div class="empty" style="padding:30px 10px;">
                    <div class="ei"><i class="bi bi-graph-up"></i></div>
                    <h4>No movement yet</h4>
                    <p>Fund your wallet or place an order to see monthly activity.</p>
                </div>
            <?php else: ?>
                <div class="chart-box sm">
                    <canvas data-chart="bar" data-label="Spend" data-label-2="Deposits" data-currency="<?= e($wallet['currency']) ?>"
                            data-labels='<?= json_encode($chartLabels, JSON_HEX_APOS | JSON_HEX_QUOT) ?>'
                            data-values='<?= json_encode($chartSpend) ?>'
                            data-values-2='<?= json_encode($chartDeposits) ?>'></canvas>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div><h3 class="card-title">Notifications</h3><p class="card-sub"><?= (int) $unread ?> unread</p></div>
            <a class="link small" href="<?= e(url('/notifications')) ?>">View all</a>
        </div>
        <div class="card-body">
            <?php if ($notifications === []): ?>
                <p class="small muted mb-0">No notifications yet. Account, order and security updates appear here.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($notifications as $notification): ?>
                        <div class="list-row">
                            <span class="ic <?= empty($notification['read_at']) ? '' : '' ?>"><i class="bi bi-bell"></i></span>
                            <div class="list-main">
                                <strong><?= e($notification['title']) ?></strong>
                                <span><?= e(mb_strimwidth((string) $notification['body'], 0, 70, '…')) ?></span>
                            </div>
                            <div class="list-side"><span><?= e(dt_human($notification['created_at'])) ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="grid mt-3" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head">
            <div><h3 class="card-title">Recent transactions</h3><p class="card-sub">Latest ledger entries</p></div>
            <a class="link small" href="<?= e(url('/transactions')) ?>">All</a>
        </div>
        <div class="card-body">
            <?php if ($recentTransactions === []): ?>
                <p class="small muted mb-0">No transactions yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentTransactions as $transaction): ?>
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-receipt"></i></span>
                            <div class="list-main">
                                <strong><?= e($transaction['description']) ?></strong>
                                <span class="mono"><?= e($transaction['reference']) ?></span>
                            </div>
                            <div class="list-side">
                                <strong><?= e(money((int) $transaction['amount_minor'])) ?></strong>
                                <span><?= e(dt($transaction['created_at'], 'd M')) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head">
            <div><h3 class="card-title">Recent orders</h3><p class="card-sub">Provider fulfilment status</p></div>
            <a class="link small" href="<?= e(url('/orders')) ?>">All orders</a>
        </div>
        <div class="card-body">
            <?php if ($recentOrders === []): ?>
                <div class="empty" style="padding:24px 10px;">
                    <div class="ei"><i class="bi bi-bag"></i></div>
                    <h4>No orders yet</h4>
                    <a class="btn btn-sm btn-outline" href="<?= e(url('/marketplace')) ?>">Browse services</a>
                </div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recentOrders as $order): ?>
                        <a class="list-row" href="<?= e(url('/orders/' . $order['id'])) ?>" style="color:inherit;">
                            <span class="ic"><i class="bi bi-bag-check"></i></span>
                            <div class="list-main">
                                <strong><?= e($order['service_name']) ?></strong>
                                <span><?= e(dt($order['created_at'], 'd M Y')) ?></span>
                            </div>
                            <div class="list-side">
                                <strong><?= e(money((int) $order['amount_minor'])) ?></strong>
                                <?= status_badge((string) $order['status']) ?>
                            </div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="card mt-3">
    <div class="card-head">
        <div><h3 class="card-title">Market overview</h3><p class="card-sub"><?= e($marketAttribution) ?></p></div>
        <a class="link small" href="<?= e(url('/crypto')) ?>">Open markets</a>
    </div>
    <div class="card-body">
        <?php if (($market['data'] ?? []) === []): ?>
            <p class="small muted mb-0"><?= e((string) ($market['message'] ?? 'Market data is temporarily unavailable.')) ?></p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Asset</th><th>Price</th><th>24h</th><th>Market cap</th></tr></thead>
                    <tbody>
                    <?php foreach ($market['data'] as $coin): ?>
                        <?php $up = ($coin['change_24h'] ?? 0) >= 0; ?>
                        <tr>
                            <td><span class="strong"><?= e($coin['symbol']) ?></span> <span class="cell-sub"><?= e($coin['name']) ?></span></td>
                            <td class="mono">$<?= e(number_format((float) $coin['price'], (float) $coin['price'] < 1 ? 6 : 2)) ?></td>
                            <td class="<?= $up ? 'delta-up' : 'delta-down' ?>"><?= $up ? '+' : '' ?><?= e(number_format((float) $coin['change_24h'], 2)) ?>%</td>
                            <td class="mono">$<?= e(number_format((float) $coin['market_cap'] / 1e9, 2)) ?>B</td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
