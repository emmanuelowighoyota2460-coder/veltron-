<?php
/** @var array|null $authUser */
$links = [
    ['Services', '/services'],
    ['Pricing', '/pricing'],
    ['Plans', '/plans'],
    ['About', '/about'],
    ['Help', '/help'],
    ['Contact', '/contact'],
];
?>
<header class="site-nav">
    <div class="container-vd">
        <div class="nav-inner">
            <a class="brand" href="<?= e(url('/')) ?>" aria-label="<?= e($appName) ?> home">
                <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="40" height="40">
                <span class="brand-name"><?= e($appName) ?><span>Digital Ecosystem</span></span>
            </a>

            <nav class="nav-links" aria-label="Primary">
                <?php foreach ($links as [$label, $path]): ?>
                    <a href="<?= e(url($path)) ?>" class="<?= is_active_path($path) ?>"><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>

            <div class="nav-actions">
                <button class="theme-toggle" type="button" data-theme-toggle aria-label="Toggle colour theme">
                    <i class="bi bi-moon-stars" data-theme-icon></i>
                </button>
                <?php if ($authUser !== null): ?>
                    <a class="btn btn-primary" href="<?= e(url('/dashboard')) ?>">
                        <i class="bi bi-grid-1x2"></i> <span class="hide-sm">Dashboard</span>
                    </a>
                <?php else: ?>
                    <a class="btn btn-ghost" href="<?= e(url('/login')) ?>">Sign in</a>
                    <a class="btn btn-primary" href="<?= e(url('/register')) ?>">
                        <i class="bi bi-person-plus"></i> <span class="hide-sm">Get started</span>
                    </a>
                <?php endif; ?>
                <button class="icon-btn nav-toggle" type="button" data-nav-toggle aria-label="Open menu" aria-expanded="false">
                    <i class="bi bi-list"></i>
                </button>
            </div>
        </div>

        <div class="mobile-menu" id="mobileMenu">
            <?php foreach ($links as [$label, $path]): ?>
                <a href="<?= e(url($path)) ?>"><?= e($label) ?></a>
            <?php endforeach; ?>
            <?php if ($authUser !== null): ?>
                <a class="btn btn-primary btn-block" href="<?= e(url('/dashboard')) ?>">Dashboard</a>
            <?php else: ?>
                <a href="<?= e(url('/login')) ?>">Sign in</a>
                <a class="btn btn-primary btn-block" href="<?= e(url('/register')) ?>">Create an account</a>
            <?php endif; ?>
        </div>
    </div>
</header>
