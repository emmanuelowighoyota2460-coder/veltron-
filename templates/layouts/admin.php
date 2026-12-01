<?php
/** @var string $content */
$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $appName . ' Admin' : $appName . ' Admin';
$theme = ($_COOKIE['veltron_theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
?>
<!doctype html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <meta name="theme-color" content="#0B1424">
    <link rel="icon" href="<?= e(url('/assets/img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
<div class="admin-shell">
    <?= \App\Core\View::partial('admin-sidebar', ['authUser' => $authUser ?? null]) ?>

    <div class="main-area">
        <header class="topbar">
            <div class="items-center gap-2">
                <button class="icon-btn" type="button" data-sidebar-toggle aria-label="Toggle navigation"><i class="bi bi-list"></i></button>
                <div>
                    <h1 class="topbar-title"><?= e($pageTitle ?? 'Administration') ?></h1>
                    <p class="topbar-sub">Platform operations &middot; <?= e(date('d M Y, H:i')) ?></p>
                </div>
            </div>
            <div class="topbar-actions">
                <span class="admin-badge"><i class="bi bi-shield-lock"></i> <?= e(ucfirst((string) ($authUser['role'] ?? 'admin'))) ?></span>
                <a class="icon-btn" href="<?= e(url('/dashboard')) ?>" title="Customer dashboard"><i class="bi bi-grid-1x2"></i></a>
                <button class="theme-toggle" type="button" data-theme-toggle aria-label="Toggle colour theme">
                    <i class="bi bi-moon-stars" data-theme-icon></i>
                </button>
                <div class="dropdown">
                    <button class="user-chip" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="avatar"><?= e(user_initials($authUser['name'] ?? '')) ?></span>
                        <span class="text-start">
                            <span class="u-name d-block"><?= e($authUser['name'] ?? '') ?></span>
                            <span class="u-role"><?= e((string) ($authUser['email'] ?? '')) ?></span>
                        </span>
                        <i class="bi bi-chevron-down tiny muted"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="<?= e(url('/admin/health')) ?>"><i class="bi bi-activity"></i> System health</a></li>
                        <li><a class="dropdown-item" href="<?= e(url('/settings')) ?>"><i class="bi bi-person-gear"></i> My account</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="post" action="<?= e(url('/logout')) ?>">
                                <?= csrf_field() ?>
                                <button class="dropdown-item w-100" type="submit"><i class="bi bi-box-arrow-right"></i> Sign out</button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </header>

        <div class="content">
            <?= $content ?>
        </div>

        <footer class="app-footer">
            <span><?= e($appName) ?> administration &middot; all actions are audit logged</span>
            <span><?= e($appTagline) ?></span>
        </footer>
    </div>
</div>
<div class="backdrop" id="sidebarBackdrop"></div>
<?= \App\Core\View::partial('flash', ['flashes' => $flashes ?? []]) ?>
<script src="<?= e(asset('vendor/chart.umd.min.js')) ?>" defer></script>
<script src="<?= e(asset('vendor/bootstrap.bundle.min.js')) ?>" defer></script>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
