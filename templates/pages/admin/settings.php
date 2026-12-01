<?php
/**
 * @var array $settings
 * @var array $gatewayStatus
 */
$general = $settings['general'] ?? [];
$payments = $settings['payments'] ?? [];
$referrals = $settings['referrals'] ?? [];
$marketplace = $settings['marketplace'] ?? [];
$reports = $settings['reports'] ?? [];
$bool = static fn (array $group, string $key): bool => (string) ($group[$key]['value'] ?? '0') === '1';
$val = static fn (array $group, string $key, string $default = ''): string => (string) ($group[$key]['value'] ?? $default);
?>
<div class="page-head">
    <div>
        <h1>Website settings</h1>
        <p>Operational switches, funding controls and platform copy. Credentials live in Secrets &amp; credentials.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/admin/secrets')) ?>"><i class="bi bi-key"></i> Secrets &amp; credentials</a>
        <a class="btn btn-outline" href="<?= e(url('/admin/health')) ?>">System health</a>
    </div>
</div>

<div class="card card-pad mb-2">
    <h3 style="font-size:1.02rem;">Integration status</h3>
    <div class="grid grid-4 mt-1" style="gap:10px;">
        <div class="badge <?= $gatewayStatus['payments_enabled'] ? 'badge-success' : 'badge-muted' ?>">Payments <?= $gatewayStatus['payments_enabled'] ? 'enabled' : 'off' ?></div>
        <div class="badge <?= $gatewayStatus['paystack'] ? 'badge-success' : 'badge-muted' ?>">Paystack <?= $gatewayStatus['paystack'] ? 'configured' : 'not set' ?></div>
        <div class="badge <?= $gatewayStatus['flutterwave'] ? 'badge-success' : 'badge-muted' ?>">Flutterwave <?= $gatewayStatus['flutterwave'] ? 'configured' : 'not set' ?></div>
        <div class="badge <?= $gatewayStatus['manual'] ? 'badge-success' : 'badge-muted' ?>">Manual bank <?= $gatewayStatus['manual'] ? 'configured' : 'not set' ?></div>
        <div class="badge <?= $gatewayStatus['webhook_secret'] ? 'badge-success' : 'badge-danger' ?>">Webhook secret <?= $gatewayStatus['webhook_secret'] ? 'set' : 'missing' ?></div>
        <div class="badge badge-muted">Mail: <?= e($gatewayStatus['mail_driver']) ?></div>
    </div>
    <p class="tiny muted mt-2 mb-0">Credentials come from the environment or encrypted storage on <a href="<?= e(url('/admin/secrets')) ?>">Secrets &amp; credentials</a>. Values are never rendered.</p>
</div>

<form method="post" action="<?= e(url('/admin/settings')) ?>">
    <?= csrf_field() ?>
    <div class="grid" style="grid-template-columns:1fr 1fr;gap:18px;align-items:start;">
        <div class="card card-pad">
            <h3 style="font-size:1.02rem;">General</h3>
            <div class="field"><label class="label" for="announcement">Announcement banner</label><input class="input" id="announcement" name="announcement" value="<?= e($val($general, 'announcement')) ?>" maxlength="200"></div>
            <div class="field"><label class="label" for="support_email">Support email</label><input class="input" type="email" id="support_email" name="support_email" value="<?= e($val($general, 'support_email')) ?>" maxlength="190"></div>
            <div class="field"><label class="label" for="support_phone">Support phone</label><input class="input" id="support_phone" name="support_phone" value="<?= e($val($general, 'support_phone')) ?>" maxlength="40"></div>
            <div class="field"><label class="label" for="company_address">Company address</label><textarea class="textarea" id="company_address" name="company_address" rows="2" maxlength="500"><?= e($val($general, 'company_address')) ?></textarea></div>
            <div class="field"><label class="label" for="market_attribution">Market data attribution</label><input class="input" id="market_attribution" name="market_attribution" value="<?= e($val($general, 'market_attribution')) ?>" maxlength="200"></div>
            <label class="switch mb-2 w-100"><input type="checkbox" name="maintenance_mode" value="1" <?= $bool($general, 'maintenance_mode') ? 'checked' : '' ?>><span class="track"></span> Maintenance mode</label>
            <label class="switch mb-2 w-100"><input type="checkbox" name="registration_enabled" value="1" <?= $bool($general, 'registration_enabled') ? 'checked' : '' ?>><span class="track"></span> Registration open</label>
            <label class="switch mb-2 w-100"><input type="checkbox" name="email_verification_required" value="1" <?= $bool($settings['security'] ?? [], 'email_verification_required') ? 'checked' : '' ?>><span class="track"></span> Require email verification</label>
        </div>

        <div class="card card-pad">
            <h3 style="font-size:1.02rem;">Payments</h3>
            <div class="notice mb-2"><i class="bi bi-exclamation-triangle"></i><span>Only enable deposits after the gateway, webhooks and compliance steps in the deployment guide are complete.</span></div>
            <label class="switch mb-2 w-100"><input type="checkbox" name="deposits_enabled" value="1" <?= $bool($payments, 'deposits_enabled') ? 'checked' : '' ?>><span class="track"></span> Deposits enabled</label>
            <label class="switch mb-2 w-100"><input type="checkbox" name="withdrawals_enabled" value="1" <?= $bool($payments, 'withdrawals_enabled') ? 'checked' : '' ?>><span class="track"></span> Withdrawals enabled</label>
            <label class="switch mb-2 w-100"><input type="checkbox" name="manual_bank_enabled" value="1" <?= $bool($payments, 'manual_bank_enabled') ? 'checked' : '' ?>><span class="track"></span> Manual bank transfer</label>
            <div class="form-grid">
                <div class="field"><label class="label" for="min_deposit_minor">Min deposit</label><input class="input" type="number" step="0.01" min="0" id="min_deposit_minor" name="min_deposit_minor" value="<?= e(number_format((int) $val($payments, 'min_deposit_minor', '1000') / 100, 2, '.', '')) ?>"></div>
                <div class="field"><label class="label" for="max_deposit_minor">Max deposit</label><input class="input" type="number" step="0.01" min="0" id="max_deposit_minor" name="max_deposit_minor" value="<?= e(number_format((int) $val($payments, 'max_deposit_minor', '1000000') / 100, 2, '.', '')) ?>"></div>
                <div class="field"><label class="label" for="min_withdrawal_minor">Min withdrawal</label><input class="input" type="number" step="0.01" min="0" id="min_withdrawal_minor" name="min_withdrawal_minor" value="<?= e(number_format((int) $val($payments, 'min_withdrawal_minor', '2000') / 100, 2, '.', '')) ?>"></div>
                <div class="field"><label class="label" for="withdrawal_fee_minor">Withdrawal fee</label><input class="input" type="number" step="0.01" min="0" id="withdrawal_fee_minor" name="withdrawal_fee_minor" value="<?= e(number_format((int) $val($payments, 'withdrawal_fee_minor', '0') / 100, 2, '.', '')) ?>"></div>
            </div>
            <div class="field"><label class="label" for="manual_bank_instructions">Manual bank instructions</label><textarea class="textarea" id="manual_bank_instructions" name="manual_bank_instructions" rows="3" maxlength="2000"><?= e($val($payments, 'manual_bank_instructions')) ?></textarea></div>
        </div>

        <div class="card card-pad">
            <h3 style="font-size:1.02rem;">Referrals &amp; margins</h3>
            <div class="form-grid">
                <div class="field"><label class="label" for="referral_commission_pct">Commission %</label><input class="input" type="number" step="0.01" min="0" max="100" id="referral_commission_pct" name="referral_commission_pct" value="<?= e($val($referrals, 'referral_commission_pct', '5')) ?>"></div>
                <div class="field"><label class="label" for="referral_hold_days">Hold days</label><input class="input" type="number" min="0" max="90" id="referral_hold_days" name="referral_hold_days" value="<?= e($val($referrals, 'referral_hold_days', '7')) ?>"></div>
                <div class="field"><label class="label" for="default_margin_pct">Default margin %</label><input class="input" type="number" step="0.01" min="0" max="500" id="default_margin_pct" name="default_margin_pct" value="<?= e($val($marketplace, 'default_margin_pct', '15')) ?>"></div>
                <div class="field"><label class="label" for="statement_footer">Statement footer</label><input class="input" id="statement_footer" name="statement_footer" value="<?= e($val($reports, 'statement_footer')) ?>" maxlength="200"></div>
            </div>
        </div>

        <div class="card card-pad">
            <h3 style="font-size:1.02rem;">Save</h3>
            <p class="small muted">Settings are written to <span class="mono">system_settings</span> and cached per request. Changes are audit logged.</p>
            <button class="btn btn-primary btn-block" type="submit"><i class="bi bi-save"></i> Save all settings</button>
            <hr>
            <p class="tiny muted mb-0">API keys, webhook secrets and mail credentials are managed on <a href="<?= e(url('/admin/secrets')) ?>">Secrets &amp; credentials</a>. <span class="mono">APP_KEY</span> stays in <span class="mono">.env</span>.</p>
        </div>
    </div>
</form>
