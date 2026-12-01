<?php
/**
 * @var array $user
 * @var array $wallet
 * @var array $deposits
 * @var array $withdrawals
 * @var array $transactions
 * @var array $totals
 * @var bool $depositsEnabled
 * @var bool $withdrawalsEnabled
 */
?>
<div class="page-head">
    <div>
        <h1>My Wallet</h1>
        <p>Balances are calculated server-side from the double-entry ledger.</p>
    </div>
    <div class="page-actions">
        <?php if ($withdrawalsEnabled): ?>
            <a class="btn btn-outline" href="<?= e(url('/withdraw')) ?>"><i class="bi bi-arrow-up-right"></i> Withdraw</a>
        <?php endif; ?>
        <a class="btn btn-primary" href="<?= e(url('/add-funds')) ?>"><i class="bi bi-plus-circle"></i> Add funds</a>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.3fr 1fr;gap:18px;align-items:start;">
    <div class="balance-card">
        <div class="bc-label">Wallet balance</div>
        <div class="bc-value"><?= e(money((int) $wallet['balance_minor'])) ?></div>
        <div class="bc-sub"><?= e($wallet['currency']) ?> &middot; opened <?= e(dt($wallet['created_at'], 'd M Y')) ?></div>
        <div class="balance-split">
            <div><span>Available</span><strong><?= e(money((int) $wallet['available_minor'])) ?></strong></div>
            <div><span>Pending / held</span><strong><?= e(money((int) $wallet['pending_minor'])) ?></strong></div>
        </div>
        <div class="balance-actions">
            <a class="btn btn-light btn-sm" href="<?= e(url('/transactions/export?format=csv')) ?>"><i class="bi bi-download"></i> CSV</a>
            <a class="btn btn-sm" style="background:rgba(255,255,255,.1);color:#fff;border-color:rgba(255,255,255,.18);" href="<?= e(url('/wallet/statement')) ?>"><i class="bi bi-file-earmark-pdf"></i> Statement</a>
        </div>
    </div>

    <div class="grid" style="grid-template-columns:1fr 1fr;gap:12px;">
        <div class="stat-card">
            <div class="stat-top"><span class="stat-label">Total deposits</span><span class="stat-icon green"><i class="bi bi-arrow-down-left"></i></span></div>
            <div class="stat-value" style="font-size:1.2rem;"><?= e(money((int) $totals['deposits'])) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span class="stat-label">Total spending</span><span class="stat-icon blue"><i class="bi bi-arrow-up-right"></i></span></div>
            <div class="stat-value" style="font-size:1.2rem;"><?= e(money((int) $totals['spend'])) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span class="stat-label">Refunds</span><span class="stat-icon amber"><i class="bi bi-arrow-counterclockwise"></i></span></div>
            <div class="stat-value" style="font-size:1.2rem;"><?= e(money((int) $totals['refunds'])) ?></div>
        </div>
        <div class="stat-card">
            <div class="stat-top"><span class="stat-label">Funding status</span><span class="stat-icon <?= $depositsEnabled ? 'green' : 'red' ?>"><i class="bi bi-<?= $depositsEnabled ? 'check2-circle' : 'slash-circle' ?>"></i></span></div>
            <div class="stat-value" style="font-size:1rem;"><?= $depositsEnabled ? 'Enabled' : 'Awaiting setup' ?></div>
        </div>
    </div>
</div>

<?php if (!$depositsEnabled): ?>
    <div class="notice mt-3">
        <i class="bi bi-info-circle"></i>
        <span>Deposits are not enabled yet. An administrator must configure a payment gateway and switch deposits on before funds can be added. No balance is credited without a verified gateway confirmation.</span>
    </div>
<?php endif; ?>

<div class="grid mt-3" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Recent transactions</h3><p class="card-sub">Every movement carries a unique reference</p></div><a class="link small" href="<?= e(url('/transactions')) ?>">View all</a></div>
        <div class="card-body">
            <?php if ($transactions === []): ?>
                <p class="small muted mb-0">No wallet movements yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($transactions as $transaction): ?>
                        <?php $credit = ($transaction['direction'] ?? '') === 'credit'; ?>
                        <div class="list-row">
                            <span class="ic <?= $credit ? 'in' : 'out' ?>"><i class="bi bi-<?= $credit ? 'arrow-down-left' : 'arrow-up-right' ?>"></i></span>
                            <div class="list-main">
                                <strong><?= e($transaction['description']) ?></strong>
                                <span class="mono"><?= e($transaction['reference']) ?></span>
                            </div>
                            <div class="list-side">
                                <strong class="<?= $credit ? 'amount-in' : '' ?>"><?= $credit ? '+' : '−' ?><?= e(money((int) $transaction['wallet_amount'])) ?></strong>
                                <span><?= e(dt_human($transaction['created_at'])) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Deposits</h3><p class="card-sub">Gateway-confirmed funding</p></div></div>
            <div class="card-body">
                <?php if ($deposits === []): ?>
                    <p class="small muted mb-0">No deposits yet.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($deposits as $deposit): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-credit-card"></i></span>
                                <div class="list-main">
                                    <strong class="mono"><?= e($deposit['reference']) ?></strong>
                                    <span><?= e(ucfirst($deposit['gateway'])) ?> &middot; <?= e(dt($deposit['created_at'], 'd M Y H:i')) ?></span>
                                </div>
                                <div class="list-side">
                                    <strong><?= e(money((int) $deposit['amount_minor'])) ?></strong>
                                    <?= status_badge((string) $deposit['status']) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($withdrawals !== []): ?>
            <div class="card">
                <div class="card-head"><div><h3 class="card-title">Withdrawals</h3><p class="card-sub">Reviewed by the finance team</p></div></div>
                <div class="card-body">
                    <div class="list">
                        <?php foreach ($withdrawals as $withdrawal): ?>
                            <div class="list-row">
                                <span class="ic out"><i class="bi bi-arrow-up-right"></i></span>
                                <div class="list-main"><strong class="mono"><?= e($withdrawal['reference']) ?></strong><span><?= e($withdrawal['destination']) ?></span></div>
                                <div class="list-side"><strong><?= e(money((int) $withdrawal['amount_minor'])) ?></strong><?= status_badge((string) $withdrawal['status']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
