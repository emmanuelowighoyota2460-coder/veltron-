<?php
declare(strict_types=1);

use App\Controllers\AdminApiController;
use App\Controllers\AdminController;
use App\Controllers\AdminSecretsController;
use App\Controllers\AnalyticsController;
use App\Controllers\AuthController;
use App\Controllers\DashboardController;
use App\Controllers\MarketController;
use App\Controllers\MarketplaceController;
use App\Controllers\NotificationController;
use App\Controllers\PortfolioController;
use App\Controllers\PublicController;
use App\Controllers\ReferralController;
use App\Controllers\SavingsController;
use App\Controllers\SettingsController;
use App\Controllers\SubscriptionController;
use App\Controllers\SupportController;
use App\Controllers\WalletController;
use App\Controllers\WebhookController;
use App\Core\Router;
use App\Middleware\Authenticate;
use App\Middleware\GuestOnly;
use App\Middleware\StaffOnly;

return static function (Router $router): void {
    // ---------------------------------------------------------------- public
    $router->get('/', [PublicController::class, 'home']);
    $router->get('/about', [PublicController::class, 'about']);
    $router->get('/services', [PublicController::class, 'services']);
    $router->get('/pricing', [PublicController::class, 'pricing']);
    $router->get('/plans', [PublicController::class, 'plans']);
    $router->get('/faq', [PublicController::class, 'faq']);
    $router->get('/help', [PublicController::class, 'help']);
    $router->get('/contact', [PublicController::class, 'contact']);
    $router->post('/contact', [PublicController::class, 'contactSubmit']);
    $router->get('/terms', [PublicController::class, 'terms']);
    $router->get('/privacy', [PublicController::class, 'privacy']);
    $router->get('/sitemap.xml', [PublicController::class, 'sitemap']);
    $router->get('/robots.txt', [PublicController::class, 'robots']);
    $router->get('/healthz', [PublicController::class, 'health']);

    // ---------------------------------------------------------------- auth
    $router->get('/login', [AuthController::class, 'showLogin'], [GuestOnly::class]);
    $router->post('/login', [AuthController::class, 'login'], [GuestOnly::class]);
    $router->get('/register', [AuthController::class, 'showRegister'], [GuestOnly::class]);
    $router->post('/register', [AuthController::class, 'register'], [GuestOnly::class]);
    $router->post('/logout', [AuthController::class, 'logout'], [Authenticate::class]);
    $router->get('/forgot-password', [AuthController::class, 'showForgot'], [GuestOnly::class]);
    $router->post('/forgot-password', [AuthController::class, 'forgot'], [GuestOnly::class]);
    $router->get('/reset-password/{token}', [AuthController::class, 'showReset'], [GuestOnly::class]);
    $router->post('/reset-password', [AuthController::class, 'reset'], [GuestOnly::class]);
    $router->get('/verify-email/{token}', [AuthController::class, 'verifyEmail']);
    $router->get('/verify-email', [AuthController::class, 'verifyNotice'], [Authenticate::class]);
    $router->post('/verify-email/resend', [AuthController::class, 'resendVerification'], [Authenticate::class]);
    $router->get('/two-factor', [AuthController::class, 'showTwoFactor']);
    $router->post('/two-factor', [AuthController::class, 'twoFactor']);
    $router->post('/two-factor/telegram', [AuthController::class, 'twoFactorTelegram']);

    // ---------------------------------------------------------------- dashboard
    $router->get('/dashboard', [DashboardController::class, 'index'], [Authenticate::class]);

    $router->get('/wallet', [WalletController::class, 'index'], [Authenticate::class]);
    $router->get('/add-funds', [WalletController::class, 'addFunds'], [Authenticate::class]);
    $router->post('/add-funds', [WalletController::class, 'storeDeposit'], [Authenticate::class]);
    $router->get('/add-funds/return', [WalletController::class, 'gatewayReturn'], [Authenticate::class]);
    $router->get('/transactions', [WalletController::class, 'transactions'], [Authenticate::class]);
    $router->get('/transactions/export', [WalletController::class, 'exportTransactions'], [Authenticate::class]);
    $router->get('/wallet/statement', [WalletController::class, 'downloadStatement'], [Authenticate::class]);
    $router->get('/withdraw', [WalletController::class, 'withdraw'], [Authenticate::class]);
    $router->post('/withdraw', [WalletController::class, 'requestWithdrawal'], [Authenticate::class]);

    $router->get('/marketplace', [MarketplaceController::class, 'index'], [Authenticate::class]);
    $router->get('/marketplace/{slug}', [MarketplaceController::class, 'show'], [Authenticate::class]);
    $router->post('/marketplace/{slug}/purchase', [MarketplaceController::class, 'purchase'], [Authenticate::class]);
    $router->get('/orders', [MarketplaceController::class, 'orders'], [Authenticate::class]);
    $router->get('/orders/{id}', [MarketplaceController::class, 'order'], [Authenticate::class]);

    $router->get('/portfolio', [PortfolioController::class, 'index'], [Authenticate::class]);
    $router->post('/portfolio/create', [PortfolioController::class, 'create'], [Authenticate::class]);
    $router->post('/portfolio/{id}/assets', [PortfolioController::class, 'addAsset'], [Authenticate::class]);
    $router->post('/portfolio/{id}/assets/{asset}/sell', [PortfolioController::class, 'sell'], [Authenticate::class]);

    $router->get('/savings', [SavingsController::class, 'index'], [Authenticate::class]);
    $router->post('/savings/create', [SavingsController::class, 'create'], [Authenticate::class]);
    $router->post('/savings/{id}/contribute', [SavingsController::class, 'contribute'], [Authenticate::class]);
    $router->post('/savings/{id}/close', [SavingsController::class, 'close'], [Authenticate::class]);

    $router->get('/crypto', [MarketController::class, 'index'], [Authenticate::class]);
    $router->get('/crypto/chart', [MarketController::class, 'chart'], [Authenticate::class]);
    $router->post('/crypto/watch', [MarketController::class, 'watch'], [Authenticate::class]);
    $router->post('/crypto/watch/{symbol}/remove', [MarketController::class, 'unwatch'], [Authenticate::class]);

    $router->get('/analytics', [AnalyticsController::class, 'index'], [Authenticate::class]);
    $router->get('/analytics/export', [AnalyticsController::class, 'export'], [Authenticate::class]);

    $router->get('/subscriptions', [SubscriptionController::class, 'index'], [Authenticate::class]);
    $router->post('/subscriptions/cancel', [SubscriptionController::class, 'cancel'], [Authenticate::class]);
    $router->post('/subscriptions/{slug}/subscribe', [SubscriptionController::class, 'subscribe'], [Authenticate::class]);

    $router->get('/referrals', [ReferralController::class, 'index'], [Authenticate::class]);

    $router->get('/notifications', [NotificationController::class, 'index'], [Authenticate::class]);
    $router->post('/notifications/read-all', [NotificationController::class, 'readAll'], [Authenticate::class]);
    $router->post('/notifications/{id}/read', [NotificationController::class, 'read'], [Authenticate::class]);
    $router->post('/notifications/preferences', [NotificationController::class, 'preferences'], [Authenticate::class]);

    $router->get('/support', [SupportController::class, 'index'], [Authenticate::class]);
    $router->post('/support/create', [SupportController::class, 'create'], [Authenticate::class]);
    $router->get('/support/{id}', [SupportController::class, 'show'], [Authenticate::class]);
    $router->post('/support/{id}/reply', [SupportController::class, 'reply'], [Authenticate::class]);
    $router->post('/support/{id}/close', [SupportController::class, 'close'], [Authenticate::class]);

    $router->get('/settings', [SettingsController::class, 'index'], [Authenticate::class]);
    $router->post('/settings/profile', [SettingsController::class, 'updateProfile'], [Authenticate::class]);
    $router->post('/settings/password', [SettingsController::class, 'updatePassword'], [Authenticate::class]);
    $router->post('/settings/email', [SettingsController::class, 'updateEmail'], [Authenticate::class]);
    $router->post('/settings/preferences', [SettingsController::class, 'updatePreferences'], [Authenticate::class]);
    $router->get('/settings/security', [SettingsController::class, 'security'], [Authenticate::class]);
    $router->post('/settings/2fa/start', [SettingsController::class, 'startTwoFactor'], [Authenticate::class]);
    $router->post('/settings/2fa/confirm', [SettingsController::class, 'confirmTwoFactor'], [Authenticate::class]);
    $router->post('/settings/2fa/disable', [SettingsController::class, 'disableTwoFactor'], [Authenticate::class]);
    $router->post('/settings/2fa/telegram', [SettingsController::class, 'telegram'], [Authenticate::class]);
    $router->post('/settings/backup-codes', [SettingsController::class, 'backupCodes'], [Authenticate::class]);
    $router->get('/settings/sessions', [SettingsController::class, 'sessions'], [Authenticate::class]);
    $router->post('/settings/sessions/{id}/revoke', [SettingsController::class, 'revokeSession'], [Authenticate::class]);

    // ---------------------------------------------------------------- admin
    $admin = [Authenticate::class, StaffOnly::class];
    $router->get('/admin', [AdminController::class, 'index'], $admin);
    $router->get('/admin/users', [AdminController::class, 'users'], $admin);
    $router->get('/admin/users/{id}', [AdminController::class, 'showUser'], $admin);
    $router->post('/admin/users/{id}/status', [AdminController::class, 'updateUserStatus'], $admin);
    $router->post('/admin/users/{id}/kyc', [AdminController::class, 'updateKyc'], $admin);
    $router->get('/admin/verification', [AdminController::class, 'verification'], $admin);
    $router->get('/admin/wallets', [AdminController::class, 'wallets'], $admin);
    $router->post('/admin/wallets/{id}/adjust', [AdminController::class, 'adjustWallet'], $admin);
    $router->get('/admin/deposits', [AdminController::class, 'deposits'], $admin);
    $router->post('/admin/deposits/{id}/confirm', [AdminController::class, 'confirmDeposit'], $admin);
    $router->post('/admin/deposits/{id}/reject', [AdminController::class, 'rejectDeposit'], $admin);
    $router->get('/admin/withdrawals', [AdminController::class, 'withdrawals'], $admin);
    $router->post('/admin/withdrawals/{id}/review', [AdminController::class, 'reviewWithdrawal'], $admin);
    $router->get('/admin/transactions', [AdminController::class, 'transactions'], $admin);
    $router->get('/admin/services', [AdminController::class, 'services'], $admin);
    $router->post('/admin/services/{id}/toggle', [AdminController::class, 'toggleService'], $admin);
    $router->post('/admin/services/{id}/pricing', [AdminController::class, 'updateServicePricing'], $admin);
    $router->get('/admin/orders', [AdminController::class, 'orders'], $admin);
    $router->get('/admin/orders/{id}', [AdminController::class, 'order'], $admin);
    $router->get('/admin/pricing', [AdminController::class, 'pricing'], $admin);
    $router->post('/admin/pricing/{id}', [AdminController::class, 'savePricing'], $admin);
    $router->get('/admin/plans', [AdminController::class, 'plans'], $admin);
    $router->post('/admin/plans/{id}', [AdminController::class, 'savePlan'], $admin);
    $router->get('/admin/referrals', [AdminController::class, 'referrals'], $admin);
    $router->post('/admin/referrals/commissions/{id}/approve', [AdminController::class, 'approveCommission'], $admin);
    $router->post('/admin/referrals/commissions/{id}/reject', [AdminController::class, 'rejectCommission'], $admin);
    $router->get('/admin/portfolio', [AdminController::class, 'portfolio'], $admin);
    $router->get('/admin/savings', [AdminController::class, 'savings'], $admin);
    $router->get('/admin/analytics', [AdminController::class, 'analytics'], $admin);
    $router->get('/admin/notifications', [AdminController::class, 'notifications'], $admin);
    $router->post('/admin/notifications/broadcast', [AdminController::class, 'broadcast'], $admin);
    $router->get('/admin/support', [AdminController::class, 'support'], $admin);
    $router->get('/admin/support/{id}', [AdminController::class, 'ticket'], $admin);
    $router->post('/admin/support/{id}/reply', [AdminController::class, 'replyTicket'], $admin);
    $router->post('/admin/support/{id}/status', [AdminController::class, 'updateTicketStatus'], $admin);
    $router->get('/admin/logs', [AdminController::class, 'logs'], $admin);
    $router->get('/admin/webhooks', [AdminController::class, 'webhooks'], $admin);
    $router->get('/admin/settings', [AdminController::class, 'settings'], $admin);
    $router->post('/admin/settings', [AdminController::class, 'saveSettings'], $admin);
    $router->get('/admin/secrets', [AdminSecretsController::class, 'index'], $admin);
    $router->post('/admin/secrets', [AdminSecretsController::class, 'save'], $admin);
    $router->get('/admin/roles', [AdminController::class, 'roles'], $admin);
    $router->post('/admin/roles/{slug}', [AdminController::class, 'updateRolePermissions'], $admin);
    $router->get('/admin/health', [AdminController::class, 'health'], $admin);

    $router->get('/admin/api', [AdminApiController::class, 'index'], $admin);
    $router->post('/admin/api/key', [AdminApiController::class, 'saveKey'], $admin);
    $router->post('/admin/api/key/delete', [AdminApiController::class, 'clearKey'], $admin);
    $router->post('/admin/api/test', [AdminApiController::class, 'test'], $admin);
    $router->post('/admin/api/sync', [AdminApiController::class, 'sync'], $admin);
    $router->get('/admin/api/logs', [AdminApiController::class, 'logs'], $admin);

    // ---------------------------------------------------------------- webhooks (signature-verified, no session/CSRF)
    $router->post('/webhooks/tudowebs', [WebhookController::class, 'tudowebs'], [], false);
    $router->post('/webhooks/payments/{gateway}', [WebhookController::class, 'payment'], [], false);
};
