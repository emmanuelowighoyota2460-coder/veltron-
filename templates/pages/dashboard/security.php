<?php
/**
 * @var array $user
 * @var array|null $twoFactor
 * @var bool $twoFactorEnabled
 * @var int $backupCodesLeft
 * @var array $sessions
 * @var bool $telegramConfigured
 * @var string|null $telegramChatId
 * @var array|null $setup
 * @var array $newCodes
 */
?>
<div class="page-head">
    <div>
        <h1>Security</h1>
        <p>Two-factor authentication, backup codes and connected devices.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/settings')) ?>">Account settings</a>
        <a class="btn btn-outline" href="<?= e(url('/settings/sessions')) ?>">Sessions</a>
    </div>
</div>

<?php if ($newCodes !== []): ?>
    <div class="card card-pad mb-3" style="border-color:var(--warning);">
        <div class="between mb-2">
            <h3 style="font-size:1.05rem;margin:0;">Save your backup codes now</h3>
            <span class="badge badge-warning">Shown once</span>
        </div>
        <p class="small muted">Each code can be used once if you lose access to your authenticator. Store them somewhere safe and offline.</p>
        <div class="grid grid-4" style="gap:8px;font-family:ui-monospace,monospace;font-size:.9rem;">
            <?php foreach ($newCodes as $code): ?>
                <div class="card card-pad-sm center mono"><?= e($code) ?></div>
            <?php endforeach; ?>
        </div>
        <button class="btn btn-outline btn-sm mt-2" type="button" data-copy="<?= e(implode("\n", $newCodes)) ?>"><i class="bi bi-clipboard"></i> Copy all</button>
    </div>
<?php endif; ?>

<div class="grid" style="grid-template-columns:1.4fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card card-pad mb-2">
            <div class="between mb-2">
                <div>
                    <h3 style="font-size:1.05rem;margin-bottom:2px;">Authenticator app (TOTP)</h3>
                    <p class="tiny muted mb-0"><?= $twoFactorEnabled ? 'Enabled — a code is required at every sign-in.' : 'Not enabled. Add a second factor to protect your account.' ?></p>
                </div>
                <?= $twoFactorEnabled ? '<span class="badge badge-success"><i class="bi bi-check2-circle"></i> Active</span>' : '<span class="badge badge-muted">Off</span>' ?>
            </div>

            <?php if ($setup !== null): ?>
                <div class="notice mb-2"><i class="bi bi-phone"></i><span>Add this account to Google Authenticator, 1Password, Authy or any TOTP app. There is no QR image — enter the secret manually.</span></div>
                <div class="field">
                    <label class="label">Secret key</label>
                    <div class="copy-input">
                        <input class="input" type="text" value="<?= e($setup['secret']) ?>" readonly aria-label="Two-factor secret">
                        <button class="btn btn-outline" type="button" data-copy="<?= e($setup['secret']) ?>"><i class="bi bi-clipboard"></i></button>
                    </div>
                </div>
                <div class="field">
                    <label class="label">Provisioning URI</label>
                    <input class="input mono" type="text" value="<?= e($setup['uri']) ?>" readonly aria-label="Provisioning URI">
                </div>
                <form method="post" action="<?= e(url('/settings/2fa/confirm')) ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label class="label" for="code">Enter the 6-digit code from your app</label>
                        <input class="input otp-input" id="code" name="code" required minlength="6" maxlength="10" inputmode="numeric" autocomplete="one-time-code" placeholder="000000">
                    </div>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-shield-check"></i> Activate two-factor</button>
                </form>
            <?php elseif ($twoFactorEnabled): ?>
                <div class="list mb-2">
                    <div class="list-row"><div class="list-main"><span>Backup codes remaining</span></div><div class="list-side"><strong><?= (int) $backupCodesLeft ?></strong></div></div>
                    <div class="list-row"><div class="list-main"><span>Confirmed</span></div><div class="list-side"><strong><?= e(dt($twoFactor['confirmed_at'] ?? null, 'd M Y')) ?></strong></div></div>
                </div>
                <div class="cta-row">
                    <form method="post" action="<?= e(url('/settings/backup-codes')) ?>">
                        <?= csrf_field() ?>
                        <input class="input mb-1" type="password" name="password" placeholder="Password to regenerate" required autocomplete="current-password">
                        <button class="btn btn-outline" type="submit"><i class="bi bi-arrow-repeat"></i> Regenerate backup codes</button>
                    </form>
                </div>
                <hr>
                <form method="post" action="<?= e(url('/settings/2fa/disable')) ?>" data-confirm="Disable two-factor authentication? This reduces your account security.">
                    <?= csrf_field() ?>
                    <div class="items-center gap-2">
                        <input class="input" type="password" name="password" placeholder="Password" required autocomplete="current-password">
                        <button class="btn btn-danger" type="submit">Disable 2FA</button>
                    </div>
                </form>
            <?php else: ?>
                <form method="post" action="<?= e(url('/settings/2fa/start')) ?>">
                    <?= csrf_field() ?>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-phone"></i> Set up authenticator</button>
                </form>
            <?php endif; ?>
        </div>

        <div class="card card-pad">
            <div class="between mb-2">
                <div>
                    <h3 style="font-size:1.05rem;margin-bottom:2px;">Telegram verification</h3>
                    <p class="tiny muted mb-0">Optional alternative second factor for sign-in challenges.</p>
                </div>
                <?= $telegramChatId ? '<span class="badge badge-success">Linked</span>' : '<span class="badge badge-muted">Not linked</span>' ?>
            </div>
            <?php if (!$telegramConfigured): ?>
                <div class="notice"><i class="bi bi-slash-circle"></i><span>Telegram verification is not configured on this platform. An administrator must set <span class="mono">TELEGRAM_BOT_TOKEN</span>.</span></div>
            <?php else: ?>
                <form method="post" action="<?= e(url('/settings/2fa/telegram')) ?>">
                    <?= csrf_field() ?>
                    <div class="field">
                        <label class="label" for="chat_id">Telegram chat ID</label>
                        <input class="input" id="chat_id" name="chat_id" value="<?= e($telegramChatId ?? '') ?>" placeholder="123456789" maxlength="64">
                        <div class="hint">Start a conversation with the platform bot, then paste your numeric chat ID.</div>
                    </div>
                    <button class="btn btn-outline" type="submit">Save and send test code</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div>
        <div class="card card-pad-sm mb-2">
            <div class="stat-label">Security score</div>
            <div class="stat-value" style="font-size:1.25rem;">
                <?= $twoFactorEnabled ? 'Strong' : 'Basic' ?>
            </div>
            <div class="progress mt-1"><div class="progress-bar <?= $twoFactorEnabled ? 'green' : '' ?>" style="width:<?= $twoFactorEnabled ? 100 : 55 ?>%;"></div></div>
            <ul class="feature-list mt-2" style="gap:8px;">
                <li><i class="bi bi-check2 text-success"></i> Password hashed with bcrypt</li>
                <li><i class="bi bi-check2 text-success"></i> Session cookie HttpOnly</li>
                <li>
                    <?php if ($twoFactorEnabled): ?><i class="bi bi-check2" style="color:var(--success);"></i> Two-factor enabled
                    <?php else: ?><i class="bi bi-dash-circle" style="color:var(--muted);"></i> Two-factor not enabled<?php endif; ?>
                </li>
                <li>
                    <?php if ($backupCodesLeft > 0): ?><i class="bi bi-check2" style="color:var(--success);"></i> <?= (int) $backupCodesLeft ?> backup code(s) available
                    <?php else: ?><i class="bi bi-dash-circle" style="color:var(--muted);"></i> No backup codes generated<?php endif; ?>
                </li>
            </ul>
        </div>

        <div class="card">
            <div class="card-head"><div><h3 class="card-title">Recent sessions</h3><p class="card-sub">Active devices</p></div></div>
            <div class="card-body">
                <?php if ($sessions === []): ?>
                    <p class="small muted mb-0">No active sessions recorded.</p>
                <?php else: ?>
                    <div class="list">
                        <?php foreach (array_slice($sessions, 0, 4) as $session): ?>
                            <div class="list-row">
                                <span class="ic"><i class="bi bi-laptop"></i></span>
                                <div class="list-main">
                                    <strong><?= e(mb_strimwidth((string) ($session['user_agent'] ?? 'Unknown device'), 0, 34, '…')) ?></strong>
                                    <span><?= e((string) ($session['ip_address'] ?? '—')) ?> &middot; <?= e(dt_human($session['last_activity'])) ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <a class="btn btn-outline btn-sm btn-block mt-2" href="<?= e(url('/settings/sessions')) ?>">Manage sessions</a>
                <?php endif; ?>
            </div>
        </div>

        <div class="notice mt-2"><i class="bi bi-info-circle"></i><span>If you lose access to your second factor, use a backup code or contact support. Identity may be verified before access is restored.</span></div>
    </div>
</div>
