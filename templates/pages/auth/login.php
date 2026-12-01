<?php
/** @var string $ref */
?>
<h1>Welcome back</h1>
<p class="sub">Sign in to your Veltron Digital account.</p>

<form class="auth-form" method="post" action="<?= e(url('/login')) ?>" novalidate>
    <?= csrf_field() ?>
    <?php if (!empty($ref)): ?>
        <input type="hidden" name="ref" value="<?= e($ref) ?>">
    <?php endif; ?>

    <div class="field">
        <label class="label" for="email">Email address</label>
        <div class="input-group">
            <i class="bi bi-envelope ig-icon"></i>
            <input class="input" type="email" id="email" name="email" value="<?= e(old('email')) ?>"
                   required maxlength="190" autocomplete="email" autofocus placeholder="you@example.com">
        </div>
        <?php if (error_for('email')): ?><div class="error-text"><?= e(error_for('email')) ?></div><?php endif; ?>
    </div>

    <div class="field">
        <div class="between" style="margin-bottom:7px;">
            <label class="label" for="password" style="margin:0;">Password</label>
            <a class="tiny link" href="<?= e(url('/forgot-password')) ?>">Forgot password?</a>
        </div>
        <div class="input-group">
            <i class="bi bi-lock ig-icon"></i>
            <input class="input" type="password" id="password" name="password" required autocomplete="current-password" placeholder="Your password">
            <button class="pw-toggle" type="button" data-pw-toggle="#password" aria-label="Show password"><i class="bi bi-eye"></i></button>
        </div>
        <?php if (error_for('password')): ?><div class="error-text"><?= e(error_for('password')) ?></div><?php endif; ?>
    </div>

    <button class="btn btn-primary btn-block btn-lg" type="submit">
        <i class="bi bi-box-arrow-in-right"></i> Sign in
    </button>

    <div class="auth-divider">protected sign-in</div>
    <p class="tiny muted center mb-0">
        Rate limited to protect your account. Two-factor authentication is requested when enabled.
    </p>
</form>

<p class="auth-alt">
    New to Veltron? <a class="link" href="<?= e(url('/register' . ($ref !== '' ? '?ref=' . urlencode($ref) : ''))) ?>">Create an account</a>
</p>
