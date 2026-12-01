<?php
declare(strict_types=1);

use App\Core\Database;

/**
 * Idempotent baseline data: plans, permissions, categories, settings and the
 * platform chart of accounts. Safe to run repeatedly.
 */
final class DatabaseSeeder
{
    public function run(): void
    {
        $this->seedPlans();
        $this->seedPermissions();
        $this->seedCategories();
        $this->seedSettings();
        $this->seedLedgerAccounts();
    }

    private function seedPlans(): void
    {
        $plans = [
            [
                'slug' => 'free', 'name' => 'Free', 'price_minor' => 0, 'interval' => 'month', 'sort' => 1,
                'description' => 'A complete starting point for exploring Veltron Digital.',
                'features' => [
                    ['analytics.basic', 'Standard dashboard', null],
                    ['wallet.core', 'Wallet & transaction history', null],
                    ['portfolio.limit', 'Portfolio tracking', 1],
                    ['savings.limit', 'Savings goals', 2],
                    ['exports.csv', 'CSV exports', 1],
                    ['support.standard', 'Email support', null],
                ],
            ],
            [
                'slug' => 'pro', 'name' => 'Pro', 'price_minor' => 1900, 'interval' => 'month', 'sort' => 2,
                'description' => 'Advanced analytics and portfolio tools for active users.',
                'features' => [
                    ['analytics.advanced', 'Advanced analytics', null],
                    ['wallet.core', 'Wallet & transaction history', null],
                    ['portfolio.limit', 'Portfolios', 10],
                    ['savings.limit', 'Savings goals', 20],
                    ['exports.pdf', 'PDF statements', 1],
                    ['market.watchlist', 'Unlimited watchlists', null],
                    ['support.priority', 'Priority support', null],
                ],
            ],
            [
                'slug' => 'business', 'name' => 'Business', 'price_minor' => 4900, 'interval' => 'month', 'sort' => 3,
                'description' => 'Operational reporting and financial controls for teams.',
                'features' => [
                    ['analytics.advanced', 'Advanced analytics', null],
                    ['reports.business', 'Business financial reports', null],
                    ['portfolio.limit', 'Portfolios', 25],
                    ['savings.limit', 'Savings goals', 50],
                    ['exports.pdf', 'PDF statements', 1],
                    ['wallet.multi', 'Business wallet tools', null],
                    ['support.priority', 'Priority support', null],
                ],
            ],
            [
                'slug' => 'enterprise', 'name' => 'Enterprise', 'price_minor' => 19900, 'interval' => 'month', 'sort' => 4,
                'description' => 'Custom integrations and dedicated operational support.',
                'features' => [
                    ['analytics.advanced', 'Advanced analytics', null],
                    ['reports.business', 'Business financial reports', null],
                    ['portfolio.limit', 'Portfolios', 100],
                    ['savings.limit', 'Savings goals', 200],
                    ['exports.pdf', 'PDF statements', 1],
                    ['integrations.custom', 'Custom integrations', null],
                    ['support.dedicated', 'Dedicated support', null],
                ],
            ],
        ];

        foreach ($plans as $plan) {
            $existing = Database::first('SELECT id FROM subscription_plans WHERE slug = :slug', ['slug' => $plan['slug']]);
            $data = [
                'slug' => $plan['slug'],
                'name' => $plan['name'],
                'description' => $plan['description'],
                'price_minor' => $plan['price_minor'],
                'interval' => $plan['interval'],
                'trial_days' => $plan['slug'] === 'pro' ? 7 : 0,
                'is_active' => 1,
                'sort' => $plan['sort'],
                'updated_at' => now(),
            ];
            if ($existing === null) {
                $data['created_at'] = now();
                $planId = Database::insert('subscription_plans', $data);
            } else {
                $planId = (int) $existing['id'];
                Database::update('subscription_plans', $data, 'id = :id', ['id' => $planId]);
                Database::execute('DELETE FROM subscription_features WHERE plan_id = :id', ['id' => $planId]);
            }
            foreach ($plan['features'] as [$key, $label, $limit]) {
                Database::insert('subscription_features', [
                    'plan_id' => $planId,
                    'feature_key' => $key,
                    'label' => $label,
                    'limit_value' => $limit,
                ]);
            }
        }
    }

    private function seedPermissions(): void
    {
        $permissions = [
            'users.view' => 'View users', 'users.manage' => 'Manage users', 'users.verify' => 'Review verification',
            'wallets.view' => 'View wallets', 'wallets.manage' => 'Adjust wallets',
            'deposits.manage' => 'Manage deposits', 'withdrawals.manage' => 'Review withdrawals',
            'orders.view' => 'View orders', 'orders.manage' => 'Manage orders',
            'services.manage' => 'Manage services & pricing', 'api.manage' => 'Manage API integration',
            'subscriptions.manage' => 'Manage subscriptions', 'referrals.manage' => 'Manage referrals',
            'support.manage' => 'Manage support tickets', 'notifications.send' => 'Send notifications',
            'analytics.view' => 'View analytics', 'logs.view' => 'View audit logs',
            'settings.manage' => 'Manage platform settings', 'roles.manage' => 'Manage admin roles',
        ];
        foreach ($permissions as $slug => $name) {
            if (Database::first('SELECT id FROM permissions WHERE slug = :slug', ['slug' => $slug]) === null) {
                Database::insert('permissions', [
                    'slug' => $slug,
                    'name' => $name,
                    'group_name' => explode('.', $slug)[0],
                ]);
            }
        }

        $roles = [
            'support' => ['name' => 'Support', 'description' => 'Customer support and read-only account access', 'permissions' => [
                'users.view', 'orders.view', 'support.manage', 'analytics.view', 'logs.view',
            ]],
            'finance' => ['name' => 'Finance', 'description' => 'Wallet, deposit and withdrawal operations', 'permissions' => [
                'users.view', 'wallets.view', 'wallets.manage', 'deposits.manage', 'withdrawals.manage',
                'orders.view', 'analytics.view', 'logs.view', 'referrals.manage',
            ]],
        ];
        foreach ($roles as $slug => $role) {
            $existing = Database::first('SELECT id FROM roles WHERE slug = :slug', ['slug' => $slug]);
            if ($existing === null) {
                $roleId = Database::insert('roles', ['slug' => $slug, 'name' => $role['name'], 'description' => $role['description']]);
            } else {
                $roleId = (int) $existing['id'];
            }
            Database::execute('DELETE FROM role_permissions WHERE role_id = :id', ['id' => $roleId]);
            foreach ($role['permissions'] as $permissionSlug) {
                $permission = Database::first('SELECT id FROM permissions WHERE slug = :slug', ['slug' => $permissionSlug]);
                if ($permission !== null) {
                    Database::insert('role_permissions', ['role_id' => $roleId, 'permission_id' => (int) $permission['id']]);
                }
            }
        }
    }

    private function seedCategories(): void
    {
        $categories = [
            ['sms-verification', 'SMS Verification', 'bi-chat-square-text', 'Virtual numbers for one-time SMS verification.', 1],
            ['email-verification', 'Email Verification', 'bi-envelope-check', 'Disposable and persistent mailboxes for verification flows.', 2],
            ['esim', 'eSIM Services', 'bi-sim', 'Travel data plans delivered as an eSIM.', 3],
            ['virtual-cards', 'Virtual Cards', 'bi-credit-card-2-front', 'Virtual card issuance and top-ups.', 4],
            ['digital-accounts', 'Digital Accounts', 'bi-person-badge', 'Verified accounts and account verification packages.', 5],
            ['domains', 'Domain Registration', 'bi-globe2', 'Domain search, registration and renewals.', 6],
            ['websites-hosting', 'Websites & Hosting', 'bi-hdd-network', 'Websites, hosting and business email.', 7],
            ['proxy', 'Proxy Services', 'bi-shield-lock', 'Residential and datacentre proxy access.', 8],
            ['ai-media', 'AI Photo Editing', 'bi-magic', 'AI image transformation and photo editing jobs.', 9],
            ['marketplace', 'Digital Marketplace', 'bi-bag-check', 'Curated digital products and services.', 10],
            ['crypto', 'Cryptocurrency Purchasing', 'bi-currency-bitcoin', 'Buy crypto delivered to your own wallet.', 11],
            ['communication', 'Calls & Communication', 'bi-telephone-outbound', 'Automated calls, capture and voice tooling.', 12],
            ['other', 'Other Services', 'bi-grid', 'Additional services discovered through the API.', 99],
        ];
        foreach ($categories as [$slug, $name, $icon, $description, $sort]) {
            if (Database::first('SELECT id FROM service_categories WHERE slug = :slug', ['slug' => $slug]) === null) {
                Database::insert('service_categories', [
                    'slug' => $slug, 'name' => $name, 'icon' => $icon,
                    'description' => $description, 'sort' => $sort, 'created_at' => now(),
                ]);
            }
        }
    }

    private function seedSettings(): void
    {
        $settings = [
            ['support_email', 'support@veltron.digital', 'contact'],
            ['support_phone', '', 'contact'],
            ['company_address', '', 'contact'],
            ['announcement', '', 'general'],
            ['maintenance_mode', '0', 'general'],
            ['registration_enabled', '1', 'general'],
            ['email_verification_required', '1', 'security'],
            ['deposits_enabled', '0', 'payments'],
            ['withdrawals_enabled', '0', 'payments'],
            ['min_deposit_minor', '1000', 'payments'],
            ['max_deposit_minor', '1000000', 'payments'],
            ['min_withdrawal_minor', '2000', 'payments'],
            ['withdrawal_fee_minor', '0', 'payments'],
            ['default_margin_pct', '15', 'marketplace'],
            ['referral_commission_pct', '5', 'referrals'],
            ['referral_hold_days', '7', 'referrals'],
            ['statement_footer', 'Veltron Digital — internal wallet statement.', 'reports'],
            ['market_attribution', 'Market data by CoinGecko. Informational only — Veltron does not custody crypto.', 'general'],
        ];
        foreach ($settings as [$key, $value, $group]) {
            if (Database::first('SELECT id FROM system_settings WHERE setting_key = :key', ['key' => $key]) === null) {
                Database::insert('system_settings', [
                    'setting_key' => $key,
                    'setting_value' => $value,
                    'setting_group' => $group,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function seedLedgerAccounts(): void
    {
        $accounts = [
            ['platform:clearing', 'Platform clearing', 'asset'],
            ['platform:escrow', 'Order escrow', 'liability'],
            ['platform:revenue', 'Platform revenue', 'revenue'],
            ['platform:refund_expense', 'Refunds & reversals', 'expense'],
            ['platform:adjustments', 'Manual adjustments', 'expense'],
            ['platform:referral_expense', 'Referral commissions', 'expense'],
        ];
        foreach ($accounts as [$code, $name, $type]) {
            if (Database::first('SELECT id FROM ledger_accounts WHERE code = :code', ['code' => $code]) === null) {
                Database::insert('ledger_accounts', [
                    'code' => $code, 'name' => $name, 'type' => $type,
                    'currency' => (string) \App\Core\Config::get('app.currency', 'USD'),
                    'created_at' => now(),
                ]);
            }
        }
    }
}
