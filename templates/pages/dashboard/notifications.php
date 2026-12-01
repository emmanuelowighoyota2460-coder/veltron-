<?php
/**
 * @var array $user
 * @var array $notifications
 * @var array $preferences
 * @var int $unread
 * @var int $page
 * @var int $pages
 */
$inApp = [
    'inapp_transactions' => 'Transactions and deposits',
    'inapp_orders' => 'Order updates',
    'inapp_security' => 'Security alerts',
    'inapp_savings' => 'Savings reminders',
];
$email = [
    'email_transactions' => 'Transactions and deposits',
    'email_orders' => 'Order updates',
    'email_security' => 'Security alerts',
    'email_savings' => 'Savings reminders',
    'email_product' => 'Product announcements',
];
?>
<div class="page-head">
    <div>
        <h1>Notifications</h1>
        <p><?= (int) $unread ?> unread notification(s).</p>
    </div>
    <div class="page-actions">
        <?php if ($unread > 0): ?>
            <form method="post" action="<?= e(url('/notifications/read-all')) ?>">
                <?= csrf_field() ?>
                <button class="btn btn-outline" type="submit"><i class="bi bi-check2-all"></i> Mark all read</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Inbox</h3><p class="card-sub">Account, order and security updates</p></div></div>
        <div class="card-body">
            <?php if ($notifications === []): ?>
                <div class="empty" style="padding:30px 10px;">
                    <div class="ei"><i class="bi bi-bell"></i></div>
                    <h4>You're all caught up</h4>
                    <p>Notifications about deposits, orders and security appear here.</p>
                </div>
            <?php else: ?>
                <div class="list">
                    <?php foreach ($notifications as $notification): ?>
                        <div class="list-row">
                            <span class="ic <?= empty($notification['read_at']) ? 'in' : '' ?>"><i class="bi bi-bell<?= empty($notification['read_at']) ? '-fill' : '' ?>"></i></span>
                            <div class="list-main">
                                <strong><?= e($notification['title']) ?><?= empty($notification['read_at']) ? ' <span class="badge badge-info tiny">New</span>' : '' ?></strong>
                                <span><?= e($notification['body']) ?></span>
                                <span class="tiny muted"><?= e(dt($notification['created_at'])) ?> &middot; <?= e($notification['type']) ?></span>
                            </div>
                            <?php if (empty($notification['read_at'])): ?>
                                <div class="list-side">
                                    <button class="btn btn-sm btn-ghost" type="button"
                                            data-mark-read="<?= e(url('/notifications/' . $notification['id'] . '/read')) ?>">
                                        <i class="bi bi-check2"></i>
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?= \App\Core\View::partial('pagination', ['page' => $page, 'pages' => $pages, 'base' => '/notifications']) ?>
            <?php endif; ?>
        </div>
    </div>

    <form class="card" method="post" action="<?= e(url('/notifications/preferences')) ?>">
        <?= csrf_field() ?>
        <div class="card-head"><div><h3 class="card-title">Preferences</h3><p class="card-sub">Choose what reaches you</p></div></div>
        <div class="card-body">
            <div class="side-section" style="padding-top:0;">In-app</div>
            <?php foreach ($inApp as $key => $label): ?>
                <label class="switch mb-2 w-100">
                    <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($preferences[$key]) ? 'checked' : '' ?>>
                    <span class="track"></span> <?= e($label) ?>
                </label>
            <?php endforeach; ?>

            <hr>
            <div class="side-section" style="padding-top:0;">Email</div>
            <?php foreach ($email as $key => $label): ?>
                <label class="switch mb-2 w-100">
                    <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($preferences[$key]) ? 'checked' : '' ?>>
                    <span class="track"></span> <?= e($label) ?>
                </label>
            <?php endforeach; ?>

            <button class="btn btn-primary btn-block mt-2" type="submit">Save preferences</button>
            <p class="tiny muted mt-2 mb-0">Security alerts about password and two-factor changes are always delivered by email.</p>
        </div>
    </form>
</div>
