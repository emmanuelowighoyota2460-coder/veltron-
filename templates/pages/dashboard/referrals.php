<?php
/**
 * @var array $user
 * @var array $stats
 * @var array $referrals
 * @var array $commissions
 */
?>
<div class="page-head">
    <div>
        <h1>Referrals</h1>
        <p>Invite people to Veltron. Commission is credited only after a qualifying completed order.</p>
    </div>
</div>

<div class="grid mb-3" style="grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Referrals</span><span class="stat-icon blue"><i class="bi bi-people"></i></span></div>
        <div class="stat-value"><?= (int) $stats['total'] ?></div>
        <div class="stat-note"><?= (int) $stats['pending_count'] ?> awaiting qualification</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Qualified</span><span class="stat-icon green"><i class="bi bi-check2-circle"></i></span></div>
        <div class="stat-value"><?= (int) $stats['qualified'] ?></div>
        <div class="stat-note">Completed a qualifying order</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Commission earned</span><span class="stat-icon green"><i class="bi bi-cash-coin"></i></span></div>
        <div class="stat-value"><?= e(money((int) $stats['earned_minor'])) ?></div>
        <div class="stat-note">Approved and credited</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Pending</span><span class="stat-icon amber"><i class="bi bi-hourglass"></i></span></div>
        <div class="stat-value"><?= e(money((int) $stats['pending_minor'])) ?></div>
        <div class="stat-note">Awaiting administrator approval</div>
    </div>
</div>

<div class="card card-pad mb-3">
    <div class="grid grid-2" style="gap:20px;align-items:center;">
        <div>
            <h3 style="font-size:1.05rem;">Your referral link</h3>
            <p class="small muted">Share this link. Your code is recorded at registration and commission is calculated from qualifying order value.</p>
            <div class="copy-input">
                <input class="input" type="text" value="<?= e((string) $stats['link']) ?>" readonly aria-label="Referral link" data-referral-link>
                <button class="btn btn-primary" type="button" data-copy="<?= e((string) $stats['link']) ?>"><i class="bi bi-clipboard"></i> Copy</button>
            </div>
        </div>
        <div>
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Referral code</span></div><div class="list-side"><strong class="mono"><?= e((string) $stats['code']) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Commission rate</span></div><div class="list-side"><strong><?= e((string) settings('referral_commission_pct', '5')) ?>%</strong></div></div>
                <div class="list-row"><div class="list-main"><span>Qualification hold</span></div><div class="list-side"><strong><?= (int) settings('referral_hold_days', '7') ?> days</strong></div></div>
            </div>
        </div>
    </div>
</div>

<div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Referred accounts</h3><p class="card-sub">Status and contribution</p></div></div>
        <div class="card-body">
            <?php if ($referrals === []): ?>
                <p class="small muted mb-0">No referrals yet. Share your link to get started.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Customer</th><th>Status</th><th class="text-right">Earned</th></tr></thead>
                        <tbody>
                        <?php foreach ($referrals as $referral): ?>
                            <tr>
                                <td>
                                    <div class="cell-main"><?= e($referral['referee_name']) ?></div>
                                    <div class="cell-sub"><?= e(dt($referral['created_at'], 'd M Y')) ?></div>
                                </td>
                                <td><?= status_badge((string) $referral['status']) ?></td>
                                <td class="text-right mono"><?= e(money((int) $referral['earned_minor'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Commission history</h3><p class="card-sub">Approved amounts are credited to your wallet</p></div></div>
        <div class="card-body">
            <?php if ($commissions === []): ?>
                <p class="small muted mb-0">No commissions recorded yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($commissions as $commission): ?>
                        <div class="list-row">
                            <span class="ic in"><i class="bi bi-cash"></i></span>
                            <div class="list-main">
                                <strong><?= e($commission['referee_name']) ?></strong>
                                <span><?= e(dt($commission['created_at'], 'd M Y')) ?></span>
                            </div>
                            <div class="list-side"><strong><?= e(money((int) $commission['amount_minor'])) ?></strong><?= status_badge((string) $commission['status']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="notice mt-2"><i class="bi bi-shield-check"></i><span>Self-referrals, duplicate accounts and fraudulent orders are not eligible. Rewards remain pending until an administrator approves the qualifying event.</span></div>
