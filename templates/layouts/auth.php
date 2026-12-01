<?php
/** @var string $content */
$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $appName : $appName;
$theme = ($_COOKIE['veltron_theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($metaDescription ?? 'Secure account access for Veltron Digital.') ?>">
    <meta name="robots" content="noindex, follow">
    <meta name="theme-color" content="#0B1220">
    <link rel="icon" href="<?= e(url('/assets/img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="auth-shell">
    <aside class="auth-aside">
        <a class="brand light" href="<?= e(url('/')) ?>">
            <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="40" height="40">
            <span class="brand-name"><?= e($appName) ?><span>Digital Ecosystem</span></span>
        </a>

        <div>
            <h2>One account for every digital and financial operation.</h2>
            <p><?= e($appTagline) ?> Purchase provider services, hold a verified ledger balance and keep your reporting in one place.</p>
            <ul class="auth-list">
                <li><i class="bi bi-check-circle-fill"></i><span>Balanced double-entry wallet ledger with references you can audit.</span></li>
                <li><i class="bi bi-check-circle-fill"></i><span>Live catalogue discovery — only services enabled for the platform plan appear.</span></li>
                <li><i class="bi bi-check-circle-fill"></i><span>Two-factor authentication, session control and audit logging.</span></li>
            </ul>
            <div class="auth-quote">
                <i class="bi bi-shield-lock"></i>
                Passwords are hashed with <span class="mono">password_hash()</span>, sessions are HttpOnly and every state change is CSRF protected.
            </div>
        </div>

        <p class="tiny" style="color:#8395B1;margin:0;">&copy; <?= e(date('Y')) ?> <?= e($appName) ?></p>
    </aside>

    <main class="auth-panel">
        <div class="auth-card">
            <?= $content ?>
            <p class="auth-foot">
                <a href="<?= e(url('/')) ?>">&larr; Back to <?= e($appName) ?></a>
                &middot; <a href="<?= e(url('/terms')) ?>">Terms</a>
                &middot; <a href="<?= e(url('/privacy')) ?>">Privacy</a>
            </p>
        </div>
    </main>
</div>
<?= \App\Core\View::partial('flash', ['flashes' => $flashes ?? []]) ?>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
