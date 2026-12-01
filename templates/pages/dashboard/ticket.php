<?php
/**
 * @var array $user
 * @var array $ticket
 * @var array $messages
 */
$closed = $ticket['status'] === 'closed';
?>
<div class="page-head">
    <div>
        <div class="items-center gap-2 mb-1"><a class="link small" href="<?= e(url('/support')) ?>"><i class="bi bi-arrow-left"></i> Support</a></div>
        <h1><?= e($ticket['subject']) ?></h1>
        <p class="mono small">Ticket #<?= (int) $ticket['id'] ?> &middot; <?= e($ticket['category']) ?> &middot; opened <?= e(dt($ticket['created_at'])) ?></p>
    </div>
    <div class="page-actions">
        <?= status_badge((string) $ticket['status']) ?>
        <?php if (!$closed): ?>
            <form method="post" action="<?= e(url('/support/' . $ticket['id'] . '/close')) ?>" data-confirm="Close this ticket? You can open a new one any time.">
                <?= csrf_field() ?>
                <button class="btn btn-outline" type="submit"><i class="bi bi-x-circle"></i> Close ticket</button>
            </form>
        <?php endif; ?>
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
                        <span class="meta">
                            <?= e((string) ($message['author_name'] ?? ((int) $message['is_staff'] === 1 ? 'Support' : 'You'))) ?>
                            &middot; <?= e(dt($message['created_at'], 'd M Y H:i')) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!$closed): ?>
                <hr>
                <form method="post" action="<?= e(url('/support/' . $ticket['id'] . '/reply')) ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label class="label" for="message">Reply</label>
                        <textarea class="textarea" id="message" name="message" required minlength="2" maxlength="5000" rows="4" placeholder="Add more detail…"></textarea>
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-send"></i> Send reply</button>
                </form>
            <?php else: ?>
                <div class="notice mt-2"><i class="bi bi-lock"></i><span>This ticket is closed. Open a new ticket if you need further help.</span></div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Ticket details</h3></div></div>
            <div class="card-body">
                <div class="list">
                    <div class="list-row"><div class="list-main"><span>Status</span></div><div class="list-side"><?= status_badge((string) $ticket['status']) ?></div></div>
                    <div class="list-row"><div class="list-main"><span>Category</span></div><div class="list-side"><strong><?= e(ucfirst((string) $ticket['category'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Priority</span></div><div class="list-side"><strong><?= e(ucfirst((string) $ticket['priority'])) ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Last reply</span></div><div class="list-side"><strong><?= e(dt($ticket['last_reply_at'])) ?></strong></div></div>
                </div>
            </div>
        </div>

        <div class="notice mt-2"><i class="bi bi-shield-lock"></i><span>Never share passwords, API keys or one-time codes in a support thread.</span></div>
    </div>
</div>
