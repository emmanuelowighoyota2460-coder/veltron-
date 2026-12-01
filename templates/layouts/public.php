<?php
/**
 * Public site layout.
 *
 * @var string $content
 * @var string|null $pageTitle
 * @var string|null $metaDescription
 */
use App\Core\Config;

$title = isset($pageTitle) && $pageTitle !== '' ? $pageTitle . ' — ' . $appName : $appName . ' — ' . $appTagline;
$description = $metaDescription ?? $appTagline;
$theme = ($_COOKIE['veltron_theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
$canonical = url(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
?>
<!doctype html>
<html lang="en" data-theme="<?= e($theme) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($description) ?>">
    <meta name="theme-color" content="#101B35">
    <link rel="canonical" href="<?= e($canonical) ?>">
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?= e($appName) ?>">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($description) ?>">
    <meta property="og:url" content="<?= e($canonical) ?>">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?= e($title) ?>">
    <meta name="twitter:description" content="<?= e($description) ?>">
    <link rel="icon" href="<?= e(url('/assets/img/favicon.svg')) ?>" type="image/svg+xml">
    <link rel="alternate" href="<?= e(url('/sitemap.xml')) ?>" type="application/xml" title="Sitemap">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('vendor/bootstrap-icons.min.css')) ?>">
    <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
</head>
<body>
    <?= \App\Core\View::partial('public-nav', ['authUser' => $authUser ?? null]) ?>

    <main id="main">
        <?= $content ?>
    </main>

    <?= \App\Core\View::partial('public-footer') ?>
    <?= \App\Core\View::partial('flash', ['flashes' => $flashes ?? []]) ?>

    <script src="<?= e(asset('vendor/chart.umd.min.js')) ?>" defer></script>
    <script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
