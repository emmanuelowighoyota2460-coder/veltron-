<?php
declare(strict_types=1);

use App\Core\Schema;

return new class {
    public function up(Schema $schema): void
    {
        $schema->create('migrations', [
            'id' => 'pk',
            'migration' => 'string:190 unique',
            'batch' => 'int default:1',
            'ran_at' => 'ts default:now',
        ]);

        $schema->create('users', [
            'id' => 'pk',
            'uuid' => 'string:36 unique',
            'name' => 'string:120',
            'email' => 'string:190 unique',
            'password_hash' => 'string:255',
            'phone' => 'string:32 null',
            'country' => 'string:2 null',
            'role' => "string:20 default:user",
            'status' => "string:20 default:pending",
            'email_verified_at' => 'ts null',
            'kyc_status' => "string:20 default:none",
            'referral_code' => 'string:24 unique',
            'referred_by' => 'bigint null',
            'currency' => "string:3 default:USD",
            'timezone' => "string:64 default:UTC",
            'last_login_at' => 'ts null',
            'last_login_ip' => 'string:45 null',
            'created_at' => 'ts default:now',
            'updated_at' => 'ts default:now',
        ], [
            ['referred_by', 'users', 'set null'],
        ]);
        $schema->index('users', ['status']);

        $schema->create('user_profiles', [
            'id' => 'pk',
            'user_id' => 'bigint unique',
            'avatar' => 'string:255 null',
            'company' => 'string:160 null',
            'address' => 'string:255 null',
            'city' => 'string:80 null',
            'state' => 'string:80 null',
            'postal_code' => 'string:20 null',
            'date_of_birth' => 'date null',
            'bio' => 'text null',
            'business_name' => 'string:160 null',
            'tax_id' => 'string:60 null',
            'preferences' => 'json null',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('user_sessions', [
            'id' => 'pk',
            'token_hash' => 'string:64 unique',
            'user_id' => 'bigint',
            'ip_address' => 'string:45 null',
            'user_agent' => 'string:255 null',
            'last_activity' => 'ts default:now',
            'created_at' => 'ts default:now',
            'revoked_at' => 'ts null',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('user_sessions', ['user_id', 'revoked_at']);

        $schema->create('roles', [
            'id' => 'pk',
            'slug' => 'string:40 unique',
            'name' => 'string:80',
            'description' => 'string:255 null',
        ]);

        $schema->create('permissions', [
            'id' => 'pk',
            'slug' => 'string:80 unique',
            'name' => 'string:120',
            'group_name' => "string:40 default:general",
        ]);

        $schema->create('role_permissions', [
            'id' => 'pk',
            'role_id' => 'bigint',
            'permission_id' => 'bigint',
        ], [
            ['role_id', 'roles', 'cascade'],
            ['permission_id', 'permissions', 'cascade'],
        ]);
        $schema->index('role_permissions', ['role_id', 'permission_id'], true);

        $schema->create('user_roles', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'role_id' => 'bigint',
            'assigned_at' => 'ts default:now',
        ], [
            ['user_id', 'users', 'cascade'],
            ['role_id', 'roles', 'cascade'],
        ]);
        $schema->index('user_roles', ['user_id', 'role_id'], true);

        $schema->create('email_verifications', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'email' => 'string:190',
            'token_hash' => 'string:64 unique',
            'expires_at' => 'ts',
            'used_at' => 'ts null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('password_resets', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'email' => 'string:190',
            'token_hash' => 'string:64 unique',
            'expires_at' => 'ts',
            'used_at' => 'ts null',
            'ip_address' => 'string:45 null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('two_factor_auth', [
            'id' => 'pk',
            'user_id' => 'bigint unique',
            'secret' => 'string:255',
            'enabled' => 'bool default:0',
            'confirmed_at' => 'ts null',
            'telegram_chat_id' => 'string:64 null',
            'telegram_code_hash' => 'string:255 null',
            'telegram_expires_at' => 'ts null',
            'updated_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);

        $schema->create('backup_codes', [
            'id' => 'pk',
            'user_id' => 'bigint',
            'code_hash' => 'string:255',
            'used_at' => 'ts null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'cascade']]);
        $schema->index('backup_codes', ['user_id']);

        $schema->create('system_settings', [
            'id' => 'pk',
            'setting_key' => 'string:80 unique',
            'setting_value' => 'text null',
            'setting_group' => "string:40 default:general",
            'is_secret' => 'bool default:0',
            'updated_at' => 'ts default:now',
        ]);

        $schema->create('audit_logs', [
            'id' => 'pk',
            'user_id' => 'bigint null',
            'action' => 'string:80',
            'entity' => 'string:60 null',
            'entity_id' => 'string:60 null',
            'ip_address' => 'string:45 null',
            'user_agent' => 'string:255 null',
            'meta' => 'json null',
            'created_at' => 'ts default:now',
        ], [['user_id', 'users', 'set null']]);
        $schema->index('audit_logs', ['user_id']);
        $schema->index('audit_logs', ['created_at']);

        $schema->create('api_logs', [
            'id' => 'pk',
            'user_id' => 'bigint null',
            'method' => 'string:10',
            'endpoint' => 'string:255',
            'status_code' => 'int default:0',
            'duration_ms' => 'int default:0',
            'request_id' => 'string:80 null',
            'error_code' => 'string:80 null',
            'message' => 'string:255 null',
            'created_at' => 'ts default:now',
        ]);
        $schema->index('api_logs', ['created_at']);

        $schema->create('rate_limits', [
            'bucket' => 'string:64 unique',
            'hits' => 'int default:0',
            'reset_at' => 'bigint default:0',
            'updated_at' => 'bigint default:0',
        ]);

        $schema->create('market_cache', [
            'id' => 'pk',
            'cache_key' => 'string:120 unique',
            'payload' => 'text',
            'fetched_at' => 'ts default:now',
        ]);

        $schema->create('api_syncs', [
            'id' => 'pk',
            'kind' => 'string:20',
            'version' => 'string:80 null',
            'status' => 'string:20',
            'services_count' => 'int default:0',
            'message' => 'text null',
            'created_at' => 'ts default:now',
        ]);
    }

    public function down(Schema $schema): void
    {
        foreach ([
            'api_syncs', 'market_cache', 'rate_limits', 'api_logs', 'audit_logs', 'system_settings',
            'backup_codes', 'two_factor_auth', 'password_resets', 'email_verifications', 'user_roles',
            'role_permissions', 'permissions', 'roles', 'user_sessions', 'user_profiles', 'users', 'migrations',
        ] as $table) {
            \App\Core\Database::execute('DROP TABLE IF EXISTS ' . \App\Core\Database::quoteIdentifier($table));
        }
    }
};
