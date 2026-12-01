<?php
/** @var string $ref */
$registrationOpen = settings('registration_enabled', '1') !== '0';
?>
<h1>Create your account</h1>
<p class="sub">One account for digital services, wallet and reporting.</p>

<?php if (!$registrationOpen): ?>
    <div class="alert alert-warning"><i class="bi bi-pause-circle"></i><div>Registration is temporarily closed. Please try again later.</div></div>
<?php endif; ?>

<form class="auth-form" method="post" action="<?= e(url('/register')) ?>" novalidate>
    <?= csrf_field() ?>

    <div class="field">
        <label class="label" for="name">Full name</label>
        <div class="input-group">
            <i class="bi bi-person ig-icon"></i>
            <input class="input" type="text" id="name" name="name" value="<?= e(old('name')) ?>"
                   required maxlength="120" autocomplete="name" autofocus placeholder="Ada Lovelace">
        </div>
        <?php if (error_for('name')): ?><div class="error-text"><?= e(error_for('name')) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <label class="label" for="email">Email address</label>
        <div class="input-group">
            <i class="bi bi-envelope ig-icon"></i>
            <input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                   required maxlength="190" autocomplete="email" placeholder="you@example.com">
        </div>
        <div class="hint">We send a verification link. Deposits and orders unlock once confirmed.</div>
        <?php if (error_for('email')): ?><div class="error-text"><?= e(error_for('email')) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <label class="label" for="password">Password</label>
        <div class="input-group">
            <i class="bi bi-lock ig-icon"></i>
            <input class="input" type="password" id="password" name="password" required
                   autocomplete="new-password" placeholder="At least 8 characters" minlength="8">
            <button class="pw-toggle" type="button" data-pw-toggle="#password" aria-label="Show password"><i class="bi bi-eye"></i></button>
        </div>
        <div class="hint">Use a mix of letters, numbers and symbols. Stored only as a hash.</div>
        <?php if (error_for('password')): ?><div class="error-text"><?= e(error_for('password')) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <label class="label" for="password_confirmation">Confirm password</label>
        <div class="input-group">
            <i class="bi bi-lock-fill ig-icon"></i>
            <input class="input" type="password" id="password_confirmation" name="password_confirmation"
                   required autocomplete="new-password" placeholder="Repeat your password" minlength="8">
        </div>
    </div>

    <?php if ($ref !== ''): ?>
        <div class="field">
            <label class="label" for="ref">Referral code</label>
            <input class="input" type="text" id="ref" name="ref" value="<?= e($ref) ?>" maxlength="24" readonly>
        </div>
    <?php endif; ?>

    <div class="field">
        <label class="checkbox">
            <input type="checkbox" name="terms" value="1" required <?= old('terms') !== '' ? 'checked' : '' ?>>
            <span>I agree to the <a href="<?= e(url('/terms')) ?>" target="_blank" rel="noopener">Terms of Service</a> and <a href="<?= e(url('/privacy')) ?>" target="_blank" rel="noopener">Privacy Policy</a>.</span>
        </label>
        <?php if (error_for('terms')): ?><div class="error-text"><?= e(error_for('terms')) ?></div><?php endif; ?>
    </div>

    <button class="btn btn-primary btn-block btn-lg" type="submit" <?= $registrationOpen ? '' : 'disabled' ?>>
        <i class="bi bi-person-plus"></i> Create account
    </button>
</form>

<p class="auth-alt">Already registered? <a class="link" href="<?= e(url('/login')) ?>">Sign in</a></p>
