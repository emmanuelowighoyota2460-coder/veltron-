<?php
/** @var int $status */
/** @var string $title */
/** @var string $message */
/** @var array $errors */
$hints = [
    401 => ['Sign in to continue', '/login', 'Sign in'],
    403 => ['Return to your dashboard', '/dashboard', 'Back to dashboard'],
    404 => ['Browse our services', '/services', 'View services'],
    429 => ['Back to the homepage', '/', 'Go home'],
];
[$hint, $hintUrl, $hintLabel] = $hints[$status] ?? ['Back to the homepage', '/', 'Go home'];
?>
<section class="section">
    <div class="container-vd">
        <div class="card card-pad" style="max-width:640px;margin:0 auto;text-align:center;">
            <div class="feature-icon" style="margin:0 auto 18px;"><i class="bi bi-exclamation-triangle"></i></div>
            <div class="eyebrow" style="justify-content:center;">Error <?= (int) $status ?></div>
            <h1 style="font-size:2rem;"><?= e($title) ?></h1>
            <p class="lead"><?= e($message) ?></p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger text-start" style="margin-top:18px;">
                    <i class="bi bi-info-circle"></i>
                    <div>
                        <?php foreach ($errors as $field => $error): ?>
                            <div><strong><?= e(ucfirst((string) $field)) ?>:</strong> <?= e(is_array($error) ? implode(' ', $error) : $error) ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="cta-row" style="justify-content:center;margin-top:24px;">
                <a class="btn btn-primary" href="<?= e(url($hintUrl)) ?>"><?= e($hintLabel) ?></a>
                <a class="btn btn-outline" href="<?= e(url('/contact')) ?>">Contact support</a>
            </div>
            <p class="small muted" style="margin:18px 0 0;"><?= e($hint) ?></p>
        </div>
    </div>
</section>
