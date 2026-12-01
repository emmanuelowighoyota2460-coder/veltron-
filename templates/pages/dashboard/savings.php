<?php
/**
 * @var array $user
 * @var array $goals
 * @var array $contributions
 * @var int $total
 * @var array $wallet
 * @var int|null $limit
 * @var string $currency
 */
?>
<div class="page-head">
    <div>
        <h1>Savings</h1>
        <p>Set goals, contribute from your available balance and track progress.</p>
    </div>
    <div class="page-actions">
        <?php if ($limit !== null): ?>
            <span class="pill"><i class="bi bi-layers"></i> <?= count($goals) ?> / <?= (int) $limit ?> goals</span>
        <?php endif; ?>
        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createGoal"><i class="bi bi-plus-lg"></i> New goal</button>
    </div>
</div>

<div class="grid mb-3" style="grid-template-columns:1fr 1fr 1fr;gap:14px;">
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Total saved</span><span class="stat-icon green"><i class="bi bi-piggy-bank"></i></span></div>
        <div class="stat-value"><?= e(money($total)) ?></div>
        <div class="stat-note">Held in dedicated ledger accounts</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Active goals</span><span class="stat-icon blue"><i class="bi bi-bullseye"></i></span></div>
        <div class="stat-value"><?= count(array_filter($goals, static fn (array $g): bool => $g['status'] === 'active')) ?></div>
        <div class="stat-note"><?= count($goals) ?> total goals</div>
    </div>
    <div class="stat-card">
        <div class="stat-top"><span class="stat-label">Wallet available</span><span class="stat-icon cyan"><i class="bi bi-wallet2"></i></span></div>
        <div class="stat-value"><?= e(money((int) $wallet['available_minor'])) ?></div>
        <div class="stat-note">Source for contributions</div>
    </div>
</div>

<?php if ($goals === []): ?>
    <div class="card card-pad">
        <div class="empty">
            <div class="ei"><i class="bi bi-piggy-bank"></i></div>
            <h4>No savings goals yet</h4>
            <p>Create a goal with a target amount. Money you contribute moves from your available balance into the goal.</p>
            <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#createGoal">Create a goal</button>
        </div>
    </div>
<?php else: ?>
    <div class="grid grid-2 mb-3">
        <?php foreach ($goals as $goal): ?>
            <?php
            $target = max(1, (int) $goal['target_minor']);
            $progress = min(100, (int) round(((int) $goal['balance_minor'] / $target) * 100));
            $complete = $progress >= 100;
            ?>
            <div class="card card-pad">
                <div class="between mb-2">
                    <div>
                        <h3 style="font-size:1.05rem;margin-bottom:2px;"><?= e($goal['name']) ?></h3>
                        <p class="tiny muted mb-0">
                            <?= e(money((int) $goal['balance_minor'])) ?> of <?= e(money((int) $goal['target_minor'])) ?>
                            <?php if (!empty($goal['deadline'])): ?> &middot; due <?= e(dt($goal['deadline'], 'd M Y')) ?><?php endif; ?>
                        </p>
                    </div>
                    <?= status_badge((string) $goal['status']) ?>
                </div>

                <div class="progress mb-1"><div class="progress-bar <?= $complete ? 'green' : '' ?>" style="width:<?= $progress ?>%;"></div></div>
                <div class="between tiny muted mb-2"><span><?= $progress ?>% funded</span><span><?= e(money(max(0, $target - (int) $goal['balance_minor']))) ?> to go</span></div>

                <?php if ((int) $goal['recurring_amount_minor'] > 0): ?>
                    <div class="chip-list mb-2">
                        <span class="chip"><i class="bi bi-arrow-repeat"></i> <?= e(money((int) $goal['recurring_amount_minor'])) ?> <?= e($goal['recurring_interval']) ?></span>
                        <?php if ((int) $goal['auto_debit'] === 1): ?><span class="chip"><i class="bi bi-lightning"></i> Auto-debit on</span><?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($goal['status'] === 'active'): ?>
                    <form method="post" action="<?= e(url('/savings/' . $goal['id'] . '/contribute')) ?>" class="mb-2">
                        <?= csrf_field() ?>
                        <div class="items-center gap-1">
                            <input class="input" type="number" name="amount" step="0.01" min="0.01" placeholder="Amount" required aria-label="Contribution amount">
                            <button class="btn btn-primary" type="submit">Contribute</button>
                        </div>
                    </form>
                    <form method="post" action="<?= e(url('/savings/' . $goal['id'] . '/close')) ?>" data-confirm="Close this goal and return its balance to your wallet?">
                        <?= csrf_field() ?>
                        <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-x-circle"></i> Close and return funds</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-head"><div><h3 class="card-title">Contribution history</h3><p class="card-sub">Most recent 25 contributions</p></div></div>
    <div class="card-body">
        <?php if ($contributions === []): ?>
            <p class="small muted mb-0">No contributions yet.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead><tr><th>Date</th><th>Goal</th><th>Source</th><th class="text-right">Amount</th></tr></thead>
                    <tbody>
                    <?php foreach ($contributions as $contribution): ?>
                        <tr>
                            <td class="nowrap"><?= e(dt($contribution['created_at'], 'd M Y H:i')) ?></td>
                            <td><?= e($contribution['goal_name'] ?? 'Goal #' . $contribution['goal_id']) ?></td>
                            <td><span class="badge badge-muted"><?= e($contribution['source']) ?></span></td>
                            <td class="text-right mono amount-in">+<?= e(money((int) $contribution['amount_minor'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="createGoal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="post" action="<?= e(url('/savings/create')) ?>">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title">New savings goal</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="field"><label class="label" for="g-name">Goal name</label><input class="input" id="g-name" name="name" required maxlength="120" placeholder="Emergency fund"></div>
                <div class="form-grid">
                    <div class="field"><label class="label" for="g-target">Target amount (<?= e($currency) ?>)</label><input class="input" type="number" step="0.01" min="1" id="g-target" name="target" required></div>
                    <div class="field"><label class="label" for="g-deadline">Deadline (optional)</label><input class="input" type="date" id="g-deadline" name="deadline"></div>
                </div>
                <div class="field"><label class="label" for="g-initial">Initial contribution (optional)</label><input class="input" type="number" step="0.01" min="0" id="g-initial" name="initial" placeholder="0.00"></div>
                <div class="form-grid">
                    <div class="field"><label class="label" for="g-recurring">Recurring amount (optional)</label><input class="input" type="number" step="0.01" min="0" id="g-recurring" name="recurring_amount"></div>
                    <div class="field"><label class="label" for="g-interval">Interval</label>
                        <select class="select" id="g-interval" name="recurring_interval">
                            <option value="monthly">Monthly</option>
                            <option value="weekly">Weekly</option>
                        </select>
                    </div>
                </div>
                <label class="switch"><input type="checkbox" name="auto_debit" value="1"><span class="track"></span> Automatically debit scheduled contributions</label>
                <div class="notice mt-2"><i class="bi bi-info-circle"></i><span>Scheduled contributions run from the <span class="mono">savings:run</span> console command and only debit your available balance when funds exist.</span></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" type="button" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit">Create goal</button>
            </div>
        </form>
    </div></div>
</div>
