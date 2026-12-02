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
$role = (string) ($authUser['role'] ?? 'admin');
?>
<aside class="admin-sidebar" aria-label="Administration navigation">
    <div class="admin-brand">
        <a class="brand light" href="<?= e(url('/admin')) ?>">
            <img class="brand-mark" src="<?= e(url('/assets/img/logo-mark.svg')) ?>" alt="" width="38" height="38">
            <span class="brand-name"><?= e($appName) ?><span>Control Centre</span></span>
        </a>
        <span class="admin-env" title="Signed in to the live administration area">LIVE</span>
    </div>

    <div class="admin-nav">
        <nav class="side-nav">
            <?php foreach ($groups as $section => $links): ?>
                <?php
                $visible = array_filter($links, static fn (array $link): bool => $link[3] === '' || \App\Core\Auth::can($link[3]));
                if ($visible === []) {
                    continue;
                }
                ?>
                <div class="side-section"><?= e($section) ?></div>
                <?php foreach ($visible as [$label, $path, $icon, $permission]): ?>
                    <?php
                    $active = $currentPath === $path || ($path !== '/admin' && str_starts_with($currentPath, $path));
                    ?>
                    <a class="side-link <?= $active ? 'active' : '' ?>" href="<?= e(url($path)) ?>" <?= $active ? 'aria-current="page"' : '' ?>>
                        <i class="bi <?= e($icon) ?>"></i> <span class="side-link-label"><?= e($label) ?></span>
                    </a>
                <?php endforeach; ?>
            <?php endforeach; ?>

            <div class="side-section">Exit</div>
            <a class="side-link" href="<?= e(url('/dashboard')) ?>"><i class="bi bi-arrow-left"></i> <span class="side-link-label">Customer view</span></a>
        </nav>
    </div>

    <div class="admin-sidebar-foot">
        <div class="admin-user">
            <span class="avatar"><?= e(user_initials($authUser['name'] ?? '')) ?></span>
            <div class="admin-user-info">
                <strong><?= e($authUser['name'] ?? 'Administrator') ?></strong>
                <span><?= e(ucfirst($role)) ?> account</span>
            </div>
            <form method="post" action="<?= e(url('/logout')) ?>">
                <?= csrf_field() ?>
                <button class="admin-signout" type="submit" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></button>
            </form>
        </div>
    </div>
</aside>
