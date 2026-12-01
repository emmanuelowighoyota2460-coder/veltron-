<?php
/** @var string $email */
?>
<h1>Two-factor verification</h1>
<p class="sub">Enter the 6-digit code from your authenticator app, or a backup code. Signing in as <strong><?= e($email) ?></strong>.</p>

<form class="auth-form" method="post" action="<?= e(url('/two-factor')) ?>" novalidate>
    <?= csrf_field() ?>
    <div class="field">
        <label class="label" for="code">Verification code</label>
        <input class="input otp-input" type="text" id="code" name="code" required minlength="6" maxlength="20"
               inputmode="numeric" autocomplete="one-time-code" autofocus placeholder="000000">
        <?php if (error_for('code')): ?><div class="error-text"><?= e(error_for('code')) ?></div><?php endif; ?>
    </div>

    <button class="btn btn-primary btn-block btn-lg" type="submit"><i class="bi bi-shield-check"></i> Verify and continue</button>
</form>

<form method="post" action="<?= e(url('/two-factor/telegram')) ?>" class="mt-2">
    <?= csrf_field() ?>
    <button class="btn btn-outline btn-block" type="submit"><i class="bi bi-telegram"></i> Send a code to my Telegram</button>
</form>

<p class="auth-alt">Lost your device? Use a backup code, or <a class="link" href="<?= e(url('/contact')) ?>">contact support</a>.</p>
