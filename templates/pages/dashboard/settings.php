<?php
/**
 * @var array $user
 * @var array $profile
 * @var array $wallet
 * @var array $subscription
 * @var array $preferences
 */
$inApp = [
    'inapp_transactions' => 'Transactions',
    'inapp_orders' => 'Orders',
    'inapp_security' => 'Security',
    'inapp_savings' => 'Savings',
];
$emailPrefs = [
    'email_transactions' => 'Transactions',
    'email_orders' => 'Orders',
    'email_security' => 'Security',
    'email_savings' => 'Savings',
    'email_product' => 'Product news',
];
?>
<div class="page-head">
    <div>
        <h1>Settings</h1>
        <p>Profile, email address, password and notification preferences.</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-outline" href="<?= e(url('/settings/security')) ?>"><i class="bi bi-shield-check"></i> Security</a>
        <a class="btn btn-outline" href="<?= e(url('/settings/sessions')) ?>"><i class="bi bi-laptop"></i> Sessions</a>
    </div>
</div>

<div class="grid" style="grid-template-columns:1.4fr 1fr;gap:18px;align-items:start;">
    <div>
        <div class="card card-pad mb-2">
            <h3 style="font-size:1.05rem;">Profile</h3>
            <form method="post" action="<?= e(url('/settings/profile')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field"><label class="label" for="name">Full name</label><input class="input" id="name" name="name" value="<?= e($user['name']) ?>" required maxlength="120"></div>
                    <div class="field"><label class="label" for="phone">Phone</label><input class="input" id="phone" name="phone" value="<?= e($user['phone'] ?? '') ?>" maxlength="32" placeholder="+1 555 000 0000"></div>
                    <div class="field"><label class="label" for="country">Country code</label><input class="input" id="country" name="country" value="<?= e($user['country'] ?? '') ?>" maxlength="2" placeholder="US" style="text-transform:uppercase;"></div>
                    <div class="field"><label class="label" for="timezone">Timezone</label><input class="input" id="timezone" name="timezone" value="<?= e($user['timezone'] ?? 'UTC') ?>" maxlength="64" placeholder="UTC"></div>
                    <div class="field"><label class="label" for="company">Company</label><input class="input" id="company" name="company" value="<?= e($profile['company'] ?? '') ?>" maxlength="160"></div>
                    <div class="field"><label class="label" for="business_name">Business name</label><input class="input" id="business_name" name="business_name" value="<?= e($profile['business_name'] ?? '') ?>" maxlength="160"></div>
                    <div class="field"><label class="label" for="tax_id">Tax ID</label><input class="input" id="tax_id" name="tax_id" value="<?= e($profile['tax_id'] ?? '') ?>" maxlength="60"></div>
                    <div class="field"><label class="label" for="date_of_birth">Date of birth</label><input class="input" type="date" id="date_of_birth" name="date_of_birth" value="<?= e($profile['date_of_birth'] ?? '') ?>"></div>
                    <div class="field span-2"><label class="label" for="address">Address</label><input class="input" id="address" name="address" value="<?= e($profile['address'] ?? '') ?>" maxlength="255"></div>
                    <div class="field"><label class="label" for="city">City</label><input class="input" id="city" name="city" value="<?= e($profile['city'] ?? '') ?>" maxlength="80"></div>
                    <div class="field"><label class="label" for="state">State / region</label><input class="input" id="state" name="state" value="<?= e($profile['state'] ?? '') ?>" maxlength="80"></div>
                    <div class="field"><label class="label" for="postal_code">Postal code</label><input class="input" id="postal_code" name="postal_code" value="<?= e($profile['postal_code'] ?? '') ?>" maxlength="20"></div>
                    <div class="field span-2"><label class="label" for="bio">Bio</label><textarea class="textarea" id="bio" name="bio" maxlength="1000" rows="3"><?= e($profile['bio'] ?? '') ?></textarea></div>
                </div>
                <button class="btn btn-primary" type="submit">Save profile</button>
            </form>
        </div>

        <div class="card card-pad mb-2">
            <h3 style="font-size:1.05rem;">Email address</h3>
            <p class="small muted">Current address: <strong><?= e($user['email']) ?></strong>
                <?= empty($user['email_verified_at']) ? '<span class="badge badge-warning">Unverified</span>' : '<span class="badge badge-success">Verified</span>' ?>
            </p>
            <form method="post" action="<?= e(url('/settings/email')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="form-grid">
                    <div class="field"><label class="label" for="email">New email address</label><input class="input" type="email" id="email" name="email" required maxlength="190" placeholder="new@example.com"></div>
                    <div class="field"><label class="label" for="email-password">Current password</label><input class="input" type="password" id="email-password" name="current_password" required autocomplete="current-password"></div>
                </div>
                <button class="btn btn-outline" type="submit">Send confirmation</button>
                <p class="tiny muted mt-1 mb-0">Your address changes only after you confirm the link sent to the new inbox.</p>
            </form>
        </div>

        <div class="card card-pad">
            <h3 style="font-size:1.05rem;">Change password</h3>
            <form method="post" action="<?= e(url('/settings/password')) ?>" novalidate>
                <?= csrf_field() ?>
                <div class="field"><label class="label" for="current_password">Current password</label><input class="input" type="password" id="current_password" name="current_password" required autocomplete="current-password"></div>
                <div class="form-grid">
                    <div class="field"><label class="label" for="new_password">New password</label><input class="input" type="password" id="new_password" name="password" required minlength="8" autocomplete="new-password"></div>
                    <div class="field"><label class="label" for="new_password_confirmation">Confirm new password</label><input class="input" type="password" id="new_password_confirmation" name="password_confirmation" required minlength="8" autocomplete="new-password"></div>
                </div>
                <button class="btn btn-primary" type="submit">Update password</button>
                <p class="tiny muted mt-1 mb-0">Changing your password signs out all other sessions.</p>
            </form>
        </div>
    </div>

    <div>
        <div class="card card-pad-sm mb-2">
            <div class="stat-label">Account</div>
            <div class="items-center gap-2 mt-1">
                <span class="avatar lg"><?= e(user_initials($user['name'])) ?></span>
                <div>
                    <div class="strong"><?= e($user['name']) ?></div>
                    <div class="tiny muted"><?= e($user['email']) ?></div>
                    <div class="tiny muted"><?= e(ucfirst((string) $user['role'])) ?> &middot; <?= e(ucfirst((string) $user['kyc_status'])) ?> KYC</div>
                </div>
            </div>
            <hr>
            <div class="list">
                <div class="list-row"><div class="list-main"><span>Member since</span></div><div class="list-side"><strong><?= e(dt($user['created_at'], 'd M Y')) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Plan</span></div><div class="list-side"><strong><?= e((string) ($subscription['plan']['name'] ?? 'Free')) ?></strong></div></div>
                <div class="list-row"><div class="list-main"><span>Wallet</span></div><div class="list-side"><strong><?= e(money((int) $wallet['balance_minor'])) ?></strong></div></div>
            </div>
        </div>

        <form class="card card-pad-sm" method="post" action="<?= e(url('/settings/preferences')) ?>">
            <?= csrf_field() ?>
            <h3 style="font-size:1.02rem;">Notifications</h3>
            <div class="side-section" style="padding-top:6px;">In-app</div>
            <?php foreach ($inApp as $key => $label): ?>
                <label class="switch mb-2 w-100">
                    <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($preferences[$key]) ? 'checked' : '' ?>>
                    <span class="track"></span> <?= e($label) ?>
                </label>
            <?php endforeach; ?>
            <div class="side-section">Email</div>
            <?php foreach ($emailPrefs as $key => $label): ?>
                <label class="switch mb-2 w-100">
                    <input type="checkbox" name="<?= e($key) ?>" value="1" <?= !empty($preferences[$key]) ? 'checked' : '' ?>>
                    <span class="track"></span> <?= e($label) ?>
                </label>
            <?php endforeach; ?>
            <button class="btn btn-outline btn-block mt-1" type="submit">Save preferences</button>
        </form>
    </div>
</div>
