<?php
/**
 * @var array $user
 * @var array $orders
 * @var string $status
 * @var int $page
 * @var int $pages
 * @var int $total
 */
$tabs = ['' => 'All', 'pending' => 'Pending', 'processing' => 'Processing', 'completed' => 'Completed', 'failed' => 'Failed', 'refunded' => 'Refunded'];
?>
<div class="page-head">
    <div>
        <h1>My Orders</h1>
        <p><?= number_format($total) ?> order(s) in this view.</p>
    </div>
    <div class="page-actions"><a class="btn btn-primary" href="<?= e(url('/marketplace')) ?>"><i class="bi bi-bag"></i> Buy a service</a></div>
</div>

<div class="chip-list mb-3">
    <?php foreach ($tabs as $key => $label): ?>
        <a class="chip <?= $status === $key ? 'active' : '' ?>" href="<?= e(url('/orders' . ($key !== '' ? '?status=' . $key : ''))) ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
</div>

<div class="card">
    <?php if ($orders === []): ?>
        <div class="empty">
            <div class="ei"><i class="bi bi-receipt"></i></div>
            <h4>No orders here</h4>
            <p>When you purchase a digital service it appears here with its provider status timeline.</p>
            <a class="btn btn-primary" href="<?= e(url('/marketplace')) ?>">Browse services</a>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                <tr><th>Order</th><th>Service</th><th>Amount</th><th>Status</th><th>Created</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($orders as $order): ?>
                    <tr>
                        <td class="mono">#<?= (int) $order['id'] ?></td>
                        <td>
                            <div class="cell-main"><?= e($order['service_name']) ?></div>
                            <div class="cell-sub mono"><?= e($order['service_slug']) ?></div>
                        </td>
                        <td class="mono"><?= e(money((int) $order['amount_minor'])) ?></td>
                        <td><?= status_badge((string) $order['status']) ?></td>
                        <td class="nowrap"><?= e(dt($order['created_at'], 'd M Y H:i')) ?></td>
                        <td class="text-right"><a class="btn btn-sm btn-outline" href="<?= e(url('/orders/' . $order['id'])) ?>">View</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= \App\Core\View::partial('pagination', ['page' => $page, 'pages' => $pages, 'base' => '/orders']) ?>
    <?php endif; ?>
</div>

<p class="tiny muted mt-2">Orders are fulfilled by third-party providers. Status changes arrive through verified webhooks; a failed order is refunded to your wallet automatically.</p>
