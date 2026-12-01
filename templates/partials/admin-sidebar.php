<?php
/** @var array|null $authUser */
$currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$groups = [
    'Overview' => [
        ['Overview', '/admin', 'bi-speedometer2', ''],
        ['Analytics', '/admin/analytics', 'bi-graph-up-arrow', 'analytics.view'],
        ['System health', '/admin/health', 'bi-activity', 'logs.view'],
    ],
    'Customers' => [
        ['Users', '/admin/users', 'bi-people', 'users.view'],
        ['User verification', '/admin/verification', 'bi-person-check', 'users.verify'],
        ['Wallets', '/admin/wallets', 'bi-wallet2', 'wallets.view'],
        ['Portfolio', '/admin/portfolio', 'bi-pie-chart', 'users.view'],
        ['Savings', '/admin/savings', 'bi-piggy-bank', 'users.view'],
    ],
    'Money' => [
        ['Deposits', '/admin/deposits', 'bi-arrow-down-circle', 'deposits.manage'],
        ['Withdrawals', '/admin/withdrawals', 'bi-arrow-up-circle', 'withdrawals.manage'],
        ['Transactions', '/admin/transactions', 'bi-arrow-left-right', 'wallets.view'],
        ['Referrals', '/admin/referrals', 'bi-people-fill', 'referrals.manage'],
    ],
    'Marketplace' => [
        ['Services', '/admin/services', 'bi-bag', 'services.manage'],
        ['Orders', '/admin/orders', 'bi-receipt', 'orders.view'],
        ['Pricing & margins', '/admin/pricing', 'bi-tags', 'services.manage'],
        ['API management', '/admin/api', 'bi-plug', 'api.manage'],
        ['Webhooks', '/admin/webhooks', 'bi-broadcast', 'logs.view'],
    ],
    'Platform' => [
        ['Subscriptions', '/admin/plans', 'bi-stars', 'subscriptions.manage'],
        ['Notifications', '/admin/notifications', 'bi-bell', 'notifications.send'],
        ['Support', '/admin/support', 'bi-life-preserver', 'support.manage'],
        ['Security logs', '/admin/logs', 'bi-journal-text', 'logs.view'],
        ['Website settings', '/admin/settings', 'bi-sliders', 'settings.manage'],
        ['Secrets & credentials', '/admin/secrets', 'bi-key', 'settings.manage'],
        ['Admin roles', '/admin/roles', 'bi-person-badge', 'roles.manage'],
    ],
];
?>
<aside class="admin-sidebar" aria-label="Administration navigation">
    <div class="sidebar-brand">
        <a class="brand light" href="<?= e(url('/admin')) ?>">
            <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="40" height="40">
            <span class="brand-name"><?= e($appName) ?><span>Control Centre</span></span>
        </a>
    </div>

    <nav class="side-nav">
        <?php foreach ($groups as $section => $links): ?>
            <div class="side-section"><?= e($section) ?></div>
            <?php foreach ($links as [$label, $path, $icon, $permission]): ?>
                <?php if ($permission !== '' && !\App\Core\Auth::can($permission)) { continue; } ?>
                <?php
                $active = $currentPath === $path || ($path !== '/admin' && str_starts_with($currentPath, $path));
                ?>
                <a class="side-link <?= $active ? 'active' : '' ?>" href="<?= e(url($path)) ?>">
                    <i class="bi <?= e($icon) ?>"></i> <?= e($label) ?>
                </a>
            <?php endforeach; ?>
        <?php endforeach; ?>
        <div class="side-section">Exit</div>
        <a class="side-link" href="<?= e(url('/dashboard')) ?>"><i class="bi bi-arrow-left"></i> Customer view</a>
    </nav>

    <div class="sidebar-foot">
        <div class="plan-mini">
            <div class="pm-label">Signed in as</div>
            <div class="pm-name"><?= e($authUser['name'] ?? '') ?></div>
            <a href="<?= e(url('/admin/roles')) ?>">Roles &amp; permissions <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</aside>
