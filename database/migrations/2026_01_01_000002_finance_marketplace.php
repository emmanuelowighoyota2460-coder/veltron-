<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Schema;

return new class {
    public function up(Schema $schema): void
    {
        // ---------------------------------------------------------------- wallet + ledger
        $schema->create('wallets', [
            'id' => 'pk',
            'user_id' => 'bigint unique',
            'currency' => "string:3 default:USD",
            'balance_minor' => 'bigint default:0',
            'available_minor' => 'bigint default:0',
            'pending_minor' => 'bigint default:0',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('ledger_accounts', [
            'id' => 'pk',
            'code' => 'string:80 unique',
            'name' => 'string:120',
            'type' => 'string:20',
            'user_id' => 'bigint null',
            'currency' => "string:3 default:USD",
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'set null']]);

        $schema->create('ledger_transactions', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'reference' => 'string:64 unique',
            'user_id' => 'bigint null',
            'type' => 'string:40',
            'description' => 'string:255',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'status' => "string:20 default:posted",
            'idempotency_key' => 'string:120 null',
            'created_by' => 'bigint null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'set null']]);
        $schema->index('ledger_transactions', ['idempotency_key'], true);
        $schema->index('ledger_transactions', ['user_id', 'created_at']);

        $schema->create('ledger_entries', [
            'id' => 'pk',
            'transaction_id' => 'bigint',
            'account_id' => 'bigint',
            'direction' => 'string:6',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'created_at' => 'ts default:now',
        ], [
            ['transaction_id', 'ledger_transactions', 'cascade'],
            ['account_id', 'ledger_accounts', 'restrict'],
        ]);
        $schema->index('ledger_entries', ['account_id']);

        $schema->create('deposits', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'reference' => 'string:64 unique',
            'gateway' => 'string:40',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'status' => "string:20 default:pending",
            'gateway_reference' => 'string:120 null',
            'checkout_url' => 'string:500 null',
            'metadata' => 'json null',
            'confirmed_at' => 'ts null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('deposits', ['user_id', 'status']);

        $schema->create('withdrawals', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'reference' => 'string:64 unique',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'destination' => 'string:255',
            'status' => "string:20 default:requested",
            'admin_note' => 'text null',
            'reviewed_by' => 'bigint null',
            'reviewed_at' => 'ts null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('withdrawals', ['user_id', 'status']);

        $schema->create('payment_webhook_events', [
            'id' => 'pk',
            'gateway' => 'string:40',
            'event_id' => 'string:120',
            'reference' => 'string:120 null',
            'payload' => 'text',
            'status' => "string:20 default:received",
            'processed_at' => 'ts null',
            'created_at' => 'ts default:now',
        ]);
        $schema->index('payment_webhook_events', ['gateway', 'event_id'], true);

        // ---------------------------------------------------------------- marketplace
        $schema->create('service_categories', [
            'id' => 'pk',
            'slug' => 'string:60 unique',
            'name' => 'string:120',
            'icon' => 'string:60 null',
            'description' => 'text null',
            'sort' => 'int default:0',
            'created_at' => 'ts default:now',
        ]);

        $schema->create('services', [
            'id' => 'pk',
            'slug' => 'string:60 unique',
            'name' => 'string:120',
            'category_id' => 'bigint null',
            'provider_slug' => 'string:60',
            'provider_base' => 'string:120 null',
            'scopes' => 'json null',
            'actions' => 'json null',
            'description' => 'text null',
            'icon' => 'string:60 null',
            'image' => 'string:255 null',
            'is_enabled' => 'bool default:1',
            'is_featured' => 'bool default:0',
            'sort' => 'int default:0',
            'available' => 'bool default:0',
            'in_plan' => 'bool default:0',
            'key_has_scope' => 'bool default:0',
            'discount_pct' => 'decimal:6,2 default:0',
            'last_synced_at' => 'ts null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['category_id', 'service_categories', 'set null']]);
        $schema->index('services', ['category_id']);

        $schema->create('service_pricing', [
            'id' => 'pk',
            'service_id' => 'bigint unique',
            'cost_usd_minor' => 'bigint default:0',
            'margin_pct' => 'decimal:6,2 default:0',
            'fixed_fee_minor' => 'bigint default:0',
            'currency' => "string:3 default:USD",
            'updated_by' => 'bigint null',
            'updated_at' => 'ts default:now',
        ], [['service_id', 'services', 'cascade']]);

        $schema->create('service_products', [
            'id' => 'pk',
            'service_id' => 'bigint',
            'provider_id' => 'string:120',
            'name' => 'string:190',
            'meta' => 'json null',
            'image' => 'string:255 null',
            'is_active' => 'bool default:1',
            'synced_at' => 'ts default:now',
        ], [['service_id', 'services', 'cascade']]);
        $schema->index('service_products', ['service_id', 'provider_id'], true);

        $schema->create('orders', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'service_id' => 'bigint null',
            'service_slug' => 'string:60',
            'service_name' => 'string:120',
            'action' => 'string:80',
            'status' => "string:20 default:pending",
            'amount_minor' => 'bigint',
            'provider_cost_minor' => 'bigint default:0',
            'currency' => 'string:3',
            'idempotency_key' => 'string:120 unique',
            'provider_order_id' => 'string:120 null',
            'request_payload' => 'text null',
            'response_payload' => 'text null',
            'error_code' => 'string:80 null',
            'error_message' => 'text null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
            'completed_at' => 'ts null',
        ], [
            ['user_id', 'users', 'cascade'],
            ['service_id', 'services', 'set null'],
        ]);
        $schema->index('orders', ['user_id', 'status']);
        $schema->index('orders', ['provider_order_id']);

        $schema->create('order_items', [
            'id' => 'pk',
            'order_id' => 'bigint',
            'label' => 'string:120',
            'value' => 'text null',
            'created_at' => 'ts default:now',
        ], [['order_id', 'orders', 'cascade']]);

        $schema->create('order_status_history', [
            'id' => 'pk',
            'order_id' => 'bigint',
            'from_status' => 'string:20 null',
            'to_status' => 'string:20',
            'note' => 'text null',
            'actor' => "string:40 default:system",
            'created_at' => 'ts default:now',
        ], [['order_id', 'orders', 'cascade']]);

        $schema->create('refunds', [
            'id' => 'pk',
            'order_id' => 'bigint',
            'user_id' => 'bigint',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'status' => "string:20 default:completed",
            'reason' => 'string:255 null',
            'ledger_transaction_id' => 'bigint null',
            'created_at' => 'ts default:now',
        ], [
            ['order_id', 'orders', 'cascade'],
            ['user_id', 'users', 'cascade'],
        ]);

        // ---------------------------------------------------------------- portfolios
        $schema->create('portfolios', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'name' => 'string:120',
            'base_currency' => "string:8 default:USD",
            'description' => 'text null',
            'is_default' => 'bool default:0',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('portfolio_assets', [
            'id' => 'pk',
            'portfolio_id' => 'bigint',
            'symbol' => 'string:20',
            'name' => 'string:120',
            'asset_type' => "string:20 default:crypto",
            'quantity' => 'decimal:28,10 default:0',
            'cost_basis_minor' => 'bigint default:0',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['portfolio_id', 'portfolios', 'cascade']]);
        $schema->index('portfolio_assets', ['portfolio_id', 'symbol'], true);

        $schema->create('portfolio_transactions', [
            'id' => 'pk',
            'portfolio_id' => 'bigint',
            'asset_id' => 'bigint null',
            'type' => 'string:10',
            'quantity' => 'decimal:28,10',
            'price_minor' => 'bigint',
            'fee_minor' => 'bigint default:0',
            'note' => 'string:255 null',
            'executed_at' => 'ts default:now',
            'created_at' => 'ts default:now',
        ], [
            ['portfolio_id', 'portfolios', 'cascade'],
            ['asset_id', 'portfolio_assets', 'set null'],
        ]);

        $schema->create('watchlists', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'symbol' => 'string:20',
            'coin_id' => 'string:80 null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('watchlists', ['user_id', 'symbol'], true);

        // ---------------------------------------------------------------- savings
        $schema->create('savings_goals', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'name' => 'string:120',
            'target_minor' => 'bigint',
            'balance_minor' => 'bigint default:0',
            'currency' => "string:3 default:USD",
            'deadline' => 'date null',
            'recurring_amount_minor' => 'bigint default:0',
            'recurring_interval' => "string:20 default:monthly",
            'auto_debit' => 'bool default:0',
            'status' => "string:20 default:active",
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('savings_contributions', [
            'id' => 'pk',
            'goal_id' => 'bigint',
            'user_id' => 'bigint',
            'amount_minor' => 'bigint',
            'source' => "string:20 default:wallet",
            'ledger_transaction_id' => 'bigint null',
            'note' => 'string:255 null',
            'created_at' => 'ts default:now',
        ], [
            ['goal_id', 'savings_goals', 'cascade'],
            ['user_id', 'users', 'cascade'],
        ]);

        $schema->create('savings_schedules', [
            'id' => 'pk',
            'goal_id' => 'bigint unique',
            'next_run_at' => 'ts null',
            'interval' => "string:20 default:monthly",
            'amount_minor' => 'bigint default:0',
            'active' => 'bool default:1',
            'last_run_at' => 'ts null',
            'created_at' => 'ts default:now',
        ], [['goal_id', 'savings_goals', 'cascade']]);

        // ---------------------------------------------------------------- subscriptions
        $schema->create('subscription_plans', [
            'id' => 'pk',
            'slug' => 'string:40 unique',
            'name' => 'string:80',
            'description' => 'text null',
            'price_minor' => 'bigint default:0',
            'interval' => "string:20 default:month",
            'trial_days' => 'int default:0',
            'is_active' => 'bool default:1',
            'sort' => 'int default:0',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ]);

        $schema->create('subscription_features', [
            'id' => 'pk',
            'plan_id' => 'bigint',
            'feature_key' => 'string:60',
            'label' => 'string:120',
            'limit_value' => 'int null',
        ], [['plan_id', 'subscription_plans', 'cascade']]);
        $schema->index('subscription_features', ['plan_id', 'feature_key'], true);

        $schema->create('subscriptions', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'plan_id' => 'bigint',
            'status' => "string:20 default:active",
            'starts_at' => 'ts default:now',
            'ends_at' => 'ts null',
            'trial_ends_at' => 'ts null',
            'cancelled_at' => 'ts null',
            'auto_renew' => 'bool default:1',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [
            ['user_id', 'users', 'cascade'],
            ['plan_id', 'subscription_plans', 'restrict'],
        ]);
        $schema->index('subscriptions', ['user_id', 'status']);

        // ---------------------------------------------------------------- referrals
        $schema->create('referrals', [
            'id' => 'pk',
            'referrer_id' => 'bigint',
            'referee_id' => 'bigint unique',
            'code' => 'string:24',
            'status' => "string:20 default:pending",
            'qualified_at' => 'ts null',
            'created_at' => 'ts default:now',
        ], [
            ['referrer_id', 'users', 'cascade'],
            ['referee_id', 'users', 'cascade'],
        ]);
        $schema->index('referrals', ['referrer_id']);

        $schema->create('referral_commissions', [
            'id' => 'pk',
            'referral_id' => 'bigint',
            'user_id' => 'bigint',
            'amount_minor' => 'bigint',
            'currency' => 'string:3',
            'status' => "string:20 default:pending",
            'approved_by' => 'bigint null',
            'approved_at' => 'ts null',
            'ledger_transaction_id' => 'bigint null',
            'created_at' => 'ts default:now',
        ], [
            ['referral_id', 'referrals', 'cascade'],
            ['user_id', 'users', 'cascade'],
        ]);

        // ---------------------------------------------------------------- notifications + support
        $schema->create('notifications', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'type' => 'string:40',
            'title' => 'string:160',
            'body' => 'text',
            'data' => 'json null',
            'read_at' => 'ts null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('notifications', ['user_id', 'read_at']);

        $schema->create('notification_preferences', [
            'id' => 'pk',
            'user_id' => 'bigint unique',
            'preferences' => 'json null',
            'email_opt_in' => 'bool default:1',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('support_tickets', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'user_id' => 'bigint',
            'subject' => 'string:190',
            'category' => "string:40 default:general",
            'priority' => "string:20 default:normal",
            'status' => "string:20 default:open",
            'last_reply_at' => 'ts null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('support_tickets', ['status']);

        $schema->create('support_messages', [
            'id' => 'pk',
            'ticket_id' => 'bigint',
            'user_id' => 'bigint null',
            'is_staff' => 'bool default:0',
            'body' => 'text',
            'created_at' => 'ts default:now',
        ], [
            ['ticket_id', 'support_tickets', 'cascade'],
            ['user_id', 'users', 'set null'],
        ]);

        // ---------------------------------------------------------------- webhooks
        $schema->create('webhook_events', [
            'id' => 'pk',
            'provider' => "string:40 default:tudowebs",
            'event_id' => 'string:120 unique',
            'event' => 'string:120',
            'payload' => 'text',
            'signature_valid' => 'bool default:0',
            'status' => "string:20 default:received",
            'error' => 'text null',
            'received_at' => 'ts default:now',
            'processed_at' => 'ts null',
        ]);
    }

    public function down(Schema $schema): void
    {
        foreach ([
            'webhook_events', 'support_messages', 'support_tickets', 'notification_preferences', 'notifications',
            'referral_commissions', 'referrals', 'subscriptions', 'subscription_features', 'subscription_plans',
            'savings_schedules', 'savings_contributions', 'savings_goals', 'watchlists', 'portfolio_transactions',
            'portfolio_assets', 'portfolios', 'refunds', 'order_status_history', 'order_items', 'orders',
            'service_products', 'service_pricing', 'services', 'service_categories', 'payment_webhook_events',
            'withdrawals', 'deposits', 'ledger_entries', 'ledger_transactions', 'ledger_accounts', 'wallets',
        ] as $table) {
            Database::execute('DROP TABLE IF EXISTS ' . Database::quoteIdentifier($table));
        }
    }
};
