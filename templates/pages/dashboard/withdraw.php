<?php
/**
 * @var array $user
 * @var array $wallet
 * @var bool $enabled
 * @var int $minimum
 * @var int $fee
 * @var array $requests
 */
?>
<div class="page-head">
    <div>
        <h1>Withdraw Funds</h1>
        <p>Withdrawals are reviewed by the finance team before any payout is made.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/wallet')) ?>">Back to wallet</a></div>
</div>

<div class="grid" style="grid-template-columns:1.1fr 1fr;gap:18px;align-items:start;">
    <div class="card card-pad">
        <h3 style="font-size:1.08rem;">Request a withdrawal</h3>

        <?php if (!$enabled): ?>
            <div class="notice mt-2"><i class="bi bi-slash-circle"></i><span>Withdrawals are not enabled on this platform yet. An administrator must configure a payout method and enable withdrawals.</span></div>
        <?php else: ?>
            <p class="small muted">Available balance: <strong><?= e(money((int) $wallet['available_minor'])) ?></strong></p>
            <form method="post" action="<?= e(url('/withdraw')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label class="label" for="amount">Amount (<?= e($wallet['currency']) ?>)</label>
                    <div class="input-group">
                        <i class="bi bi-currency-dollar ig-icon"></i>
                        <input class="input" type="number" id="amount" name="amount" step="0.01"
                               min="<?= e(number_format($minimum / 100, 2, '.', '')) ?>" required value="<?= e(old('amount')) ?>" placeholder="0.00">
                    </div>
                    <div class="hint">Minimum <?= e(money($minimum)) ?><?= $fee > 0 ? ' · fee ' . e(money($fee)) : ' · no platform fee' ?>.</div>
                    <?php if (error_for('amount')): ?><div class="error-text"><?= e(error_for('amount')) ?></div><?php endif; ?>
                </div>
                <div class="field">
                    <label class="label" for="destination">Payout destination</label>
                    <input class="input" type="text" id="destination" name="destination" required minlength="6" maxlength="255"
                           value="<?= e(old('destination')) ?>" placeholder="Bank account or wallet address">
                    <div class="hint">Use the exact destination agreed with support. Requests with invalid details are rejected.</div>
                    <?php if (error_for('destination')): ?><div class="error-text"><?= e(error_for('destination')) ?></div><?php endif; ?>
                </div>
                <button class="btn btn-primary btn-block" type="submit"><i class="bi bi-send"></i> Submit request</button>
                <p class="tiny muted center mt-2 mb-0">Requested funds are held in a pending ledger account until approved or rejected.</p>
            </form>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Your requests</h3><p class="card-sub">Last 20 requests</p></div></div>
        <div class="card-body">
            <?php if ($requests === []): ?>
                <p class="small muted mb-0">No withdrawal requests yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($requests as $request): ?>
                        <div class="list-row">
                            <span class="ic out"><i class="bi bi-arrow-up-right"></i></span>
                            <div class="list-main">
                                <strong class="mono"><?= e($request['reference']) ?></strong>
                                <span><?= e(dt($request['created_at'], 'd M Y H:i')) ?><?= !empty($request['admin_note']) ? ' · ' . e($request['admin_note']) : '' ?></span>
                            </div>
                            <div class="list-side"><strong><?= e(money((int) $request['amount_minor'])) ?></strong><?= status_badge((string) $request['status']) ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
