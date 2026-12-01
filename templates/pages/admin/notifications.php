<?php
/**
 * @var array $recent
 * @var int $userCount
 */
?>
<div class="page-head">
    <div>
        <h1>Notifications</h1>
        <p>Broadcast in-app messages to customers or staff. <?= number_format($userCount) ?> active account(s).</p>
    </div>
</div>

<div class="grid" style="grid-template-columns:1fr 1.3fr;gap:18px;align-items:start;">
    <div class="card card-pad">
        <h3 style="font-size:1.05rem;">Send a broadcast</h3>
        <form method="post" action="<?= e(url('/admin/notifications/broadcast')) ?>" data-confirm="Deliver this broadcast to every matching account?">
            <?= csrf_field() ?>
            <div class="field">
                <label class="label" for="title">Title</label>
                <input class="input" id="title" name="title" required minlength="3" maxlength="160" placeholder="Scheduled maintenance">
            </div>
            <div class="field">
                <label class="label" for="body">Message</label>
                <textarea class="textarea" id="body" name="body" required minlength="5" maxlength="2000" rows="5" placeholder="Explain what is changing and when."></textarea>
            </div>
            <div class="field">
                <label class="label" for="audience">Audience</label>
                <select class="select" id="audience" name="audience" required>
                    <option value="all">All active accounts</option>
                    <option value="staff">Staff only</option>
                </select>
            </div>
            <button class="btn btn-primary btn-block" type="submit"><i class="bi bi-megaphone"></i> Send broadcast</button>
            <p class="tiny muted mt-2 mb-0">Broadcasts are written directly to each recipient's notification feed. Email is not sent by this action.</p>
        </form>
    </div>

    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Recent broadcasts</h3><p class="card-sub">Latest 30 deliveries</p></div></div>
        <div class="card-body">
            <?php if ($recent === []): ?>
                <p class="small muted mb-0">No broadcasts sent yet.</p>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($recent as $notification): ?>
                        <div class="list-row">
                            <span class="ic"><i class="bi bi-megaphone"></i></span>
                            <div class="list-main">
                                <strong><?= e($notification['title']) ?></strong>
                                <span><?= e(mb_strimwidth((string) $notification['body'], 0, 90, '…')) ?></span>
                                <span class="tiny muted">To <?= e($notification['name']) ?> · <?= e(dt($notification['created_at'], 'd M Y H:i')) ?></span>
                            </div>
                            <div class="list-side"><?= empty($notification['read_at']) ? status_badge('pending') : status_badge('read') ?></div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
