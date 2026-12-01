<?php
/** @var string $token */
?>
<h1>Choose a new password</h1>
<p class="sub">Your reset link is single-use and expires one hour after it was requested.</p>

<form class="auth-form" method="post" action="<?= e(url('/reset-password')) ?>" novalidate>
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">

    <div class="field">
        <label class="label" for="password">New password</label>
        <div class="input-group">
            <i class="bi bi-lock ig-icon"></i>
            <input class="input" type="password" id="password" name="password" required minlength="8"
                   autocomplete="new-password" autofocus placeholder="At least 8 characters">
            <button class="pw-toggle" type="button" data-pw-toggle="#password" aria-label="Show password"><i class="bi bi-eye"></i></button>
        </div>
        <?php if (error_for('password')): ?><div class="error-text"><?= e(error_for('password')) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <label class="label" for="password_confirmation">Confirm new password</label>
        <div class="input-group">
            <i class="bi bi-lock-fill ig-icon"></i>
            <input class="input" type="password" id="password_confirmation" name="password_confirmation"
                   required minlength="8" autocomplete="new-password" placeholder="Repeat your password">
        </div>
    </div>

    <?php if (error_for('token')): ?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon"></i><div><?= e(error_for('token')) ?></div></div><?php endif; ?>

    <button class="btn btn-primary btn-block btn-lg" type="submit"><i class="bi bi-shield-check"></i> Update password</button>
    <p class="tiny muted center mt-2 mb-0">All other devices will be signed out when your password changes.</p>
</form>

<p class="auth-alt"><a class="link" href="<?= e(url('/forgot-password')) ?>">Request a new link</a></p>
