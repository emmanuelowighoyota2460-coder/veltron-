<?php
/**
 * @var array $user
 * @var array $tickets
 * @var int $openCount
 */
$categories = ['general' => 'General', 'orders' => 'Orders', 'wallet' => 'Wallet', 'technical' => 'Technical', 'security' => 'Security'];
?>
<div class="page-head">
    <div>
        <h1>Support</h1>
        <p><?= (int) $openCount ?> open ticket(s). Our team replies within one business day.</p>
    </div>
    <div class="page-actions">
        <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#newTicket"><i class="bi bi-plus-lg"></i> New ticket</button>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.5fr 1fr;gap:18px;align-items:start;">
    <div class="card">
        <div class="card-head"><div><h3 class="card-title">Your tickets</h3><p class="card-sub">Newest first</p></div></div>
        <div class="card-body">
            <?php if ($tickets === []): ?>
                <div class="empty" style="padding:30px 10px;">
                    <div class="ei"><i class="bi bi-life-preserver"></i></div>
                    <h4>No tickets yet</h4>
                    <p>Open a ticket for account-specific help with an order, deposit or security concern.</p>
                    <button class="btn btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#newTicket">Open a ticket</button>
                </div>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>Subject</th><th>Category</th><th>Status</th><th>Updated</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($tickets as $ticket): ?>
                            <tr>
                                <td><div class="cell-main"><?= e($ticket['subject']) ?></div><div class="cell-sub mono">#<?= (int) $ticket['id'] ?></div></td>
                                <td><span class="badge badge-muted"><?= e($ticket['category']) ?></span></td>
                                <td><?= status_badge((string) $ticket['status']) ?></td>
                                <td class="nowrap"><?= e(dt_human($ticket['updated_at'])) ?></td>
                                <td class="text-right"><a class="btn btn-sm btn-outline" href="<?= e(url('/support/' . $ticket['id'])) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card card-pad mb-2">
            <h3 style="font-size:1.02rem;">Before you open a ticket</h3>
            <ul class="feature-list" style="margin-top:12px;">
                <li><i class="bi bi-check2"></i> Check the <a class="link" href="<?= e(url('/help')) ?>">help centre</a> for step-by-step guides.</li>
                <li><i class="bi bi-check2"></i> Have your order or deposit reference ready.</li>
                <li><i class="bi bi-check2"></i> Never include passwords, API keys or one-time codes.</li>
            </ul>
        </div>
        <div class="notice"><i class="bi bi-shield-lock"></i><span>Support staff can see your transaction references but will never ask you to confirm a password or two-factor code.</span></div>
    </div>
</div>

<div class="modal fade" id="newTicket" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog"><div class="modal-content">
        <form method="post" action="<?= e(url('/support/create')) ?>">
            <?= csrf_field() ?>
            <div class="modal-header"><h5 class="modal-title">New support ticket</h5><button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">
                <div class="field"><label class="label" for="subject">Subject</label><input class="input" id="subject" name="subject" required minlength="3" maxlength="190" placeholder="Brief summary of the issue"></div>
                <div class="field"><label class="label" for="category">Category</label>
                    <select class="select" id="category" name="category" required>
                        <?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="field"><label class="label" for="message">Describe the issue</label>
                    <textarea class="textarea" id="message" name="message" required minlength="10" maxlength="5000" rows="6" placeholder="Include order or deposit references if relevant."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-outline" type="button" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary" type="submit">Create ticket</button>
            </div>
        </form>
    </div></div>
</div>
