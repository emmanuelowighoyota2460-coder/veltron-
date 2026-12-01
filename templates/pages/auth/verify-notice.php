<?php
/** @var array $user */
$verified = !empty($user['email_verified_at']);
?>
<h1><?= $verified ? 'Email confirmed' : 'Verify your email' ?></h1>
<p class="sub">
    <?= $verified
        ? 'Your email address is confirmed. Every feature of your account is available.'
        : 'We sent a verification link to your inbox. Confirm it to unlock deposits and marketplace orders.' ?>
</p>

<div class="auth-form">
    <?php if ($verified): ?>
        <div class="alert alert-success"><i class="bi bi-check-circle"></i><div>Verified on <?= e(dt((string) $user['email_verified_at'])) ?>.</div></div>
        <a class="btn btn-primary btn-block" href="<?= e(url('/dashboard')) ?>">Go to dashboard</a>
    <?php else: ?>
        <div class="alert alert-info"><i class="bi bi-envelope-paper"></i><div>
            Sent to <strong><?= e($user['email']) ?></strong>. The link expires after 24 hours.
        </div></div>

        <form method="post" action="<?= e(url('/verify-email/resend')) ?>">
            <?= csrf_field() ?>
            <button class="btn btn-primary btn-block" type="submit"><i class="bi bi-arrow-repeat"></i> Resend verification email</button>
        </form>

        <div class="auth-divider">or</div>
        <p class="small muted center mb-0">
            Wrong address? Update it in <a class="link" href="<?= e(url('/settings')) ?>">account settings</a>.
        </p>
    <?php endif; ?>
</div>

<p class="auth-alt"><a class="link" href="<?= e(url('/dashboard')) ?>">Continue to dashboard</a></p>
