<?php
/**
 * @var array $referrals
 * @var array $commissions
 * @var string|int $commissionPct
 * @var string|int $holdDays
 */
?>
<div class="page-head">
    <div>
        <h1>Referrals</h1>
        <p>Commission rate <?= e((string) $commissionPct) ?>% · <?= (int) $holdDays ?>-day hold after the qualifying order.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/admin/settings')) ?>">Programme settings</a></div>
</div>

<div class="grid grid-3 mb-3">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Referrals</span><span class="stat-icon blue"><i class="bi bi-people"></i></span></div>
        <div class="stat-value"><?= count($referrals) ?></div>
        <div class="stat-note">Most recent 100</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Pending commissions</span><span class="stat-icon amber"><i class="bi bi-hourglass"></i></span></div>
        <div class="stat-value"><?= count(array_filter($commissions, static fn (array $c): bool => $c['status'] === 'pending')) ?></div>
        <div class="stat-note">Need approval</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Approved value</span><span class="stat-icon green"><i class="bi bi-cash-coin"></i></span></div>
        <div class="stat-value"><?= e(money(array_sum(array_map(static fn (array $c): int => in_array($c['status'], ['approved', 'paid'], true) ? (int) $c['amount_minor'] : 0, $commissions)))) ?></div>
        <div class="stat-note">Credited to referrers</div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Commission queue</h3><p class="card-sub">Approval credits the referrer's wallet</p></div></div>
        <div class="card-body">
            <?php if ($commissions === []): ?>
                <p class="small muted mb-0">No commissions recorded.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Referrer</th><th>Referred</th><th>Amount</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($commissions as $commission): ?>
                            <tr>
                                <td class="cell-main"><?= e($commission['user_name']) ?></td>
                                <td class="cell-sub"><?= e($commission['referee_name']) ?></td>
                                <td class="mono"><?= e(money((int) $commission['amount_minor'])) ?></td>
                                <td><?= status_badge((string) $commission['status']) ?></td>
                                <td class="text-right">
                                    <?php if ($commission['status'] === 'pending'): ?>
                                        <div class="row-actions">
                                            <form method="post" action="<?= e(url('/admin/referrals/commissions/' . $commission['id'] . '/approve')) ?>" data-confirm="Approve and credit this commission?">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm btn-primary" type="submit">Approve</button>
                                            </form>
                                            <form method="post" action="<?= e(url('/admin/referrals/commissions/' . $commission['id'] . '/reject')) ?>" data-confirm="Reject this commission?">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-sm btn-outline" type="submit">Reject</button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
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
        <div class="card-head"><div><h3 class="card-title">Referral relationships</h3><p class="card-sub">Who referred whom</p></div></div>
        <div class="card-body">
            <?php if ($referrals === []): ?>
                <p class="small muted mb-0">No referrals recorded yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($referrals as $referral): ?>
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-person-plus"></i></span>
                            <div class="list-main">
                                <strong><?= e($referral['referee_name']) ?></strong>
                                <span>referred by <?= e($referral['referrer_name']) ?> · code <?= e($referral['code']) ?></span>
                            </div>
                            <div class="list-side"><?= status_badge((string) $referral['status']) ?><span><?= e(dt($referral['created_at'], 'd M Y')) ?></span></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
