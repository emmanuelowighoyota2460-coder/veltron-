<?php
/**
 * @var array $user
 * @var array $sessions
 * @var string $currentHash
 */
?>
<div class="page-head">
    <div>
        <h1>Active sessions</h1>
        <p>Devices signed in to your account in the last 30 days.</p>
    </div>
    <div class="page-actions"><a class="btn btn-outline" href="<?= e(url('/settings/security')) ?>">Security centre</a></div>
</div>

<div class="card">
    <?php if ($sessions === []): ?>
        <div class="empty">
            <div class="ei"><i class="bi bi-laptop"></i></div>
            <h4>No active sessions</h4>
            <p>Sessions are recorded when you sign in and appear here until they expire or are revoked.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Device</th><th>IP address</th><th>Last activity</th><th>Signed in</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($sessions as $session): ?>
                    <?php $isCurrent = hash_equals((string) $session['token_hash'], $currentHash); ?>
                    <tr>
                        <td>
                            <div class="cell-main"><?= e(mb_strimwidth((string) ($session['user_agent'] ?? 'Unknown device'), 0, 48, '…')) ?></div>
                            <?php if ($isCurrent): ?><span class="badge badge-success">This device</span><?php endif; ?>
                        </td>
                        <td class="mono"><?= e((string) ($session['ip_address'] ?? '—')) ?></td>
                        <td class="nowrap"><?= e(dt($session['last_activity'])) ?></td>
                        <td class="nowrap"><?= e(dt($session['created_at'], 'd M Y')) ?></td>
                        <td class="text-right">
                            <form method="post" action="<?= e(url('/settings/sessions/' . $session['id'] . '/revoke')) ?>"
                                  data-confirm="<?= $isCurrent ? 'Sign out of this device?' : 'Revoke this session?' ?>">
                                <?= csrf_field() ?>
                                <button class="btn btn-sm btn-outline" type="submit"><?= $isCurrent ? 'Sign out' : 'Revoke' ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<p class="tiny muted mt-2">If you see a device you do not recognise, revoke it and change your password immediately.</p>
