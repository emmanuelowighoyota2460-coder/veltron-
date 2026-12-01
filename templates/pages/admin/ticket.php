<?php
/**
 * @var array $ticket
 * @var array $messages
 */
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1"><a class="link small" href="<?= e(url('/admin/support')) ?>"><i class="bi bi-arrow-left"></i> Support</a></div>
        <h1><?= e($ticket['subject']) ?></h1>
        <p><?= e($ticket['name']) ?> &middot; <?= e($ticket['email']) ?> &middot; ticket #<?= (int) $ticket['id'] ?></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) $ticket['status']) ?>
        <form method="post" action="<?= e(url('/admin/support/' . $ticket['id'] . '/status')) ?>">
            <?= csrf_field() ?>
            <div class="items-center gap-1">
                <select class="select" name="status" style="width:auto;height:40px;" aria-label="Ticket status">
                    <?php foreach (['open', 'pending', 'resolved', 'closed'] as $status): ?>
                        <option value="<?= e($status) ?>" <?= $ticket['status'] === $status ? 'selected' : '' ?>><?= e(ucfirst($status)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-outline" type="submit">Update</button>
            </div>
        </form>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.6fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Conversation</h3><p class="card-sub"><?= count($messages) ?> message(s)</p></div></div>
        <div class="card-body">
            <div class="chat">
                <?php foreach ($messages as $message): ?>
                    <div class="bubble <?= (int) $message['is_staff'] === 1 ? 'staff' : '' ?>">
                        <?= nl2br(e($message['body'])) ?>
                        <span class="meta"><?= e((string) ($message['author_name'] ?? ((int) $message['is_staff'] === 1 ? 'Staff' : 'Customer'))) ?> · <?= e(dt($message['created_at'], 'd M Y H:i')) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <hr>
            <form method="post" action="<?= e(url('/admin/support/' . $ticket['id'] . '/reply')) ?>">
                <?= csrf_field() ?>
                <div class="field">
                    <label class="label" for="message">Reply as support</label>
                    <textarea class="textarea" id="message" name="message" required minlength="2" maxlength="5000" rows="5" placeholder="Your reply to the customer…"></textarea>
                </div>
                <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Send reply</button>
                <p class="tiny muted mt-1 mb-0">The customer receives an in-app and email notification.</p>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Ticket details</h3></div></div>
        <div class="card-body">
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Customer</span></div><div class="list-side"><a class="link small" href="<?= e(url('/admin/users/' . $ticket['user_id'])) ?>"><?= e($ticket['name']) ?></a></div></div>
                <div class="list-row"><div class="list-main"><span>Email</span></div><div class="list-side"><strong class="small"><?= e($ticket['email']) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Category</span></div><div class="list-side"><strong><?= e(ucfirst((string) $ticket['category'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Priority</span></div><div class="list-side"><strong><?= e(ucfirst((string) $ticket['priority'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Opened</span></div><div class="list-side"><strong><?= e(dt($ticket['created_at'])) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Last reply</span></div><div class="list-side"><strong><?= e(dt($ticket['last_reply_at'])) ?></strong></div></div>
            </div>
        </div>
    </div>
</div>
