<h1>Reset your password</h1>
<p class="sub">Enter the email address on your account and we will send a single-use reset link.</p>

<form class="auth-form" method="post" action="<?= e(url('/forgot-password')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label class="label" for="email">Email address</label>
        <div class="input-group">
            <i class="bi bi-envelope ig-icon"></i>
            <input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                   required maxlength="190" autocomplete="email" autofocus placeholder="you@example.com">
        </div>
        <?php if (error_for('email')): ?><div class="error-text"><?= e(error_for('email')) ?></div><?php endif; ?>
    </div>

    <button class="btn btn-primary btn-block btn-lg" type="submit"><i class="bi bi-send"></i> Send reset link</button>

    <p class="tiny muted center mt-2 mb-0">
        For security, we confirm the request without revealing whether an account exists.
    </p>
</form>

<p class="auth-alt"><a class="link" href="<?= e(url('/login')) ?>">Back to sign in</a></p>
