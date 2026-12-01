<?php
/**
 * @var array $tickets
 * @var array $contacts
 */
?>
<div class="page-head">
    <div>
        <h1>Support</h1>
        <p><?= count($tickets) ?> ticket(s) and <?= count($contacts) ?> contact message(s).</p>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.4fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Tickets</h3><p class="card-sub">Open and pending first</p></div></div>
        <div class="card-body">
            <?php if ($tickets === []): ?>
                <div class="empty" style="padding:26px 10px;"><div class="ei"><i class="bi bi-life-preserver"></i></div><h4>No tickets</h4><p>Customer support requests will appear here.</p></div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Ticket</th><th>Customer</th><th>Status</th><th>Updated</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($tickets as $ticket): ?>
                            <tr>
                                <td>
                                    <div class="cell-main"><?= e(mb_strimwidth((string) $ticket['subject'], 0, 44, '…')) ?></div>
                                    <div class="cell-sub mono">#<?= (int) $ticket['id'] ?> · <?= e($ticket['category']) ?></div>
                                </td>
                                <td><div class="cell-main"><?= e($ticket['name']) ?></div><div class="cell-sub"><?= e($ticket['email']) ?></div></td>
                                <td><?= status_badge((string) $ticket['status']) ?></td>
                                <td class="nowrap"><?= e(dt_human($ticket['updated_at'])) ?></td>
                                <td class="text-right"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/support/' . $ticket['id'])) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Contact form</h3><p class="card-sub">Public enquiries (not ticketed)</p></div></div>
        <div class="card-body">
            <?php if ($contacts === []): ?>
                <p class="small muted mb-0">No contact messages.</p>
            <?php else: ?>
                <div class="list" style="max-height:640px;overflow-y:auto;">
                    <?php foreach ($contacts as $message): ?>
                        <div class="list-row" style="align-items:flex-start;">
                            <span class="ic"><i class="bi bi-envelope"></i></span>
                            <div class="list-main">
                                <strong><?= e($message['subject']) ?></strong>
                                <span><?= e($message['name']) ?> · <?= e($message['email']) ?> · <?= e(dt($message['created_at'], 'd M Y H:i')) ?></span>
                                <div class="small muted mt-1"><?= e(mb_strimwidth((string) $message['message'], 0, 180, '…')) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
