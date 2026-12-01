<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Crypto;
use App\Core\Database;

final class SettingsService
{
    public function get(string $key, mixed $default = null): mixed
    {
        $value = Database::scalar('SELECT setting_value FROM system_settings WHERE setting_key = :key', ['key' => $key]);
        return $value === null || $value === '' ? $default : $value;
    }

    public function put(string $key, ?string $value, string $group = 'general', bool $secret = false): void
    {
        $stored = $secret && $value !== null && $value !== '' ? Crypto::encrypt($value) : $value;
        $existing = Database::first('SELECT id FROM system_settings WHERE setting_key = :key', ['key' => $key]);
        if ($existing === null) {
            Database::insert('system_settings', [
                'setting_key' => $key,
                'setting_value' => $stored,
                'setting_group' => $group,
                'is_secret' => $secret ? 1 : 0,
                'updated_at' => now(),
            ]);
            return;
        }
        Database::update('system_settings', [
            'setting_value' => $stored,
            'setting_group' => $group,
            'is_secret' => $secret ? 1 : 0,
            'updated_at' => now(),
        ], 'id = :id', ['id' => $existing['id']]);
    }

    public function getSecret(string $key): ?string
    {
        $row = Database::first(
            'SELECT setting_value FROM system_settings WHERE setting_key = :key AND is_secret = 1',
            ['key' => $key]
        );
        if ($row === null || empty($row['setting_value'])) {
            return null;
        }
        return Crypto::decrypt((string) $row['setting_value']);
    }

    /** @return array<string,string> */
    public function group(string $group): array
    {
        $rows = Database::all(
            'SELECT setting_key, setting_value FROM system_settings WHERE setting_group = :group AND is_secret = 0',
            ['group' => $group]
        );
        $settings = [];
        foreach ($rows as $row) {
            $settings[$row['setting_key']] = (string) $row['setting_value'];
        }
        return $settings;
    }

    public function maintenanceMode(): bool
    {
        return $this->get('maintenance_mode', '0') === '1';
    }
}
