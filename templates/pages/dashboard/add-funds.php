<?php
/**
 * @var array $user
 * @var array $wallet
 * @var array $gateways
 * @var bool $depositsEnabled
 * @var int $minimum
 * @var int $maximum
 * @var array|null $pendingDeposit
 * @var array $recent
 */
$minMajor = number_format($minimum / 100, 2, '.', '');
$maxMajor = number_format($maximum / 100, 2, '.', '');
?>
<div class="page-head">
    <div>
        <h1>Add Funds</h1>
        <p>Deposits are credited only after the payment gateway confirms the payment.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/wallet')) ?>">Back to wallet</a></div>
</div>

<?php if ($pendingDeposit !== null): ?>
    <div class="alert alert-info">
        <i class="bi bi-hourglass-split"></i>
        <div>
            <strong>Deposit <?= e($pendingDeposit['reference']) ?> is <?= e($pendingDeposit['status']) ?>.</strong>
            Amount <?= e(money((int) $pendingDeposit['amount_minor'])) ?> via <?= e(ucfirst($pendingDeposit['gateway'])) ?>.
            <?php if (!empty($pendingDeposit['checkout_url'])): ?>
                <a class="link" href="<?= e($pendingDeposit['checkout_url']) ?>">Resume checkout</a>.
            <?php else: ?>
                If you have paid, the confirmation is verified automatically by the gateway webhook.
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:1.2fr 1fr;gap:18px;align-items:start;">
    <div class="card card-pad">
        <h3 style="font-size:1.08rem;">Fund your wallet</h3>

        <?php if (!$depositsEnabled || $gateways === []): ?>
            <div class="notice mt-2">
                <i class="bi bi-slash-circle"></i>
                <span>
                    Deposits are currently disabled because no payment gateway is configured and enabled.
                    An administrator must configure a gateway and switch deposits on before funding is possible.
                    Until then no payment can be taken and no balance is credited.
                </span>
            </div>
            <a class="btn btn-outline mt-2" href="<?= e(url('/support')) ?>">Contact support</a>
        <?php else: ?>
            <form method="post" action="<?= e(url('/add-funds')) ?>" novalidate>
                <?= csrf_field() ?>

                <div class="field">
                    <label class="label" for="amount">Amount (<?= e($wallet['currency']) ?>)</label>
                    <div class="input-group">
                        <i class="bi bi-currency-dollar ig-icon"></i>
                        <input class="input" type="number" id="amount" name="amount" step="0.01"
                               min="<?= e($minMajor) ?>" max="<?= e($maxMajor) ?>" required
                               value="<?= e(old('amount')) ?>" placeholder="0.00">
                    </div>
                    <div class="hint">Minimum <?= e(money($minimum)) ?> &middot; maximum <?= e(money($maximum)) ?>.</div>
                    <?php if (error_for('amount')): ?><div class="error-text"><?= e(error_for('amount')) ?></div><?php endif; ?>
                </div>

                <div class="chip-list mb-2">
                    <?php foreach ([2500, 5000, 10000, 25000] as $preset): ?>
                        <button class="chip" type="button" data-amount="<?= e(number_format($preset / 100, 2, '.', '')) ?>" data-amount-target="#amount">
                            <?= e(money($preset)) ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="field">
                    <label class="label" for="gateway">Payment method</label>
                    <select class="select" id="gateway" name="gateway" required>
                        <?php foreach ($gateways as $gateway): ?>
                            <option value="<?= e($gateway->slug()) ?>"><?= e($gateway->label()) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (error_for('gateway')): ?><div class="error-text"><?= e(error_for('gateway')) ?></div><?php endif; ?>
                </div>

                <button class="btn btn-primary btn-block btn-lg" type="submit"><i class="bi bi-lock"></i> Continue to payment</button>
                <p class="tiny muted center mt-2 mb-0">You will be redirected to the gateway's secure checkout. Veltron never stores card details.</p>
            </form>
        <?php endif; ?>
    </div>

    <div>
        <div class="card card-pad-sm mb-2">
            <div class="stat-label">Current balance</div>
            <div class="stat-value"><?= e(money((int) $wallet['balance_minor'])) ?></div>
            <div class="tiny muted">Available <?= e(money((int) $wallet['available_minor'])) ?></div>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Deposit history</h3><p class="card-sub">Most recent six</p></div></div>
            <div class="card-body">
                <?php if ($recent === []): ?>
                    <p class="small muted mb-0">No deposits recorded yet.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach ($recent as $deposit): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-credit-card"></i></span>
                                <div class="list-main">
                                    <strong class="mono"><?= e($deposit['reference']) ?></strong>
                                    <span><?= e(ucfirst($deposit['gateway'])) ?> &middot; <?= e(dt($deposit['created_at'], 'd M Y')) ?></span>
                                </div>
                                <div class="list-side"><strong><?= e(money((int) $deposit['amount_minor'])) ?></strong><?= status_badge((string) $deposit['status']) ?></div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="notice mt-2"><i class="bi bi-shield-check"></i><span>Send funds only through the checkout shown here. Deposits sent to any other address cannot be recovered.</span></div>
    </div>
</div>
