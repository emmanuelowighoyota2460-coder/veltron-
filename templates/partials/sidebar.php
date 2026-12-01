<?php
/** @var array|null $authUser */
/** @var array|null $wallet */
$groups = [
    'Workspace' => [
        ['Dashboard', '/dashboard', 'bi-grid-1x2'],
        ['My Wallet', '/wallet', 'bi-wallet2'],
        ['Add Funds', '/add-funds', 'bi-plus-circle'],
        ['Transactions', '/transactions', 'bi-arrow-left-right'],
    ],
    'Services' => [
        ['Services', '/marketplace', 'bi-bag'],
        ['My Orders', '/orders', 'bi-receipt'],
    ],
    'Financial tools' => [
        ['Portfolio', '/portfolio', 'bi-pie-chart'],
        ['Crypto Markets', '/crypto', 'bi-currency-bitcoin'],
        ['Savings', '/savings', 'bi-piggy-bank'],
        ['Analytics', '/analytics', 'bi-graph-up-arrow'],
    ],
    'Account' => [
        ['Subscriptions', '/subscriptions', 'bi-stars'],
        ['Referrals', '/referrals', 'bi-people'],
        ['Notifications', '/notifications', 'bi-bell'],
        ['Support', '/support', 'bi-life-preserver'],
        ['Settings', '/settings', 'bi-gear'],
    ],
];

$user = $authUser ?? [];
$role = (string) ($user['role'] ?? 'user');
$isStaff = in_array($role, ['admin', 'support', 'finance'], true);
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$planName = (string) ($subscription['plan']['name'] ?? 'Free');
$planUrl = '/plans';
?>
<aside class="sidebar" aria-label="Account navigation">
    <div class="sidebar-brand">
        <a class="brand" href="<?= e(url('/dashboard')) ?>">
            <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="40" height="40">
            <span class="brand-name"><?= e($appName) ?><span>Digital Ecosystem</span></span>
        </a>
    </div>

    <nav class="side-nav">
        <?php foreach ($groups as $section => $links): ?>
            <div class="side-section"><?= e($section) ?></div>
            <?php foreach ($links as [$label, $path, $icon]): ?>
                <?php
                $active = $currentPath === $path || ($path !== '/dashboard' && str_starts_with($currentPath, $path));
                ?>
                <a class="side-link <?= $active ? 'active' : '' ?>" href="<?= e(url($path)) ?>">
                    <i class="bi <?= e($icon) ?>"></i> <?= e($label) ?>
                    <?php if ($label === 'Notifications' && ($unread ?? 0) > 0): ?>
                        <span class="side-badge"><?= (int) $unread ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>

        <?php if ($isStaff): ?>
            <div class="side-section">Administration</div>
            <a class="side-link <?= str_starts_with($currentPath, '/admin') ? 'active' : '' ?>" href="<?= e(url('/admin')) ?>">
                <i class="bi bi-shield-lock"></i> Admin panel
            </a>
        <?php endif; ?>
    </nav>

    <div class="sidebar-foot">
        <div class="plan-mini">
            <div class="pm-label">Current plan</div>
            <div class="pm-name"><?= e($planName) ?></div>
            <a href="<?= e(url($planUrl)) ?>">Manage plan <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</aside>
