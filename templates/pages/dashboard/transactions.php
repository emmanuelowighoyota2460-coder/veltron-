<?php
/**
 * @var array $user
 * @var array $wallet
 * @var array $transactions
 * @var string $from
 * @var string $to
 * @var int $page
 * @var int $pages
 * @var int $total
 */
?>
<div class="page-head">
    <div>
        <h1>Transactions</h1>
        <p><?= number_format($total) ?> wallet transaction(s) between <?= e(dt($from, 'd M Y')) ?> and <?= e(dt($to, 'd M Y')) ?>.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/transactions/export?format=csv&from=' . urlencode($from) . '&to=' . urlencode($to))) ?>"><i class="bi bi-filetype-csv"></i> CSV</a>
        <a class="btn btn-outline" href="<?= e(url('/transactions/export?format=pdf&from=' . urlencode($from) . '&to=' . urlencode($to))) ?>"><i class="bi bi-filetype-pdf"></i> PDF</a>
        <a class="btn btn-primary" href="<?= e(url('/add-funds')) ?>"><i class="bi bi-plus-circle"></i> Add funds</a>
    </div>
</div>

<div class="card">
    <form class="table-toolbar" method="get" action="<?= e(url('/transactions')) ?>">
        <div class="filters">
            <div>
                <label class="label" for="from" style="margin-bottom:4px;">From</label>
                <input class="input" type="date" id="from" name="from" value="<?= e($from) ?>" style="height:40px;">
            </div>
            <div>
                <label class="label" for="to" style="margin-bottom:4px;">To</label>
                <input class="input" type="date" id="to" name="to" value="<?= e($to) ?>" style="height:40px;">
            </div>
            <div style="align-self:flex-end;">
                <button class="btn btn-outline" type="submit"><i class="bi bi-funnel"></i> Filter</button>
            </div>
        </div>
        <div class="tiny muted">Balance: <strong><?= e(money((int) $wallet['balance_minor'])) ?></strong></div>
    </form>

    <?php if ($transactions === []): ?>
        <div class="empty">
            <div class="ei"><i class="bi bi-receipt"></i></div>
            <h4>No transactions in this period</h4>
            <p>Adjust the date range or add funds to get started.</p>
            <a class="btn btn-outline" href="<?= e(url('/add-funds')) ?>">Add funds</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr>
                    <th>Date</th>
                    <th>Reference</th>
                    <th>Type</th>
                    <th>Description</th>
                    <th>Direction</th>
                    <th class="text-right">Amount</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($transactions as $transaction): ?>
                    <?php $credit = ($transaction['direction'] ?? '') === 'credit'; ?>
                    <tr>
                        <td class="nowrap"><?= e(dt($transaction['created_at'], 'd M Y H:i')) ?></td>
                        <td class="mono"><?= e($transaction['reference']) ?></td>
                        <td><span class="badge badge-muted"><?= e($transaction['type']) ?></span></td>
                        <td><?= e($transaction['description']) ?></td>
                        <td><span class="<?= $credit ? 'delta-up' : 'delta-down' ?>"><?= $credit ? 'Credit' : 'Debit' ?></span></td>
                        <td class="text-right mono <?= $credit ? 'amount-in' : '' ?>"><?= $credit ? '+' : '−' ?><?= e(money((int) $transaction['wallet_amount'])) ?></td>
                        <td><?= status_badge((string) $transaction['status']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\View::partial('pagination', ['page' => $page, 'pages' => $pages, 'base' => '/transactions']) ?>
    <?php endif; ?>
</div>
