<?php
/**
 * @var array $customer
 * @var array $wallet
 * @var array $profile
 * @var array $orders
 * @var array $transactions
 * @var array $sessions
 * @var int $referralCount
 * @var array $subscription
 */
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1"><a class="link small" href="<?= e(url('/admin/users')) ?>"><i class="bi bi-arrow-left"></i> Customers</a></div>
        <h1><?= e($customer['name']) ?></h1>
        <p class="mono small"><?= e($customer['uuid']) ?> &middot; joined <?= e(dt($customer['created_at'])) ?></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) $customer['status']) ?>
        <span class="badge badge-muted"><?= e(ucfirst((string) $customer['role'])) ?></span>
    </div>
</div>

<div class="stat-grid mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Wallet balance</span><span class="stat-icon blue"><i class="bi bi-wallet2"></i></span></div>
        <div class="stat-value"><?= e(money((int) $wallet['balance_minor'])) ?></div>
        <div class="stat-note">Available <?= e(money((int) $wallet['available_minor'])) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Plan</span><span class="stat-icon cyan"><i class="bi bi-stars"></i></span></div>
        <div class="stat-value" style="font-size:1.1rem;"><?= e((string) ($subscription['plan']['name'] ?? 'Free')) ?></div>
        <div class="stat-note"><?= e((string) ($subscription['plan_slug'] ?? 'free')) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">KYC status</span><span class="stat-icon amber"><i class="bi bi-person-check"></i></span></div>
        <div class="stat-value" style="font-size:1.1rem;"><?= e(ucfirst((string) $customer['kyc_status'])) ?></div>
        <div class="stat-note">Email <?= empty($customer['email_verified_at']) ? 'unverified' : 'verified ' . e(dt($customer['email_verified_at'], 'd M Y')) ?></div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Referrals</span><span class="stat-icon green"><i class="bi bi-people"></i></span></div>
        <div class="stat-value"><?= (int) $referralCount ?></div>
        <div class="stat-note">Code <span class="mono"><?= e($customer['referral_code']) ?></span></div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card card-pad mb-2">
            <h3 style="font-size:1.02rem;">Account controls</h3>
            <form method="post" action="<?= e(url('/admin/users/' . $customer['id'] . '/status')) ?>" data-confirm="Change this account's status?">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field">
                        <label class="label" for="status">Status</label>
                        <select class="select" id="status" name="status">
                            <?php foreach (['active', 'pending', 'suspended', 'closed'] as $status): ?>
                                <option value="<?= e($status) ?>" <?= $customer['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="kyc_status">Verification</label>
                        <select class="select" id="kyc_status" name="kyc_status" form="kycForm">
                            <?php foreach (['none', 'pending', 'verified', 'rejected'] as $status): ?>
                                <option value="<?= e($status) ?>" <?= $customer['kyc_status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="note">Note to customer (optional)</label>
                    <input class="input" id="note" name="note" maxlength="500" placeholder="Explains the change in their notification">
                </div>
                <button class="btn btn-primary" type="submit">Update status</button>
            </form>
            <form id="kycForm" method="post" action="<?= e(url('/admin/users/' . $customer['id'] . '/kyc')) ?>" class="mt-2">
                <?= csrf_field() ?>
                <button class="btn btn-outline btn-sm" type="submit"><i class="bi bi-person-check"></i> Save verification status</button>
            </form>
        </div>

        <div class="card card-pad mb-2">
            <h3 style="font-size:1.02rem;">Manual wallet adjustment</h3>
            <p class="tiny muted">Every adjustment is written to the ledger with your administrator ID and an audit log entry.</p>
            <form method="post" action="<?= e(url('/admin/wallets/' . $wallet['id'] . '/adjust')) ?>" data-confirm="Apply this ledger adjustment?">
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field">
                        <label class="label" for="direction">Direction</label>
                        <select class="select" id="direction" name="direction">
                            <option value="credit">Credit (add funds)</option>
                            <option value="debit">Debit (remove funds)</option>
                        </select>
                    </div>
                    <div class="field">
                        <label class="label" for="amount">Amount (<?= e($wallet['currency']) ?>)</label>
                        <input class="input" type="number" step="0.01" min="0.01" id="amount" name="amount" required>
                    </div>
                </div>
                <div class="field">
                    <label class="label" for="reason">Reason</label>
                    <input class="input" id="reason" name="reason" required minlength="4" maxlength="255" placeholder="Goodwill credit — ticket #1042">
                </div>
                <button class="btn btn-outline" type="submit">Apply adjustment</button>
            </form>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Profile</h3><p class="card-sub">Customer-supplied details</p></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Email</span></div><div class="list-side"><strong class="small"><?= e($customer['email']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Phone</span></div><div class="list-side"><strong class="small"><?= e($customer['phone'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Country</span></div><div class="list-side"><strong><?= e($customer['country'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Company</span></div><div class="list-side"><strong class="small"><?= e($profile['company'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Business name</span></div><div class="list-side"><strong class="small"><?= e($profile['business_name'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Tax ID</span></div><div class="list-side"><strong class="small"><?= e($profile['tax_id'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>City</span></div><div class="list-side"><strong class="small"><?= e($profile['city'] ?? '—') ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Timezone</span></div><div class="list-side"><strong class="small"><?= e($customer['timezone']) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Last login</span></div><div class="list-side"><strong class="small"><?= e(dt($customer['last_login_at'])) ?> <?= e($customer['last_login_ip'] ?? '') ?></strong></div></div>
                </div>
            </div>
        </div>
    </div>

    <div>
        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Orders</h3><p class="card-sub">Latest ten</p></div></div>
            <div class="card-body">
                <?php if ($orders === []): ?>
                    <p class="small muted mb-0">No orders.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($orders as $order): ?>
                            <a class="list-row" href="<?= e(url('/admin/orders/' . $order['id'])) ?>" style="color:inherit;">
                                <div class="list-main"><strong><?= e($order['service_name']) ?></strong><span><?= e(dt($order['created_at'], 'd M Y H:i')) ?></span></div>
                                <div class="list-side"><strong><?= e(money((int) $order['amount_minor'])) ?></strong><?= status_badge((string) $order['status']) ?></div>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card mb-2">
            <div class="card-head"><div><h3 class="card-title">Ledger transactions</h3><p class="card-sub">Latest ten entries</p></div></div>
            <div class="card-body">
                <?php if ($transactions === []): ?>
                    <p class="small muted mb-0">No ledger entries.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($transactions as $transaction): ?>
                            <div class="list-row">
                                <div class="list-main"><strong class="mono"><?= e($transaction['reference']) ?></strong><span><?= e($transaction['description']) ?></span></div>
                                <div class="list-side"><strong><?= e(money((int) $transaction['amount_minor'])) ?></strong><span><?= e(dt($transaction['created_at'], 'd M')) ?></span></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Sessions</h3><p class="card-sub">Devices and sign-in history</p></div><a class="link small" href="<?= e(url('/admin/logs')) ?>">Audit log</a></div>
            <div class="card-body">
                <?php if ($sessions === []): ?>
                    <p class="small muted mb-0">No sessions recorded.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($sessions as $session): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-laptop"></i></span>
                                <div class="list-main">
                                    <strong class="small"><?= e(mb_strimwidth((string) ($session['user_agent'] ?? 'Unknown'), 0, 30, '…')) ?></strong>
                                    <span><?= e((string) ($session['ip_address'] ?? '—')) ?> · <?= e(dt_human($session['last_activity'])) ?></span>
                                </div>
                                <div class="list-side"><?= !empty($session['revoked_at']) ? status_badge('revoked') : status_badge('active') ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
